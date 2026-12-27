<?php
/**
 * Overview screen.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Attribution;
use Dealroot\Events;
use Dealroot\Form_Stats;
use Dealroot\Geo;
use Dealroot\Health;
use Dealroot\Insights;
use Dealroot\Kses;
use Dealroot\Leads;
use Dealroot\Live;
use Dealroot\Pages;
use Dealroot\Reports;
use Dealroot\Settings;
use Dealroot\Site_Icons;
use Dealroot\Sources;
use Dealroot\Visits;

defined( 'ABSPATH' ) || exit;

/**
 * Key figures, what needs an answer, the pipeline and where the leads come from.
 */
class Overview_Page {

	/**
	 * Rows per page of the report.
	 */
	const PER_PAGE = 10;

	/**
	 * Most rows the report shows.
	 */
	const MAX_ROWS = 250;

	/**
	 * Things to do shown at once; the others stay one click away.
	 */
	const ATTENTION = 3;

	/**
	 * Page output.
	 */
	public function render() {
		$state     = Report_State::current();
		$has_leads = Leads::query(
			array(
				'status'   => 'any',
				'per_page' => 1,
			)
		)['total'] > 0;
		// Visits are counted from the first one on, so the report fills before any form is sent.
		$has_data = $has_leads || Visits::has_data() || Events::has_data();

		Shell::open(
			'overview',
			__( 'Overview', 'dealroot' ),
			array(
				'description' => __( 'Where your enquiries come from and how many of them become customers.', 'dealroot' ),
				'actions'     => self::live_link() . ( $has_data ? $this->period_picker( $state ) : '' ) . Shell::button( __( 'Add lead', 'dealroot' ), Shell::url( Admin::PAGE, array( 'lead' => 'new' ) ), 'primary' ),
			)
		);

		if ( ! $has_data ) {
			$this->issues_panel();
			\Dealroot\History_Import::panel();
			( new Onboarding() )->render();
			Shell::close();
			return;
		}

		$breakdown = Reports::breakdown( $state['period'], $state['dimension'], $state['model'] );

		/**
		 * Filters the totals above the report, e.g. to add the advertising costs of the period.
		 *
		 * @param array  $totals    Totals: leads, won, revenue, profit, clicks, visits, cost.
		 * @param string $period    Period key.
		 * @param string $dimension Dimension of the report.
		 */
		$totals = (array) apply_filters( 'dealroot_report_totals', Reports::totals( $breakdown ), $state['period'], $state['dimension'] );
		$totals = array_merge( Reports::empty_row(), $totals );

		$forms = $this->form_rows( $state );

		$this->kpis( $totals, $state );

		// Before the first lead: the visits by source, the forms visitors started, and the first
		// steps until they are done or hidden.
		if ( ! $has_leads ) {
			\Dealroot\History_Import::panel();
			$this->report( $breakdown, $state );
			$this->map( $state );
			$this->issues_panel();
			if ( $forms ) {
				$this->forms( $forms );
			}
			( new Onboarding() )->render( true );
			Shell::close();
			return;
		}

		// What needs doing now comes first, then where the enquiries come from.
		$this->attention();
		\Dealroot\History_Import::panel();
		\Dealroot\Outcome_Check::panel();

		/**
		 * Fires at the top of the overview, below what needs attention, e.g. the time away.
		 *
		 * @param array $state Period and report settings.
		 */
		do_action( 'dealroot_overview_top', $state );

		// The report gets the full width, so the columns with costs fit next to the others.
		$this->report( $breakdown, $state );
		// The short answers side by side in rows of cards, the question to the assistant below.
		?>
		<div class="dealroot-overview__cards">
			<?php
			/**
			 * Fires among the cards of the overview, below the report.
			 *
			 * @param array $state Period and report settings.
			 */
			do_action( 'dealroot_overview_main', $state );

			$this->searches( $state );
			$this->insights();
			$this->funnel( $state );
			$this->impact();
			if ( ! $forms ) {
				$this->latest();
			}
			?>
		</div>
		<?php
		// The advice of the assistant and of the numbers, as tabs instead of one long page.
		ob_start();
		Ai_View::topics_panel( $state['period'] );

		/**
		 * Fires below the report of the overview, among the advice.
		 *
		 * @param array $state Period and report settings.
		 */
		do_action( 'dealroot_overview_after_report', $state );

		Ai_View::ideas_panel();
		$advice = trim( (string) ob_get_clean() );

		if ( '' !== $advice ) {
			?>
			<div class="dealroot-advice" data-advice aria-label="<?php esc_attr_e( 'Advice', 'dealroot' ); ?>">
				<?php echo wp_kses( $advice, Kses::screen() ); ?>
			</div>
			<?php
		}

		$this->map( $state );

		if ( $forms ) {
			?>
			<div class="dealroot-overview__grid">
				<div class="dealroot-overview__main">
					<?php $this->forms( $forms ); ?>
				</div>
				<div class="dealroot-overview__side">
					<?php $this->latest(); ?>
				</div>
			</div>
			<?php
		}

		// How the business compares with similar ones, at the end: it changes once a week.
		\Dealroot\Benchmarks::panel();

		Shell::close();
	}

