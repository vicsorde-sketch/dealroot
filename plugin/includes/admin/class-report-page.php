<?php
/**
 * The report of a period on a page of its own, to save as a PDF or print: what came in, from
 * where, on which devices, what it cost and what it brought.
 *
 * @package Dealroot
 */

namespace Dealroot\Admin;

use Dealroot\Attribution;
use Dealroot\Chart_Data;
use Dealroot\Devices;
use Dealroot\Installer;
use Dealroot\Kses;
use Dealroot\Lost_Reasons;
use Dealroot\Plugin;
use Dealroot\Reports;
use Dealroot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Report to print.
 */
class Report_Page {

	/**
	 * Action of admin-post.php.
	 */
	const ACTION = 'dealroot_report';

	/**
	 * Rows of each table.
	 */
	const ROWS = 10;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'render' ) );
	}

	/**
	 * Address of the report.
	 *
	 * @param string $period Period key, or "" with dates.
	 * @param string $from   First day, Y-m-d.
	 * @param string $to     Last day, Y-m-d.
	 * @return string
	 */
	public static function url( $period = '', $from = '', $to = '' ) {
		$args = array( 'action' => self::ACTION );

		if ( self::is_day( $from ) && self::is_day( $to ) ) {
			$args['from'] = $from;
			$args['to']   = $to;
		} elseif ( '' !== $period ) {
			$args['period'] = $period;
		}

		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * Whether a text is a day, e.g. 2026-09-30.
	 *
	 * @param string $day Text.
	 * @return bool
	 */
	private static function is_day( $day ) {
		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $day ) && false !== \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $day );
	}

	/**
	 * The period asked for: a period key, or two days.
	 *
	 * @return array{key: string, from: string, to: string, label: string}
	 */
	private static function period() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified in render() before this is read.
		$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : 'last_month';
		// phpcs:enable

		$format = get_option( 'date_format' );

		if ( self::is_day( $from ) && self::is_day( $to ) ) {
			if ( $from > $to ) {
				list( $from, $to ) = array( $to, $from );
			}

			$tz = \Dealroot\Clock::zone();

			return array(
				'key'   => $from . '_' . $to,
				'from'  => $from,
				'to'    => $to,
				'label' => \Dealroot\Clock::date( $format, ( new \DateTimeImmutable( $from, $tz ) )->getTimestamp() ) . ' – ' . \Dealroot\Clock::date( $format, ( new \DateTimeImmutable( $to, $tz ) )->getTimestamp() ),
			);
		}

		$periods = Reports::periods();
		$period  = isset( $periods[ $period ] ) ? $period : 'last_month';

		list( $start, $end ) = Reports::range( $period );

		$first = '' !== $start ? \Dealroot\Clock::date( 'Y-m-d', strtotime( $start . ' UTC' ) ) : '';
		$last  = \Dealroot\Clock::date( 'Y-m-d', ( '' !== $end ? strtotime( $end . ' UTC' ) : time() ) - ( '' !== $end ? 1 : 0 ) );

		return array(
			'key'   => $period,
			'from'  => $first,
			'to'    => $last,
			'label' => '' !== $first ? $periods[ $period ] . ' (' . \Dealroot\Clock::date( $format, strtotime( $start . ' UTC' ) ) . ' – ' . \Dealroot\Clock::date( $format, strtotime( $last . ' 12:00:00 UTC' ) ) . ')' : $periods[ $period ],
		);
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to see the reports.', 'dealroot' ), 403 );
		}

		check_admin_referer( self::ACTION );

		$period = self::period();
		$data   = self::data( $period['key'] );
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: site name, 2: period */
		$title = sprintf( __( 'Report %1$s – %2$s', 'dealroot' ), $site, $period['label'] );

		wp_register_style( 'dealroot-charts', DEALROOT_URL . 'assets/css/charts.css', array(), Plugin::asset_version( 'assets/css/charts.css' ) );
		wp_register_style( 'dealroot-report', DEALROOT_URL . 'assets/css/report.css', array( 'dealroot-charts' ), Plugin::asset_version( 'assets/css/report.css' ) );
		wp_register_script( 'dealroot-charts', DEALROOT_URL . 'assets/js/charts.js', array(), Plugin::asset_version( 'assets/js/charts.js' ), true );
		wp_register_script( 'dealroot-report', DEALROOT_URL . 'assets/js/report.js', array(), Plugin::asset_version( 'assets/js/report.js' ), true );

		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
		<?php wp_print_styles( array( 'dealroot-report' ) ); ?>
