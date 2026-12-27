<?php
/**
 * What the AI assistant found, on the screens.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Ai;
use Dealroot\Kses;
use Dealroot\Leads;
use Dealroot\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * The summary, topics and marks of a lead, the draft button, and the topics of a period.
 */
class Ai_View {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'wp_ajax_dealroot_ai_draft', array( $this, 'ajax_draft' ) );
		add_action( 'wp_ajax_dealroot_ai_ticket', array( $this, 'ajax_ticket' ) );
		add_action( 'wp_ajax_dealroot_ai_translate', array( $this, 'ajax_translate' ) );
		add_action( 'wp_ajax_dealroot_ai_conversation', array( $this, 'ajax_conversation' ) );
		add_action( 'wp_ajax_dealroot_ai_listen', array( $this, 'ajax_listen' ) );
		add_action( 'wp_ajax_dealroot_own_model', array( $this, 'ajax_own_model' ) );
	}

	/**
	 * Topics of a lead.
	 *
	 * @param object $lead Lead.
	 * @return string[]
	 */
	public static function topics( $lead ) {
		return array_values( array_filter( explode( '|', (string) ( $lead->ai_topics ?? '' ) ), 'strlen' ) );
	}

	/**
	 * Marks for urgent leads, orders, job applications and likely spam.
	 *
	 * @param object $lead Lead.
	 * @return string HTML.
	 */
	public static function marks( $lead ) {
		$marks = array();

		if ( ! empty( $lead->ai_urgent ) && in_array( $lead->status, array( 'new', 'contacted' ), true ) ) {
			$marks[] = '<span class="dealroot-mark dealroot-mark--urgent">' . esc_html__( 'Urgent', 'dealroot' ) . '</span>';
		}

		$kinds = array(
			'order' => __( 'Order', 'dealroot' ),
			'job'   => __( 'Job application', 'dealroot' ),
			'spam'  => __( 'Looks like spam', 'dealroot' ),
		);

		$kind = (string) ( $lead->ai_kind ?? '' );

		if ( isset( $kinds[ $kind ] ) && ( 'spam' !== $kind || 'spam' !== $lead->status ) ) {
			$marks[] = '<span class="dealroot-mark dealroot-mark--' . esc_attr( $kind ) . '">' . esc_html( $kinds[ $kind ] ) . '</span>';
		}

		if ( '' !== (string) ( $lead->privacy_request ?? '' ) ) {
			$marks[] = '<span class="dealroot-mark dealroot-mark--privacy">' . esc_html__( 'Personal data', 'dealroot' ) . '</span>';
		}

		if ( ! empty( $lead->ai_abusive ) ) {
			$marks[] = '<span class="dealroot-mark dealroot-mark--abusive">' . esc_html__( 'Insulting', 'dealroot' ) . '</span>';
		}

		return implode( '', $marks );
	}

	/**
	 * The summary above the fields of a lead.
	 *
	 * @param object $lead Lead.
	 */
	public static function summary( $lead ) {
		$state = (string) ( $lead->ai_state ?? '' );

		if ( 'done' === $state && '' !== (string) $lead->ai_summary ) {
			?>
			<div class="dealroot-ai-summary">
				<p class="dealroot-ai-summary__text">
					<span class="dealroot-ai-summary__label"><?php esc_html_e( 'In short', 'dealroot' ); ?></span>
					<?php echo esc_html( $lead->ai_summary ); ?>
				</p>
				<?php
				self::facts( $lead );

				$topics = self::topics( $lead );
				$marks  = self::marks( $lead );

				if ( $topics || '' !== $marks ) {
					echo '<p class="dealroot-ai-summary__tags">';
					echo wp_kses( $marks, Kses::screen() );
					foreach ( $topics as $topic ) {
						echo '<span class="dealroot-topic">' . esc_html( $topic ) . '</span>';
					}
					echo '</p>';
				}

				self::confirmation( $lead );

				if ( 'spam' === $lead->status && 'spam' === (string) $lead->ai_kind ) {
					echo '<p class="dealroot-ai-summary__note">' . esc_html__( 'The AI assistant moved this enquiry to spam. If it is a real one, set its status back.', 'dealroot' ) . '</p>';
				}
				?>
			</div>
			<?php
			return;
		}

		if ( 'filtered' === $state ) {
			echo '<p class="dealroot-ai-summary dealroot-ai-summary--waiting">' . esc_html__( 'Sorted out as spam without the AI assistant: it has several links or the words of mass advertising. If it is a real enquiry, set its status back.', 'dealroot' ) . '</p>';
			return;
		}

		if ( '' === $state && Ai::enabled() && strtotime( $lead->created_at . ' UTC' ) > time() - DAY_IN_SECONDS ) {
			echo '<p class="dealroot-ai-summary dealroot-ai-summary--waiting">' . esc_html__( 'The AI assistant is reading the enquiry…', 'dealroot' ) . '</p>';
		}
	}

	/**
	 * Budget, date, quantity and place the assistant read in the enquiry.
	 *
	 * @param object $lead Lead.
	 */
	private static function facts( $lead ) {
		$facts = array();

		if ( null !== ( $lead->ai_budget ?? null ) && '' !== (string) $lead->ai_budget ) {
			$facts[ __( 'Budget', 'dealroot' ) ] = Format::money( (float) $lead->ai_budget, (string) $lead->ai_currency );
		}

		$labels = array(
			'when'     => __( 'When', 'dealroot' ),
			'quantity' => __( 'How many', 'dealroot' ),
			'place'    => __( 'Where', 'dealroot' ),
		);

		foreach ( Ai::details( $lead ) as $key => $value ) {
			if ( isset( $labels[ $key ] ) ) {
				$facts[ $labels[ $key ] ] = $value;
			}
		}

		if ( ! $facts ) {
			return;
		}

		echo '<dl class="dealroot-ai-facts">';
		foreach ( $facts as $label => $value ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}
		echo '</dl>';
	}

	/**
	 * The confirmation the person got right after the enquiry.
	 *
	 * @param object $lead Lead.
	 */
	private static function confirmation( $lead ) {
		$confirmation = Ai::confirmation( $lead );

		if ( ! $confirmation ) {
			return;
		}
		?>
		<details class="dealroot-ai-confirmation">
			<summary>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: date and time */
						__( 'Confirmation sent by email on %s', 'dealroot' ),
						\Dealroot\Clock::date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $lead->ai_confirmed_at . ' UTC' ) )
					)
				);
				?>
			</summary>
			<p class="dealroot-ai-confirmation__subject"><?php echo esc_html( $confirmation['subject'] ); ?></p>
			<p class="dealroot-ai-confirmation__body"><?php echo wp_kses( nl2br( esc_html( $confirmation['body'] ) ), array( 'br' => array() ) ); ?></p>
		</details>
		<?php
	}

	/**
	 * The enquiry in the language of the user, when it is written in another one.
	 *
	 * @param object $lead Lead.
	 */
	public static function translation( $lead ) {
		if ( ! Ai::is_foreign( $lead ) ) {
			return;
		}

		$kept = Ai::translation( $lead );
		$from = Ai::language_name( (string) $lead->ai_lang );
		?>
		<div class="dealroot-translation" data-translation data-lead="<?php echo esc_attr( $lead->id ); ?>">
			<p class="dealroot-translation__head">
				<?php
				echo esc_html(
					'' !== $kept
						/* translators: %s: name of a language */
						? sprintf( __( 'Translated from %s:', 'dealroot' ), $from )
						/* translators: %s: name of a language */
						: sprintf( __( 'Written in %s.', 'dealroot' ), $from )
				);
				?>
				<?php if ( '' === $kept && Ai::enabled() ) : ?>
					<button type="button" class="button-link" data-translate>
						<?php
						/* translators: %s: name of a language */
						echo esc_html( sprintf( __( 'Translate into %s', 'dealroot' ), Ai::language_name( Ai::user_language() ) ) );
						?>
					</button>
				<?php endif; ?>
				<span role="status" data-translate-note></span>
			</p>
			<div class="dealroot-translation__text" data-translate-text<?php echo '' === $kept ? ' hidden' : ''; ?>><?php echo wp_kses( nl2br( esc_html( $kept ) ), array( 'br' => array() ) ); ?></div>
		</div>
		<?php
	}

	/**
	 * Saves or removes the own key of a language model provider.
	 */
	public function ajax_own_model() {
		check_ajax_referer( 'dealroot_own_model', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only an administrator can change this.', 'dealroot' ) ), 403 );
		}

		if ( ! empty( $_POST['remove'] ) ) {
			$result = Ai::remove_key();
		} else {
			$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
			$model    = isset( $_POST['model'] ) ? (string) preg_replace( '/[^A-Za-z0-9._:\/-]/', '', wp_unslash( $_POST['model'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the characters of model names are kept.
			$key      = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';

			if ( ! isset( Ai::PROVIDERS[ $provider ] ) || '' === $key ) {
				wp_send_json_error( array( 'message' => __( 'Choose a provider and paste your API key.', 'dealroot' ) ) );
			}

			$result = Ai::save_key( $provider, $model, $key );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success();
	}

	/**
	 * Writes down a question asked by voice in the browser.
	 */
	public function ajax_listen() {
		check_ajax_referer( 'dealroot_ai_ask', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$file = isset( $_FILES['audio']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['audio']['tmp_name'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Checked right below.

		if ( '' === $file || ! is_uploaded_file( $file ) || filesize( $file ) > 450000 ) {
			wp_send_json_error( array( 'message' => __( 'Voice messages can be up to two minutes long.', 'dealroot' ) ) );
		}

		$text = Ai::transcribe( (string) file_get_contents( $file ), Ai::user_language() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload.

		if ( is_wp_error( $text ) ) {
			wp_send_json_error( array( 'message' => $text->get_error_message() ) );
		}

		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => __( 'I could not hear anything in this voice message. Please record it again.', 'dealroot' ) ) );
		}

		wp_send_json_success( array( 'text' => $text ) );
	}

	/**
	 * Reads a pasted conversation for the form of a new lead.
	 */
	public function ajax_conversation() {
		check_ajax_referer( 'dealroot_ai_conversation', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		// Addresses in angle brackets, as in "From: Name <name@example.org>", are no HTML tags.
		$text = isset( $_POST['text'] ) ? sanitize_textarea_field( (string) preg_replace( '/<([^<>\s]+@[^<>\s]+)>/', ' $1 ', (string) wp_unslash( $_POST['text'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized right after the brackets are taken off.

		if ( mb_strlen( $text ) < 10 ) {
			wp_send_json_error( array( 'message' => __( 'Paste the conversation first.', 'dealroot' ) ) );
		}

		$read = \Dealroot\Telegram_Assistant::read( $text );

		if ( is_wp_error( $read ) ) {
			wp_send_json_error( array( 'message' => $read->get_error_message() ) );
		}

		$read['value'] = $read['budget'] > 0 ? number_format_i18n( $read['budget'], 2 ) : '';

		wp_send_json_success( $read );
	}

	/**
	 * Translates an enquiry for the lead screen.
	 */
	public function ajax_translate() {
		check_ajax_referer( 'dealroot_ai_draft', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$lead = Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );

		if ( ! $lead ) {
			wp_send_json_error( array( 'message' => __( 'This lead was deleted, or the link is not complete.', 'dealroot' ) ), 404 );
		}

		$text = Ai::translate( $lead );

		if ( is_wp_error( $text ) ) {
			wp_send_json_error( array( 'message' => $text->get_error_message() ) );
		}

		wp_send_json_success( array( 'text' => $text ) );
	}

	/**
	 * The draft button of the reply panel.
	 *
	 * @param object|null $lead Lead.
	 */
	public static function draft_button( $lead = null ) {
		if ( ! Ai::enabled() ) {
			return;
		}

		if ( $lead && ! empty( $lead->ai_abusive ) ) {
			echo '<p class="dealroot-reply__abusive">' . esc_html( Ai::abusive_note() ) . '</p>';
			return;
		}
		?>
		<div class="dealroot-reply__ai">
			<label class="screen-reader-text" for="dealroot-ai-hint"><?php esc_html_e( 'What do you want to say?', 'dealroot' ); ?></label>
			<input type="text" id="dealroot-ai-hint" class="regular-text" maxlength="300" placeholder="<?php esc_attr_e( 'Optional: what to say, e.g. “we can deliver on Friday”', 'dealroot' ); ?>" data-ai-hint>
			<button type="button" class="dealroot-button" data-ai-draft><?php esc_html_e( 'Write with AI', 'dealroot' ); ?></button>
		</div>
		<?php if ( \Dealroot\Reply_Style::examples( $lead ? (string) $lead->ai_lang : '' ) ) : ?>
			<p class="dealroot-muted dealroot-reply__style">
				<?php
				/* translators: %s: number of answers */
				echo esc_html( sprintf( _n( 'Written in your style, learned from %s answer you sent.', 'Written in your style, learned from %s answers you sent.', \Dealroot\Reply_Style::count(), 'dealroot' ), number_format_i18n( \Dealroot\Reply_Style::count() ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Writes a draft for the reply panel.
	 */
	public function ajax_draft() {
		check_ajax_referer( 'dealroot_ai_draft', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$lead = Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );

		if ( ! $lead ) {
			wp_send_json_error( array( 'message' => __( 'This lead was deleted, or the link is not complete.', 'dealroot' ) ), 404 );
		}

		$draft = Ai::draft( $lead, isset( $_POST['hint'] ) ? sanitize_text_field( wp_unslash( $_POST['hint'] ) ) : '' );

		if ( is_wp_error( $draft ) ) {
			wp_send_json_error( array( 'message' => $draft->get_error_message() ) );
		}

		wp_send_json_success( array( 'draft' => $draft ) );
	}

	/**
	 * A ticket for writing the draft word by word in the browser.
	 */
	public function ajax_ticket() {
		check_ajax_referer( 'dealroot_ai_draft', 'nonce' );

		if ( ! current_user_can( Admin::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$lead = Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );

		if ( ! $lead ) {
			wp_send_json_error( array( 'message' => __( 'This lead was deleted, or the link is not complete.', 'dealroot' ) ), 404 );
		}

		$ticket = Ai::ticket( $lead, isset( $_POST['hint'] ) ? sanitize_text_field( wp_unslash( $_POST['hint'] ) ) : '' );

		if ( is_wp_error( $ticket ) ) {
			wp_send_json_error( array( 'message' => $ticket->get_error_message() ) );
		}

		wp_send_json_success( $ticket );
	}

	/**
	 * What customers ask for in a period: the topics with their leads, customers and revenue.
	 *
	 * @param string $period Period key.
	 */
	public static function topics_panel( $period ) {
		list( $from, $to ) = Reports::range( $period );

		$topics = Ai::topics( $from, $to );

		if ( count( $topics ) < 2 ) {
			return;
		}

		$max = max( wp_list_pluck( $topics, 'leads' ) );
		?>
		<section class="dealroot-panel dealroot-topics" aria-labelledby="dealroot-topics-title">
			<div class="dealroot-insights__head">
				<h2 id="dealroot-topics-title"><?php esc_html_e( 'What customers ask for', 'dealroot' ); ?></h2>
				<span class="dealroot-muted"><?php esc_html_e( 'Topics the AI assistant found in the enquiries', 'dealroot' ); ?></span>
			</div>
			<table class="dealroot-topics__table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Topic', 'dealroot' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Leads', 'dealroot' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Won', 'dealroot' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Revenue', 'dealroot' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Mostly from', 'dealroot' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_slice( $topics, 0, 10, true ) as $topic => $row ) : ?>
						<?php
						arsort( $row['channels'] );
						$channel = (string) key( $row['channels'] );
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $topic ); ?></th>
							<td>
								<span class="dealroot-topics__bar" style="width: <?php echo esc_attr( (string) max( 4, round( $row['leads'] / $max * 100 ) ) ); ?>%"></span>
								<span class="dealroot-topics__count"><?php echo esc_html( number_format_i18n( $row['leads'] ) ); ?></span>
							</td>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['won'] ) ); ?></td>
							<td class="num"><?php echo esc_html( Format::money_list( $row['revenue'] ) ); ?></td>
							<td><span class="dealroot-channel dealroot-channel--<?php echo esc_attr( '' !== $channel ? $channel : 'none' ); ?>"><?php echo esc_html( \Dealroot\Attribution::channel_label( $channel ) ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<?php
	}

	/**
	 * Ideas for the site from what the enquiries have in common.
	 */
	public static function ideas_panel() {
		$ideas = Ai::enabled() ? \Dealroot\Ai_Ideas::shown() : array();

		if ( ! $ideas ) {
			return;
		}

		$details = array(
			/* translators: %s: share of enquiries, e.g. "62 %" */
			'when'  => __( '%s of enquiries do not say when it is for, and your forms do not ask. Add a field for the date, and your first answer needs one question less.', 'dealroot' ),
			/* translators: %s: share of enquiries, e.g. "62 %" */
			'place' => __( '%s of enquiries do not say where it is for, and your forms do not ask. Add a field for the town or postcode, and your first answer needs one question less.', 'dealroot' ),
		);
		?>
		<section class="dealroot-panel dealroot-ideas" aria-labelledby="dealroot-ideas-title">
			<div class="dealroot-insights__head">
				<h2 id="dealroot-ideas-title"><?php esc_html_e( 'Ideas from your enquiries', 'dealroot' ); ?></h2>
				<span class="dealroot-muted"><?php esc_html_e( 'From the last 90 days, looked at again every week', 'dealroot' ); ?></span>
			</div>
			<ul class="dealroot-ideas__list">
				<?php foreach ( $ideas as $idea ) : ?>
					<li class="dealroot-ideas__item">
						<div class="dealroot-ideas__text">
							<?php if ( 'topic' === $idea['type'] ) : ?>
								<p>
									<?php
									echo wp_kses(
										sprintf(
											/* translators: 1: topic, 2: number of enquiries */
											_n( '<strong>%1$s</strong>: %2$s enquiry asked about it, but no page of your site mentions it. A page or a few questions and answers would help visitors decide before they write.', '<strong>%1$s</strong>: %2$s enquiries asked about it, but no page of your site mentions it. A page or a few questions and answers would help visitors decide before they write.', (int) $idea['leads'], 'dealroot' ),
											esc_html( $idea['topic'] ),
											esc_html( number_format_i18n( (int) $idea['leads'] ) )
										),
										array( 'strong' => array() )
									);
									?>
								</p>
								<?php if ( ! empty( $idea['questions'] ) ) : ?>
									<p class="dealroot-muted"><?php esc_html_e( 'What people ask:', 'dealroot' ); ?></p>
									<ul class="dealroot-ideas__questions">
										<?php foreach ( $idea['questions'] as $question ) : ?>
											<li><?php echo esc_html( $question ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							<?php elseif ( isset( $details[ $idea['detail'] ?? '' ] ) ) : ?>
								<p><?php echo esc_html( sprintf( $details[ $idea['detail'] ], number_format_i18n( (float) $idea['share'] * 100 ) . ' %' ) ); ?></p>
							<?php endif; ?>
						</div>
						<div class="dealroot-ideas__actions">
						<?php if ( 'topic' === $idea['type'] && ! empty( $idea['questions'] ) && current_user_can( 'edit_pages' ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="dealroot_faq_page">
								<input type="hidden" name="idea" value="<?php echo esc_attr( $idea['key'] ); ?>">
								<?php wp_nonce_field( 'dealroot_faq_page' ); ?>
								<button type="submit" class="dealroot-button"><?php esc_html_e( 'Create a page of answers', 'dealroot' ); ?></button>
							</form>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="dealroot_hide_idea">
							<input type="hidden" name="idea" value="<?php echo esc_attr( $idea['key'] ); ?>">
							<?php wp_nonce_field( 'dealroot_hide_idea' ); ?>
							<button type="submit" class="dealroot-button dealroot-button--quiet"><?php esc_html_e( 'Done', 'dealroot' ); ?></button>
						</form>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * What to ask or say, in groups. Questions are asked at once; orders only fill in the field,
	 * so the name can be changed first.
	 *
	 * @param string[] $questions Questions answered at once.
	 * @return array[] Each title, icon, examples and whether they only fill in the field.
	 */
	public static function ask_groups( array $questions ) {
		$groups = array(
			array(
				'title'    => __( 'Customers and ads', 'dealroot' ),
				'icon'     => 'dashicons-chart-bar',
				'examples' => array(
					$questions[0] ?? __( 'Which channel brought the most customers this year?', 'dealroot' ),
					__( 'Which campaign had the best return on ad spend last month?', 'dealroot' ),
					__( 'What did an enquiry cost per campaign this month?', 'dealroot' ),
					__( 'Which cities do our customers come from?', 'dealroot' ),
				),
				'fill'     => false,
			),
			array(
				'title'    => __( 'Enquiries', 'dealroot' ),
				'icon'     => 'dashicons-email-alt',
				'examples' => array(
					$questions[1] ?? __( 'How many enquiries did we get last month, per week?', 'dealroot' ),
					__( 'What do people ask about most?', 'dealroot' ),
					__( 'On which weekday do most enquiries come?', 'dealroot' ),
					$questions[3] ?? __( 'Which devices did visitors use this month?', 'dealroot' ),
				),
				'fill'     => false,
			),
			array(
				'title'    => __( 'Sales and speed', 'dealroot' ),
				'icon'     => 'dashicons-performance',
				'examples' => array(
					$questions[2] ?? __( 'How fast did we answer in the last 30 days?', 'dealroot' ),
					__( 'Which enquiries are still waiting for an answer?', 'dealroot' ),
					__( 'What is our average deal this year?', 'dealroot' ),
					__( 'Why did we lose deals this year?', 'dealroot' ),
				),
				'fill'     => false,
			),
			array(
				'title'    => __( 'Lists and files', 'dealroot' ),
				'icon'     => 'dashicons-media-spreadsheet',
				'examples' => array(
					__( 'Show the open enquiries of this week', 'dealroot' ),
					__( 'Show the deals won this month', 'dealroot' ),
					__( 'Export the customers of last month as CSV', 'dealroot' ),
					__( 'Make a PDF report for last month', 'dealroot' ),
				),
				'fill'     => false,
			),
			array(
				'title'    => __( 'Change a lead', 'dealroot' ),
				'icon'     => 'dashicons-edit',
				'examples' => array(
					__( 'Move Meier to contacted', 'dealroot' ),
					__( 'Müller won, 1,500 euros', 'dealroot' ),
					__( 'Schmidt cancelled, too expensive', 'dealroot' ),
				),
				'fill'     => true,
			),
			array(
				'title'    => __( 'Reminders, notes and answers', 'dealroot' ),
				'icon'     => 'dashicons-clock',
				'examples' => array(
					__( 'Remind me of Schmidt on Friday at 10', 'dealroot' ),
					__( 'Note for Meier: wants white roses only', 'dealroot' ),
					__( 'Answer Mrs Schmidt that I will call back at 2 pm', 'dealroot' ),
				),
				'fill'     => true,
			),
			array(
				'title'    => __( 'A new lead from a call', 'dealroot' ),
				'icon'     => 'dashicons-phone',
				'examples' => array(
					__( 'Müller called about the roof, wants an estimate, about 2,000 euros', 'dealroot' ),
					__( 'Mrs Wagner called: wedding on 12 June, wants table flowers', 'dealroot' ),
				),
				'fill'     => true,
			),
		);

		/**
		 * Filters the groups of examples next to the questions about the leads.
		 *
		 * @param array[] $groups Each title, dashicon, examples and whether they only fill in the field.
		 */
		return (array) apply_filters( 'dealroot_ask_groups', $groups );
	}

	/**
	 * A question about the leads, in plain words.
	 *
	 * @param bool $own_screen Whether the panel fills a screen of its own, which has the title.
	 */
	public static function ask_panel( $own_screen = false ) {
		if ( ! Ai::enabled() ) {
			return;
		}

		$examples = array_keys( \Dealroot\Ai_Ask::examples() );
		$history  = \Dealroot\Ai_Ask::history();
		?>
		<section class="dealroot-ask<?php echo $own_screen ? ' dealroot-ask--screen' : ''; ?>" aria-labelledby="dealroot-ask-title" data-ask data-ask-history="<?php echo esc_attr( (string) wp_json_encode( $history ) ); ?>">
			<div class="dealroot-panel dealroot-ask__stage">
				<div class="dealroot-ask__top">
					<h2 id="dealroot-ask-title" class="screen-reader-text"><?php esc_html_e( 'Ask about your leads', 'dealroot' ); ?></h2>
					<button type="button" class="dealroot-button dealroot-button--small dealroot-ask__clear" data-ask-clear<?php echo $history ? '' : ' hidden'; ?>><?php esc_html_e( 'New conversation', 'dealroot' ); ?></button>
				</div>
				<div class="dealroot-chat" data-ask-thread role="log" aria-live="polite" aria-label="<?php esc_attr_e( 'Conversation with the assistant', 'dealroot' ); ?>">
					<div class="dealroot-chat__empty dealroot-ask__hello" data-ask-empty<?php echo $history ? ' hidden' : ''; ?>>
						<span class="dealroot-ask__mark dashicons dashicons-format-chat" aria-hidden="true"></span>
						<p class="dealroot-ask__hello-title"><?php esc_html_e( 'What would you like to know?', 'dealroot' ); ?></p>
						<p class="dealroot-ask__hello-text"><?php esc_html_e( 'Ask about your enquiries, customers and ads, or tell the assistant what to do. Type, or press the microphone and speak.', 'dealroot' ); ?></p>
					</div>
				</div>
				<p class="dealroot-ask__note" data-ask-note aria-live="polite"></p>
				<form class="dealroot-ask__form" data-ask-form>
					<label class="screen-reader-text" for="dealroot-ask-question"><?php esc_html_e( 'Your question', 'dealroot' ); ?></label>
					<input type="text" id="dealroot-ask-question" class="regular-text" maxlength="300" autocomplete="off" placeholder="<?php echo esc_attr( $examples[0] ); ?>" data-ask-question>
					<button type="button" class="dealroot-button dealroot-ask__voice" data-ask-voice hidden aria-pressed="false" title="<?php esc_attr_e( 'Ask by voice', 'dealroot' ); ?>">
						<span class="dashicons dashicons-microphone" aria-hidden="true"></span>
						<span class="dealroot-ask__stop" aria-hidden="true"></span>
						<span class="dealroot-ask__time" data-ask-voice-time></span>
						<span class="screen-reader-text" data-ask-voice-label><?php esc_html_e( 'Ask by voice', 'dealroot' ); ?></span>
					</button>
					<button type="submit" class="dealroot-button dealroot-button--primary"><?php esc_html_e( 'Ask', 'dealroot' ); ?></button>
				</form>
				<p class="dealroot-ask__left dealroot-muted" data-ask-left<?php echo '' === \Dealroot\Ai::fast_left() ? ' hidden' : ''; ?>><?php echo esc_html( \Dealroot\Ai::fast_left() ); ?></p>
			</div>
			<div class="dealroot-ask__ideas" aria-labelledby="dealroot-ask-try">
				<h2 id="dealroot-ask-try"><?php esc_html_e( 'Try asking or saying', 'dealroot' ); ?></h2>
				<ul class="dealroot-ask__groups">
					<?php foreach ( self::ask_groups( $examples ) as $group ) : ?>
						<li class="dealroot-ask__group">
							<p class="dealroot-ask__group-title"><span class="dashicons <?php echo esc_attr( $group['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $group['title'] ); ?></p>
							<?php if ( $group['fill'] ) : ?>
								<p class="dealroot-ask__group-note"><?php esc_html_e( 'Goes into the field, so you can put in the right name.', 'dealroot' ); ?></p>
							<?php endif; ?>
							<ul class="dealroot-ask__examples">
								<?php foreach ( $group['examples'] as $example ) : ?>
									<li><button type="button" class="dealroot-ask__example" data-ask-example="<?php echo $group['fill'] ? 'fill' : 'ask'; ?>"><span><?php echo esc_html( $example ); ?></span><span class="dashicons <?php echo $group['fill'] ? 'dashicons-edit' : 'dashicons-arrow-right-alt2'; ?>" aria-hidden="true"></span></button></li>
								<?php endforeach; ?>
							</ul>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</section>
		<?php
	}
}
