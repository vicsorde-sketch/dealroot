<?php
/**
 * Everything Dealroot does, on one screen.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Ai;
use Dealroot\Away;
use Dealroot\Replies;
use Dealroot\Settings;
use Dealroot\Sheets;

defined( 'ABSPATH' ) || exit;

/**
 * Every feature as a card: what it does in one sentence, whether it is on, and a button that
 * switches it on, or a link to where it is set up. Add-ons add their own features.
 */
class Features_Page {

	/**
	 * Page slug.
	 */
	const PAGE = 'dealroot-features';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_post_dealroot_feature', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Address of the screen.
	 *
	 * @return string
	 */
	public static function url() {
		return Shell::url( self::PAGE );
	}

	/**
	 * The features in groups.
	 *
	 * Each feature: id, group, title, text, on (bool), and either toggle (option name and key of a
	 * setting that is 1 or 0) or link and action (where it is set up). Optional: state, a label
	 * instead of On and Off, and needs, a sentence when another feature has to be on first.
	 *
	 * @return array[]
	 */
	public static function features() {
		$settings = static function ( $key ) {
			return array( Settings::OPTION, $key );
		};
		$section  = static function ( $id ) {
			return Shell::url( Admin::SETTINGS_PAGE ) . '#dealroot-section-' . $id;
		};
		$ai       = Ai::enabled();
		$no_ai    = __( 'Needs the AI assistant: switch it on first.', 'dealroot' );
		$telegram = ( '' !== (string) Settings::get( 'telegram_token' ) || \Dealroot\Telegram_Relay::linked() ) && '' !== (string) Settings::get( 'telegram_chat_id' );
		$replies  = count( Replies::all() );

		$features = array(
			array(
				'id'     => 'tracking',
				'group'  => 'sources',
				'title'  => __( 'Where every enquiry comes from', 'dealroot' ),
				'text'   => __( 'Channel, source, campaign, keyword and landing page, saved with each form that is sent.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'tracking_enabled' ),
				'toggle' => $settings( 'tracking_enabled' ),
			),
			array(
				'id'     => 'visits',
				'group'  => 'sources',
				'title'  => __( 'Which channel turns visitors into enquiries', 'dealroot' ),
				'text'   => __( 'Counts visits per channel, without personal data, for the conversion rate of each.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'count_visits' ),
				'toggle' => $settings( 'count_visits' ),
			),
			array(
				'id'     => 'clicks',
				'group'  => 'sources',
				'title'  => __( 'Calls and WhatsApp clicks', 'dealroot' ),
				'text'   => __( 'Clicks on your phone number, WhatsApp, email and map links, by the channel the visitor came from.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'track_clicks' ),
				'toggle' => $settings( 'track_clicks' ),
			),
			array(
				'id'     => 'form_stats',
				'group'  => 'sources',
				'title'  => __( 'Where visitors give up in your forms', 'dealroot' ),
				'text'   => __( 'How many start each form, how many send it, and the field where the others stop.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'form_stats' ),
				'toggle' => $settings( 'form_stats' ),
			),
			array(
				'id'     => 'cities',
				'group'  => 'sources',
				'title'  => __( 'Cities on a map', 'dealroot' ),
				'text'   => __( 'The town of each visit and lead, on the overview and the live screen.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'geo_cities' ),
				'toggle' => $settings( 'geo_cities' ),
			),
			array(
				'id'     => 'live',
				'group'  => 'sources',
				'title'  => __( 'Who is on your site right now', 'dealroot' ),
				'text'   => __( 'The live screen: visitors, where they came from and the forms they are filling in.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'live_view' ),
				'toggle' => $settings( 'live_view' ),
			),
			array(
				'id'     => 'found_forms',
				'group'  => 'sources',
				'title'  => __( 'Forms without a form plugin', 'dealroot' ),
				'text'   => __( 'Saves any form with an email address or phone number, e.g. in your theme or a checkout.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'found_forms' ),
				'toggle' => $settings( 'found_forms' ),
			),
			array(
				'id'     => 'orders',
				'group'  => 'sources',
				'title'  => __( 'Orders of your shop as sales', 'dealroot' ),
				'text'   => __( 'Every paid order becomes a won deal with its amount, linked to the ad or search that brought the buyer.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'purchase_orders' ),
				'toggle' => $settings( 'purchase_orders' ),
			),
			array(
				'id'     => 'outcome',
				'group'  => 'sources',
				'title'  => __( 'Did they become customers?', 'dealroot' ),
				'text'   => __( 'A few days after an enquiry, one click tells Dealroot whether it became a customer and for how much: on the overview and in Telegram.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'ask_outcome' ),
				'toggle' => $settings( 'ask_outcome' ),
			),
			array(
				'id'     => 'ai',
				'group'  => 'answers',
				'title'  => __( 'The AI assistant reads every enquiry', 'dealroot' ),
				'text'   => __( 'A summary in one sentence, its topics, whether it is urgent or spam, and a draft of your answer.', 'dealroot' ),
				'on'     => $ai,
				'toggle' => $settings( 'ai_enabled' ),
			),
			array(
				'id'     => 'confirm',
				'group'  => 'answers',
				'title'  => __( 'A personal confirmation within a minute', 'dealroot' ),
				'text'   => __( 'The person gets thanks and up to two questions about what is still missing for your offer.', 'dealroot' ),
				'on'     => $ai && Settings::get( 'ai_confirm' ),
				'toggle' => $settings( 'ai_confirm' ),
				'needs'  => $ai ? '' : $no_ai,
			),
			array(
				'id'     => 'hints',
				'group'  => 'answers',
				'title'  => __( 'Hints while visitors write', 'dealroot' ),
				'text'   => __( 'A short hint below the message field when something your enquiries usually lack is missing.', 'dealroot' ),
				'on'     => $ai && Settings::get( 'smart_form' ),
				'toggle' => $settings( 'smart_form' ),
				'needs'  => $ai ? '' : $no_ai,
			),
			array(
				'id'     => 'voice_form',
				'group'  => 'answers',
				'title'  => __( 'Enquiries said instead of typed', 'dealroot' ),
				'text'   => __( 'A microphone button on your forms: visitors say what they need, and the fields fill themselves in.', 'dealroot' ),
				'on'     => $ai && Settings::get( 'voice_form' ),
				'toggle' => $settings( 'voice_form' ),
				'needs'  => $ai ? '' : $no_ai,
			),
			array(
				'id'     => 'replies',
				'group'  => 'answers',
				'title'  => __( 'Answers in one click', 'dealroot' ),
				'text'   => __( 'Your own replies by email or WhatsApp, with the name of the person filled in.', 'dealroot' ),
				'on'     => $replies > 0,
				/* translators: %s: number of quick replies */
				'state'  => $replies ? sprintf( _n( '%s reply', '%s replies', $replies, 'dealroot' ), number_format_i18n( $replies ) ) : '',
				'link'   => $section( 'replies' ),
				'action' => __( 'Write replies', 'dealroot' ),
			),
			array(
				'id'     => 'ask',
				'group'  => 'answers',
				'title'  => __( 'Ask about your leads', 'dealroot' ),
				'text'   => __( 'Questions in your own words, e.g. “Which campaign brought the most customers this year?”', 'dealroot' ),
				'on'     => $ai,
				'link'   => Shell::url( Ask_Page::PAGE ),
				'action' => __( 'Ask a question', 'dealroot' ),
				'needs'  => $ai ? '' : $no_ai,
			),
			array(
				'id'     => 'away',
				'group'  => 'answers',
				'title'  => __( 'Away note', 'dealroot' ),
				'text'   => __( 'While you are on holiday, everyone who writes learns when you answer.', 'dealroot' ),
				'on'     => Away::active(),
				'state'  => Away::active() ? __( 'Away now', 'dealroot' ) : __( 'Ready', 'dealroot' ),
				'link'   => $section( 'away' ),
				'action' => __( 'Set a date', 'dealroot' ),
			),
			array(
				'id'     => 'telegram',
				'group'  => 'told',
				'title'  => __( 'Telegram', 'dealroot' ),
				'text'   => __( 'New leads on your phone, answers from the chat, voice messages that become leads.', 'dealroot' ),
				'on'     => $telegram,
				'state'  => $telegram ? '' : __( 'Not set up', 'dealroot' ),
				'link'   => $section( 'telegram' ),
				'action' => __( 'Set up Telegram', 'dealroot' ),
			),
			array(
				'id'     => 'notify',
				'group'  => 'told',
				'title'  => __( 'An email for each enquiry', 'dealroot' ),
				'text'   => __( 'With what the AI read, where the person came from and buttons to answer.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'notify_new' ),
				'toggle' => $settings( 'notify_new' ),
			),
			array(
				'id'     => 'digest',
				'group'  => 'told',
				'title'  => __( 'Your week by email', 'dealroot' ),
				'text'   => __( 'Every Monday: how many leads came, from where, what changed and what to do next.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'digest_enabled' ),
				'toggle' => $settings( 'digest_enabled' ),
			),
			array(
				'id'     => 'alarm',
				'group'  => 'told',
				'title'  => __( 'Alarm when a form breaks', 'dealroot' ),
				'text'   => __( 'No enquiries for days while visitors come as usual, or emails that never arrive: you hear at once.', 'dealroot' ),
				'on'     => (bool) Settings::get( 'form_alarm' ),
				'toggle' => $settings( 'form_alarm' ),
			),
			array(
				'id'     => 'sheets',
				'group'  => 'told',
				'title'  => __( 'Google Sheets', 'dealroot' ),
				'text'   => __( 'Every lead as a row in a sheet in your Drive, kept up to date.', 'dealroot' ),
				'on'     => Sheets::connected(),
				'state'  => Sheets::connected() ? __( 'Connected', 'dealroot' ) : __( 'Not connected', 'dealroot' ),
				'link'   => $section( 'sheets' ),
				'action' => __( 'Connect', 'dealroot' ),
			),
			array(
				'id'     => 'webhook',
				'group'  => 'told',
				'title'  => __( 'Make, Zapier and n8n', 'dealroot' ),
				'text'   => __( 'Every new lead and status change to any other system, by webhook.', 'dealroot' ),
				'on'     => '' !== (string) Settings::get( 'webhook_url' ),
				'link'   => $section( 'webhook' ),
				'action' => __( 'Set up', 'dealroot' ),
			),
		);

		/**
		 * Filters the features on the "What Dealroot does" screen.
		 *
		 * @param array[] $features Features, see Features_Page::features().
		 */
		return array_values( array_filter( (array) apply_filters( 'dealroot_features', $features ), 'is_array' ) );
	}

	/**
	 * Names of the groups, in their order.
	 *
	 * @return array<string, string>
	 */
	public static function groups() {
		/**
		 * Filters the groups of the features screen.
		 *
		 * @param array<string, string> $groups Group ID => heading.
		 */
		return (array) apply_filters(
			'dealroot_feature_groups',
			array(
				'sources' => __( 'Where your enquiries and sales come from', 'dealroot' ),
				'answers' => __( 'Answer faster', 'dealroot' ),
				'told'    => __( 'Hear about it where you are', 'dealroot' ),
			)
		);
	}

	/**
	 * Screen.
	 */
	public function render() {
		$features = self::features();
		$on       = count( array_filter( array_column( $features, 'on' ) ) );
		$groups   = self::groups();
		$done     = isset( $_GET['switched'] ) ? sanitize_key( wp_unslash( $_GET['switched'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		Shell::open(
			'features',
			__( 'What Dealroot does', 'dealroot' ),
			array(
				'description' => sprintf(
					/* translators: 1: number of features switched on, 2: number of features */
					__( '%1$s of %2$s features are on. Each one is one click away; nothing here changes your forms or your site.', 'dealroot' ),
					number_format_i18n( $on ),
					number_format_i18n( count( $features ) )
				),
			)
		);
		?>
		<div class="dealroot-features">
			<div class="dealroot-features__meter" role="img" aria-label="<?php echo esc_attr( sprintf( '%d / %d', $on, count( $features ) ) ); ?>">
				<span style="width: <?php echo esc_attr( (string) round( $on / max( 1, count( $features ) ) * 100 ) ); ?>%"></span>
			</div>
			<?php foreach ( $groups as $group => $heading ) : ?>
				<?php
				$items = array_filter(
					$features,
					static function ( $feature ) use ( $group ) {
						return isset( $feature['group'] ) && $group === $feature['group'];
					}
				);

				if ( ! $items ) {
					continue;
				}
				?>
				<section class="dealroot-features__group">
					<h2><?php echo esc_html( $heading ); ?></h2>
					<ul class="dealroot-features__list">
						<?php foreach ( $items as $feature ) : ?>
							<?php self::card( $feature, $feature['id'] === $done ); ?>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
		Shell::close();
	}

	/**
	 * One feature.
	 *
	 * @param array $feature Feature.
	 * @param bool  $just    Whether it was switched just now.
	 */
	private static function card( array $feature, $just ) {
		$on    = ! empty( $feature['on'] );
		$needs = (string) ( $feature['needs'] ?? '' );
		$state = '' !== (string) ( $feature['state'] ?? '' ) ? (string) $feature['state'] : ( $on ? __( 'On', 'dealroot' ) : __( 'Off', 'dealroot' ) );
		?>
		<li class="dealroot-feature<?php echo $on ? ' is-on' : ''; ?><?php echo $just ? ' is-just' : ''; ?>" id="dealroot-feature-<?php echo esc_attr( $feature['id'] ); ?>">
			<div class="dealroot-feature__head">
				<h3><?php echo esc_html( $feature['title'] ); ?></h3>
				<span class="dealroot-settings__state is-<?php echo esc_attr( $on ? 'on' : 'off' ); ?>"><?php echo esc_html( $state ); ?></span>
			</div>
			<p><?php echo esc_html( $feature['text'] ); ?></p>
			<div class="dealroot-feature__action">
				<?php if ( '' !== $needs ) : ?>
					<span class="dealroot-muted"><?php echo esc_html( $needs ); ?></span>
				<?php elseif ( ! empty( $feature['toggle'] ) && current_user_can( 'manage_options' ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="dealroot_feature">
						<input type="hidden" name="feature" value="<?php echo esc_attr( $feature['id'] ); ?>">
						<?php wp_nonce_field( 'dealroot_feature' ); ?>
						<button type="submit" class="dealroot-switch-button<?php echo $on ? ' is-on' : ''; ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>">
							<span class="dealroot-switch-button__track" aria-hidden="true"></span>
							<?php echo esc_html( $on ? __( 'Switch off', 'dealroot' ) : __( 'Switch on', 'dealroot' ) ); ?>
						</button>
					</form>
				<?php elseif ( ! empty( $feature['link'] ) ) : ?>
					<a class="dealroot-button<?php echo $on ? ' dealroot-button--quiet' : ''; ?>" href="<?php echo esc_url( $feature['link'] ); ?>"><?php echo esc_html( $on ? __( 'Open', 'dealroot' ) : (string) ( $feature['action'] ?? __( 'Set up', 'dealroot' ) ) ); ?></a>
				<?php endif; ?>
			</div>
		</li>
		<?php
	}

	/**
	 * Switches a feature on or off.
	 */
	public static function handle() {
		check_admin_referer( 'dealroot_feature' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dealroot' ), '', array( 'response' => 403 ) );
		}

		$id      = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : '';
		$feature = null;

		// Only what the list itself offers can be switched.
		foreach ( self::features() as $item ) {
			if ( $id === $item['id'] && ! empty( $item['toggle'] ) && '' === (string) ( $item['needs'] ?? '' ) ) {
				$feature = $item;
			}
		}

		if ( $feature ) {
			list( $option, $key ) = $feature['toggle'];

			$values         = (array) get_option( $option, array() );
			$values         = Settings::OPTION === $option ? array_merge( Settings::all(), $values ) : $values;
			$values[ $key ] = empty( $feature['on'] ) ? 1 : 0;

			// The option keeps its own checks: update_option() runs the sanitizing of its setting.
			update_option( $option, $values );
		}

		wp_safe_redirect( add_query_arg( 'switched', $id, self::url() ) . '#dealroot-feature-' . $id );
		exit;
	}
}