</head>
<body>
		<?php self::tools( $period ); ?>
<main class="report">
	<header class="report__head">
		<p class="report__site"><?php echo esc_html( $site ); ?></p>
		<h1><?php esc_html_e( 'Your enquiries and sales', 'dealroot' ); ?></h1>
		<p class="report__period"><?php echo esc_html( $period['label'] ); ?></p>
		<?php /* translators: %s: date and time */ ?>
		<p class="report__made"><?php echo esc_html( sprintf( __( 'Made on %s with Dealroot', 'dealroot' ), \Dealroot\Clock::date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) ); ?></p>
	</header>

		<?php
		if ( ! $data['totals']['leads'] && ! $data['totals']['visits'] ) :
			?>
		<p class="report__empty"><?php esc_html_e( 'No enquiries and no visits in this period.', 'dealroot' ); ?></p>
			<?php
		else :
			self::summary( $data );
			self::charts( $data );
			self::table( __( 'Channels', 'dealroot' ), 'channel', $data['channel'], $data['costs'] );
			self::table( __( 'Campaigns', 'dealroot' ), 'campaign', $data['campaign'], $data['costs'] );
			self::table( __( 'Sources', 'dealroot' ), 'source', $data['source'], $data['costs'] );
			self::table( __( 'Landing pages', 'dealroot' ), 'landing', $data['landing'], false );
			self::table( __( 'Forms', 'dealroot' ), 'form', $data['form'], false );
			self::devices( $data );
			self::table( __( 'Cities', 'dealroot' ), 'city', $data['city'], false );
			self::table( __( 'Countries', 'dealroot' ), 'country', $data['country'], false );
			self::counts( __( 'What people asked about', 'dealroot' ), $data['topics'] );
			self::counts( __( 'Why deals were lost', 'dealroot' ), $data['lost'] );

			if ( $data['lost'] && array( __( 'No reason given', 'dealroot' ) ) === array_map( 'strval', array_keys( $data['lost'] ) ) ) {
				echo '<p class="report__note">' . esc_html__( 'Choose the reason with one click when you mark a deal as lost, and this list shows why deals get away.', 'dealroot' ) . '</p>';
			}
			self::won( $data['deals'] );
		endif;
		?>
</main>
		<?php wp_print_scripts( array( 'dealroot-report', 'dealroot-charts' ) ); ?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Period picker and the button to save it, not printed.
	 *
	 * @param array $period Period.
	 */
	private static function tools( array $period ) {
		?>
<form class="report-tools" method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
	<a class="report-tools__back" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::PAGE ) ); ?>"><?php esc_html_e( 'Back to Dealroot', 'dealroot' ); ?></a>
	<span class="report-tools__periods">
		<?php foreach ( array( 'last_month', 'this_month', '30d', '90d', '12m' ) as $key ) : ?>
			<a href="<?php echo esc_url( self::url( $key ) ); ?>"<?php echo $key === $period['key'] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( Reports::periods()[ $key ] ); ?></a>
		<?php endforeach; ?>
	</span>
	<label><?php esc_html_e( 'From', 'dealroot' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $period['from'] ); ?>" required></label>
	<label><?php esc_html_e( 'To', 'dealroot' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $period['to'] ); ?>" required></label>
	<button type="submit" class="report-tools__show"><?php esc_html_e( 'Show', 'dealroot' ); ?></button>
	<button type="button" class="report-tools__save" data-report-print><?php esc_html_e( 'Save as PDF or print', 'dealroot' ); ?></button>
