<?php
/**
 * Asking whether an enquiry became a customer.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Enquiries of the last weeks that are still open are asked about in one click: became a
 * customer (with the amount), not yet, or no. On the overview for everyone, and in Telegram
 * when the bot is connected. Most people do not keep statuses up to date by hand; without
 * them the reports, the advice about ads and the conversions for the ad platforms are guesses.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Outcome_Check {

	/**
	 * Daily event for the questions in Telegram.
	 */
	const HOOK = 'dealroot_outcome_check';

	/**
	 * Option with the leads asked about: lead ID => time to ask again.
	 */
	const OPTION = 'dealroot_outcome_asked';

	/**
	 * Days after the enquiry before it is asked about, and the last day it is.
	 */
	const AFTER = 3;
	const UNTIL = 60;

	/**
	 * Days until a lead is asked about again after "not yet".
	 */
	const AGAIN = 7;

	/**
	 * Questions at once, on the overview and in Telegram.
	 */
	const MAX = 5;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::HOOK, array( __CLASS__, 'ask_in_telegram' ) );
		add_action( 'admin_post_dealroot_outcome', array( __CLASS__, 'handle' ) );
		add_filter( 'dealroot_attention_items', array( __CLASS__, 'attention' ), 20 );
	}

	/**
	 * Once a day, late in the morning.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			$next = new \DateTimeImmutable( 'tomorrow 10:30', Clock::zone() );
			wp_schedule_event( $next->getTimestamp(), 'daily', self::HOOK );
		}
	}

	/**
	 * Whether the questions are switched on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) Settings::get( 'ask_outcome' );
	}

	/**
	 * Open enquiries to ask about, oldest first.
	 *
	 * @param int $limit Most leads.
	 * @return object[]
	 */
	public static function due( $limit = self::MAX ) {
		global $wpdb;

		if ( ! self::enabled() ) {
			return array();
		}

		$asked = self::asked();
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status IN ('new', 'contacted', 'qualified') AND form_plugin NOT IN ('order', 'woocommerce') AND ai_kind NOT IN ('spam', 'job')
					AND created_at BETWEEN %s AND %s ORDER BY created_at ASC LIMIT 100",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - self::UNTIL * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', time() - self::AFTER * DAY_IN_SECONDS )
			)
		);

		$due = array();

		foreach ( $rows as $row ) {
			if ( ( $asked[ (int) $row->id ] ?? 0 ) <= time() ) {
				$due[] = $row;
			}

			if ( count( $due ) >= $limit ) {
				break;
			}
		}

		return $due;
	}

	/**
	 * How many open enquiries wait for their outcome.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::due( 100 ) );
	}

	/**
	 * "Did they become customers?" among the things to do on the overview.
	 *
	 * @param array $items Things to do.
	 * @return array
	 */
	public static function attention( $items ) {
		$count = self::count();

		if ( ! $count ) {
			return $items;
		}

		$items[] = array(
			'tone'   => 'info',
			'count'  => $count,
			/* translators: %s: number of enquiries */
			'title'  => sprintf( _n( 'Did %s enquiry become a customer?', 'Did %s enquiries become customers?', $count, 'dealroot' ), number_format_i18n( $count ) ),
			'text'   => __( 'One click each: yes with the amount, not yet, or no. Your reports and ads learn from it.', 'dealroot' ),
			'url'    => '#dealroot-outcomes',
			'action' => __( 'Answer', 'dealroot' ),
		);

		return $items;
	}

	/**
	 * The questions on the overview.
	 */
	public static function panel() {
		$leads = self::due();

		if ( ! $leads || ! current_user_can( Admin\Admin::capability() ) ) {
			return;
		}

		$currency = (string) Settings::get( 'currency' );
		?>
		<section class="dealroot-panel dealroot-outcomes" id="dealroot-outcomes" aria-labelledby="dealroot-outcomes-title">
			<h2 id="dealroot-outcomes-title"><?php esc_html_e( 'Did they become customers?', 'dealroot' ); ?></h2>
			<p class="dealroot-muted"><?php esc_html_e( 'Enquiries of the last weeks that are still open. Your reports, the advice about your ads and the ad platforms learn from each answer.', 'dealroot' ); ?></p>
			<ul class="dealroot-outcomes__list">
				<?php foreach ( $leads as $lead ) : ?>
					<li class="dealroot-outcomes__item">
						<div class="dealroot-outcomes__who">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin\Admin::PAGE . '&lead=' . (int) $lead->id ) ); ?>"><strong><?php echo esc_html( self::name( $lead ) ); ?></strong></a>
							<span class="dealroot-muted"><?php echo esc_html( self::line( $lead ) ); ?></span>
						</div>
						<form class="dealroot-outcomes__answer" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="dealroot_outcome">
							<input type="hidden" name="lead" value="<?php echo (int) $lead->id; ?>">
							<?php wp_nonce_field( 'dealroot_outcome_' . (int) $lead->id ); ?>
							<label class="dealroot-outcomes__amount">
								<span class="screen-reader-text"><?php esc_html_e( 'Amount', 'dealroot' ); ?></span>
								<input type="text" inputmode="decimal" name="value" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: currency code */ __( 'Amount in %s', 'dealroot' ), $currency ) ); ?>">
							</label>
							<button type="submit" class="dealroot-button dealroot-button--small" name="outcome" value="won"><?php esc_html_e( 'Yes, a customer', 'dealroot' ); ?></button>
							<button type="submit" class="dealroot-button dealroot-button--quiet dealroot-button--small" name="outcome" value="later"><?php esc_html_e( 'Not yet', 'dealroot' ); ?></button>
							<button type="submit" class="dealroot-button dealroot-button--quiet dealroot-button--small" name="outcome" value="lost"><?php esc_html_e( 'No', 'dealroot' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Saves an answer from the overview.
	 */
	public static function handle() {
		$id = isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0;

		check_admin_referer( 'dealroot_outcome_' . $id );

		if ( ! current_user_can( Admin\Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to edit leads.', 'dealroot' ), 403 );
		}

		$outcome = isset( $_POST['outcome'] ) ? sanitize_key( wp_unslash( $_POST['outcome'] ) ) : '';
		$value   = isset( $_POST['value'] ) ? Admin\Admin::parse_amount( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : null;

		self::answer( $id, $outcome, $value );

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin\Admin::PAGE . '#dealroot-outcomes' ) );
		exit;
	}

	/**
	 * Stores an answer.
	 *
	 * @param int        $id      Lead ID.
	 * @param string     $outcome won, lost or later.
	 * @param float|null $value   Amount of a won deal.
	 * @return bool
	 */
	public static function answer( $id, $outcome, $value = null ) {
		$lead = Leads::get( $id );

		if ( ! $lead ) {
			return false;
		}

		if ( 'later' === $outcome ) {
			self::remember( $id, time() + self::AGAIN * DAY_IN_SECONDS );
			return true;
		}

		if ( ! in_array( $outcome, array( 'won', 'lost' ), true ) ) {
			return false;
		}

		$changes = array( 'status' => $outcome );

		if ( 'won' === $outcome && null !== $value && $value > 0 ) {
			$changes['value'] = $value;
		}

		self::remember( $id, PHP_INT_MAX );

		return Leads::update( $id, $changes );
	}

	/**
	 * Asks about the open enquiries in Telegram, with buttons.
	 */
	public static function ask_in_telegram() {
		if ( ! Telegram_Bot::active() ) {
			return;
		}

		foreach ( self::due( 3 ) as $lead ) {
			$sent = Telegram_Bot::call(
				'sendMessage',
				array(
					'chat_id'      => Settings::get( 'telegram_chat_id' ),
					'text'         => sprintf(
						/* translators: 1: name, 2: date, source and topic of the enquiry */
						__( 'Did %1$s become a customer? (%2$s)', 'dealroot' ),
						self::name( $lead ),
						self::line( $lead )
					),
					'reply_markup' => wp_json_encode(
						array(
							'inline_keyboard' => array(
								array(
									array(
										'text'          => '✓ ' . __( 'Yes', 'dealroot' ),
										'callback_data' => 'won:' . (int) $lead->id,
									),
									array(
										'text'          => __( 'Not yet', 'dealroot' ),
										'callback_data' => 'later:' . (int) $lead->id,
									),
									array(
										'text'          => '✗ ' . __( 'No', 'dealroot' ),
										'callback_data' => 'lost:' . (int) $lead->id,
									),
								),
							),
						)
					),
				)
			);

			if ( ! is_wp_error( $sent ) ) {
				// Asked once a week at most, also when nobody presses a button.
				self::remember( (int) $lead->id, time() + self::AGAIN * DAY_IN_SECONDS );
			}
		}
	}

	/**
	 * A button of a question was pressed in Telegram.
	 *
	 * @param object $lead    Lead.
	 * @param string $outcome won, lost or later.
	 * @param array  $query   Callback query.
	 * @return string Answer shown in Telegram.
	 */
	public static function pressed( $lead, $outcome, array $query ) {
		self::answer( (int) $lead->id, $outcome );

		$texts = array(
			'won'   => '✓ ' . __( 'Marked as a customer.', 'dealroot' ),
			'lost'  => '✗ ' . __( 'Marked as not a customer.', 'dealroot' ),
			'later' => __( 'I will ask again in a week.', 'dealroot' ),
		);
		$text  = $texts[ $outcome ] ?? '';

		if ( isset( $query['message']['message_id'] ) ) {
			Telegram_Bot::call(
				'editMessageText',
				array(
					'chat_id'      => Settings::get( 'telegram_chat_id' ),
					'message_id'   => (int) $query['message']['message_id'],
					'text'         => (string) ( $query['message']['text'] ?? '' ) . "\n\n" . $text,
					'reply_markup' => wp_json_encode( array( 'inline_keyboard' => array( array( Telegram_Bot::open_button( $lead, __( 'Open lead', 'dealroot' ) ) ) ) ) ),
				)
			);
		}

		// The amount as a reply, so a sale counts with its value.
		if ( 'won' === $outcome ) {
			$asked = Telegram_Bot::call(
				'sendMessage',
				array(
					'chat_id'      => Settings::get( 'telegram_chat_id' ),
					/* translators: %s: name */
					'text'         => sprintf( __( 'How much did %s buy for? Answer this message with the amount, e.g. 450.', 'dealroot' ), self::name( $lead ) ),
					'reply_markup' => wp_json_encode( array( 'force_reply' => true ) ),
				)
			);

			if ( ! is_wp_error( $asked ) && isset( $asked['message_id'] ) ) {
				set_transient( 'dealroot_tg_amount_' . (int) $asked['message_id'], (int) $lead->id, 2 * DAY_IN_SECONDS );
			}
		}

		return $text;
	}

	/**
	 * The amount of a won deal, answered in Telegram.
	 *
	 * @param int    $lead_id Lead ID.
	 * @param string $text    Answer.
	 * @return bool
	 */
	public static function amount( $lead_id, $text ) {
		$value = Admin\Admin::parse_amount( $text );

		if ( null === $value || $value <= 0 ) {
			return false;
		}

		$saved = Leads::update( (int) $lead_id, array( 'value' => $value ) );

		Telegram_Bot::call(
			'sendMessage',
			array(
				'chat_id' => Settings::get( 'telegram_chat_id' ),
				/* translators: %s: amount */
				'text'    => sprintf( __( '✓ Saved: %s.', 'dealroot' ), Admin\Format::money( $value, (string) Settings::get( 'currency' ) ) ),
			)
		);

		return $saved;
	}

	/**
	 * Name of the person, or the email address.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	private static function name( $lead ) {
		$name = trim( (string) $lead->name );

		return '' !== $name ? $name : ( '' !== (string) $lead->email ? (string) $lead->email : __( 'Someone', 'dealroot' ) );
	}

	/**
	 * When, from where and about what, in one line.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	private static function line( $lead ) {
		$parts = array(
			Clock::date( get_option( 'date_format' ), strtotime( $lead->created_at . ' UTC' ) ),
			'' !== (string) $lead->campaign ? (string) $lead->campaign : Attribution::channel_label( (string) $lead->channel ),
		);

		if ( '' !== trim( (string) ( $lead->ai_summary ?? '' ) ) ) {
			$parts[] = mb_strimwidth( trim( (string) $lead->ai_summary ), 0, 90, '…' );
		}

		return implode( ' · ', array_filter( $parts ) );
	}

	/**
	 * Leads asked about.
	 *
	 * @return array<int, int> Lead ID => time to ask again.
	 */
	private static function asked() {
		return array_map( 'intval', (array) get_option( self::OPTION, array() ) );
	}

	/**
	 * Notes when to ask about a lead again; answered leads are never asked again.
	 *
	 * @param int $id    Lead ID.
	 * @param int $until Unix time.
	 */
	private static function remember( $id, $until ) {
		$asked        = self::asked();
		$asked[ $id ] = $until;

		// Leads older than the questions are forgotten, so the option stays small.
		$asked = array_slice( $asked, -500, null, true );

		update_option( self::OPTION, $asked, false );
	}
}
