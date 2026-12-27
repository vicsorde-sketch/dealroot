<?php
/**
 * Single lead screen.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Attribution;
use Dealroot\Clarity;
use Dealroot\Devices;
use Dealroot\Forms\Registry;
use Dealroot\Geo;
use Dealroot\Lead_Insights;
use Dealroot\Lead_Signals;
use Dealroot\Leads;
use Dealroot\Pages;
use Dealroot\Phone;
use Dealroot\Privacy_Requests;
use Dealroot\Replies;
use Dealroot\Reports;
use Dealroot\Settings;
use Dealroot\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the stage of the lead, what was sent, the way to the enquiry and the deal.
 */
class Lead_View {

	/**
	 * Statuses on the way to a deal, in their order.
	 */
	const STAGES = array( 'new', 'contacted', 'qualified', 'won' );

	/**
	 * Name to show for a lead.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function title( $lead ) {
		if ( '' !== (string) $lead->name ) {
			return (string) $lead->name;
		}

		if ( '' !== (string) $lead->email ) {
			return (string) $lead->email;
		}

		/* translators: %s: order number */
		return 'order' === ( $lead->form_plugin ?? '' ) && '' !== (string) ( $lead->form_id ?? '' ) ? sprintf( __( 'Order %s', 'dealroot' ), $lead->form_id ) : __( '(no name)', 'dealroot' );
	}

	/**
	 * Page output.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public function render( $lead_id ) {
		$lead = Leads::get( $lead_id );
		$back = array(
			'url'   => Shell::url( Admin::LEADS_PAGE ),
			'label' => __( 'All leads', 'dealroot' ),
		);

		if ( ! $lead ) {
			Shell::open( 'leads', __( 'Lead not found', 'dealroot' ), array( 'back' => $back ) );
			echo '<div class="dealroot-panel"><p class="dealroot-empty">' . esc_html__( 'This lead was deleted, or the link is not complete.', 'dealroot' ) . '</p></div>';
			Shell::close();
			return;
		}

		$title = self::title( $lead );

		Shell::open(
			'leads',
			$title,
			array(
				'description' => $this->summary( $lead ),
				'actions'     => $this->contact_actions( $lead ),
				'back'        => $back,
				'media'       => Shell::avatar( $title, 'dealroot-avatar--large' ),
				'class'       => 'dealroot-lead',
			)
		);
		?>
		<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lead updated.', 'dealroot' ); ?></p></div>
		<?php endif; ?>

		<?php Review_Ask::after_sale( $lead ); ?>

		<?php $this->stage( $lead ); ?>

		<div class="dealroot-lead__grid">
			<div class="dealroot-lead__main">
				<?php
				$this->privacy( $lead );
				$this->reply( $lead );
				\Dealroot\Messages::panel( $lead );
				\Dealroot\Messages::seen( $lead );
				?>

				<section class="dealroot-panel" id="dealroot-submission" aria-labelledby="dealroot-submission-title">
					<h2 id="dealroot-submission-title"><?php esc_html_e( 'Submission', 'dealroot' ); ?></h2>
					<?php
					Ai_View::summary( $lead );
					Ai_View::translation( $lead );
					$this->fields( $lead );
					?>
				</section>

				<section class="dealroot-panel" aria-labelledby="dealroot-journey-title">
					<h2 id="dealroot-journey-title"><?php esc_html_e( 'How they found you', 'dealroot' ); ?></h2>
					<?php
					$signals = Lead_Signals::line( $lead );
					if ( '' !== $signals ) {
						echo '<p class="dealroot-signals' . ( Lead_Signals::ready( $lead ) ? ' is-ready' : '' ) . '">' . esc_html( $signals ) . '</p>';
					}
					$this->timeline( $lead );
					$this->recording( $lead );
					?>
				</section>
			</div>

			<div class="dealroot-lead__side">
				<?php
				$this->outcome_form( $lead );
				$this->similar( $lead );

				/**
				 * Fires in the sidebar of a lead, below the deal.
				 *
				 * @param object $lead Lead.
				 */
				do_action( 'dealroot_lead_sidebar', $lead );

				$this->related( $lead );
				$this->details_form( $lead );
				?>
			</div>
		</div>
		<?php
		Shell::won_dialog();
		Shell::close();
	}

	/**
	 * A request about personal data: what was asked, until when, and the way to answer it.
	 *
	 * @param object $lead Lead.
	 */
	private function privacy( $lead ) {
		if ( '' === (string) $lead->privacy_request ) {
			return;
		}

		$status   = Privacy_Requests::status( $lead );
		$statuses = array(
			'pending'   => __( 'Started. Waiting until the person confirms the request by email.', 'dealroot' ),
			'confirmed' => __( 'Confirmed by the person. Finish it under Tools with one click.', 'dealroot' ),
			'completed' => __( 'Done.', 'dealroot' ),
			'failed'    => __( 'The request failed. Look at it under Tools.', 'dealroot' ),
		);
		?>
		<section class="dealroot-panel dealroot-privacy<?php echo 'completed' === $status ? ' is-done' : ''; ?>" aria-labelledby="dealroot-privacy-title" data-privacy data-lead="<?php echo esc_attr( $lead->id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'dealroot_privacy_request' ) ); ?>">
			<h2 id="dealroot-privacy-title"><?php echo esc_html( 'delete' === $lead->privacy_request ? __( 'Request to delete personal data', 'dealroot' ) : __( 'Request for a copy of personal data', 'dealroot' ) ); ?></h2>
			<p><?php echo esc_html( Privacy_Requests::line( $lead ) ); ?></p>
			<?php if ( isset( $statuses[ $status ] ) ) : ?>
				<p class="dealroot-privacy__status"><strong><?php echo esc_html( $statuses[ $status ] ); ?></strong> <a href="<?php echo esc_url( Privacy_Requests::tools_url( $lead ) ); ?>"><?php esc_html_e( 'Open the privacy tools', 'dealroot' ); ?></a></p>
			<?php else : ?>
				<p class="dealroot-muted"><?php esc_html_e( 'WordPress sends the person a link to confirm that the address is theirs. After that, one click exports or erases everything your site keeps about them, these leads included.', 'dealroot' ); ?></p>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<p class="dealroot-privacy__actions">
						<button type="button" class="dealroot-button dealroot-button--primary" data-privacy-start><?php esc_html_e( 'Start the request in WordPress', 'dealroot' ); ?></button>
						<span role="status" data-privacy-note></span>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Form for a lead entered by hand.
	 */
	public function render_new() {
		Shell::open(
			'leads',
			__( 'Add lead', 'dealroot' ),
			array(
				'description' => __( 'For enquiries that did not come through a form, such as phone calls, visits or recommendations.', 'dealroot' ),
				'back'        => array(
					'url'   => Shell::url( Admin::LEADS_PAGE ),
					'label' => __( 'All leads', 'dealroot' ),
				),
				'class'       => 'dealroot-lead',
			)
		);
		?>
		<form class="dealroot-lead__grid" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="dealroot_create_lead">
			<?php wp_nonce_field( 'dealroot_create_lead' ); ?>

			<div class="dealroot-lead__main">
				<?php if ( \Dealroot\Ai::enabled() ) : ?>
					<section class="dealroot-panel dealroot-paste" data-paste data-nonce="<?php echo esc_attr( wp_create_nonce( 'dealroot_ai_conversation' ) ); ?>">
						<h2><?php esc_html_e( 'From a conversation', 'dealroot' ); ?></h2>
						<p class="dealroot-muted"><?php esc_html_e( 'Paste a chat, e.g. copied from WhatsApp, or an email. The AI assistant fills in the fields below; check them before you save.', 'dealroot' ); ?></p>
						<p>
							<label class="screen-reader-text" for="dealroot-paste"><?php esc_html_e( 'Conversation', 'dealroot' ); ?></label>
							<textarea id="dealroot-paste" rows="5" class="widefat" data-paste-text></textarea>
						</p>
						<p class="dealroot-paste__actions">
							<button type="button" class="dealroot-button" data-paste-read><?php esc_html_e( 'Fill in from the conversation', 'dealroot' ); ?></button>
							<span role="status" data-paste-note></span>
						</p>
					</section>
				<?php endif; ?>
				<section class="dealroot-panel dealroot-form dealroot-form--grid">
					<h2><?php esc_html_e( 'Contact', 'dealroot' ); ?></h2>
					<?php
					$this->details_fields(
						array(
							'name'     => '',
							'email'    => '',
							'phone'    => '',
							'channel'  => 'phone_call',
							'source'   => '',
							'campaign' => '',
						)
					);
					?>
					<p class="dealroot-form__wide">
						<label for="dealroot-message"><?php esc_html_e( 'Message', 'dealroot' ); ?></label>
						<textarea id="dealroot-message" name="message" rows="4" class="widefat"></textarea>
					</p>
					<p>
						<label for="dealroot-date"><?php esc_html_e( 'Date', 'dealroot' ); ?></label>
						<input type="date" id="dealroot-date" name="date" value="<?php echo esc_attr( \Dealroot\Clock::date( 'Y-m-d' ) ); ?>">
					</p>
				</section>
			</div>

			<div class="dealroot-lead__side">
				<section class="dealroot-panel dealroot-outcome">
					<h2><?php esc_html_e( 'Outcome', 'dealroot' ); ?></h2>
					<div class="dealroot-field">
						<label for="dealroot-status"><?php esc_html_e( 'Status', 'dealroot' ); ?></label>
						<select id="dealroot-status" name="status" class="widefat">
							<?php foreach ( Leads::status_labels() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( 'new', $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php $this->deal_fields( null, Settings::get( 'currency' ), '' ); ?>
					<div class="dealroot-outcome__actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Add lead', 'dealroot' ); ?></button>
					</div>
				</section>
			</div>
		</form>
		<?php
		Shell::close();
	}

	/**
	 * One sentence on how the lead arrived.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	private function summary( $lead ) {
		$when = \Dealroot\Clock::date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $lead->created_at . ' UTC' ) );

		if ( 'manual' === $lead->form_plugin ) {
			/* translators: %s: date and time */
			return sprintf( __( 'Added by hand on %s.', 'dealroot' ), $when );
		}

		if ( '' !== $lead->form_name ) {
			/* translators: 1: name of the form, 2: date and time */
			return sprintf( __( 'Sent the form “%1$s” on %2$s.', 'dealroot' ), $lead->form_name, $when );
		}

		/* translators: %s: date and time */
		return sprintf( __( 'Received on %s.', 'dealroot' ), $when );
	}

	/**
	 * Where the lead stands, as steps that change the status in one click.
	 *
	 * @param object $lead Lead.
	 */
	private function stage( $lead ) {
		$labels   = Leads::status_labels();
		$index    = array_search( $lead->status, self::STAGES, true );
		$currency = '' !== (string) $lead->currency ? $lead->currency : Settings::get( 'currency' );
		?>
		<section class="dealroot-panel dealroot-stage" aria-label="<?php esc_attr_e( 'Status', 'dealroot' ); ?>">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-dealroot-stage data-status="<?php echo esc_attr( $lead->status ); ?>" data-currency="<?php echo esc_attr( $currency ); ?>" data-value="<?php echo null === $lead->value ? '' : esc_attr( number_format_i18n( (float) $lead->value, 2 ) ); ?>">
				<input type="hidden" name="action" value="dealroot_update_lead">
				<input type="hidden" name="lead_id" value="<?php echo (int) $lead->id; ?>">
				<?php wp_nonce_field( 'dealroot_update_lead_' . $lead->id ); ?>

				<div class="dealroot-stage__bar">
					<ol class="dealroot-stage__steps">
						<?php foreach ( self::STAGES as $position => $stage ) : ?>
							<?php
							$classes = array( 'dealroot-status--' . $stage );
							if ( false !== $index && $position < $index ) {
								$classes[] = 'is-done';
							} elseif ( $position === $index ) {
								$classes[] = 'is-current';
							}
							$current = $position === $index;
							?>
							<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
								<button type="<?php echo $current ? 'button' : 'submit'; ?>" class="dealroot-stage__step" name="status" value="<?php echo esc_attr( $stage ); ?>" data-hint="<?php echo esc_attr( Leads::status_hints()[ $stage ] ?? '' ); ?>"<?php echo $current ? ' aria-current="step"' : ''; ?><?php echo 'won' === $stage ? ' data-dealroot-won' : ''; ?>>
									<?php echo esc_html( $labels[ $stage ] ); ?>
								</button>
							</li>
						<?php endforeach; ?>
					</ol>

					<div class="dealroot-stage__other">
						<?php if ( in_array( $lead->status, array( 'lost', 'spam' ), true ) ) : ?>
							<span class="dealroot-status dealroot-status--<?php echo esc_attr( $lead->status ); ?>"><?php echo esc_html( $labels[ $lead->status ] ); ?></span>
						<?php endif; ?>
						<?php if ( 'lost' !== $lead->status ) : ?>
							<button type="submit" class="dealroot-button dealroot-button--quiet dealroot-button--small" name="status" value="lost"><?php esc_html_e( 'Mark as lost', 'dealroot' ); ?></button>
						<?php endif; ?>
						<?php if ( 'spam' !== $lead->status ) : ?>
							<button type="submit" class="dealroot-button dealroot-button--quiet dealroot-button--small" name="status" value="spam"><?php esc_html_e( 'Spam', 'dealroot' ); ?></button>
						<?php endif; ?>
						<button type="submit" form="dealroot-delete-lead" class="dealroot-button dealroot-button--quiet dealroot-button--small dealroot-button--danger" data-dealroot-confirm="<?php esc_attr_e( 'Delete this lead permanently? This cannot be undone.', 'dealroot' ); ?>"><?php esc_html_e( 'Delete', 'dealroot' ); ?></button>
					</div>
				</div>
			</form>
			<form id="dealroot-delete-lead" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<input type="hidden" name="action" value="dealroot_delete_lead">
				<input type="hidden" name="lead_id" value="<?php echo (int) $lead->id; ?>">
				<?php wp_nonce_field( 'dealroot_delete_lead_' . $lead->id ); ?>
			</form>
			<?php \Dealroot\Lost_Reasons::picker( $lead ); ?>
			<?php if ( \Dealroot\Orders::unfinished( $lead ) ) : ?>
				<p class="dealroot-unfinished"><?php esc_html_e( 'Filled in at the checkout, but no order followed – perhaps the payment did not go through. A good moment to get in touch.', 'dealroot' ); ?></p>
			<?php endif; ?>

			<dl class="dealroot-facts">
				<div>
					<dt><?php esc_html_e( 'Channel', 'dealroot' ); ?></dt>
					<dd><span class="dealroot-channel dealroot-channel--<?php echo esc_attr( '' !== $lead->channel ? $lead->channel : 'none' ); ?>"><?php echo esc_html( Attribution::channel_label( $lead->channel ) ); ?></span></dd>
				</div>
				<?php if ( '' !== $lead->campaign ) : ?>
					<div>
						<dt><?php esc_html_e( 'Campaign', 'dealroot' ); ?></dt>
						<dd><?php echo esc_html( $lead->campaign ); ?></dd>
					</div>
				<?php endif; ?>
				<?php foreach ( self::facts( $lead, $currency, 'campaign' ) as $fact ) : ?>
					<?php self::fact( $fact ); ?>
				<?php endforeach; ?>
				<div>
					<dt><?php esc_html_e( 'Deal value', 'dealroot' ); ?></dt>
					<dd>
						<?php if ( null === $lead->value ) : ?>
							<span class="dealroot-muted">—</span>
						<?php else : ?>
							<span class="dealroot-num<?php echo 'won' === $lead->status ? ' dealroot-marked' : ''; ?><?php echo 'lost' === $lead->status ? ' dealroot-value--lost' : ''; ?>"><?php echo esc_html( Format::money( (float) $lead->value, $currency ) ); ?></span>
							<?php if ( 'lost' === $lead->status ) : ?>
								<span class="dealroot-muted dealroot-facts__note"><?php esc_html_e( 'Lost deal, not counted in revenue', 'dealroot' ); ?></span>
							<?php endif; ?>
						<?php endif; ?>
					</dd>
				</div>
				<?php foreach ( self::facts( $lead, $currency, 'value' ) as $fact ) : ?>
					<?php self::fact( $fact ); ?>
				<?php endforeach; ?>
				<?php $answered = \Dealroot\Reports::first_answer( $lead ); ?>
				<?php if ( $answered ) : ?>
					<div>
						<dt><?php esc_html_e( 'First response', 'dealroot' ); ?></dt>
						<dd>
							<?php
							/* translators: %s: duration such as "2 h 15 min". */
							echo esc_html( sprintf( __( 'after %s', 'dealroot' ), Format::duration( max( 0, $answered - strtotime( $lead->created_at . ' UTC' ) ) ) ) );
							?>
						</dd>
					</div>
				<?php endif; ?>
			</dl>
		</section>
		<?php
	}

	/**
	 * Facts next to channel, campaign and deal value: the keyword of the ad, and what add-ons
	 * know, such as the cost of the ad click.
	 *
	 * @param object $lead     Lead.
	 * @param string $currency Currency.
	 * @param string $after    Fact they follow: campaign or value.
	 * @return array[] Items with label, value and note.
	 */
	private static function facts( $lead, $currency, $after ) {
		static $facts = array();

		if ( ! isset( $facts[ $lead->id ] ) ) {
			$list    = array();
			$keyword = self::keyword( $lead );

			if ( '' !== $keyword ) {
				$list['keyword'] = array(
					'label' => __( 'Keyword', 'dealroot' ),
					'value' => $keyword,
					'after' => 'campaign',
				);
			}

			/**
			 * Filters the facts at the top of a lead.
			 *
			 * @param array  $list     Facts by key, each with label, value, an optional note and
			 *                         after: "campaign" or "value".
			 * @param object $lead     Lead.
			 * @param string $currency Currency of the site.
			 */
			$facts[ $lead->id ] = (array) apply_filters( 'dealroot_lead_facts', $list, $lead, $currency );
		}

		return array_filter(
			$facts[ $lead->id ],
			static function ( $fact ) use ( $after ) {
				return is_array( $fact ) && '' !== (string) ( $fact['value'] ?? '' ) && ( $fact['after'] ?? 'value' ) === $after;
			}
		);
	}

	/**
	 * One fact at the top of a lead.
	 *
	 * @param array $fact Label, value, note and tone (good or bad).
	 */
	private static function fact( array $fact ) {
		$tone = in_array( $fact['tone'] ?? '', array( 'good', 'bad' ), true ) ? ' dealroot-fact--' . $fact['tone'] : '';
		?>
		<div class="dealroot-fact<?php echo esc_attr( $tone ); ?>">
			<dt><?php echo esc_html( (string) $fact['label'] ); ?></dt>
			<dd>
				<span class="dealroot-num"><?php echo esc_html( (string) $fact['value'] ); ?></span>
				<?php if ( '' !== (string) ( $fact['note'] ?? '' ) ) : ?>
					<span class="dealroot-muted dealroot-facts__note"><?php echo esc_html( (string) $fact['note'] ); ?></span>
				<?php endif; ?>
			</dd>
		</div>
		<?php
	}

	/**
	 * Search term of the ad click, from utm_term of the paid visit.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function keyword( $lead ) {
		$attribution = json_decode( (string) $lead->attribution, true );

		foreach ( array( 'last', 'first' ) as $touch ) {
			$term = trim( (string) ( $attribution[ $touch ]['utm_term'] ?? '' ) );

			// A placeholder that was not filled in, e.g. "{keyword}", says nothing.
			if ( '' !== $term && ! preg_match( '/[{}]/', $term ) ) {
				return mb_substr( sanitize_text_field( rawurldecode( str_replace( '+', ' ', $term ) ) ), 0, 80 );
			}
		}

		return '';
	}

	/**
	 * Other enquiries from the same person.
	 *
	 * @param object $lead Lead.
	 */
	private function related( $lead ) {
		$related = Leads::related( $lead );
		if ( ! $related ) {
			return;
		}

		$statuses = Leads::status_labels();
		$customer = Lead_Insights::customer( $lead );
		?>
		<section class="dealroot-panel">
			<h2>
				<?php
				/* translators: %d: number of other enquiries. */
				echo esc_html( sprintf( _n( '%d more enquiry from this person', '%d more enquiries from this person', count( $related ), 'dealroot' ), count( $related ) ) );
				?>
			</h2>
			<?php if ( $customer && $customer['won'] ) : ?>
				<p class="dealroot-customer">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of purchases, 2: amount, 3: date */
							_n( 'Bought %1$s time for %2$s, customer since %3$s.', 'Bought %1$s times for %2$s, customer since %3$s.', $customer['won'], 'dealroot' ),
							number_format_i18n( $customer['won'] ),
							Format::money_list( $customer['revenue'] ),
							\Dealroot\Clock::date( get_option( 'date_format' ), (int) strtotime( $customer['since'] . ' UTC' ) )
						)
					);
					?>
				</p>
			<?php endif; ?>
			<ul class="dealroot-related">
				<?php foreach ( $related as $other ) : ?>
					<li>
						<span>
							<a href="<?php echo esc_url( Shell::url( Admin::PAGE, array( 'lead' => (int) $other->id ) ) ); ?>"><?php echo esc_html( \Dealroot\Clock::date( get_option( 'date_format' ), strtotime( $other->created_at . ' UTC' ) ) ); ?></a>
							<span class="dealroot-sub"><?php echo esc_html( '' !== $other->form_name ? $other->form_name : Attribution::channel_label( $other->channel ) ); ?></span>
						</span>
						<span class="dealroot-status dealroot-status--<?php echo esc_attr( $other->status ); ?>"><?php echo esc_html( $statuses[ $other->status ] ?? $other->status ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Enquiries about the same topic and how they went.
	 *
	 * @param object $lead Lead.
	 */
	private function similar( $lead ) {
		$similar = Lead_Insights::similar( $lead );

		if ( ! $similar ) {
			return;
		}

		$facts = array(
			sprintf(
				/* translators: 1: number of enquiries won, 2: number of enquiries */
				__( '%1$s of %2$s became customers', 'dealroot' ),
				number_format_i18n( $similar['won'] ),
				number_format_i18n( $similar['decided'] )
			),
		);

		if ( null !== $similar['low'] ) {
			$facts[] = $similar['low'] === $similar['high']
				/* translators: %s: amount */
				? sprintf( __( 'usually for %s', 'dealroot' ), Format::money( $similar['low'], $similar['currency'] ) )
				/* translators: 1: lower amount, 2: upper amount */
				: sprintf( __( 'usually for %1$s to %2$s', 'dealroot' ), Format::money( $similar['low'], $similar['currency'] ), Format::money( $similar['high'], $similar['currency'] ) );
		}

		$speed                   = '';
		list( $fast_won, $fast ) = $similar['fast'];
		list( $slow_won, $slow ) = $similar['slow'];

		if ( $fast >= 2 && $slow >= 2 && $fast_won / $fast > $slow_won / $slow ) {
			$speed = sprintf(
				/* translators: 1: won, 2: answered within an hour, 3: won, 4: answered later */
				__( 'Answered within an hour: %1$s of %2$s won. Later: %3$s of %4$s.', 'dealroot' ),
				number_format_i18n( $fast_won ),
				number_format_i18n( $fast ),
				number_format_i18n( $slow_won ),
				number_format_i18n( $slow )
			);
		}
		?>
		<section class="dealroot-panel dealroot-similar" aria-labelledby="dealroot-similar-title">
			<h2 id="dealroot-similar-title"><?php esc_html_e( 'Similar enquiries', 'dealroot' ); ?></h2>
			<p class="dealroot-similar__topic"><span class="dealroot-topic"><?php echo esc_html( $similar['topic'] ); ?></span></p>
			<p><?php echo esc_html( implode( ', ', $facts ) . '.' ); ?></p>
			<?php if ( '' !== $speed ) : ?>
				<p class="dealroot-similar__speed"><?php echo esc_html( $speed ); ?></p>
			<?php endif; ?>
			<p class="dealroot-muted"><?php esc_html_e( 'Enquiries of the last year about the same topic. Only you see this.', 'dealroot' ); ?></p>
		</section>
		<?php
	}

	/**
	 * Collapsible form to correct contact details and source.
	 *
	 * @param object $lead Lead.
	 */
	private function details_form( $lead ) {
		?>
		<details class="dealroot-panel dealroot-details">
			<summary><?php esc_html_e( 'Edit contact and source', 'dealroot' ); ?></summary>
			<form class="dealroot-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="dealroot_update_lead">
				<input type="hidden" name="lead_id" value="<?php echo (int) $lead->id; ?>">
				<?php
				wp_nonce_field( 'dealroot_update_lead_' . $lead->id );
				$this->details_fields( (array) $lead );
				?>
				<button type="submit" class="button"><?php esc_html_e( 'Save', 'dealroot' ); ?></button>
			</form>
		</details>
		<?php
	}

	/**
	 * Contact and source inputs.
	 *
	 * @param array $values Current values.
	 */
	private function details_fields( array $values ) {
		$text = array(
			'name'     => array( __( 'Name', 'dealroot' ), 'text' ),
			'email'    => array( __( 'Email', 'dealroot' ), 'email' ),
			'phone'    => array( __( 'Phone', 'dealroot' ), 'tel' ),
			'source'   => array( __( 'Source', 'dealroot' ), 'text' ),
			'campaign' => array( __( 'Campaign', 'dealroot' ), 'text' ),
		);
		?>
		<input type="hidden" name="details" value="1">
		<?php foreach ( array( 'name', 'email', 'phone' ) as $key ) : ?>
			<p>
				<label for="dealroot-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $text[ $key ][0] ); ?></label>
				<input type="<?php echo esc_attr( $text[ $key ][1] ); ?>" id="dealroot-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) ( $values[ $key ] ?? '' ) ); ?>" class="widefat">
			</p>
		<?php endforeach; ?>
		<p>
			<label for="dealroot-channel"><?php esc_html_e( 'Channel', 'dealroot' ); ?></label>
			<select id="dealroot-channel" name="channel" class="widefat">
				<?php foreach ( Attribution::channel_labels() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) ( $values['channel'] ?? '' ), $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php foreach ( array( 'source', 'campaign' ) as $key ) : ?>
			<p>
				<label for="dealroot-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $text[ $key ][0] ); ?></label>
				<input type="text" id="dealroot-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) ( $values[ $key ] ?? '' ) ); ?>" class="widefat">
			</p>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Buttons to reply by email, phone or WhatsApp.
	 *
	 * @param object $lead Lead.
	 * @return string HTML.
	 */
	private function contact_actions( $lead ) {
		$phone = 0 === strpos( (string) $lead->phone, '+' ) ? (string) preg_replace( '/[^\d+]/', '', $lead->phone ) : Phone::to_e164( $lead->phone );
		$links = array();

		if ( '' !== $lead->email ) {
			$links[] = '<a class="dealroot-button" href="mailto:' . esc_attr( $lead->email ) . '"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span>' . esc_html__( 'Email', 'dealroot' ) . '</a>';
		}

		if ( '' !== $phone ) {
			$links[] = '<a class="dealroot-button" href="tel:' . esc_attr( $phone ) . '"><span class="dashicons dashicons-phone" aria-hidden="true"></span>' . esc_html__( 'Call', 'dealroot' ) . '</a>';
			$links[] = '<a class="dealroot-button" href="' . esc_url( Phone::whatsapp_url( $phone ) ) . '" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-whatsapp" aria-hidden="true"></span>WhatsApp</a>';
		}

		return $links ? '<p class="dealroot-contact">' . implode( '', $links ) . '</p>' : '';
	}

	/**
	 * Quick replies: a text with the name filled in, sent by email or WhatsApp.
	 *
	 * @param object $lead Lead.
	 */
	private function reply( $lead ) {
		$phone   = 0 === strpos( (string) $lead->phone, '+' ) ? (string) preg_replace( '/[^\d+]/', '', $lead->phone ) : Phone::to_e164( $lead->phone );
		$replies = Replies::all( $lead );

		if ( 'spam' === $lead->status || ! $replies || ( '' === $lead->email && '' === $phone ) ) {
			return;
		}

		$filled = array();

		// An answer the assistant wrote, e.g. when asked on the overview, comes first.
		if ( '' !== (string) ( $lead->ai_draft ?? '' ) && strtotime( (string) $lead->ai_draft_at . ' UTC' ) > time() - 3 * DAY_IN_SECONDS ) {
			$filled[] = array(
				'title'   => __( 'Written by the assistant', 'dealroot' ),
				'subject' => Replies::fill( (string) ( $replies[0]['subject'] ?? '' ), $lead ),
				'body'    => (string) $lead->ai_draft,
			);
		}

		foreach ( $replies as $reply ) {
			$filled[] = array(
				'title'   => '' !== $reply['title'] ? $reply['title'] : wp_html_excerpt( $reply['body'], 30, '…' ),
				'subject' => Replies::fill( $reply['subject'], $lead ),
				'body'    => Replies::fill( $reply['body'], $lead ),
			);
		}
		?>
		<section class="dealroot-panel dealroot-reply" aria-labelledby="dealroot-reply-title" data-reply data-lead="<?php echo esc_attr( $lead->id ); ?>" data-status="<?php echo esc_attr( $lead->status ); ?>" data-email="<?php echo esc_attr( $lead->email ); ?>" data-whatsapp="<?php echo esc_attr( Phone::whatsapp_url( (string) $phone ) ); ?>">
			<div class="dealroot-reply__head">
				<h2 id="dealroot-reply-title"><?php esc_html_e( 'Reply', 'dealroot' ); ?></h2>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( Shell::url( Admin::SETTINGS_PAGE ) . '#dealroot-section-replies' ); ?>"><?php esc_html_e( 'Edit replies', 'dealroot' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="dealroot-reply__picks" role="group" aria-label="<?php esc_attr_e( 'Quick replies', 'dealroot' ); ?>">
				<?php foreach ( $filled as $index => $reply ) : ?>
					<button type="button" class="dealroot-reply__pick<?php echo 0 === $index ? ' is-current' : ''; ?>" data-reply-pick="<?php echo (int) $index; ?>" aria-pressed="<?php echo 0 === $index ? 'true' : 'false'; ?>"><?php echo esc_html( $reply['title'] ); ?></button>
				<?php endforeach; ?>
			</div>
			<?php Ai_View::draft_button( $lead ); ?>
			<?php
			/**
			 * Fires below the button of the AI assistant in the reply panel of a lead.
			 *
			 * @param object $lead Lead.
			 */
			do_action( 'dealroot_reply_tips', $lead );
			?>
			<?php if ( '' !== $lead->email ) : ?>
				<p>
					<label for="dealroot-reply-subject"><?php esc_html_e( 'Email subject', 'dealroot' ); ?></label>
					<input type="text" id="dealroot-reply-subject" class="large-text" value="<?php echo esc_attr( $filled[0]['subject'] ); ?>" data-reply-subject>
				</p>
			<?php endif; ?>
			<p>
				<label for="dealroot-reply-body"><?php esc_html_e( 'Message', 'dealroot' ); ?></label>
				<textarea id="dealroot-reply-body" class="large-text" rows="7" data-reply-body><?php echo esc_textarea( $filled[0]['body'] ); ?></textarea>
			</p>
			<div class="dealroot-reply__tools">
				<?php if ( '' !== $lead->email && current_user_can( 'upload_files' ) ) : ?>
					<div class="dealroot-reply__files">
						<button type="button" class="dealroot-button dealroot-button--quiet dealroot-button--small" data-reply-attach><span class="dashicons dashicons-paperclip" aria-hidden="true"></span><?php esc_html_e( 'Attach photos or documents', 'dealroot' ); ?></button>
						<ul class="dealroot-reply__file-list" data-reply-files></ul>
					</div>
				<?php endif; ?>
				<button type="button" class="dealroot-button dealroot-button--quiet dealroot-button--small dealroot-reply__copy" data-reply-copy><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e( 'Copy text', 'dealroot' ); ?></button>
			</div>
			<div class="dealroot-reply__actions">
				<?php if ( '' !== $lead->email ) : ?>
					<button type="button" class="dealroot-button dealroot-button--primary" data-reply-email><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e( 'Send by email', 'dealroot' ); ?></button>
				<?php endif; ?>
				<?php if ( '' !== $phone ) : ?>
					<a class="dealroot-button<?php echo '' === $lead->email ? ' dealroot-button--primary' : ''; ?>" href="<?php echo esc_url( Phone::whatsapp_url( (string) $phone ) ); ?>" target="_blank" rel="noopener noreferrer" data-reply-send="whatsapp"><span class="dashicons dashicons-whatsapp" aria-hidden="true"></span><?php esc_html_e( 'Send on WhatsApp', 'dealroot' ); ?></a>
				<?php endif; ?>
				<span class="dealroot-reply__note" role="status" data-reply-note></span>
			</div>
			<div class="dealroot-reply__confirm" data-reply-confirm hidden>
				<p data-reply-confirm-text></p>
				<button type="button" class="dealroot-button dealroot-button--primary dealroot-button--small" data-reply-confirm-yes><?php esc_html_e( 'Yes, it is sent', 'dealroot' ); ?></button>
				<button type="button" class="dealroot-button dealroot-button--small" data-reply-confirm-no><?php esc_html_e( 'Not sent', 'dealroot' ); ?></button>
			</div>
			<p class="dealroot-reply__how">
				<?php
				if ( '' !== $lead->email ) {
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Your site sends it to %s, with the files, and keeps it in the conversation below.', 'dealroot' ), $lead->email ) );
				}

				if ( '' !== $phone ) {
					echo ' ' . esc_html__( 'WhatsApp opens with the text ready; send it there, then say here that it went out, and it is kept in the conversation.', 'dealroot' );
				}
				?>
				<?php if ( '' !== $lead->email ) : ?>
					<br>
					<?php esc_html_e( 'Prefer your own email program?', 'dealroot' ); ?>
					<a class="dealroot-reply__mail-app" href="<?php echo esc_attr( 'mailto:' . $lead->email ); ?>" data-reply-send="email"><?php esc_html_e( 'Write in my email program', 'dealroot' ); ?></a>
				<?php endif; ?>
			</p>
			<div hidden data-reply-texts="<?php echo esc_attr( (string) wp_json_encode( $filled ) ); ?>"></div>
		</section>
		<?php
	}

	/**
	 * Submitted fields.
	 *
	 * @param object $lead Lead.
	 */
	private function fields( $lead ) {
		$main      = array();
		$technical = array();

		foreach ( (array) json_decode( (string) $lead->fields, true ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( self::is_technical( $field ) ) {
				$technical[] = $field;
			} else {
				$main[] = $field;
			}
		}
		?>
		<table class="dealroot-fields">
			<tbody>
				<?php
				foreach ( $main as $field ) {
					$this->field_row( $field );
				}
				?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Form', 'dealroot' ); ?></th>
					<td><?php echo esc_html( trim( $lead->form_name . ', ' . $this->form_plugin_label( $lead->form_plugin ), ', ' ) ); ?></td>
				</tr>
			</tbody>
		</table>
		<?php if ( $technical ) : ?>
			<details class="dealroot-fields__more">
				<?php /* translators: %s: number of fields */ ?>
				<summary><?php echo esc_html( sprintf( _n( '%s technical field', '%s technical fields', count( $technical ), 'dealroot' ), number_format_i18n( count( $technical ) ) ) ); ?></summary>
				<table class="dealroot-fields">
					<tbody>
						<?php
						foreach ( $technical as $field ) {
							$this->field_row( $field );
						}
						?>
					</tbody>
				</table>
			</details>
		<?php endif; ?>
		<?php
	}

	/**
	 * Whether a field was sent by the form itself rather than typed: hidden fields, the language
	 * of the page, IDs and addresses. They stay one click away.
	 *
	 * @param array $field Field.
	 * @return bool
	 */
	private static function is_technical( array $field ) {
		$name = strtolower( (string) ( $field['name'] ?? '' ) . ' ' . (string) ( $field['label'] ?? '' ) );

		return 'hidden' === ( $field['type'] ?? '' )
			|| (bool) preg_match( '/\b(locale|lang|language|referr?er|user[ _-]?agent|ip|ip[ _-]?address|page[ _-]?(url|id|title)|post[ _-]?id|form[ _-]?id|source[ _-]?url|timestamp|timezone|time[ _-]?zone|screen|device)\b/', $name );
	}

	/**
	 * One field: links for an email address or a phone number, Yes for a ticked box.
	 *
	 * @param array $field Field.
	 */
	private function field_row( array $field ) {
		$value = $field['value'] ?? '';
		$value = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;

		if ( is_email( $value ) ) {
			$value_html = '<a href="mailto:' . esc_attr( $value ) . '">' . esc_html( $value ) . '</a>';
		} elseif ( in_array( $field['type'] ?? '', array( 'tel', 'phone' ), true ) ) {
			$value_html = '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $value ) ) . '">' . esc_html( $value ) . '</a>';
		} elseif ( in_array( strtolower( $value ), array( '1', 'on', 'true', 'yes' ), true ) && ! in_array( $field['type'] ?? '', array( 'number', 'hidden' ), true ) && ! preg_match( '/\b(number|anzahl|menge|count|qty|quantity|personen|people|guests)\b/i', (string) ( $field['label'] ?? '' ) ) ) {
			$value_html = esc_html__( 'Yes', 'dealroot' );
		} elseif ( preg_match( '/^[a-z0-9]+(_[a-z0-9]+)+$/', $value ) ) {
			// The key of a choice, e.g. client_sites, reads as its words.
			$value_html = esc_html( ucfirst( str_replace( '_', ' ', $value ) ) );
		} else {
			$value_html = nl2br( esc_html( $value ) );
		}

		$label = (string) ( $field['label'] ?? '' );
		$label = mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 );
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<?php
				echo wp_kses(
					$value_html,
					array(
						'a'  => array( 'href' => array() ),
						'br' => array(),
					)
				);
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * The visits before the enquiry and what happened after it, in order.
	 *
	 * @param object $lead Lead.
	 */
	private function timeline( $lead ) {
		$attribution = json_decode( (string) $lead->attribution, true );
		$created     = strtotime( $lead->created_at . ' UTC' );
		$entries     = array();

		if ( 'manual' === $lead->form_plugin || ( empty( $attribution['first'] ) && '' !== $lead->channel && '' === \Dealroot\Source_Fallback::given( $lead ) ) ) {
			$rows = array_filter(
				array(
					__( 'Source', 'dealroot' )   => $lead->source,
					__( 'Campaign', 'dealroot' ) => $lead->campaign,
				),
				'strlen'
			);

			$entries[] = array(
				'time'  => $created,
				'title' => 'manual' === $lead->form_plugin ? __( 'Added by hand', 'dealroot' ) : __( 'Source entered by hand', 'dealroot' ),
				'body'  => $this->channel_line( $lead->channel ) . $this->rows( $rows ),
				'tone'  => 'enquiry',
			);
		} elseif ( empty( $attribution['first'] ) ) {
			$entries[] = array(
				'time'  => null,
				'title' => __( 'No tracking data', 'dealroot' ),
				'text'  => 'none' === ( $attribution['from'] ?? '' )
					? __( 'The visitor may have declined cookies, paid in another browser, or the order came from the shop itself. Counted as direct, as analytics tools count visits of unknown origin.', 'dealroot' )
					: __( 'The visitor may have declined cookies, or the form was submitted before tracking was enabled.', 'dealroot' ),
				'tone'  => 'quiet',
			);
		} else {
			$journey = ! empty( $attribution['journey'] ) ? (array) $attribution['journey'] : array();
			$visits  = array( $attribution['first'] );
			$first   = $this->touch_entry( __( 'First visit', 'dealroot' ), $attribution['first'], $lead );

			if ( $journey && (int) ( $journey['n'] ?? 1 ) > 1 ) {
				$first['text'] = self::visits_text( $journey, $created );
			}

			if ( 'woocommerce' === ( $attribution['from'] ?? '' ) ) {
				$first['text'] = __( 'As WooCommerce recorded it with the order: Dealroot saw no visit, e.g. because cookies were declined.', 'dealroot' );
			}

			$entries[] = $first;

			if ( ! empty( $attribution['last'] ) && $attribution['last'] !== $attribution['first'] ) {
				$entries[] = $this->touch_entry( __( 'Most recent visit', 'dealroot' ), $attribution['last'], $lead );
				$visits[]  = $attribution['last'];
			}

			$entries = array_merge( $entries, $this->page_entries( $journey, $visits ) );
		}

		if ( 'manual' !== $lead->form_plugin ) {
			$entries[] = array(
				'time'  => $created,
				'title' => '' !== $lead->form_name
					/* translators: %s: name of the form */
					? sprintf( __( 'Sent “%s”', 'dealroot' ), $lead->form_name )
					: __( 'Enquiry received', 'dealroot' ),
				'text'  => $this->form_plugin_label( $lead->form_plugin ),
				'body'  => self::enquiry_details( is_array( $attribution ) ? $attribution : array(), $created, $lead ),
				'tone'  => 'enquiry',
			);
		}

		$contacted = \Dealroot\Reports::first_answer( $lead );

		if ( $contacted ) {
			$entries[] = array(
				'time'  => $contacted,
				'title' => __( 'First response', 'dealroot' ),
				/* translators: %s: duration such as "2 h 15 min". */
				'text'  => sprintf( __( '%s after the enquiry', 'dealroot' ), Format::duration( max( 0, $contacted - $created ) ) ),
				'tone'  => 'contacted',
			);
		}

		if ( 'won' === $lead->status && ! empty( $lead->won_at ) ) {
			$entries[] = array(
				'time'  => strtotime( $lead->won_at . ' UTC' ),
				'title' => __( 'Won', 'dealroot' ),
				'text'  => null === $lead->value ? __( 'No amount yet.', 'dealroot' ) : Format::money( (float) $lead->value, $lead->currency ),
				'tone'  => 'won',
			);
		}

		/**
		 * Filters the entries in the timeline of a lead, e.g. to show when it was reported to an ad platform.
		 *
		 * @param array[] $entries Each with time (Unix timestamp or null), title, text and tone
		 *                         (enquiry, contacted, qualified, won, lost, alert or quiet).
		 * @param object  $lead    Lead.
		 */
		$entries = (array) apply_filters( 'dealroot_lead_timeline', $entries, $lead );

		// Entries keep their order when they have no time or the same time.
		$spam = 'spam' === $lead->status ? (array) json_decode( (string) ( $lead->spam_reasons ?? '' ), true ) : array();

		if ( $spam ) {
			array_unshift(
				$entries,
				array(
					'time'  => null,
					'title' => __( 'Marked as spam by the filter', 'dealroot' ),
					/* translators: %s: reasons, e.g. "3 links in the message, a throwaway email address" */
					'text'  => sprintf( __( 'Because of %s. Not spam? Set another status, and this sender gets through from now on.', 'dealroot' ), implode( ', ', \Dealroot\Spam_Filter::explain( $spam ) ) ),
					'tone'  => 'quiet',
				)
			);
		}

		foreach ( $entries as $position => $entry ) {
			$entries[ $position ]['position'] = $position;
		}
		usort(
			$entries,
			static function ( $a, $b ) {
				if ( empty( $a['time'] ) || empty( $b['time'] ) || (int) $a['time'] === (int) $b['time'] ) {
					return $a['position'] <=> $b['position'];
				}

				return (int) $a['time'] <=> (int) $b['time'];
			}
		);
		?>
		<ol class="dealroot-timeline">
			<?php foreach ( $entries as $entry ) : ?>
				<?php $this->timeline_entry( (array) $entry ); ?>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * One entry of the timeline.
	 *
	 * @param array $entry Entry.
	 */
	private function timeline_entry( array $entry ) {
		$tone    = (string) ( $entry['tone'] ?? 'quiet' );
		$classes = array( 'is-' . sanitize_html_class( $tone ) );

		if ( in_array( $tone, Leads::STATUSES, true ) ) {
			$classes = array( 'is-status', 'dealroot-status--' . $tone );
			if ( 'won' === $tone ) {
				$classes[] = 'is-won';
			}
		}
		?>
		<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
			<div class="dealroot-timeline__head">
				<span class="dealroot-timeline__title"><?php echo esc_html( (string) ( $entry['title'] ?? '' ) ); ?></span>
				<?php if ( ! empty( $entry['time'] ) ) : ?>
					<time class="dealroot-timeline__time" datetime="<?php echo esc_attr( gmdate( 'c', (int) $entry['time'] ) ); ?>"><?php echo esc_html( \Dealroot\Clock::date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ); ?></time>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $entry['text'] ) ) : ?>
				<p class="dealroot-timeline__text"><?php echo esc_html( (string) $entry['text'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $entry['link']['url'] ) ) : ?>
				<p class="dealroot-timeline__text"><a href="<?php echo esc_url( $entry['link']['url'] ); ?>"><?php echo esc_html( (string) ( $entry['link']['label'] ?? '' ) ); ?></a></p>
			<?php endif; ?>
			<?php
			if ( ! empty( $entry['body'] ) ) {
				echo wp_kses( (string) $entry['body'], self::allowed_html() );
			}
			?>
		</li>
		<?php
	}

	/**
	 * Markup allowed in the details of a timeline entry.
	 *
	 * @return array
	 */
	private static function allowed_html() {
		return array(
			'p'       => array( 'class' => array() ),
			'span'    => array(
				'class'              => array(),
				'aria-hidden'        => array(),
				'data-dealroot-icon' => array(),
			),
			'svg'     => array(
				'width'           => array(),
				'height'          => array(),
				'viewbox'         => array(),
				'aria-hidden'     => array(),
				'fill'            => array(),
				'stroke'          => array(),
				'stroke-width'    => array(),
				'stroke-linecap'  => array(),
				'stroke-linejoin' => array(),
			),
			'path'    => array(
				'd'               => array(),
				'fill'            => array(),
				'stroke'          => array(),
				'stroke-width'    => array(),
				'stroke-linecap'  => array(),
				'stroke-linejoin' => array(),
			),
			'rect'    => array(
				'x'      => array(),
				'y'      => array(),
				'width'  => array(),
				'height' => array(),
				'rx'     => array(),
			),
			'div'     => array( 'class' => array() ),
			'dl'      => array(),
			'dt'      => array(),
			'dd'      => array(),
			'ol'      => array( 'class' => array() ),
			'li'      => array(),
			'details' => array(),
			'summary' => array(),
			'a'       => array(
				'class'  => array(),
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
	}

	/**
	 * Channel of a visit as a line of the timeline.
	 *
	 * @param string $channel Channel key.
	 * @return string HTML.
	 */
	private function channel_line( $channel ) {
		return '<p class="dealroot-timeline__text"><span class="dealroot-channel dealroot-channel--' . esc_attr( '' !== $channel ? $channel : 'none' ) . '">' . esc_html( Attribution::channel_label( $channel ) ) . '</span></p>';
	}

	/**
	 * Label and value pairs.
	 *
	 * @param array $rows Label => value.
	 * @return string HTML.
	 */
	private function rows( array $rows ) {
		if ( ! $rows ) {
			return '';
		}

		$html = '<div class="dealroot-touch"><dl>';
		foreach ( $rows as $label => $value ) {
			$html .= '<dt>' . esc_html( (string) $label ) . '</dt><dd>' . esc_html( (string) $value ) . '</dd>';
		}

		return $html . '</dl></div>';
	}

	/**
	 * A visit with its channel and campaign details.
	 *
	 * @param string $title Title.
	 * @param array  $touch Stored visit.
	 * @param object $lead  Lead.
	 * @return array Entry.
	 */
	private function touch_entry( $title, array $touch, $lead ) {
		$page = ! empty( $touch['lp'] ) ? self::page_line( (string) $touch['lp'] ) : '';

		/**
		 * Filters the details of a visit in the timeline of a lead, e.g. to add what the ad
		 * click cost.
		 *
		 * @param array  $rows  Label => value.
		 * @param array  $touch Stored visit: utm_*, click IDs, ref, lp and ts.
		 * @param object $lead  Lead.
		 */
		$rows = (array) apply_filters( 'dealroot_visit_rows', $this->touch_rows( $touch ), $touch, $lead );

		return array(
			'time'  => ! empty( $touch['ts'] ) ? (int) $touch['ts'] : null,
			'title' => $title,
			'body'  => self::source_line( $touch ) . $page . $this->rows( $rows ),
			'tone'  => 'visit',
		);
	}

	/**
	 * Where a visit came from: the icon and name of the source and the channel.
	 *
	 * @param array $touch Stored visit.
	 * @return string HTML.
	 */
	private static function source_line( array $touch ) {
		$channel = Attribution::channel( $touch );
		$key     = Sources::key( Sources::paid_key( Attribution::source( $touch ), $channel ) );
		$html    = '<p class="dealroot-timeline__source">' . Shell::source_icon( $key, true );

		if ( '(direct)' !== $key ) {
			$html .= '<span class="dealroot-timeline__source-name">' . esc_html( Sources::label( $key ) ) . '</span>';
		}

		return $html . '<span class="dealroot-channel dealroot-channel--' . esc_attr( '' !== $channel ? $channel : 'none' ) . '">' . esc_html( Attribution::channel_label( $channel ) ) . '</span></p>';
	}

	/**
	 * The device and place of the enquiry and how long the visitor had been on the site.
	 *
	 * @param array  $attribution Stored attribution.
	 * @param int    $created     Time of the enquiry.
	 * @param object $lead        Lead.
	 * @return string HTML.
	 */
	private static function enquiry_details( array $attribution, $created, $lead ) {
		$html   = '';
		$device = Devices::sanitize( $attribution['device'] ?? null );

		if ( $device ) {
			$parts = array_filter( array( Devices::type_label( $device['type'] ), $device['os'], Devices::browser_label( $device['browser'] ) ) );

			$html .= '<p class="dealroot-timeline__device">' . Devices::icon( $device['type'] ) . '<span>' . esc_html( implode( ', ', $parts ) ) . '</span></p>';
		}

		$place = Geo::place( $lead->country ?? '', $lead->city ?? '' );
		if ( '' !== $place && '' !== (string) ( $lead->city ?? '' ) ) {
			$place .= ' – ' . ( 'address' === ( $lead->geo ?? '' ) ? __( 'from the address in the enquiry', 'dealroot' ) : __( 'about, from the internet connection', 'dealroot' ) );
		}
		if ( '' !== $place ) {
			$html .= '<p class="dealroot-timeline__device"><svg width="16" height="16" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 18s5.5-5.2 5.5-9.5a5.5 5.5 0 0 0-11 0C4.5 12.8 10 18 10 18z"/><circle cx="10" cy="8.5" r="2"/></svg><span>' . esc_html( $place ) . '</span></p>';
		}

		// Within one visit, the time from the first page to the enquiry.
		$journey = (array) ( $attribution['journey'] ?? array() );
		$arrived = (int) ( $attribution['first']['ts'] ?? 0 );

		if ( $arrived && $created > $arrived && 1 === (int) ( $journey['n'] ?? 1 ) && $created - $arrived < DAY_IN_SECONDS ) {
			$html .= '<p class="dealroot-timeline__text">' . esc_html(
				sprintf(
					/* translators: %s: duration such as "7 min" */
					__( '%s after arriving on the site', 'dealroot' ),
					Format::duration( $created - $arrived )
				)
			) . '</p>';
		}

		return $html;
	}

	/**
	 * The pages the visitor opened, one entry each, without the first page of a visit, which
	 * that visit already shows.
	 *
	 * @param array   $journey Journey data.
	 * @param array[] $visits  Visits shown in the timeline.
	 * @return array[] Entries.
	 */
	private function page_entries( array $journey, array $visits ) {
		$entries = array();

		foreach ( (array) ( $journey['p'] ?? array() ) as $page ) {
			$path = (string) ( $page[0] ?? '' );
			$time = (int) ( $page[1] ?? 0 );

			if ( '' === $path ) {
				continue;
			}

			foreach ( $visits as $visit ) {
				if ( ! empty( $visit['lp'] ) && strtok( (string) $visit['lp'], '?' ) === $path && abs( $time - (int) ( $visit['ts'] ?? 0 ) ) < 60 ) {
					continue 2;
				}
			}

			$title     = Pages::title( $path );
			$entries[] = array(
				'time'  => $time ? $time : null,
				'title' => '' !== $title ? $title : __( 'Opened a page', 'dealroot' ),
				'body'  => self::page_line( $path, false ),
				'tone'  => 'quiet',
			);
		}

		return $entries;
	}

	/**
	 * How often the visitor came, e.g. "3 visits in 5 days".
	 *
	 * @param array $journey   Journey data.
	 * @param int   $submitted Submission timestamp.
	 * @return string
	 */
	private static function visits_text( array $journey, $submitted ) {
		$visits = (int) ( $journey['n'] ?? 1 );
		$days   = (int) floor( max( 0, $submitted - (int) ( $journey['f'] ?? $submitted ) ) / DAY_IN_SECONDS );

		if ( $days > 0 ) {
			/* translators: 1: number of visits, 2: number of days */
			return sprintf( _n( '%1$s visit in %2$s days', '%1$s visits in %2$s days', $visits, 'dealroot' ), number_format_i18n( $visits ), number_format_i18n( $days + 1 ) );
		}

		/* translators: %s: number of visits */
		return sprintf( _n( '%s visit on the day of the enquiry', '%s visits on the day of the enquiry', $visits, 'dealroot' ), number_format_i18n( $visits ) );
	}

	/**
	 * Full address of a page of the site as a link, with its title when it is known.
	 *
	 * @param string $path       Path as recorded.
	 * @param bool   $with_title Add the title after the address.
	 * @return string HTML.
	 */
	private static function page_line( $path, $with_title = true ) {
		$path   = (string) strtok( $path, '?#' );
		$origin = (string) preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url() );
		$url    = $origin . $path;
		$title  = $with_title ? Pages::title( $path ) : '';

		return '<p class="dealroot-timeline__page"><a class="dealroot-path__url" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( rawurldecode( $url ) ) . '</a>'
			. ( '' !== $title ? ' <span class="dealroot-page__path">' . esc_html( $title ) . '</span>' : '' ) . '</p>';
	}

	/**
	 * Link to the Microsoft Clarity recording of the visit.
	 *
	 * @param object $lead Lead.
	 */
	private function recording( $lead ) {
		if ( ! Clarity::recorded( $lead ) ) {
			return;
		}

		$url = Clarity::url( $lead );
		?>
		<div class="dealroot-recording">
			<?php if ( '' !== $url ) : ?>
				<a class="dealroot-button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
					<svg width="16" height="16" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="7.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.3 6.8v6.4l5-3.2z" fill="currentColor"/></svg>
					<?php esc_html_e( 'Watch in Microsoft Clarity', 'dealroot' ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'dealroot' ); ?></span>
				</a>
			<?php endif; ?>
			<p class="dealroot-muted">
				<?php
				if ( '' === $url ) {
					esc_html_e( 'Microsoft Clarity recorded this visit, but its project was not known yet, so there is no direct link. Open Clarity and look for recordings at the time of the enquiry.', 'dealroot' );
				} elseif ( Clarity::expired( $lead ) ) {
					esc_html_e( 'Clarity keeps recordings for 30 days unless you mark them as favourites, so this one may be gone.', 'dealroot' );
				} else {
					esc_html_e( 'Shows how the visitor used your site before sending the form. Mark it as a favourite in Clarity to keep it longer than 30 days.', 'dealroot' );
				}
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Rows shown for one touch.
	 *
	 * @param array $touch Touch.
	 * @return array
	 */
	private function touch_rows( array $touch ) {
		$labels = array(
			'utm_source'   => __( 'Source', 'dealroot' ),
			'utm_medium'   => __( 'Medium', 'dealroot' ),
			'utm_campaign' => __( 'Campaign', 'dealroot' ),
			'utm_term'     => __( 'Keyword', 'dealroot' ),
			'utm_content'  => __( 'Ad content', 'dealroot' ),
			'ref'          => __( 'Referrer', 'dealroot' ),
		);

		$rows = array();
		foreach ( $labels as $key => $label ) {
			if ( ! empty( $touch[ $key ] ) ) {
				$rows[ $label ] = $touch[ $key ];
			}
		}

		// The service's name next to the value in the link, e.g. Instagram (ig).
		if ( ! empty( $touch['utm_source'] ) ) {
			$name = Sources::label( Sources::key( $touch['utm_source'] ) );

			if ( mb_strtolower( $name ) !== mb_strtolower( $touch['utm_source'] ) ) {
				$rows[ $labels['utm_source'] ] = $name . ' (' . $touch['utm_source'] . ')';
			}
		}

		foreach ( array( 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'ttclid', 'li_fat_id' ) as $click_id ) {
			if ( ! empty( $touch[ $click_id ] ) ) {
				$rows[ $click_id ] = $touch[ $click_id ];
			}
		}

		return $rows;
	}

	/**
	 * Deal value and note.
	 *
	 * @param object $lead Lead.
	 */
	private function outcome_form( $lead ) {
		$currency = '' !== $lead->currency ? $lead->currency : Settings::get( 'currency' );
		$profit   = Reports::profit( $lead );
		$facts    = array();

		if ( null !== $profit ) {
			$facts[] = sprintf(
				/* translators: 1: amount, 2: margin such as 32% */
				__( 'Gross profit: %1$s (%2$s margin)', 'dealroot' ),
				Format::money( $profit, $currency ),
				Format::margin( array( $currency => $profit ), array( $currency => (float) $lead->value ) )
			);
		}
		?>
		<form class="dealroot-panel dealroot-outcome" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Deal', 'dealroot' ); ?></h2>
			<input type="hidden" name="action" value="dealroot_update_lead">
			<input type="hidden" name="lead_id" value="<?php echo (int) $lead->id; ?>">
			<?php wp_nonce_field( 'dealroot_update_lead_' . $lead->id ); ?>

			<?php $this->deal_fields( $lead->value, $currency, $lead->note, null !== $lead->value && null !== ( $lead->ai_budget ?? null ) && 'won' !== $lead->status && abs( (float) $lead->value - (float) $lead->ai_budget ) < 0.005 ); ?>

			<div class="dealroot-outcome__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'dealroot' ); ?></button>
			</div>

			<?php if ( $facts ) : ?>
				<ul class="dealroot-outcome__facts">
					<?php foreach ( $facts as $fact ) : ?>
						<li><?php echo esc_html( $fact ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( '' !== $lead->gclid || '' !== $lead->gbraid || '' !== $lead->wbraid ) : ?>
				<p class="dealroot-hint"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'This lead came from a Google Ads click and can be reported as a conversion.', 'dealroot' ); ?></p>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Value and note inputs.
	 *
	 * @param float|null $value    Deal value.
	 * @param string     $currency Currency.
	 * @param string     $note     Note.
	 * @param bool       $guessed  Whether the value is the budget named in the enquiry.
	 */
	private function deal_fields( $value, $currency, $note, $guessed = false ) {
		?>
		<div class="dealroot-field">
			<label for="dealroot-value"><?php esc_html_e( 'Deal value', 'dealroot' ); ?></label>
			<span class="dealroot-money">
				<input type="text" inputmode="decimal" id="dealroot-value" name="value" value="<?php echo null === $value ? '' : esc_attr( number_format_i18n( (float) $value, 2 ) ); ?>" placeholder="0">
				<input type="text" name="currency" maxlength="3" class="dealroot-money__currency" value="<?php echo esc_attr( $currency ); ?>" aria-label="<?php esc_attr_e( 'Currency', 'dealroot' ); ?>">
			</span>
			<?php if ( $guessed || null === $value ) : ?>
				<span class="description">
					<?php
					if ( $guessed ) {
						esc_html_e( 'Filled in from the budget named in the enquiry. Change it to the real amount when the deal is won.', 'dealroot' );
					} else {
						esc_html_e( 'Set the status to Won and enter the amount. The sale then counts in your reports and can be reported to Google Ads.', 'dealroot' );
					}
					?>
				</span>
			<?php endif; ?>
		</div>

		<div class="dealroot-field">
			<label for="dealroot-note"><?php esc_html_e( 'Note', 'dealroot' ); ?></label>
			<textarea id="dealroot-note" name="note" rows="4" class="widefat"><?php echo esc_textarea( (string) $note ); ?></textarea>
		</div>
		<?php
	}

	/**
	 * Display name of the form plugin.
	 *
	 * @param string $key Plugin key.
	 * @return string
	 */
	private function form_plugin_label( $key ) {
		foreach ( Registry::integrations() as $class ) {
			if ( $class::key() === $key ) {
				return $class::label();
			}
		}

		$labels = array(
			'html'   => __( 'Website form', 'dealroot' ),
			'custom' => __( 'Custom form', 'dealroot' ),
			'order'  => __( 'Purchase event of the shop', 'dealroot' ),
		);

		return $labels[ $key ] ?? ( Registry::EMBEDS[ $key ] ?? '' );
	}
}