</form>
		<?php
	}

	/**
	 * Everything the report shows.
	 *
	 * @param string $key Period key.
	 * @return array
	 */
	private static function data( $key ) {
		$data = array();

		foreach ( array( 'channel', 'campaign', 'source', 'landing', 'form', 'device', 'browser', 'city', 'country' ) as $dimension ) {
			$rows = Reports::breakdown( $key, $dimension, 'first' );

			uasort(
				$rows,
				static function ( $a, $b ) {
					return array( $b['leads'], array_sum( $b['revenue'] ) ) <=> array( $a['leads'], array_sum( $a['revenue'] ) );
				}
			);

			$data[ $dimension ] = array_filter(
				$rows,
				static function ( $row ) {
					return $row['leads'] || $row['visits'] || array_sum( $row['cost'] );
				}
			);
		}

		$data['totals']   = Reports::totals( $data['channel'] );
		$data['costs']    = (bool) array_sum( $data['totals']['cost'] );
		$data['response'] = Reports::response_time( $key );

		list( $from, $to )   = Reports::range( $key );
		list( $start, $end ) = Reports::sql_range( $from, $to );

		list( $first, $last ) = Chart_Data::bounds( $key );

		$data['series']   = Chart_Data::series( $first, $last );
		$data['channels'] = Chart_Data::channels( $first, $last );
		$data['topics']   = self::topics( $start, $end );
		$data['lost']     = self::lost( $start, $end );
		$data['deals']    = self::deals( $start, $end );

		return $data;
	}

	/**
	 * Topics of the enquiries.
	 *
	 * @param string $start From, UTC.
	 * @param string $end   To, UTC.
	 * @return array<string, int>
	 */
	private static function topics( $start, $end ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ai_topics FROM %i WHERE ai_topics <> '' AND status <> 'spam' AND ai_kind NOT IN ('spam', 'job') AND created_at >= %s AND created_at < %s LIMIT 5000", Installer::table(), $start, $end ) );
		$counts = array();

		foreach ( $rows as $row ) {
			foreach ( array_unique( array_filter( explode( '|', (string) $row ), 'strlen' ) ) as $topic ) {
				$counts[ $topic ] = ( $counts[ $topic ] ?? 0 ) + 1;
			}
		}

		arsort( $counts );

		return array_slice( $counts, 0, self::ROWS, true );
	}

	/**
	 * Reasons of the deals lost.
	 *
	 * @param string $start From, UTC.
	 * @param string $end   To, UTC.
	 * @return array<string, int>
	 */
	private static function lost( $start, $end ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT lost_reason, COUNT(*) AS n FROM %i WHERE status = 'lost' AND created_at >= %s AND created_at < %s GROUP BY lost_reason", Installer::table(), $start, $end ) );
		$labels = Lost_Reasons::labels();
		$counts = array();

		foreach ( $rows as $row ) {
			$label            = $labels[ $row->lost_reason ] ?? __( 'No reason given', 'dealroot' );
			$counts[ $label ] = ( $counts[ $label ] ?? 0 ) + (int) $row->n;
		}

		arsort( $counts );

		return $counts;
	}

	/**
	 * Deals won, biggest first.
	 *
	 * @param string $start From, UTC.
	 * @param string $end   To, UTC.
	 * @return object[]
	 */
	private static function deals( $start, $end ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name, email, channel, campaign, form_name, value, currency, created_at, won_at FROM %i WHERE status = 'won' AND created_at >= %s AND created_at < %s ORDER BY value DESC, id DESC LIMIT 30", Installer::table(), $start, $end ) );
	}

	/**
	 * The figures at the top.
	 *
	 * @param array $data Data.
	 */
	private static function summary( array $data ) {
		$totals   = $data['totals'];
		$currency = (string) ( array_keys( array_filter( $totals['revenue'] ) )[0] ?? array_keys( array_filter( $totals['cost'] ) )[0] ?? '' );
		$tiles    = array(
			__( 'Enquiries', 'dealroot' )    => array( number_format_i18n( $totals['leads'] ), __( 'sent through your forms, by phone or as orders', 'dealroot' ) ),
			__( 'Customers', 'dealroot' )    => array(
				number_format_i18n( $totals['won'] ),
				/* translators: %s: share, e.g. 15% */
				$totals['leads'] ? sprintf( __( '%s of the enquiries became customers', 'dealroot' ), Format::percent( $totals['won'], $totals['leads'] ) ) : '',
			),
			__( 'Revenue', 'dealroot' )      => array( Format::money_list( $totals['revenue'] ), __( 'value of the deals won', 'dealroot' ) ),
			__( 'Visits', 'dealroot' )       => array(
				$totals['visits'] ? number_format_i18n( $totals['visits'] ) : '—',
				/* translators: %s: share, e.g. 1.5% */
				$totals['visits'] && $totals['visits'] >= $totals['leads'] ? sprintf( __( '%s of the visits sent an enquiry', 'dealroot' ), Format::percent( $totals['leads'], $totals['visits'] ) ) : '',
			),
			__( 'First answer', 'dealroot' ) => array( null !== $data['response'] ? Format::duration( (int) $data['response'] ) : '—', __( 'half of the enquiries were answered faster', 'dealroot' ) ),
		);

		if ( $data['costs'] ) {
			$roas = array_sum( $totals['cost'] ) > 0 ? array_sum( $totals['revenue'] ) / array_sum( $totals['cost'] ) : 0;

			$tiles[ __( 'Ad costs', 'dealroot' ) ]           = array( Format::money_list( $totals['cost'] ), __( 'as the ad platforms report them', 'dealroot' ) );
			$tiles[ __( 'Cost per enquiry', 'dealroot' ) ]   = array( Format::per( $totals['cost'], $totals['leads'] ), __( 'ad costs divided by all enquiries', 'dealroot' ) );
			$tiles[ __( 'Return on ad spend', 'dealroot' ) ] = array(
				Format::roas( $totals['revenue'], $totals['cost'] ),
				/* translators: 1: one unit of money, 2: revenue for it */
				$roas > 0 ? sprintf( __( 'each %1$s of ads brought %2$s', 'dealroot' ), Format::money( 1, $currency ), Format::money( round( $roas, 2 ), $currency ) ) : '',
			);
			$tiles[ __( 'After ad costs', 'dealroot' ) ]     = array(
				Format::after( array_filter( $totals['profit'] ) ? $totals['profit'] : $totals['revenue'], $totals['cost'] ),
				array_filter( $totals['profit'] ) ? __( 'profit minus the ad costs', 'dealroot' ) : __( 'revenue minus the ad costs', 'dealroot' ),
			);
		}
		?>
	<section class="report__summary" aria-label="<?php esc_attr_e( 'In short', 'dealroot' ); ?>">
		<dl class="report__tiles">
			<?php foreach ( $tiles as $label => list( $value, $hint ) ) : ?>
				<div>
					<dt><?php echo esc_html( $label ); ?></dt>
					<dd><?php echo esc_html( $value ); ?></dd>
					<?php if ( '' !== $hint ) : ?>
						<dd class="report__hint"><?php echo esc_html( $hint ); ?></dd>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</dl>
		<p class="report__note"><?php esc_html_e( 'Enquiries, customers and revenue belong to the enquiries of the period: a deal won later still counts for the day of its enquiry.', 'dealroot' ); ?></p>
		<?php foreach ( Overview_Page::notes( (array) ( $data['state'] ?? array() ) ) as $note ) : ?>
			<p class="report__note"><?php echo esc_html( $note ); ?></p>
		<?php endforeach; ?>
	</section>
		<?php
	}

	/**
	 * The charts: money and enquiries over time, the channels and what became of their
	 * enquiries, drawn as on the reports screen.
	 *
	 * @param array $data Data.
	 */
	private static function charts( array $data ) {
		$series   = $data['series'];
		$currency = $series['currency'];
		$revenue  = array_sum( wp_list_pluck( $series['rows'], 'revenue' ) );
		$charts   = array();

		if ( $revenue > 0 || $series['costs'] ) {
			$charts[] = array(
				$series['costs'] ? __( 'Revenue and ad costs', 'dealroot' ) : __( 'Revenue', 'dealroot' ),
				Charts::money( $series ),
				$series['costs'] ? array(
					Charts::MONEY => __( 'Revenue', 'dealroot' ),
					Charts::COST  => __( 'Ad costs', 'dealroot' ),
				) : array(),
			);
		}

		$charts[] = array(
			__( 'Enquiries and new customers', 'dealroot' ),
			Charts::columns( $series ),
			array(
				Charts::LIGHT => __( 'Enquiries', 'dealroot' ),
				Charts::MONEY => __( 'Became customers', 'dealroot' ),
			),
		);

		foreach ( $charts as $chart ) {
			if ( '' === $chart[1] ) {
				continue;
			}
			?>
	<section class="report__section report__section--chart">
		<h2><?php echo esc_html( $chart[0] ); ?></h2>
			<?php if ( $chart[2] ) : ?>
		<ul class="dealroot-chart__key">
				<?php foreach ( $chart[2] as $color => $label ) : ?>
			<li><span class="dealroot-chart__swatch" style="background: <?php echo esc_attr( $color ); ?>"></span><?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
		</ul>
			<?php endif; ?>
			<?php echo wp_kses( $chart[1], Kses::screen() ); ?>
	</section>
			<?php
		}

		$channels = $data['channels'];
		$rings    = array();

		foreach ( array( 'leads', 'revenue' ) as $what ) {
			$parts = array();
			foreach ( $channels as $row ) {
				$parts[] = array(
					'label' => $row['label'],
					'value' => $row[ $what ],
					'color' => Charts::SLOTS[ $row['slot'] ] ?? Charts::SLOTS[0],
					'shown' => 'revenue' === $what ? Format::money( $row['revenue'], $currency ) : number_format_i18n( $row['leads'] ),
				);
			}

			$total = array_sum( wp_list_pluck( $channels, $what ) );
			$ring  = $total > 0 ? Charts::ring( $parts, 'revenue' === $what ? Charts::short_money( $total, $currency ) : number_format_i18n( $total ), 'revenue' === $what ? __( 'Revenue', 'dealroot' ) : __( 'Enquiries', 'dealroot' ) ) : '';

			if ( '' !== $ring ) {
				$rings[] = array( 'revenue' === $what ? __( 'Revenue by channel', 'dealroot' ) : __( 'Enquiries by channel', 'dealroot' ), $ring );
			}
		}

		if ( $rings ) {
			?>
	<div class="report__pair">
			<?php foreach ( $rings as $ring ) : ?>
		<section class="report__section report__section--chart">
			<h2><?php echo esc_html( $ring[0] ); ?></h2>
				<?php echo wp_kses( $ring[1], Kses::screen() ); ?>
		</section>
			<?php endforeach; ?>
	</div>
			<?php
		}

		$outcomes = Charts::outcomes( $channels, $currency );

		if ( '' !== $outcomes ) {
			?>
	<section class="report__section report__section--chart">
		<h2><?php esc_html_e( 'Which channel brings customers', 'dealroot' ); ?></h2>
		<ul class="dealroot-chart__key">
			<li><span class="dealroot-chart__swatch" style="background: <?php echo esc_attr( Charts::MONEY ); ?>"></span><?php esc_html_e( 'Customers', 'dealroot' ); ?></li>
			<li><span class="dealroot-chart__swatch" style="background: <?php echo esc_attr( Charts::LIGHT ); ?>"></span><?php esc_html_e( 'Still open', 'dealroot' ); ?></li>
			<li><span class="dealroot-chart__swatch" style="background: <?php echo esc_attr( Charts::QUIET ); ?>"></span><?php esc_html_e( 'Lost', 'dealroot' ); ?></li>
		</ul>
			<?php echo wp_kses( $outcomes, Kses::screen() ); ?>
	</section>
			<?php
		}
	}

	/**
	 * One table of groups.
	 *
	 * @param string $title     Heading.
	 * @param string $dimension Dimension.
	 * @param array  $rows      Group key => row.
	 * @param bool   $costs     Whether to show the ad costs.
	 */
	private static function table( $title, $dimension, array $rows, $costs ) {
		$rows = array_filter(
			$rows,
			static function ( $row ) {
				return $row['leads'] || array_sum( $row['cost'] );
			}
		);

		if ( ! $rows || ( 1 === count( $rows ) && in_array( $dimension, array( 'country', 'form' ), true ) ) ) {
			return;
		}

		// A list of places or devices that are all unknown says nothing.
		if ( in_array( $dimension, array( 'city', 'country' ), true ) && ! array_filter( array_map( 'strval', array_keys( $rows ) ), 'strlen' ) ) {
			return;
		}

		$more = count( $rows ) - self::ROWS;
		$rows = array_slice( $rows, 0, self::ROWS, true );
		$most = max( 1, max( wp_list_pluck( $rows, 'leads' ) ) );

		// Campaigns first, then what came without one, by its channel.
		$groups = array( 'named' => $rows );

		if ( 'campaign' === $dimension ) {
			$groups = array(
				'named' => array(),
				'none'  => array(),
			);

			foreach ( $rows as $key => $row ) {
				$group                    = str_starts_with( (string) $key, '~' ) ? 'none' : 'named';
				$groups[ $group ][ $key ] = $row;
			}
		}

		static $explained = false;
		?>
	<section class="report__section">
		<h2><?php echo esc_html( $title ); ?></h2>
		<table class="report__table">
			<thead>
				<tr>
					<th scope="col"></th>
					<th scope="col"><?php esc_html_e( 'Enquiries', 'dealroot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Customers', 'dealroot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Revenue', 'dealroot' ); ?></th>
					<?php if ( $costs ) : ?>
						<th scope="col"><?php esc_html_e( 'Ad costs', 'dealroot' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Cost per enquiry', 'dealroot' ); ?></th>
						<th scope="col"><abbr title="<?php esc_attr_e( 'Return on ad spend: revenue from won deals divided by ad spend', 'dealroot' ); ?>"><?php esc_html_e( 'Return on ads', 'dealroot' ); ?></abbr></th>
					<?php endif; ?>
				</tr>
			</thead>
			<?php foreach ( $groups as $group => $group_rows ) : ?>
				<?php
				if ( ! $group_rows ) {
					continue;
				}
				?>
			<tbody>
				<?php if ( 'none' === $group ) : ?>
					<tr class="report__group">
						<th scope="rowgroup" colspan="<?php echo $costs ? 7 : 4; ?>"><?php esc_html_e( 'Without a campaign, by the channel they came through', 'dealroot' ); ?></th>
					</tr>
				<?php endif; ?>
				<?php foreach ( $group_rows as $key => $row ) : ?>
					<tr>
						<th scope="row">
							<span class="report__name"><?php echo esc_html( 'none' === $group ? ( '~' !== (string) $key ? Attribution::channel_label( substr( (string) $key, 1 ) ) : __( 'Channel not known', 'dealroot' ) ) : self::label( $dimension, (string) $key ) ); ?></span>
							<span class="report__share" style="width: <?php echo esc_attr( (string) round( $row['leads'] / $most * 100 ) ); ?>%"></span>
						</th>
						<td><?php echo esc_html( number_format_i18n( $row['leads'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['won'] ) ); ?></td>
						<td><?php echo esc_html( Format::money_list( $row['revenue'] ) ); ?></td>
						<?php if ( $costs ) : ?>
							<td><?php echo esc_html( Format::money_list( $row['cost'] ) ); ?></td>
							<td><?php echo esc_html( array_sum( $row['cost'] ) ? Format::per( $row['cost'], $row['leads'] ) : '—' ); ?></td>
							<td><?php echo esc_html( array_sum( $row['cost'] ) ? Format::roas( $row['revenue'], $row['cost'] ) : '—' ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<?php endforeach; ?>
		</table>
		<?php if ( $costs && ! $explained ) : ?>
			<?php $explained = true; ?>
			<p class="report__note"><?php esc_html_e( 'Customers: enquiries that became customers. Cost per enquiry: the ad costs divided by the enquiries. ROAS: the revenue for each 1 spent on ads, e.g. 3× is 3 back for 1.', 'dealroot' ); ?></p>
		<?php endif; ?>
		<?php if ( $more > 0 ) : ?>
			<?php /* translators: %s: number of rows */ ?>
			<p class="report__note"><?php echo esc_html( sprintf( _n( '%s more, with fewer enquiries.', '%s more, with fewer enquiries.', $more, 'dealroot' ), number_format_i18n( $more ) ) ); ?></p>
		<?php endif; ?>
	</section>
		<?php
	}

	/**
	 * Label of a group, short for landing pages.
	 *
	 * @param string $dimension Dimension.
	 * @param string $key       Group key.
	 * @return string
	 */
	private static function label( $dimension, $key ) {
		if ( 'landing' === $dimension && '' !== $key ) {
			$path = (string) wp_parse_url( $key, PHP_URL_PATH );

			return '' !== $path ? $path : '/';
		}

		return Reports::label( $dimension, $key );
	}

	/**
	 * Devices and browsers, side by side.
	 *
	 * @param array $data Data.
	 */
	private static function devices( array $data ) {
		$sets = array(
			__( 'Devices', 'dealroot' )  => array( 'device', $data['device'] ),
			__( 'Browsers', 'dealroot' ) => array( 'browser', array_slice( $data['browser'], 0, 6, true ) ),
		);
		$sets = array_filter(
			$sets,
			static fn( $set ) => (bool) array_filter( array_map( 'strval', array_keys( $set[1] ) ), 'strlen' )
		);

		if ( ! $sets ) {
			return;
		}
		?>
	<section class="report__section report__pair">
		<?php foreach ( $sets as $title => list( $dimension, $rows ) ) : ?>
			<?php
			$total = max( 1, array_sum( wp_list_pluck( $rows, 'leads' ) ) );
			$seen  = max( 1, array_sum( wp_list_pluck( $rows, 'visits' ) ) );

			// Visits are shown when some of them have a known device or browser.
			$visits = (bool) array_sum(
				array_map(
					static fn( $key, $row ) => '' !== (string) $key ? $row['visits'] : 0,
					array_keys( $rows ),
					$rows
				)
			);
			?>
			<div>
				<h2><?php echo esc_html( $title ); ?></h2>
				<table class="report__table report__table--small">
					<thead>
						<tr>
							<th scope="col"></th>
							<th scope="col"><?php esc_html_e( 'Enquiries', 'dealroot' ); ?></th>
							<?php if ( $visits ) : ?>
								<th scope="col"><?php esc_html_e( 'Visits', 'dealroot' ); ?></th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $key => $row ) : ?>
							<?php
							if ( ! $row['leads'] && '' === (string) $key ) {
								continue;
							}
							?>
							<tr>
								<th scope="row">
									<span class="report__name">
										<?php if ( 'device' === $dimension ) : ?>
											<?php echo wp_kses( Devices::icon( (string) $key ), Kses::screen() ); ?>
										<?php endif; ?>
										<?php echo esc_html( Reports::label( $dimension, (string) $key ) ); ?>
									</span>
								</th>
								<td><?php echo esc_html( number_format_i18n( $row['leads'] ) . ' · ' . Format::percent( $row['leads'], $total ) ); ?></td>
								<?php if ( $visits ) : ?>
									<td><?php echo esc_html( $row['visits'] ? Format::percent( $row['visits'], $seen ) : '—' ); ?></td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endforeach; ?>
	</section>
		<?php
	}

	/**
	 * A list of counts, e.g. topics.
	 *
	 * @param string $title  Heading.
	 * @param array  $counts Label => count.
	 */
	private static function counts( $title, array $counts ) {
		if ( ! $counts ) {
			return;
		}

		$most = max( 1, max( $counts ) );
		?>
	<section class="report__section">
		<h2><?php echo esc_html( $title ); ?></h2>
		<ul class="report__counts">
			<?php foreach ( $counts as $label => $count ) : ?>
				<li>
					<span class="report__name"><?php echo esc_html( (string) $label ); ?></span>
					<span class="report__count-bar"><span style="width: <?php echo esc_attr( (string) round( $count / $most * 100 ) ); ?>%"></span></span>
					<span class="report__count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
		<?php
	}

	/**
	 * Deals won.
	 *
	 * @param object[] $deals Leads.
	 */
	private static function won( array $deals ) {
		if ( ! $deals ) {
			return;
		}
		?>
	<section class="report__section">
		<h2><?php esc_html_e( 'Deals won', 'dealroot' ); ?></h2>
		<table class="report__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Customer', 'dealroot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Enquiry', 'dealroot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Came from', 'dealroot' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Value', 'dealroot' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $deals as $deal ) : ?>
					<tr>
						<th scope="row"><span class="report__name"><?php echo esc_html( '' !== trim( (string) $deal->name ) ? $deal->name : $deal->email ); ?></span></th>
						<td><?php echo esc_html( \Dealroot\Clock::date( get_option( 'date_format' ), strtotime( $deal->created_at . ' UTC' ) ) ); ?></td>
						<td><?php echo esc_html( Attribution::channel_label( (string) $deal->channel ) . ( '' !== (string) $deal->campaign ? ' – ' . $deal->campaign : '' ) ); ?></td>
						<td><?php echo esc_html( null !== $deal->value ? Format::money( (float) $deal->value, '' !== $deal->currency ? $deal->currency : Settings::get( 'currency' ) ) : '—' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
		<?php
	}
}
