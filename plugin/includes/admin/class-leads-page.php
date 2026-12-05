<?php
/**
 * Leads screen.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Attribution;
use Dealroot\Kses;
use Dealroot\Leads;
use Dealroot\Reports;
use Dealroot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Filters, then the leads as a list or as a board with a column per status.
 */
class Leads_Page {

	const VIEW_META = 'dealroot_leads_view';

	/**
	 * Statuses that get a column on the board. Spam stays in the list.
	 */
	const BOARD = array( 'new', 'contacted', 'qualified', 'won', 'lost' );

	/**
	 * Cards per column on the board.
	 */
	const BOARD_LIMIT = 40;

	/**
	 * Days the won and lost deals stay on the board.
	 */
	const CLOSED_DAYS = 30;

	/**
	 * Remembers list or board when the view is switched.
	 */
	public static function remember_view() {
		// Only the links of the screen carry the nonce; a bookmark shows the view without saving it.
		if ( ! isset( $_GET['view'], $_GET[ Report_State::KEEP ] ) || ! current_user_can( Admin::capability() ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET[ Report_State::KEEP ] ) ), 'dealroot_keep_view' ) ) {
			return;
		}

		$view = sanitize_key( wp_unslash( $_GET['view'] ) );

		if ( in_array( $view, array( 'list', 'board' ), true ) ) {
			update_user_meta( get_current_user_id(), self::VIEW_META, $view );
		}
	}

	/**
	 * List or board.
	 *
	 * @return string
	 */
	public static function view() {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! in_array( $view, array( 'list', 'board' ), true ) ) {
			$view = (string) get_user_meta( get_current_user_id(), self::VIEW_META, true );
		}

		return 'board' === $view ? 'board' : 'list';
	}

	/**
	 * Page output.
	 *
	 * @param Leads_Table $table Prepared table.
	 */
	public function render( Leads_Table $table ) {
		$state   = Report_State::current();
		$filters = Leads_Table::filters();
		$view    = self::view();

		$export = array_filter(
			array_merge(
				Report_State::url_args(),
				self::extra_args(),
				array(
					'status'  => $filters['status'],
					'channel' => isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					's'       => $filters['search'],
					'action'  => 'dealroot_export',
				)
			),
			'strlen'
		);
		unset( $export['page'] );

		Shell::open(
			'leads',
			__( 'Leads', 'dealroot' ),
			array(
				'description' => __( 'Every enquiry with the way it found you. Update the status as you follow up, and enter the amount when you win the deal.', 'dealroot' ),
				'actions'     => \Dealroot\Inbox::button() . $this->export_menu( $export ) . Shell::button( __( 'Add lead', 'dealroot' ), Shell::url( Admin::PAGE, array( 'lead' => 'new' ) ), 'primary' ),
			)
		);

		$this->drilldown( $state );

		if ( ! empty( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lead deleted.', 'dealroot' ); ?></p></div>
			<?php
		endif;
		?>
		<form method="get" class="dealroot-leads">
			<?php foreach ( $this->hidden_args( $view ) as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>

			<?php
			$this->filters( $state, $filters, $view );
			$this->earlier( $filters, $view );

			if ( 'board' === $view ) {
				$this->board( $filters );
			} else {
				$table->prepare_items();
				$table->views();
				$table->display();
			}
			?>
		</form>
		<?php
		if ( 'list' === $view ) {
			$this->per_page( $table );
		}

		Shell::won_dialog();
		Shell::close();
	}

	/**
	 * Points out new leads from before the chosen period, which the list and the board leave out
	 * although the menu counts them, e.g. after choosing "Today" on the overview.
	 *
	 * @param array  $filters Current filters.
	 * @param string $view    list or board.
	 */
	private function earlier( array $filters, $view ) {
		if ( '' === (string) ( $filters['from'] ?? '' ) ) {
			return;
		}

		$earlier = Leads::query(
			array_merge(
				$filters,
				array(
					'status'   => 'new',
					'from'     => '',
					'to'       => $filters['from'],
					'per_page' => 1,
				)
			)
		)['total'];

		if ( ! $earlier ) {
			return;
		}

		$args = array_merge(
			Report_State::url_args(),
			self::extra_args(),
			array(
				'period' => 'all',
				'view'   => $view,
			)
		);

		if ( 'list' === $view ) {
			$args['status'] = 'new';
		}

		$url = add_query_arg( $args, admin_url( 'admin.php' ) );
		?>
		<p class="dealroot-leads__earlier">
			<?php
			/* translators: %s: number of leads */
			echo esc_html( sprintf( _n( '%s new lead from before this period is waiting for an answer.', '%s new leads from before this period are waiting for an answer.', $earlier, 'dealroot' ), number_format_i18n( $earlier ) ) );
			?>
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Show all periods', 'dealroot' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Values the form has to keep when it is sent.
	 *
	 * @param string $view list or board.
	 * @return array
	 */
	private function hidden_args( $view ) {
		$args = Report_State::url_args();
		unset( $args['period'] );

		$args['view'] = $view;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( 'list' === $view && isset( $_GET['status'] ) ) {
			$args['status'] = sanitize_key( wp_unslash( $_GET['status'] ) );
		}
		if ( isset( $_GET['value'] ) && 'missing' === $_GET['value'] ) {
			$args['value'] = 'missing';
		}
		// phpcs:enable

		return $args;
	}

	/**
	 * Filters of other plugins kept in the links of the page, e.g. the person in the team.
	 *
	 * @return array<string, string>
	 */
	private static function extra_args() {
		/**
		 * Filters the arguments the links of the lead list keep, for filters added with dealroot_lead_filter_fields.
		 *
		 * @param array<string, string> $args Arguments.
		 */
		return array_map( 'strval', (array) apply_filters( 'dealroot_lead_filter_args', array() ) );
	}

	/**
	 * Search, period, channel and the switch between list and board.
	 *
	 * @param array  $state   Report state.
	 * @param array  $filters Current filters.
	 * @param string $view    list or board.
	 */
	private function filters( array $state, array $filters, $view ) {
		$channel = null === $filters['channel'] ? '' : ( '' === $filters['channel'] ? 'none' : $filters['channel'] );
		$base    = array_merge( Report_State::url_args(), array_filter( array( 's' => $filters['search'] ), 'strlen' ), self::extra_args() );

		if ( '' !== $channel ) {
			$base['channel'] = $channel;
		}
		?>
		<div class="dealroot-filters">
			<div class="dealroot-search">
				<svg width="16" height="16" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 13l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
				<label class="screen-reader-text" for="dealroot-search"><?php esc_html_e( 'Search leads', 'dealroot' ); ?></label>
				<input type="search" id="dealroot-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search by name, email, phone or message', 'dealroot' ); ?>">
			</div>
			<button type="submit" class="screen-reader-text"><?php esc_html_e( 'Search', 'dealroot' ); ?></button>

			<label class="screen-reader-text" for="dealroot-period"><?php esc_html_e( 'Period', 'dealroot' ); ?></label>
			<select id="dealroot-period" name="period" data-dealroot-submit>
				<?php foreach ( Report_State::periods() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $state['period'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>

			<label class="screen-reader-text" for="dealroot-channel-filter"><?php esc_html_e( 'Filter by channel', 'dealroot' ); ?></label>
			<select name="channel" id="dealroot-channel-filter" data-dealroot-submit>
				<option value=""><?php esc_html_e( 'All channels', 'dealroot' ); ?></option>
				<?php foreach ( Attribution::channel_labels() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( '' === $key ? 'none' : $key ); ?>" <?php selected( $channel, '' === $key ? 'none' : $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
			/**
			 * Prints more filters next to the channel, e.g. a choice of the person in the team.
			 *
			 * @param array $filters Current filters.
			 */
			do_action( 'dealroot_lead_filter_fields', $filters );
			?>
			<button type="submit" class="button hide-if-js"><?php esc_html_e( 'Apply', 'dealroot' ); ?></button>

			<div class="dealroot-filters__end">
				<nav class="dealroot-segmented" aria-label="<?php esc_attr_e( 'View', 'dealroot' ); ?>">
					<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'view' => 'list' ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo 'list' === $view ? ' class="is-active" aria-current="true"' : ''; ?>>
						<svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M2 4h12M2 8h12M2 12h12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
						<?php esc_html_e( 'List', 'dealroot' ); ?>
					</a>
					<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'view' => 'board' ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo 'board' === $view ? ' class="is-active" aria-current="true"' : ''; ?>>
						<svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><rect x="1.5" y="2" width="3.6" height="12" rx="1" fill="currentColor"/><rect x="6.2" y="2" width="3.6" height="8" rx="1" fill="currentColor"/><rect x="10.9" y="2" width="3.6" height="10" rx="1" fill="currentColor"/></svg>
						<?php esc_html_e( 'Board', 'dealroot' ); ?>
					</a>
				</nav>
			</div>
		</div>
		<?php
	}

	/**
	 * Note about the drill-down from the report, with a way back to all leads.
	 *
	 * @param array $state Report state.
	 */
	private function drilldown( array $state ) {
		if ( null === $state['group_value'] ) {
			return;
		}

		$dimensions = Reports::dimensions();
		?>
		<p class="dealroot-drilldown">
			<span>
				<?php
				printf(
					/* translators: 1: dimension name, 2: value. */
					esc_html__( 'Showing leads where %1$s is “%2$s”.', 'dealroot' ),
					esc_html( $dimensions[ $state['dimension'] ] ),
					esc_html( Reports::label( $state['dimension'], $state['group_value'] ) )
				);
				?>
			</span>
			<a href="<?php echo esc_url( add_query_arg( Report_State::url_args( false ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Show all leads', 'dealroot' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Menu with the CSV export and the files for the ad platforms.
	 *
	 * @param array $export Arguments of the CSV export.
	 * @return string HTML.
	 */
	private function export_menu( array $export ) {
		ob_start();
		?>
		<div class="dealroot-menu" data-dealroot-menu>
			<button type="button" class="dealroot-button dealroot-menu__toggle" aria-expanded="false" aria-controls="dealroot-export-menu"><?php esc_html_e( 'Export', 'dealroot' ); ?></button>
			<div class="dealroot-menu__list" id="dealroot-export-menu" hidden>
				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( $export, admin_url( 'admin-post.php' ) ), 'dealroot_export' ) ); ?>"><?php esc_html_e( 'Leads as CSV', 'dealroot' ); ?></a>
				<a href="<?php echo esc_url( Report_Page::url( 'last_month' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Report as PDF', 'dealroot' ); ?></a>
				<span class="dealroot-menu__heading"><?php esc_html_e( 'Won deals for the ad platforms', 'dealroot' ); ?></span>
				<?php
				foreach ( array(
					'google_ads'    => 'Google Ads',
					'microsoft_ads' => 'Microsoft Advertising',
					'meta'          => 'Meta (Facebook, Instagram)',
				) as $format => $label ) :
					?>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dealroot_export&format=' . $format ), 'dealroot_export' ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
				<span class="dealroot-menu__hint"><?php esc_html_e( 'Won leads, ready to upload as offline conversions.', 'dealroot' ); ?></span>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * One column per status with the leads as cards.
	 *
	 * @param array $filters Current filters.
	 */
	private function board( array $filters ) {
		$labels   = Leads::status_labels();
		$currency = Settings::get( 'currency' );
		$base     = array_merge( Report_State::url_args(), self::extra_args(), array( 'view' => 'list' ) );
		?>
		<div class="dealroot-board" data-dealroot-board>
			<?php foreach ( self::BOARD as $status ) : ?>
				<?php
				// Won and lost deals pile up: without a period, the board shows those of the last weeks.
				$recent = in_array( $status, array( 'won', 'lost' ), true ) && '' === (string) ( $filters['from'] ?? '' ) && '' === (string) ( $filters['search'] ?? '' );
				$result = Leads::query(
					array_merge(
						$filters,
						array(
							'status'   => $status,
							'per_page' => self::BOARD_LIMIT,
							'closed'   => $recent ? gmdate( 'Y-m-d H:i:s', time() - self::CLOSED_DAYS * DAY_IN_SECONDS ) : '',
						)
					)
				);
				$older  = $recent ? Leads::query(
					array_merge(
						$filters,
						array(
							'status'   => $status,
							'per_page' => 1,
						)
					)
				)['total'] - $result['total'] : 0;
				?>
				<section class="dealroot-board__column dealroot-status--<?php echo esc_attr( $status ); ?>" data-status="<?php echo esc_attr( $status ); ?>" aria-labelledby="dealroot-board-<?php echo esc_attr( $status ); ?>">
					<header class="dealroot-board__head">
						<span class="dealroot-status dealroot-status--<?php echo esc_attr( $status ); ?>" id="dealroot-board-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $labels[ $status ] ); ?></span>
						<span class="dealroot-board__count" data-dealroot-count><?php echo esc_html( number_format_i18n( $result['total'] ) ); ?></span>
					</header>
					<ol class="dealroot-board__list">
						<?php foreach ( $result['items'] as $lead ) : ?>
							<?php $this->ticket( $lead, $labels, $currency ); ?>
						<?php endforeach; ?>
					</ol>
					<?php if ( $recent ) : ?>
						<?php /* translators: %s: number of days */ ?>
						<p class="dealroot-board__note"><?php echo esc_html( sprintf( __( 'Closed in the last %s days', 'dealroot' ), number_format_i18n( self::CLOSED_DAYS ) ) ); ?></p>
					<?php endif; ?>
					<?php if ( $older > 0 ) : ?>
						<a class="dealroot-board__more" href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'status' => $status ) ), admin_url( 'admin.php' ) ) ); ?>">
							<?php
							/* translators: %s: number of leads */
							echo esc_html( sprintf( _n( '%s earlier one in the list', '%s earlier ones in the list', $older, 'dealroot' ), number_format_i18n( $older ) ) );
							?>
						</a>
					<?php elseif ( $result['total'] > count( $result['items'] ) ) : ?>
						<a class="dealroot-board__more" href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'status' => $status ) ), admin_url( 'admin.php' ) ) ); ?>">
							<?php
							/* translators: %s: number of leads */
							echo esc_html( sprintf( __( 'Show all %s in the list', 'dealroot' ), number_format_i18n( $result['total'] ) ) );
							?>
						</a>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
		$spam = Leads::query(
			array_merge(
				$filters,
				array(
					'status'   => 'spam',
					'per_page' => 1,
				)
			)
		)['total'];

		if ( $spam > 0 ) :
			?>
			<p class="dealroot-board__spam">
				<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'status' => 'spam' ) ), admin_url( 'admin.php' ) ) ); ?>">
					<?php
					/* translators: %s: number of leads */
					echo esc_html( sprintf( _n( '%s enquiry was put into spam – show it', '%s enquiries were put into spam – show them', $spam, 'dealroot' ), number_format_i18n( $spam ) ) );
					?>
				</a>
			</p>
			<?php
		endif;
	}

	/**
	 * One card on the board.
	 *
	 * @param object $lead     Lead.
	 * @param array  $labels   Status labels.
	 * @param string $currency Default currency.
	 */
	private function ticket( $lead, array $labels, $currency ) {
		$name = Lead_View::title( $lead );
		?>
		<li class="dealroot-ticket" draggable="true" data-lead="<?php echo (int) $lead->id; ?>">
			<div class="dealroot-ticket__top">
				<a class="dealroot-ticket__name" draggable="false" href="<?php echo esc_url( Shell::url( Admin::PAGE, array( 'lead' => (int) $lead->id ) ) ); ?>"><?php echo esc_html( $name ); ?></a>
				<span class="dealroot-ticket__value dealroot-value" data-lead="<?php echo (int) $lead->id; ?>"><?php echo null === $lead->value ? '' : esc_html( Format::money( (float) $lead->value, $lead->currency ) ); ?></span>
			</div>
			<?php if ( '' !== (string) ( $lead->ai_summary ?? '' ) && 'spam' !== $lead->status ) : ?>
				<p class="dealroot-ticket__summary"><?php echo esc_html( $lead->ai_summary ); ?></p>
			<?php endif; ?>
			<div class="dealroot-ticket__meta">
				<span class="dealroot-channel dealroot-channel--<?php echo esc_attr( '' !== $lead->channel ? $lead->channel : 'none' ); ?>"><?php echo esc_html( Attribution::channel_label( $lead->channel ) ); ?></span>
				<?php if ( '' !== $lead->form_name ) : ?>
					<span><?php echo esc_html( $lead->form_name ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $lead->unread ) ) : ?>
					<span class="dealroot-unread"><?php esc_html_e( 'New message', 'dealroot' ); ?></span>
				<?php endif; ?>
				<?php echo wp_kses( Leads_Table::badges( $lead ), Kses::screen() ); ?>
			</div>
			<div class="dealroot-ticket__foot">
				<time class="dealroot-ticket__time" datetime="<?php echo esc_attr( gmdate( 'c', strtotime( $lead->created_at . ' UTC' ) ) ); ?>">
					<?php
					/* translators: %s: human-readable time difference. */
					echo esc_html( sprintf( __( '%s ago', 'dealroot' ), human_time_diff( strtotime( $lead->created_at . ' UTC' ) ) ) );
					?>
				</time>
				<?php
				echo wp_kses( Leads_Table::status_select( $lead, $labels, $currency ), Kses::screen() );
				?>
			</div>
		</li>
		<?php
	}

	/**
	 * How many leads a page of the list shows, saved like the WordPress screen options.
	 *
	 * @param Leads_Table $table Table.
	 */
	private function per_page( Leads_Table $table ) {
		$current = (int) get_user_option( 'dealroot_per_page' );
		$current = $current > 0 ? $current : 20;
		$choices = array_unique( array( 20, 50, 100, 200, $current ) );
		sort( $choices );

		if ( $table->get_pagination_arg( 'total_items' ) <= 20 && 20 === $current ) {
			return;
		}
		?>
		<form method="post" class="dealroot-perpage">
			<input type="hidden" name="wp_screen_options[option]" value="dealroot_per_page">
			<?php wp_nonce_field( 'screen-options-nonce', 'screenoptionnonce', false ); ?>
			<label for="dealroot-per-page"><?php esc_html_e( 'Leads per page', 'dealroot' ); ?></label>
			<select id="dealroot-per-page" name="wp_screen_options[value]" data-dealroot-submit>
				<?php foreach ( $choices as $choice ) : ?>
					<option value="<?php echo (int) $choice; ?>" <?php selected( $current, $choice ); ?>><?php echo esc_html( number_format_i18n( $choice ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button hide-if-js"><?php esc_html_e( 'Apply', 'dealroot' ); ?></button>
		</form>
		<?php
	}
}