	/**
	 * Where visitors and leads are, as points on a map: the size shows the visits, the colour
	 * whether leads or sales came from there. The map draws itself from the outlines in
	 * assets/data, without any map service.
	 *
	 * @param array $state Report state.
	 */
	private function map( array $state ) {
		$places = Reports::places( $state['period'] );

		if ( ! $places ) {
			return;
		}

		$list   = array_merge( Report_State::url_args( false ), array( 'page' => Admin::LEADS_PAGE ) );
		$points = array();
		$cities = false;

		foreach ( $places as $place ) {
			$city      = '' !== $place['city'];
			$cities    = $cities || $city;
			$dimension = $city ? 'city' : 'country';

			$points[] = array(
				'c'    => $place['country'],
				'name' => $city ? $place['city'] : Geo::country_name( $place['country'] ),
				'area' => $city ? Geo::country_name( $place['country'] ) : '',
				'lat'  => $place['lat'],
				'lon'  => $place['lon'],
				'v'    => $place['visits'],
				'l'    => $place['leads'],
				'w'    => $place['won'],
				'url'  => $place['leads'] > 0 ? add_query_arg(
					array_merge(
						$list,
						array(
							'dim'         => $dimension,
							'group_value' => rawurlencode( $city ? $place['city'] : $place['country'] ),
						)
					),
					admin_url( 'admin.php' )
				) : '',
			);
		}

		usort(
			$points,
			static function ( $a, $b ) {
				return ( $b['v'] + $b['l'] ) <=> ( $a['v'] + $a['l'] );
			}
		);
		?>
		<section class="dealroot-panel dealroot-map" aria-labelledby="dealroot-map-title">
			<div class="dealroot-section__head">
				<div>
					<h2 id="dealroot-map-title"><?php esc_html_e( 'Where your visitors are', 'dealroot' ); ?></h2>
					<p class="dealroot-muted"><?php esc_html_e( 'The bigger the point, the more visits. Click a place to see its leads. Drag the map, and zoom with + and −.', 'dealroot' ); ?></p>
				</div>
				<nav class="dealroot-segmented dealroot-segmented--small dealroot-map__zoom" aria-label="<?php esc_attr_e( 'Map area', 'dealroot' ); ?>" hidden>
					<button type="button" class="is-active" aria-pressed="true" data-zoom="main"><?php esc_html_e( 'Most visitors', 'dealroot' ); ?></button>
					<button type="button" aria-pressed="false" data-zoom="world"><?php esc_html_e( 'World', 'dealroot' ); ?></button>
				</nav>
			</div>
			<div class="dealroot-map__body">
				<div class="dealroot-map__canvas" data-dealroot-map="<?php echo esc_attr( (string) wp_json_encode( $points ) ); ?>">
					<p class="dealroot-muted"><?php esc_html_e( 'Loading the map…', 'dealroot' ); ?></p>
				</div>
				<div class="dealroot-map__side">
					<h3><?php esc_html_e( 'Top places', 'dealroot' ); ?></h3>
					<ol class="dealroot-map__list"></ol>
					<ul class="dealroot-map__legend">
						<li><span class="dealroot-map__dot"></span><?php esc_html_e( 'Visits only', 'dealroot' ); ?></li>
						<li><span class="dealroot-map__dot is-lead"></span><?php esc_html_e( 'Leads', 'dealroot' ); ?></li>
						<li><span class="dealroot-map__dot is-won"></span><?php esc_html_e( 'Sales', 'dealroot' ); ?></li>
					</ul>
				</div>
			</div>
			<?php if ( ! $cities && ! Settings::get( 'geo_cities' ) && current_user_can( 'manage_options' ) ) : ?>
				<p class="dealroot-map__hint">
					<?php
					printf(
						/* translators: %s: link to the settings */
						esc_html__( 'Countries come from the time zone of the browser. %s to see the cities of your visitors.', 'dealroot' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SETTINGS_PAGE . '#dealroot-section-tracking' ) ) . '">' . esc_html__( 'Turn on cities', 'dealroot' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Link to the live view while visitors are on the site.
	 *
	 * @return string HTML.
	 */
	private static function live_link() {
		$count = Live::count();

		if ( ! $count ) {
			return '';
		}

		return '<a class="dealroot-live-link" href="' . esc_url( Shell::url( Live_Page::PAGE ) ) . '"><span class="dealroot-live__pulse" aria-hidden="true"></span>' . esc_html(
			sprintf(
				/* translators: %s: number of visitors */
				__( '%s on the site now', 'dealroot' ),
				number_format_i18n( $count )
			)
		) . '</a>';
	}

	/**
	 * Choice of the period, kept for the next visit.
	 *
	 * @param array $state Report state.
	 * @return string HTML.
	 */
	private function period_picker( array $state ) {
		$base = Report_State::url_args( false );

		ob_start();
		?>
		<form method="get" class="dealroot-period">
			<?php foreach ( array( 'page', 'dim', 'model', Report_State::KEEP ) as $key ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $base[ $key ] ); ?>">
			<?php endforeach; ?>
			<label class="screen-reader-text" for="dealroot-period"><?php esc_html_e( 'Period', 'dealroot' ); ?></label>
			<select id="dealroot-period" name="period" data-dealroot-submit>
				<?php foreach ( Report_State::periods() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $state['period'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button hide-if-js"><?php esc_html_e( 'Apply', 'dealroot' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Key figures of the period.
	 *
	 * @param array $totals Totals.
	 * @param array $state  Report state.
	 */
	private function kpis( array $totals, array $state ) {
		$visits     = Reports::total_visits( $state['period'] );
		$clicks     = (int) ( $totals['clicks']['_total'] ?? 0 );
		$has_cost   = array_sum( $totals['cost'] ) > 0;
		$has_profit = null !== Reports::default_margin() && array_sum( $totals['revenue'] ) > 0;
		$response   = Reports::response_time( $state['period'] );
		$more       = array();

		$detail = array();
		foreach ( Events::types() as $type => $label ) {
			if ( ! empty( $totals['clicks'][ $type ] ) ) {
				$detail[] = $label . ' ' . number_format_i18n( $totals['clicks'][ $type ] );
			}
		}
		?>
		<div class="dealroot-kpis">
			<div class="dealroot-kpi">
				<span class="dealroot-kpi__label"><?php esc_html_e( 'Leads', 'dealroot' ); ?></span>
				<span class="dealroot-kpi__value"><?php echo esc_html( number_format_i18n( $totals['leads'] ) ); ?></span>
				<?php $this->change( $totals['leads'], $state['period'] ); ?>
			</div>

			<div class="dealroot-kpi">
				<span class="dealroot-kpi__label"><?php esc_html_e( 'Won', 'dealroot' ); ?></span>
				<span class="dealroot-kpi__value"><?php echo esc_html( number_format_i18n( $totals['won'] ) ); ?></span>
				<span class="dealroot-kpi__meta">
					<?php
					/* translators: %s: share such as 18% */
					echo esc_html( sprintf( __( '%s of the leads', 'dealroot' ), Format::percent( $totals['won'], $totals['leads'] ) ) );
					?>
				</span>
			</div>

			<div class="dealroot-kpi">
				<span class="dealroot-kpi__label"><?php esc_html_e( 'Revenue', 'dealroot' ); ?></span>
				<span class="dealroot-kpi__value dealroot-kpi__value--money<?php echo array_sum( $totals['revenue'] ) > 0 ? ' dealroot-marked' : ''; ?>"><?php echo esc_html( Format::money_list( $totals['revenue'] ) ); ?></span>
				<?php if ( $totals['won'] > 0 && '—' !== Format::per( $totals['revenue'], $totals['won'] ) ) : ?>
					<span class="dealroot-kpi__meta">
						<?php
						/* translators: %s: amount, e.g. 4.200,00 € */
						echo esc_html( sprintf( __( '%s per deal on average', 'dealroot' ), Format::per( $totals['revenue'], $totals['won'] ) ) );
						?>
					</span>
				<?php endif; ?>
			</div>

			<?php if ( $has_cost ) : ?>
				<?php $ad_revenue = self::ad_revenue( $state ); ?>
				<div class="dealroot-kpi" title="<?php esc_attr_e( 'What the customers who came through an ad bought for, divided by what the ads cost', 'dealroot' ); ?>">
					<span class="dealroot-kpi__label"><?php esc_html_e( 'Return on ad spend', 'dealroot' ); ?></span>
					<span class="dealroot-kpi__value"><?php echo esc_html( Format::roas( $ad_revenue, $totals['cost'] ) ); ?></span>
					<span class="dealroot-kpi__meta">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: ad costs, 2: revenue from customers who came through an ad, amounts such as 1.250,00 € */
								__( 'Ads cost %1$s and brought %2$s', 'dealroot' ),
								Format::money_list( $totals['cost'] ),
								array_sum( $ad_revenue ) > 0 ? Format::money_list( $ad_revenue ) : Format::money( 0, (string) key( array_filter( $totals['cost'] ) ) )
							)
						);

						$since         = Reports::tracking_since();
						list( $start ) = Reports::range( $state['period'] );

						if ( '' !== $since && ( '' === $start || \Dealroot\Clock::from_gmt( $start, 'Y-m-d' ) < $since ) ) {
							/* translators: %s: date */
							echo ' · ' . esc_html( sprintf( __( 'since %s, when Dealroot started', 'dealroot' ), \Dealroot\Clock::date( get_option( 'date_format' ), (int) strtotime( $since . ' 12:00:00' ) ) ) );
						}
						?>
					</span>
				</div>
			<?php elseif ( $visits >= $totals['leads'] && $visits > 0 ) : ?>
				<div class="dealroot-kpi" title="<?php esc_attr_e( 'Leads per visit', 'dealroot' ); ?>">
					<span class="dealroot-kpi__label"><?php esc_html_e( 'Conversion rate', 'dealroot' ); ?></span>
					<span class="dealroot-kpi__value"><?php echo esc_html( Format::percent( $totals['leads'], $visits ) ); ?></span>
					<span class="dealroot-kpi__meta">
						<?php
						/* translators: %s: number of visits */
						echo esc_html( sprintf( _n( 'of %s visit', 'of %s visits', $visits, 'dealroot' ), number_format_i18n( $visits ) ) );
						?>
					</span>
				</div>
			<?php else : ?>
				<div class="dealroot-kpi">
					<span class="dealroot-kpi__label"><?php esc_html_e( 'Calls and chats', 'dealroot' ); ?></span>
					<span class="dealroot-kpi__value"><?php echo esc_html( number_format_i18n( $clicks ) ); ?></span>
					<?php if ( $detail ) : ?>
						<span class="dealroot-kpi__meta"><?php echo esc_html( implode( ', ', $detail ) ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( null !== $response ) : ?>
				<div class="dealroot-kpi" title="<?php esc_attr_e( 'Median time from the enquiry until its status was first changed', 'dealroot' ); ?>">
					<span class="dealroot-kpi__label"><?php esc_html_e( 'Response time', 'dealroot' ); ?></span>
					<span class="dealroot-kpi__value"><?php echo esc_html( Format::duration( $response ) ); ?></span>
					<span class="dealroot-kpi__meta"><?php esc_html_e( 'until the first reply, median', 'dealroot' ); ?></span>
				</div>
			<?php endif; ?>

			<?php
			if ( $visits && ( $has_cost || $visits < $totals['leads'] ) ) {
				$more[ __( 'Visits', 'dealroot' ) ] = number_format_i18n( $visits );
			}
			if ( $has_cost || ( $visits >= $totals['leads'] && $visits > 0 ) ) {
				$more[ __( 'Calls and chats', 'dealroot' ) ] = number_format_i18n( $clicks );
			}
			$hints = array();
			if ( $has_cost ) {
				$spent = Format::money_list( $totals['cost'] );
				$cpl   = Format::per( $totals['cost'], $totals['leads'] );
				$cpc   = Format::per( $totals['cost'], $totals['won'] );

				$more[ __( 'Cost per lead', 'dealroot' ) ]  = $cpl;
				$hints[ __( 'Cost per lead', 'dealroot' ) ] = array(
					'rows'   => array(
						array( __( 'Ad costs', 'dealroot' ), $spent ),
						array( '÷ ' . __( 'Enquiries', 'dealroot' ), number_format_i18n( $totals['leads'] ) ),
					),
					'result' => array( '= ' . __( 'Cost per lead', 'dealroot' ), $cpl ),
					'note'   => __( 'What one enquiry cost, whether it became a customer or not.', 'dealroot' ),
				);

				$more[ __( 'Cost per customer', 'dealroot' ) ]  = $cpc;
				$hints[ __( 'Cost per customer', 'dealroot' ) ] = array(
					'rows'   => array(
						array( __( 'Ad costs', 'dealroot' ), $spent ),
						array( '÷ ' . __( 'Customers', 'dealroot' ), number_format_i18n( $totals['won'] ) ),
					),
					'result' => array( '= ' . __( 'Cost per customer', 'dealroot' ), $cpc ),
					/* translators: %s: share such as 68% */
					'note'   => sprintf( __( 'What one buyer cost. %s of the enquiries became customers.', 'dealroot' ), Format::percent( $totals['won'], $totals['leads'] ) ),
				);
			}
			if ( $has_profit ) {
				$profit = Format::money_list( $totals['profit'] );

				$more[ __( 'Gross profit', 'dealroot' ) ]  = $profit;
				$hints[ __( 'Gross profit', 'dealroot' ) ] = array(
					'rows'   => array(
						array( __( 'Revenue', 'dealroot' ), Format::money_list( $totals['revenue'] ) ),
					),
					'result' => array( '= ' . __( 'Gross profit', 'dealroot' ), $profit ),
					'note'   => __( 'What is left of the revenue after the cost of the goods or the work, by your margins.', 'dealroot' ),
				);
				if ( $has_cost ) {
					$poas = Format::roas( $totals['profit'], $totals['cost'] );

					$more[ __( 'Profit on ad spend', 'dealroot' ) ]  = $poas;
					$hints[ __( 'Profit on ad spend', 'dealroot' ) ] = array(
						'rows'   => array(
							array( __( 'Gross profit', 'dealroot' ), $profit ),
							array( '÷ ' . __( 'Ad costs', 'dealroot' ), $spent ),
						),
						'result' => array( '= ' . __( 'Profit on ad spend', 'dealroot' ), $poas ),
						'note'   => __( 'Below 1× the ads cost more than they earn.', 'dealroot' ),
					);
				}
			}
			$more = array_filter(
				$more,
				static function ( $value ) {
					return '—' !== $value;
				}
			);
			?>
			<?php if ( $more ) : ?>
				<dl class="dealroot-kpis__more">
					<?php foreach ( $more as $label => $value ) : ?>
						<div>
							<dt>
								<?php echo esc_html( $label ); ?>
								<?php if ( isset( $hints[ $label ] ) ) : ?>
									<?php $hint_id = 'dealroot-hint-' . sanitize_title( $label ); ?>
									<span class="dealroot-hint">
										<button type="button" class="dealroot-hint__mark" aria-describedby="<?php echo esc_attr( $hint_id ); ?>">
											<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="7.25" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M6.2 6.1a1.85 1.85 0 0 1 3.6.55c0 1.25-1.8 1.55-1.8 2.65" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><circle cx="8" cy="11.6" r="0.95" fill="currentColor"/></svg>
											<span class="screen-reader-text"><?php esc_html_e( 'What does this mean?', 'dealroot' ); ?></span>
										</button>
										<span class="dealroot-hint__card" id="<?php echo esc_attr( $hint_id ); ?>" role="tooltip">
											<strong class="dealroot-hint__title"><?php echo esc_html( $label ); ?></strong>
											<?php foreach ( $hints[ $label ]['rows'] as $row ) : ?>
												<span class="dealroot-hint__row"><span><?php echo esc_html( $row[0] ); ?></span><b><?php echo esc_html( $row[1] ); ?></b></span>
											<?php endforeach; ?>
											<span class="dealroot-hint__row dealroot-hint__row--result"><span><?php echo esc_html( $hints[ $label ]['result'][0] ); ?></span><b><?php echo esc_html( $hints[ $label ]['result'][1] ); ?></b></span>
											<span class="dealroot-hint__note"><?php echo esc_html( $hints[ $label ]['note'] ); ?></span>
										</span>
									</span>
								<?php endif; ?>
							</dt>
							<dd><?php echo esc_html( $value ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Leads compared with the period before.
	 *
	 * @param int    $leads  Leads in the period.
	 * @param string $period Period key.
	 */
	private function change( $leads, $period ) {
		list( $from, $to ) = Reports::previous_range( $period );

		if ( '' === $from ) {
			return;
		}

		$before = Leads::query(
			array(
				'from'     => $from,
				'to'       => $to,
				'per_page' => 1,
			)
		)['total'];

		if ( $before < 1 ) {
			return;
		}

		$change = (int) round( ( $leads - $before ) / $before * 100 );
		$diff   = $leads - $before;

		// A single day has few leads: the difference says more than a percentage.
		if ( in_array( $period, array( 'today', 'yesterday' ), true ) ) {
			$class = $diff > 0 ? 'is-up' : ( $diff < 0 ? 'is-down' : 'is-flat' );

			if ( 'today' === $period ) {
				/* translators: %s: number of leads */
				$text = $diff > 0 ? sprintf( _n( '%s more than yesterday by this time', '%s more than yesterday by this time', $diff, 'dealroot' ), number_format_i18n( $diff ) ) : ( $diff < 0 ? sprintf( /* translators: %s: number of leads */ _n( '%s fewer than yesterday by this time', '%s fewer than yesterday by this time', -$diff, 'dealroot' ), number_format_i18n( -$diff ) ) : __( 'As many as yesterday by this time', 'dealroot' ) );
			} else {
				/* translators: %s: number of leads */
				$text = $diff > 0 ? sprintf( _n( '%s more than the day before', '%s more than the day before', $diff, 'dealroot' ), number_format_i18n( $diff ) ) : ( $diff < 0 ? sprintf( /* translators: %s: number of leads */ _n( '%s fewer than the day before', '%s fewer than the day before', -$diff, 'dealroot' ), number_format_i18n( -$diff ) ) : __( 'As many as the day before', 'dealroot' ) );
			}
		} elseif ( $change > 0 ) {
			$class = 'is-up';
			/* translators: %s: change such as 12% */
			$text = sprintf( __( '%s more than the period before', 'dealroot' ), number_format_i18n( $change ) . '%' );
		} elseif ( $change < 0 ) {
			$class = 'is-down';
			/* translators: %s: change such as 12% */
			$text = sprintf( __( '%s fewer than the period before', 'dealroot' ), number_format_i18n( abs( $change ) ) . '%' );
		} else {
			$class = 'is-flat';
			$text  = __( 'As many as the period before', 'dealroot' );
		}
		?>
		<span class="dealroot-kpi__meta">
			<span class="dealroot-delta <?php echo esc_attr( $class ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: number of leads */ _n( '%s lead in the period before', '%s leads in the period before', $before, 'dealroot' ), number_format_i18n( $before ) ) ); ?>"><?php echo esc_html( $text ); ?></span>
		</span>
		<?php
	}

	/**
	 * Things that need an answer or a fix.
	 *
	 * @return array[] Each with tone, title, text, url, action and an optional count.
	 */
	public static function attention_items() {
		$items = array();

		foreach ( Health::issues() as $issue ) {
			$items[] = array(
				'tone'   => 'critical' === $issue['severity'] ? 'alert' : 'warning',
				'title'  => $issue['label'],
				'text'   => $issue['description'],
				'url'    => $issue['url'],
				'action' => $issue['action'] ?? __( 'Open settings', 'dealroot' ),
			);
		}

		$new     = Leads::status_counts()['new'];
		$waiting = $new ? Leads::query(
			array(
				'status'   => 'new',
				'to'       => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'per_page' => 1,
			)
		)['total'] : 0;

		if ( $new > 0 ) {
			$items[] = array(
				'tone'   => $waiting ? 'alert' : 'info',
				'count'  => $new,
				/* translators: %s: number of leads */
				'title'  => sprintf( _n( '%s new lead to answer', '%s new leads to answer', $new, 'dealroot' ), number_format_i18n( $new ) ),
				'text'   => $waiting
					/* translators: %s: number of leads */
					? sprintf( _n( '%s of them has been waiting for more than a day.', '%s of them have been waiting for more than a day.', $waiting, 'dealroot' ), number_format_i18n( $waiting ) )
					: __( 'All from the last 24 hours. A quick reply wins more deals.', 'dealroot' ),
				// Counted over all time, so the list opens without the period chosen for the reports.
				'url'    => Shell::url(
					Admin::LEADS_PAGE,
					array(
						'status' => 'new',
						'period' => 'all',
					)
				),
				'action' => __( 'Open', 'dealroot' ),
			);
		}

		$no_value = Leads::query(
			array(
				'status'   => 'won',
				'no_value' => true,
				'per_page' => 1,
			)
		)['total'];

		if ( $no_value > 0 ) {
			$items[] = array(
				'tone'   => 'warning',
				'count'  => $no_value,
				/* translators: %s: number of deals */
				'title'  => sprintf( _n( '%s won deal without an amount', '%s won deals without an amount', $no_value, 'dealroot' ), number_format_i18n( $no_value ) ),
				'text'   => __( 'Add the amounts so that revenue and the return on ad spend are right.', 'dealroot' ),
				'url'    => Shell::url(
					Admin::LEADS_PAGE,
					array(
						'status' => 'won',
						'value'  => 'missing',
						'period' => 'all',
					)
				),
				'action' => __( 'Add amounts', 'dealroot' ),
			);
		}

		/**
		 * Filters the list of things that need attention on the overview.
		 *
		 * @param array[] $items Each with tone (alert, warning, info), title, text, url, action and an optional count.
		 */
		return (array) apply_filters( 'dealroot_attention_items', $items );
	}

	/**
	 * Things that need attention.
	 */
	private function attention() {
		$items = self::attention_items();
		?>
		<section class="dealroot-panel dealroot-attention-panel<?php echo $items ? '' : ' is-calm'; ?>" aria-labelledby="dealroot-attention-title">
			<h2 id="dealroot-attention-title"><?php esc_html_e( 'What to do now', 'dealroot' ); ?></h2>
			<?php if ( ! $items ) : ?>
				<p class="dealroot-calm">
					<span class="dealroot-attention__mark" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 20 20"><path d="M5 10.5l3.2 3L15 6.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</span>
					<span>
						<strong><?php esc_html_e( 'All caught up', 'dealroot' ); ?></strong>
						<span><?php esc_html_e( 'Every lead has an answer and tracking works.', 'dealroot' ); ?></span>
					</span>
				</p>
			<?php else : ?>
				<ul class="dealroot-attention">
					<?php foreach ( array_slice( $items, 0, self::ATTENTION ) as $item ) : ?>
						<?php $this->attention_item( (array) $item ); ?>
					<?php endforeach; ?>
				</ul>
				<?php if ( count( $items ) > self::ATTENTION ) : ?>
					<details class="dealroot-attention__more">
						<?php /* translators: %s: number of items */ ?>
						<summary><?php echo esc_html( sprintf( _n( '%s more', '%s more', count( $items ) - self::ATTENTION, 'dealroot' ), number_format_i18n( count( $items ) - self::ATTENTION ) ) ); ?></summary>
						<ul class="dealroot-attention">
							<?php foreach ( array_slice( $items, self::ATTENTION ) as $item ) : ?>
								<?php $this->attention_item( (array) $item ); ?>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * What Dealroot did in the last 30 days.
	 */
	private function impact() {
		$items = \Dealroot\Impact::items();

		if ( ! $items ) {
			return;
		}
		?>
		<section class="dealroot-panel dealroot-impact" aria-labelledby="dealroot-impact-title">
			<h2 id="dealroot-impact-title"><?php esc_html_e( 'What Dealroot did in the last 30 days', 'dealroot' ); ?></h2>
			<ul class="dealroot-impact__list">
				<?php foreach ( $items as $item ) : ?>
					<li data-impact="<?php echo esc_attr( $item['key'] ); ?>"><?php echo esc_html( $item['text'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * What people typed into Google before they came, with the leads and sales of each search.
	 * The same as the "Search query" tab of the report, kept in sight on the overview.
	 *
	 * @param array $state Period and model of the screen.
	 */
	private function searches( array $state ) {
		$rows = Reports::breakdown( $state['period'], 'search', $state['model'] );
		$rows = array_filter(
			$rows,
			static function ( $row, $term ) {
				return '' !== (string) $term && $row['leads'] > 0;
			},
			ARRAY_FILTER_USE_BOTH
		);

		uasort(
			$rows,
			static function ( $a, $b ) {
				return array( $b['won'], $b['leads'] ) <=> array( $a['won'], $a['leads'] );
			}
		);

		$rows = array_slice( $rows, 0, 8, true );
		$list = array_merge( Report_State::url_args( false ), array( 'page' => Admin::LEADS_PAGE ) );
		$all  = add_query_arg( array_merge( Report_State::url_args( false ), array( 'dim' => 'search' ) ), admin_url( 'admin.php?page=' . Admin::PAGE ) ) . '#dealroot-report-title';
		?>
		<section class="dealroot-panel dealroot-searches" aria-labelledby="dealroot-searches-title">
			<div class="dealroot-insights__head">
				<h2 id="dealroot-searches-title"><?php esc_html_e( 'What they searched for in Google', 'dealroot' ); ?></h2>
				<?php if ( $rows ) : ?>
					<a class="dealroot-muted" href="<?php echo esc_url( $all ); ?>"><?php esc_html_e( 'All searches', 'dealroot' ); ?></a>
				<?php endif; ?>
			</div>
			<?php if ( $rows ) : ?>
				<table class="dealroot-searches__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Search query', 'dealroot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Leads', 'dealroot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Won', 'dealroot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Revenue', 'dealroot' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $term => $row ) : ?>
							<tr>
								<?php
								$link = add_query_arg(
									array_merge(
										$list,
										array(
											'dim'         => 'search',
											'group_value' => rawurlencode( (string) $term ),
										)
									),
									admin_url( 'admin.php' )
								);
								?>
								<th scope="row">
									<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( (string) $term ); ?></a>
								</th>
								<td><?php echo esc_html( number_format_i18n( $row['leads'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $row['won'] ) ); ?></td>
								<td><?php echo esc_html( array_sum( $row['revenue'] ) > 0 ? Format::money_list( $row['revenue'] ) : '—' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p class="dealroot-muted">
					<?php esc_html_e( 'No searches known in this period yet. They come from the keyword in your ad links, from Google Ads with Dealroot Pro (a day after the click) and from Search Console for searches without an ad (about two days later).', 'dealroot' ); ?>
				</p>
				<?php if ( ! \Dealroot\Search_Console::ready() ) : ?>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::SETTINGS_PAGE ) . '#dealroot-section-search' ); ?>"><?php esc_html_e( 'Connect Search Console', 'dealroot' ); ?></a></p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * What the customers who came through an ad bought for in the period, by the attribution
	 * model of the screen. Return on ad spend is worked out from this, not from all revenue: a
	 * customer who typed in the address was not bought by an ad.
	 *
	 * @param array $state Period and model of the screen.
	 * @return array<string, float> Currency => amount.
	 */
	private static function ad_revenue( array $state ) {
		$revenue = array();

		foreach ( Reports::breakdown( $state['period'], 'channel', $state['model'] ) as $channel => $row ) {
			if ( ! in_array( (string) $channel, Sources::PAID_CHANNELS, true ) ) {
				continue;
			}

			foreach ( $row['revenue'] as $currency => $amount ) {
				$revenue[ $currency ] = ( $revenue[ $currency ] ?? 0 ) + $amount;
			}
		}

		return $revenue;
	}

	/**
	 * The last seven days in a few sentences, compared with the seven before.
	 */
	private function insights() {
		$items = Insights::week( false );
		$coach = \Dealroot\Ai_Coach::current( \Dealroot\Ai::user_language(), 0, $items );

		if ( ! $items ) {
			return;
		}
		?>
		<section class="dealroot-panel dealroot-insights" aria-labelledby="dealroot-insights-title">
			<div class="dealroot-insights__head">
				<h2 id="dealroot-insights-title"><?php esc_html_e( 'Your week in short', 'dealroot' ); ?></h2>
				<span class="dealroot-muted"><?php esc_html_e( 'Last 7 days compared with the 7 before', 'dealroot' ); ?></span>
			</div>
			<?php if ( $coach ) : ?>
				<div class="dealroot-coach">
					<p class="dealroot-coach__advice"><?php echo esc_html( $coach['advice'] ); ?></p>
					<?php if ( '' !== $coach['focus'] ) : ?>
						<p class="dealroot-coach__focus"><span><?php esc_html_e( 'Worth doing next', 'dealroot' ); ?></span> <?php echo esc_html( $coach['focus'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<ul class="dealroot-insights__list">
				<?php foreach ( $items as $item ) : ?>
					<li class="is-<?php echo esc_attr( $item['tone'] ); ?>" data-insight="<?php echo esc_attr( $item['key'] ); ?>">
						<?php if ( '' !== $item['url'] ) : ?>
							<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['text'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $item['text'] ); ?>
						<?php endif; ?>
						<?php
						if ( 'form' === $item['key'] ) {
							list( $from, $to ) = Reports::range( '7d' );
							$forms             = (array) Form_Stats::report( $from, $to, 50 );
							self::form_numbers( $forms, Form_Stats::fields( $from, $to, array_keys( $forms ) ), $from );
						}
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * One thing that needs attention.
	 *
	 * @param array $item Item.
	 */
	private function attention_item( array $item ) {
		$tone = in_array( $item['tone'] ?? '', array( 'alert', 'warning', 'info' ), true ) ? $item['tone'] : 'info';
		?>
		<li>
			<span class="dealroot-attention__mark dealroot-attention__mark--<?php echo esc_attr( $tone ); ?>" aria-hidden="true">
				<?php if ( isset( $item['count'] ) ) : ?>
					<?php echo esc_html( number_format_i18n( (int) $item['count'] ) ); ?>
				<?php else : ?>
					<svg width="18" height="18" viewBox="0 0 20 20"><path d="M10 5.5v5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><circle cx="10" cy="14.6" r="1.3" fill="currentColor"/></svg>
				<?php endif; ?>
			</span>
			<span>
				<span class="dealroot-attention__title"><?php echo esc_html( (string) ( $item['title'] ?? '' ) ); ?></span>
				<?php if ( ! empty( $item['text'] ) ) : ?>
					<span class="dealroot-attention__text"><?php echo esc_html( (string) $item['text'] ); ?></span>
				<?php endif; ?>
			</span>
			<?php if ( ! empty( $item['url'] ) ) : ?>
				<?php echo wp_kses( Shell::button( (string) ( $item['action'] ?? __( 'Open', 'dealroot' ) ), (string) $item['url'], 'secondary', array( 'class' => 'dealroot-button--small' ) ), Kses::screen() ); ?>
			<?php else : ?>
				<span></span>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * Problems before the first lead, when the overview has nothing else to show.
	 */
	private function issues_panel() {
		$issues = Health::issues();

		if ( ! $issues ) {
			return;
		}
		?>
		<section class="dealroot-panel">
			<ul class="dealroot-attention">
				<?php
				foreach ( $issues as $issue ) {
					$this->attention_item(
						array(
							'tone'   => 'critical' === $issue['severity'] ? 'alert' : 'warning',
							'title'  => $issue['label'],
							'text'   => $issue['description'],
							'url'    => $issue['url'],
							'action' => $issue['action'] ?? __( 'Open settings', 'dealroot' ),
						)
					);
				}
				?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Leads of the period by status.
	 *
	 * @param array $state Report state.
	 */
	private function funnel( array $state ) {
		list( $from, $to ) = Reports::range( $state['period'] );

		$counts = Leads::status_counts(
			array(
				'from' => $from,
				'to'   => $to,
			)
		);
		$total  = array_sum( $counts ) - $counts['spam'];
		$labels = Leads::status_labels();
		?>
		<section class="dealroot-panel" aria-labelledby="dealroot-funnel-title">
			<h2 id="dealroot-funnel-title"><?php esc_html_e( 'Pipeline', 'dealroot' ); ?></h2>
			<ul class="dealroot-funnel">
				<?php foreach ( array( 'new', 'contacted', 'qualified', 'won', 'lost' ) as $status ) : ?>
					<?php $share = $total ? round( $counts[ $status ] / $total * 100, 1 ) : 0; ?>
					<li class="dealroot-status--<?php echo esc_attr( $status ); ?>">
						<a href="<?php echo esc_url( Shell::url( Admin::LEADS_PAGE, array( 'status' => $status ) ) ); ?>"><?php echo esc_html( $labels[ $status ] ); ?></a>
						<span class="dealroot-funnel__track"><span class="dealroot-funnel__fill<?php echo $counts[ $status ] ? '' : ' is-empty'; ?>" style="--dr-share: <?php echo esc_attr( (string) $share ); ?>%"></span></span>
						<span class="dealroot-funnel__count"><?php echo esc_html( number_format_i18n( $counts[ $status ] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="dealroot-funnel__foot">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of leads */
						_n( '%s lead in this period.', '%s leads in this period.', $total, 'dealroot' ),
						number_format_i18n( $total )
					)
				);

				if ( $counts['spam'] > 0 ) {
					echo ' <a href="' . esc_url( Shell::url( Admin::LEADS_PAGE, array( 'status' => 'spam' ) ) ) . '">' . esc_html(
						sprintf(
							/* translators: %s: number of submissions */
							_n( '%s more marked as spam', '%s more marked as spam', $counts['spam'], 'dealroot' ),
							number_format_i18n( $counts['spam'] )
						)
					) . '</a>';
				}
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * The most recent leads.
	 */
	private function latest() {
		$latest = Leads::query( array( 'per_page' => 6 ) )['items'];

		if ( ! $latest ) {
			return;
		}

		$labels = Leads::status_labels();
		?>
		<section class="dealroot-panel" aria-labelledby="dealroot-latest-title">
			<h2 id="dealroot-latest-title">
				<?php esc_html_e( 'Latest leads', 'dealroot' ); ?>
				<a class="dealroot-button dealroot-button--quiet dealroot-button--small" href="<?php echo esc_url( Shell::url( Admin::LEADS_PAGE ) ); ?>"><?php esc_html_e( 'All leads', 'dealroot' ); ?></a>
			</h2>
			<ul class="dealroot-people">
				<?php foreach ( $latest as $lead ) : ?>
					<?php $name = Lead_View::title( $lead ); ?>
					<li>
						<a href="<?php echo esc_url( Shell::url( Admin::PAGE, array( 'lead' => (int) $lead->id ) ) ); ?>">
							<?php echo wp_kses( Shell::avatar( $name ), Kses::screen() ); ?>
							<span>
								<span class="dealroot-people__name"><?php echo esc_html( $name ); ?></span>
								<span class="dealroot-people__meta">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: channel such as "Organic search", 2: time such as "2 hours" */
											__( '%1$s, %2$s ago', 'dealroot' ),
											Attribution::channel_label( $lead->channel ),
											human_time_diff( strtotime( $lead->created_at . ' UTC' ) )
										)
									);
									?>
								</span>
							</span>
							<span class="dealroot-status dealroot-status--<?php echo esc_attr( $lead->status ); ?>"><?php echo esc_html( $labels[ $lead->status ] ?? $lead->status ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Leads and sales by channel, source, campaign, landing page or form.
	 *
	 * @param array $breakdown Rows.
	 * @param array $state     Report state.
	 */
	private function report( array $breakdown, array $state ) {
		$base       = Report_State::url_args( false );
		$dimensions = Reports::dimensions();
		?>
		<section class="dealroot-panel dealroot-report" aria-labelledby="dealroot-report-title">
			<div class="dealroot-section__head">
				<h2 id="dealroot-report-title"><?php esc_html_e( 'Where your leads come from', 'dealroot' ); ?></h2>
				<div class="dealroot-report__controls">
					<nav class="dealroot-segmented" aria-label="<?php esc_attr_e( 'Group by', 'dealroot' ); ?>">
						<?php foreach ( $dimensions as $key => $label ) : ?>
							<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'dim' => $key ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo $key === $state['dimension'] ? ' class="is-active" aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
					</nav>
					<?php if ( in_array( $state['dimension'], array( 'channel', 'source', 'campaign' ), true ) ) : ?>
						<nav class="dealroot-segmented dealroot-segmented--small" aria-label="<?php esc_attr_e( 'Attribution', 'dealroot' ); ?>">
							<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'model' => 'first' ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo 'first' === $state['model'] ? ' class="is-active" aria-current="true"' : ''; ?> data-hint="<?php esc_attr_e( 'Credit the way the visitor first found you', 'dealroot' ); ?>"><?php esc_html_e( 'How they first came', 'dealroot' ); ?></a>
							<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'model' => 'last' ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo 'last' === $state['model'] ? ' class="is-active" aria-current="true"' : ''; ?> data-hint="<?php esc_attr_e( 'Credit the visit right before the enquiry', 'dealroot' ); ?>"><?php esc_html_e( 'Just before writing', 'dealroot' ); ?></a>
							<a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'model' => 'shared' ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo 'shared' === $state['model'] ? ' class="is-active" aria-current="true"' : ''; ?> data-hint="<?php esc_attr_e( 'Half of each lead to the way the visitor first came, half to the visit before writing', 'dealroot' ); ?>"><?php esc_html_e( 'Both, half each', 'dealroot' ); ?></a>
						</nav>
						<?php if ( 'channel' === $state['dimension'] ) : ?>
							<?php
							$paths   = self::path_models();
							$current = $paths[ $state['model'] ] ?? null;
							?>
							<details class="dealroot-models<?php echo $current ? ' is-active' : ''; ?>">
								<summary><?php echo esc_html( $current ? $current['label'] : __( 'Every visit', 'dealroot' ) ); ?></summary>
								<ul>
									<?php foreach ( $paths as $key => $path ) : ?>
										<li><a href="<?php echo esc_url( add_query_arg( array_merge( $base, array( 'model' => $key ) ), admin_url( 'admin.php' ) ) ); ?>"<?php echo $key === $state['model'] ? ' aria-current="true"' : ''; ?>><strong><?php echo esc_html( $path['label'] ); ?></strong><span><?php echo esc_html( $path['hint'] ); ?></span></a></li>
									<?php endforeach; ?>
								</ul>
							</details>
						<?php endif; ?>
					<?php endif; ?>
					<a class="dealroot-button dealroot-button--small" href="<?php echo esc_url( Report_Page::url( 'all' === $state['period'] ? 'last_month' : $state['period'] ) ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-media-document" aria-hidden="true"></span><?php esc_html_e( 'PDF report', 'dealroot' ); ?></a>
				</div>
			</div>
			<?php if ( in_array( $state['dimension'], array( 'channel', 'source', 'campaign' ), true ) ) : ?>
				<p class="dealroot-report__how">
					<?php
					echo esc_html(
						array(
							'first'       => __( 'Each lead counts for the way it first found you, e.g. the ad clicked two weeks ago, also when the person came back later by typing your address.', 'dealroot' ),
							'last'        => __( 'Each lead counts for the visit right before it wrote, e.g. a typed address, also when an ad brought the person the first time.', 'dealroot' ),
							'shared'      => __( 'Each lead counts half for the way it first found you and half for the visit right before it wrote, so the ad that brought someone and the search that brought them back both get credit.', 'dealroot' ),
							'path'        => __( 'Each lead is shared equally among the channels of all its visits with a campaign or from another website, up to the last seven, e.g. a third each for an ad, a search and a newsletter. Under source and campaign, it counts half for the first and half for the last.', 'dealroot' ),
							'time_decay'  => __( 'Each lead is shared among the channels of all its visits; a visit counts half as much for every week it lies before the enquiry, so the ad that brought someone back yesterday counts more than the one a month ago. Under source and campaign, it counts half for the first and half for the last.', 'dealroot' ),
							'position'    => __( 'Each lead counts 40% for the way it first found you, 40% for the visit right before it wrote and 20% shared among the visits in between. Under source and campaign, it counts half for the first and half for the last.', 'dealroot' ),
							'data_driven' => __( 'Each lead is shared among the channels of its visits by how much each channel makes the difference: Dealroot compares the visits of the enquiries that became customers with those that did not, and takes each channel out to see how many sales would be lost (a Markov chain). Under source and campaign, it counts half for the first and half for the last.', 'dealroot' ),
						)[ $state['model'] ]
					);
					?>
					<?php if ( 'data_driven' === $state['model'] && 'channel' === $state['dimension'] && Reports::$data_driven_fallback ) : ?>
						<?php
						/* translators: %d: number of won deals, e.g. 10 */
						echo ' ' . esc_html( sprintf( __( 'This period has fewer than %d won deals with their visits, so for now it counts 40%% first, 40%% last and 20%% in between. Mark won and lost leads to make it learn.', 'dealroot' ), Reports::DATA_DRIVEN_MIN ) );
						?>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php $this->breakdown( $breakdown, $state ); ?>
		</section>
		<?php
	}

	/**
	 * Models that share a lead among all its visits, with their names and a short explanation.
	 *
	 * @return array<string, array{label: string, hint: string}>
	 */
	private static function path_models() {
		return array(
			'path'        => array(
				'label' => __( 'Every visit, equally', 'dealroot' ),
				'hint'  => __( 'An equal share for each visit', 'dealroot' ),
			),
			'time_decay'  => array(
				'label' => __( 'Recent visits count more', 'dealroot' ),
				'hint'  => __( 'Half as much for each week before the enquiry', 'dealroot' ),
			),
			'position'    => array(
				'label' => __( 'First and last count most', 'dealroot' ),
				'hint'  => __( '40% first, 40% last, 20% in between', 'dealroot' ),
			),
			'data_driven' => array(
				'label' => __( 'Data-driven', 'dealroot' ),
				'hint'  => __( 'By what made the difference between won and lost', 'dealroot' ),
			),
		);
	}

	/**
	 * Breakdown table.
	 *
	 * @param array $breakdown Rows.
	 * @param array $state     Report state.
	 */
	private function breakdown( array $breakdown, array $state ) {
		if ( ! $breakdown ) {
			echo '<p class="dealroot-empty">' . esc_html__( 'No leads or contact clicks in this period.', 'dealroot' ) . '</p>';
			return;
		}

		$dimensions = Reports::dimensions();
		$max        = max( 1, max( wp_list_pluck( $breakdown, 'leads' ) ) );
		$has_clicks = (bool) array_filter(
			$breakdown,
			static function ( $row ) {
				return ! empty( $row['clicks']['_total'] );
			}
		);
		$has_visits = 'form' !== $state['dimension'] && array_sum( wp_list_pluck( $breakdown, 'visits' ) ) > 0;
		$has_cost   = (bool) array_filter(
			$breakdown,
			static function ( $row ) {
				return array_sum( $row['cost'] ) > 0;
			}
		);
		$has_profit = null !== Reports::default_margin() && (bool) array_filter(
			$breakdown,
			static function ( $row ) {
				return ! empty( $row['profit'] );
			}
		);
		$list       = array_merge( Report_State::url_args( false ), array( 'page' => Admin::LEADS_PAGE ) );
		$is_source  = 'source' === $state['dimension'];
		$total      = count( $breakdown );
		$breakdown  = array_slice( $breakdown, 0, self::MAX_ROWS, true );
		$index      = 0;
		$columns    = 5 + ( $has_visits ? 2 : 0 ) + ( $has_profit ? 1 : 0 ) + ( $has_cost ? ( $has_profit ? 4 : 3 ) : 0 ) + ( $has_clicks ? 1 : 0 );

		// Campaigns first; visits and leads without one follow, by the channel they came through.
		$groups = array( 'named' => $breakdown );

		if ( 'campaign' === $state['dimension'] ) {
			$groups = array(
				'named' => array(),
				'none'  => array(),
			);

			foreach ( $breakdown as $key => $row ) {
				$group                    = str_starts_with( (string) $key, '~' ) ? 'none' : 'named';
				$groups[ $group ][ $key ] = $row;
			}
		}
		?>
		<div class="dealroot-table-scroll">
			<table class="dealroot-table dealroot-breakdown"<?php echo count( $groups['named'] ) > self::PER_PAGE ? ' data-dealroot-paged="' . esc_attr( (string) self::PER_PAGE ) . '"' : ''; ?>>
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html( $dimensions[ $state['dimension'] ] ); ?></th>
						<?php if ( $has_visits ) : ?>
							<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Visits to your site in the period, also those that sent nothing', 'dealroot' ); ?>"><?php esc_html_e( 'Visits', 'dealroot' ); ?></span></th>
						<?php endif; ?>
						<th scope="col" class="dealroot-breakdown__bar-col"><?php esc_html_e( 'Leads', 'dealroot' ); ?></th>
						<?php if ( $has_visits ) : ?>
							<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'The share of the visits that sent an enquiry. Point at a number to see how many of how many.', 'dealroot' ); ?>"><?php esc_html_e( 'Conversion rate', 'dealroot' ); ?></span></th>
						<?php endif; ?>
						<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Leads that became customers', 'dealroot' ); ?>"><?php esc_html_e( 'Won', 'dealroot' ); ?></span></th>
						<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'The share of the leads that became customers. Point at a number to see how many of how many.', 'dealroot' ); ?>"><?php esc_html_e( 'Win rate', 'dealroot' ); ?></span></th>
						<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Value of the deals won from these leads', 'dealroot' ); ?>"><?php esc_html_e( 'Revenue', 'dealroot' ); ?></span></th>
						<?php if ( $has_profit ) : ?>
							<th scope="col" class="num"><?php esc_html_e( 'Gross profit', 'dealroot' ); ?></th>
						<?php endif; ?>
						<?php if ( $has_cost ) : ?>
							<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'What the ads cost in the period, as the ad platforms report it', 'dealroot' ); ?>"><?php esc_html_e( 'Ad spend', 'dealroot' ); ?></span></th>
							<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Ad spend divided by the leads', 'dealroot' ); ?>"><?php esc_html_e( 'Cost per lead', 'dealroot' ); ?></span></th>
							<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Revenue from won deals for each 1 spent on ads: 3× means 3 back for each 1 spent.', 'dealroot' ); ?>"><?php esc_html_e( 'Return on ads', 'dealroot' ); ?></span></th>
							<?php if ( $has_profit ) : ?>
								<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Profit on ad spend: gross profit from won deals divided by ad spend', 'dealroot' ); ?>"><?php esc_html_e( 'Profit on ads', 'dealroot' ); ?></span></th>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( $has_clicks ) : ?>
							<th scope="col" class="num"><span class="dealroot-tip" tabindex="0" data-hint="<?php esc_attr_e( 'Clicks on your phone number, WhatsApp, email address or map: people who got in touch without a form', 'dealroot' ); ?>"><?php esc_html_e( 'Calls and chats', 'dealroot' ); ?></span></th>
						<?php endif; ?>
					</tr>
				</thead>
				<?php foreach ( $groups as $group => $rows ) : ?>
					<?php
					if ( ! $rows ) {
						continue;
					}
					?>
				<tbody<?php echo 'none' === $group ? ' class="dealroot-breakdown__rest"' : ''; ?>>
					<?php if ( 'none' === $group ) : ?>
						<tr class="dealroot-breakdown__group">
							<th scope="rowgroup" colspan="<?php echo (int) $columns; ?>">
								<?php esc_html_e( 'Without a campaign', 'dealroot' ); ?>
								<span><?php esc_html_e( 'Visits and leads whose link named no campaign, by the channel they came through', 'dealroot' ); ?></span>
							</th>
						</tr>
					<?php endif; ?>
					<?php foreach ( $rows as $key => $row ) : ?>
						<?php
						$label = 'none' === $group
							? ( '~' !== (string) $key ? Attribution::channel_label( substr( (string) $key, 1 ) ) : __( 'Channel not known', 'dealroot' ) )
							: Reports::label( $state['dimension'], (string) $key );
						$link  = add_query_arg( array_merge( $list, array( 'group_value' => rawurlencode( (string) $key ) ) ), admin_url( 'admin.php' ) );
						$name  = esc_html( $label );

						if ( 'channel' === $state['dimension'] ) {
							$hint = Attribution::channel_hints()[ (string) $key ] ?? '';
							$name = '<span class="dealroot-channel dealroot-channel--' . esc_attr( '' !== (string) $key ? (string) $key : 'none' ) . '"' . ( '' !== $hint ? ' data-hint="' . esc_attr( $hint ) . '"' : '' ) . '>' . $name . '</span>';
						}

						if ( $row['leads'] > 0 ) {
							$name = '<a href="' . esc_url( $link ) . '" title="' . esc_attr__( 'Show these leads', 'dealroot' ) . '">' . $name . '</a>';
						}
						?>
						<tr>
							<td class="dealroot-breakdown__label">
								<?php if ( $is_source ) : ?>
									<?php $this->source_cell( (string) $key, $name, $row, $index >= self::PER_PAGE ); ?>
								<?php elseif ( 'landing' === $state['dimension'] && '' !== Pages::title( (string) $key ) ) : ?>
									<span class="dealroot-source__text">
										<span class="dealroot-source__name"><?php echo $row['leads'] > 0 ? '<a href="' . esc_url( $link ) . '" title="' . esc_attr__( 'Show these leads', 'dealroot' ) . '">' . esc_html( Pages::title( (string) $key ) ) . '</a>' : esc_html( Pages::title( (string) $key ) ); ?></span>
										<span class="dealroot-source__kind"><?php echo esc_html( (string) $key ); ?></span>
									</span>
								<?php else : ?>
									<?php echo wp_kses( $name, Kses::screen() ); ?>
								<?php endif; ?>
							</td>
							<?php if ( $has_visits ) : ?>
								<td class="num"><?php echo wp_kses( self::visits_cell( $row ), Kses::screen() ); ?></td>
							<?php endif; ?>
							<td class="dealroot-breakdown__bar-col">
								<span class="dealroot-bar<?php echo $row['leads'] ? '' : ' is-empty'; ?>" style="--dealroot-bar: <?php echo esc_attr( (string) round( $row['leads'] / $max * 100 ) ); ?>%"></span>
								<span class="dealroot-bar__value"><?php echo esc_html( Format::count( $row['leads'] ) ); ?></span>
							</td>
							<?php if ( $has_visits ) : ?>
								<?php if ( $row['visits'] >= $row['leads'] && $row['visits'] > 0 ) : ?>
									<?php /* translators: 1: number of leads, 2: number of visits */ ?>
									<td class="num" title="<?php echo esc_attr( sprintf( __( '%1$s of %2$s visits sent an enquiry', 'dealroot' ), number_format_i18n( $row['leads'] ), number_format_i18n( $row['visits'] ) ) ); ?>"><?php echo esc_html( Format::percent( $row['leads'], $row['visits'] ) ); ?></td>
								<?php else : ?>
									<td class="num">—</td>
								<?php endif; ?>
							<?php endif; ?>
							<td class="num"><?php echo esc_html( Format::count( $row['won'] ) ); ?></td>
							<?php /* translators: 1: number of customers, 2: number of leads */ ?>
							<td class="num"<?php echo $row['leads'] ? ' title="' . esc_attr( sprintf( __( '%1$s of %2$s leads became customers', 'dealroot' ), number_format_i18n( $row['won'] ), number_format_i18n( $row['leads'] ) ) ) . '"' : ''; ?>><?php echo esc_html( Format::percent( $row['won'], $row['leads'] ) ); ?></td>
							<td class="num"><span<?php echo array_sum( $row['revenue'] ) > 0 ? ' class="dealroot-underline"' : ''; ?>><?php echo esc_html( Format::money_list( $row['revenue'] ) ); ?></span></td>
							<?php if ( $has_profit ) : ?>
								<td class="num"><?php echo esc_html( Format::money_list( $row['profit'] ) ); ?></td>
							<?php endif; ?>
							<?php if ( $has_cost ) : ?>
								<td class="num"><?php echo esc_html( Format::money_list( $row['cost'] ) ); ?></td>
								<td class="num"><?php echo esc_html( Format::per( $row['cost'], $row['leads'] ) ); ?></td>
								<td class="num"><?php echo esc_html( array_sum( $row['cost'] ) > 0 ? Format::roas( $row['revenue'], $row['cost'] ) : '—' ); ?></td>
								<?php if ( $has_profit ) : ?>
									<td class="num"><?php echo esc_html( array_sum( $row['cost'] ) > 0 ? Format::roas( $row['profit'], $row['cost'] ) : '—' ); ?></td>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( $has_clicks ) : ?>
								<td class="num"><?php echo esc_html( empty( $row['clicks']['_total'] ) ? '—' : number_format_i18n( $row['clicks']['_total'] ) ); ?></td>
							<?php endif; ?>
						</tr>
						<?php ++$index; ?>
					<?php endforeach; ?>
				</tbody>
				<?php endforeach; ?>
			</table>
		</div>
		<?php
		$unnamed = 'campaign' === $state['dimension'] && array_filter(
			$breakdown,
			static function ( $row ) {
				return ! $row['visits'] && ! empty( $row['ad_clicks'] );
			}
		);

		if ( $unnamed ) :
			?>
			<p class="dealroot-report__how dealroot-report__tip">
				<?php esc_html_e( 'Visits count per campaign only when the link of the ad names the campaign. In Google Ads, add this under Admin → Account settings → Tracking → Final URL suffix:', 'dealroot' ); ?>
				<code>utm_source=google&amp;utm_medium=cpc&amp;utm_campaign={campaignid}</code>
				<?php esc_html_e( 'Dealroot shows the name of the campaign for its ID. For Meta ads, use utm_campaign={{campaign.name}} in the URL parameters of the ad.', 'dealroot' ); ?>
			</p>
			<?php
		endif;

		foreach ( self::notes( $state ) as $note ) {
			echo '<p class="dealroot-report__how dealroot-report__note">' . esc_html( $note ) . '</p>';
		}

		$offer = $is_source && ! Site_Icons::enabled() && current_user_can( 'manage_options' ) && array_filter( array_map( array( Sources::class, 'domain' ), array_map( 'strval', array_keys( $breakdown ) ) ) );

		if ( ! $offer && $total <= self::PER_PAGE ) {
			return;
		}
		?>
		<div class="dealroot-report__bottom">
			<?php if ( $offer ) : ?>
				<form class="dealroot-icons-offer" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-dealroot-icons-offer>
					<input type="hidden" name="action" value="dealroot_site_icons">
					<?php wp_nonce_field( 'dealroot_site_icons' ); ?>
					<button type="submit" class="dealroot-button dealroot-button--quiet dealroot-button--small"><?php esc_html_e( 'Show website icons', 'dealroot' ); ?></button>
					<span><?php esc_html_e( 'Your server loads each icon once from the website itself. Nothing about you or your visitors is sent.', 'dealroot' ); ?></span>
				</form>
			<?php endif; ?>
			<?php if ( $total > self::MAX_ROWS ) : ?>
				<p class="dealroot-report__foot">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of rows shown, 2: number of all rows */
							__( '%1$s of %2$s rows are listed: those with the most leads and visits.', 'dealroot' ),
							number_format_i18n( self::MAX_ROWS ),
							number_format_i18n( $total )
						)
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( count( $breakdown ) > self::PER_PAGE ) : ?>
				<nav class="dealroot-pager" data-dealroot-pager aria-label="<?php esc_attr_e( 'Pages of the report', 'dealroot' ); ?>" hidden></nav>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Name of a source with its icon and what kind of source it is.
	 *
	 * @param string $key  Source.
	 * @param string $name Escaped name, linked to its leads.
	 * @param array  $row  Report row.
	 * @param bool   $lazy Whether the icon is loaded when the row is shown.
	 */
	private function source_cell( $key, $name, array $row, $lazy ) {
		$spellings = array_values( array_unique( array_filter( (array) ( $row['spellings'] ?? array() ), 'strlen' ) ) );
		$kind      = Sources::kind( $key );
		$title     = '';

		// The values as they were recorded, when the name shown is different.
		$paid = Sources::split( $key );

		if ( $spellings && array( $paid ? $paid[0] : $key ) !== $spellings && 'direct' !== $kind ) {
			/* translators: %s: recorded values such as "ig, instagram" */
			$title = sprintf( __( 'Recorded as %s', 'dealroot' ), implode( ', ', $spellings ) );
		}

		if ( 'direct' === $kind ) {
			$title = __( 'Visits without a referring website or campaign parameters: a typed address, a bookmark, or a link in an app or email program that hides where it came from. Ad clicks also end up here when the ad links have no UTM parameters and the click ID is lost.', 'dealroot' );
		}
		?>
		<span class="dealroot-source"<?php echo '' !== $title ? ' title="' . esc_attr( $title ) . '"' : ''; ?>>
			<?php echo wp_kses( Shell::source_icon( $key, $lazy ), Kses::screen() ); ?>
			<span class="dealroot-source__text">
				<span class="dealroot-source__name"><?php echo wp_kses( $name, Kses::screen() ); ?></span>
				<span class="dealroot-source__kind"><?php echo esc_html( Sources::kind_label( $kind ) ); ?></span>
			</span>
		</span>
		<?php
	}

	/**
	 * Form analytics of the period, when they are recorded.
	 *
	 * @param array $state Report state.
	 * @return array Rows by form name.
	 */
	private function form_rows( array $state ) {
		if ( ! Settings::get( 'form_stats' ) ) {
			return array();
		}

		list( $from, $to ) = Reports::range( $state['period'] );

		return (array) Form_Stats::report( $from, $to );
	}

	/**
	 * How visitors fill in the forms: started, sent and the field where they give up.
	 *
	 * @param array $forms Rows by form name.
	 */
	private function forms( array $forms ) {
		?>
		<section class="dealroot-panel dealroot-forms" aria-labelledby="dealroot-forms-title">
			<div class="dealroot-section__head">
				<div>
					<h2 id="dealroot-forms-title"><?php esc_html_e( 'Forms', 'dealroot' ); ?></h2>
					<p class="dealroot-muted"><?php echo esc_html( trim( __( 'Visitors who started a form in this period, how many sent it, and the field they were at when they gave up.', 'dealroot' ) . ' ' . self::counting_since( Reports::range( Report_State::current()['period'] )[0] ) ) ); ?></p>
				</div>
			</div>
			<div class="dealroot-table-scroll">
				<table class="dealroot-table dealroot-forms__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Form', 'dealroot' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Started', 'dealroot' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Sent', 'dealroot' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Completion rate', 'dealroot' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Most often left at', 'dealroot' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $forms as $name => $form ) : ?>
							<tr>
								<td class="dealroot-breakdown__label"><?php echo esc_html( (string) $name ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $form['starts'] ) ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $form['sent'] ) ); ?></td>
								<td class="num"><?php echo esc_html( Format::percent( $form['sent'], $form['starts'] ) ); ?></td>
								<td>
									<?php
									if ( '' !== $form['field'] ) {
										echo esc_html(
											sprintf(
												/* translators: 1: field label, 2: share such as "40%" */
												__( '%1$s (%2$s of those who left)', 'dealroot' ),
												$form['field'],
												Format::percent( $form['field_left'], max( 1, $form['left'] ) )
											)
										);
									} else {
										echo '—';
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Every form with its figures and every field visitors left it at, behind a toggle.
	 *
	 * @param array  $forms  Rows of Form_Stats::report() by form name.
	 * @param array  $fields Result of Form_Stats::fields().
	 * @param string $from   UTC start of the period.
	 */
	public static function form_numbers( array $forms, array $fields, $from = '' ) {
		if ( ! $forms ) {
			return;
		}
		?>
		<details class="dealroot-form-numbers">
			<summary><?php esc_html_e( 'Show the numbers', 'dealroot' ); ?></summary>
			<?php foreach ( $forms as $name => $form ) : ?>
				<?php
				$left    = (array) ( $fields[ $name ] ?? array() );
				$unknown = max( 0, (int) $form['left'] - array_sum( $left ) );
				?>
				<div class="dealroot-form-numbers__form">
					<p class="dealroot-form-numbers__name">
						<strong><?php echo esc_html( (string) $name ); ?></strong>
						<span class="dealroot-muted">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: visitors who started the form, 2: visitors who sent it, 3: share such as 13% */
									__( '%1$s started · %2$s sent · %3$s', 'dealroot' ),
									number_format_i18n( $form['starts'] ),
									number_format_i18n( $form['sent'] ),
									Format::percent( $form['sent'], $form['starts'] )
								)
							);
							?>
						</span>
					</p>
					<?php if ( $left || $unknown ) : ?>
						<table class="dealroot-form-numbers__fields">
							<caption class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: name of the form */ __( 'Where visitors left “%s”', 'dealroot' ), $name ) ); ?></caption>
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Left at the field', 'dealroot' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Visitors', 'dealroot' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Of those who left', 'dealroot' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $left as $field => $count ) : ?>
									<tr>
										<td><?php echo esc_html( (string) $field ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
										<td class="num">
											<span class="dealroot-form-numbers__bar" style="<?php echo esc_attr( '--share:' . round( $count / max( 1, (int) $form['left'] ) * 100 ) . '%' ); ?>"></span>
											<?php echo esc_html( Format::percent( $count, max( 1, (int) $form['left'] ) ) ); ?>
										</td>
									</tr>
								<?php endforeach; ?>
								<?php if ( $unknown ) : ?>
									<tr class="dealroot-muted">
										<td><?php esc_html_e( 'A field without a label, or after the last field', 'dealroot' ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( $unknown ) ); ?></td>
										<td class="num">
											<span class="dealroot-form-numbers__bar" style="<?php echo esc_attr( '--share:' . round( $unknown / max( 1, (int) $form['left'] ) * 100 ) . '%' ); ?>"></span>
											<?php echo esc_html( Format::percent( $unknown, max( 1, (int) $form['left'] ) ) ); ?>
										</td>
									</tr>
								<?php endif; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<p class="dealroot-muted dealroot-form-numbers__note">
				<?php
				esc_html_e( 'Every visitor counts, also without consent to cookies: only the form, the label of the field and whether it was sent are recorded, never what was typed.', 'dealroot' );
				echo ' ' . esc_html( self::counting_since( $from ) );
				?>
			</p>
		</details>
		<?php
	}

	/**
	 * From which day the forms are counted as now, when the period starts earlier.
	 *
	 * @param string $from UTC start of the period, '' for all time.
	 * @return string
	 */
	private static function counting_since( $from ) {
		$since = Form_Stats::since();

		if ( '' === $since || ( '' !== $from && \Dealroot\Clock::from_gmt( $from, 'Y-m-d' ) >= $since ) ) {
			return '';
		}

		return sprintf(
			/* translators: %s: date */
			__( 'Counted so since %s; the days before are left out, as they missed visitors without consent and forms sent by script.', 'dealroot' ),
			\Dealroot\Clock::date( (string) get_option( 'date_format' ), (int) strtotime( $since . ' 12:00:00' ) )
		);
	}

	/**
	 * Short notes below the report, e.g. from which day the ad costs count.
	 *
	 * @param array $state Period and report settings.
	 * @return string[]
	 */
	public static function notes( array $state ) {
		/**
		 * Filters the notes below the report on the overview and in the PDF report.
		 *
		 * @param string[] $notes Plain text.
		 * @param array    $state Period and report settings.
		 */
		return array_filter( array_map( 'strval', (array) apply_filters( 'dealroot_report_notes', array(), $state ) ), 'strlen' );
	}

	/**
	 * Visits of a row. A campaign whose links carry no campaign name has no visits of its own; then the
	 * clicks the ad platform counted stand in, with why.
	 *
	 * @param array $row Row.
	 * @return string HTML.
	 */
	private static function visits_cell( array $row ) {
		if ( $row['visits'] ) {
			return esc_html( number_format_i18n( $row['visits'] ) );
		}

		$clicks = (int) ( $row['ad_clicks'] ?? 0 );

		if ( ! $clicks ) {
			return '—';
		}

		return sprintf(
			'<abbr class="dealroot-breakdown__ad-clicks" title="%1$s">%2$s</abbr>',
			esc_attr__( 'Clicks counted by the ad platform. The links of this campaign carry no campaign name, so their visits are counted under Without a campaign, by channel. Enquiries from it get the campaign once the ad platform tells which click it was.', 'dealroot' ),
			/* translators: %s: number of clicks */
			esc_html( sprintf( _n( '%s click', '%s clicks', $clicks, 'dealroot' ), number_format_i18n( $clicks ) ) )
		);
	}
}
