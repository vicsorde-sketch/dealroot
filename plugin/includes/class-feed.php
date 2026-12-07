<?php
/**
 * Data feeds for Looker Studio, Power BI and Excel.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Leads and daily figures as CSV or JSON at a secret address, for reports in other tools:
 * Google Sheets reads it with IMPORTDATA and Looker Studio from the sheet, Power BI and Excel
 * load it from the web and refresh it on a schedule.
 *
 * The feeds hold no names, email addresses, phone numbers or messages, only where each lead
 * came from, its status and value.
 */
class Feed {

	const OPTION = 'dealroot_feed_key';
	const ROUTE  = '/feed/(?P<name>leads|daily|google-ads)';
	const ACTION = 'dealroot_feed_new_key';
	const LIMIT  = 20000;

	/**
	 * When Google Ads last downloaded its file, and how many conversions it held.
	 */
	const GOOGLE_FETCHED = 'dealroot_feed_google_fetched';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_csv' ), 10, 4 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'new_key' ) );
		add_filter( 'application_password_is_api_request', array( $this, 'no_login' ) );
	}

	/**
	 * Google Ads may send a user name and password with its download. The key in the address is
	 * the credential here, so WordPress does not try them as an application password, which would
	 * turn the download away.
	 *
	 * @param bool $is_api Whether the request may log in with an application password.
	 * @return bool
	 */
	public function no_login( $is_api ) {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $uri, Rest_Api::NAMESPACE_V1 . '/feed/' ) || false !== strpos( rawurldecode( $uri ), Rest_Api::NAMESPACE_V1 . '/feed/' ) ? false : $is_api;
	}

	/**
	 * Route.
	 */
	public function routes() {
		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'feed' ),
				'permission_callback' => array( __CLASS__, 'has_key' ),
				'args'                => array(
					'format' => array(
						'type'    => 'string',
						'enum'    => array( 'csv', 'json' ),
						'default' => 'csv',
					),
					'period' => array(
						'type'    => 'string',
						'enum'    => array( '30d', '90d', '12m', 'all' ),
						'default' => '12m',
					),
				),
			)
		);
	}

	/**
	 * The secret key of the feeds, made on first use.
	 *
	 * @return string
	 */
	public static function key() {
		$key = (string) get_option( self::OPTION, '' );

		if ( strlen( $key ) < 32 ) {
			$key = wp_generate_password( 40, false, false );
			update_option( self::OPTION, $key, false );
		}

		return $key;
	}

	/**
	 * Address of a feed.
	 *
	 * @param string $name   leads or daily.
	 * @param string $format csv or json.
	 * @return string
	 */
	public static function url( $name, $format = 'csv' ) {
		$args = array( 'key' => self::key() );

		if ( 'json' === $format ) {
			$args['format'] = 'json';
		}

		return add_query_arg( $args, rest_url( Rest_Api::NAMESPACE_V1 . '/feed/' . $name ) );
	}

	/**
	 * Whether the request carries the key.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public static function has_key( \WP_REST_Request $request ) {
		$key = (string) get_option( self::OPTION, '' );

		if ( strlen( $key ) < 32 || ! hash_equals( $key, (string) $request->get_param( 'key' ) ) ) {
			return new \WP_Error( 'dealroot_feed_key', 'Wrong or missing key.', array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * The feed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function feed( \WP_REST_Request $request ) {
		if ( 'google-ads' === $request->get_param( 'name' ) ) {
			$rows     = self::google_ads();
			$response = new \WP_REST_Response( self::google_ads_csv( $rows ) );
			$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
			$response->header( 'Content-Disposition', 'inline; filename="dealroot-google-ads.csv"' );
			$response->header( 'Cache-Control', 'no-store' );
			$response->header( 'X-Robots-Tag', 'noindex' );

			update_option(
				self::GOOGLE_FETCHED,
				array(
					'at'   => time(),
					'rows' => count( $rows ),
				),
				false
			);

			return $response;
		}

		$period = (string) $request->get_param( 'period' );
		$rows   = 'daily' === $request->get_param( 'name' ) ? self::daily( $period ) : self::leads( $period );

		if ( 'json' === $request->get_param( 'format' ) ) {
			$response = new \WP_REST_Response( $rows );
		} else {
			$response = new \WP_REST_Response( self::csv( $rows ) );
			$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
			$response->header( 'Content-Disposition', 'inline; filename="dealroot-' . $request->get_param( 'name' ) . '.csv"' );
		}

		$response->header( 'Cache-Control', 'private, max-age=300' );
		$response->header( 'X-Robots-Tag', 'noindex' );

		return $response;
	}

	/**
	 * Sends the CSV as it is, not as a JSON string.
	 *
	 * @param bool              $served  Whether the request was served.
	 * @param \WP_HTTP_Response $result  Result.
	 * @param \WP_REST_Request  $request Request.
	 * @param \WP_REST_Server   $server  Server.
	 * @return bool
	 */
	public function serve_csv( $served, $result, $request, $server ) {
		if ( $served || 0 !== strpos( $request->get_route(), '/' . Rest_Api::NAMESPACE_V1 . '/feed/' ) || ! $result instanceof \WP_HTTP_Response || ! is_string( $result->get_data() ) ) {
			return $served;
		}

		foreach ( $result->get_headers() as $name => $value ) {
			$server->send_header( $name, $value );
		}

		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV for other programs, escaped by csv().

		return true;
	}

	/**
	 * Rows as CSV, with the first row naming the columns. Values that a spreadsheet would run
	 * as a formula are kept as text.
	 *
	 * @param array[] $rows Rows.
	 * @return string
	 */
	public static function csv( array $rows ) {
		if ( ! $rows ) {
			return '';
		}

		$lines = array( array_keys( $rows[0] ) );

		foreach ( $rows as $row ) {
			$lines[] = array_values( $row );
		}

		return implode( '', array_map( array( __CLASS__, 'csv_line' ), $lines ) );
	}

	/**
	 * One line of CSV.
	 *
	 * @param array $line Values.
	 * @return string
	 */
	private static function csv_line( array $line ) {
		$cells = array();

		foreach ( $line as $value ) {
			$value = null === $value ? '' : (string) $value;

			if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $value ) ) {
				$value = "'" . $value;
			}

			$cells[] = preg_match( '/[",\r\n]/', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
		}

		return implode( ',', $cells ) . "\r\n";
	}

	/**
	 * Won deals of the last 90 days that came from a Google ad click. Google Ads takes clicks up to
	 * 90 days old and recognises deals it already has, so the same deal in every file is fine.
	 *
	 * @return object[]
	 */
	public static function google_ads() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT gclid, won_at, updated_at, value, currency FROM %i WHERE status = 'won' AND gclid <> '' AND created_at >= %s ORDER BY won_at ASC LIMIT %d", Installer::table(), gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), self::LIMIT ) );

		// Click IDs come from the visitor's browser; anything unusual stays out of the file.
		return array_values(
			array_filter(
				(array) $rows,
				static function ( $row ) {
					return 1 === preg_match( '/^[A-Za-z0-9_\-]{1,512}$/', (string) $row->gclid );
				}
			)
		);
	}

	/**
	 * Won deals in the template of Google Ads for conversions from clicks.
	 *
	 * @param object[] $rows Rows of google_ads().
	 * @return string
	 */
	public static function google_ads_csv( array $rows ) {
		$name = (string) Settings::get( 'gads_conversion' );
		$out  = "Parameters:TimeZone=+0000\r\nGoogle Click ID,Conversion Name,Conversion Time,Conversion Value,Conversion Currency\r\n";

		if ( '' === $name ) {
			return $out;
		}

		foreach ( $rows as $row ) {
			$known = null !== $row->value;
			$out  .= self::csv_line(
				array(
					$row->gclid,
					$name,
					$row->won_at ? $row->won_at : $row->updated_at,
					$known ? number_format( (float) $row->value, 2, '.', '' ) : '',
					$known ? ( '' !== $row->currency ? $row->currency : Settings::get( 'currency' ) ) : '',
				)
			);
		}

		return $out;
	}

	/**
	 * When Google Ads last downloaded its file: time and number of deals, or null.
	 *
	 * @return array{at: int, rows: int}|null
	 */
	public static function google_fetched() {
		$fetched = get_option( self::GOOGLE_FETCHED );

		if ( ! is_array( $fetched ) || empty( $fetched['at'] ) ) {
			return null;
		}

		return array(
			'at'   => (int) $fetched['at'],
			'rows' => (int) ( $fetched['rows'] ?? 0 ),
		);
	}

	/**
	 * One row per lead: when, where from, status and value. No contact details.
	 *
	 * @param string $period Period key.
	 * @return array[]
	 */
	public static function leads( $period ) {
		global $wpdb;

		list( $from, $to )   = Reports::range( $period );
		list( $start, $end ) = Reports::sql_range( $from, $to );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$leads = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, won_at, status, value, currency, form_name, channel, source, medium, campaign, last_channel, last_source, last_medium, last_campaign, landing_page, device, country, city, gclid, fbclid, msclkid
				FROM %i WHERE status <> 'spam' AND created_at >= %s AND created_at < %s ORDER BY created_at DESC LIMIT %d",
				Installer::table(),
				$start,
				$end,
				self::LIMIT
			)
		);

		$rows = array();

		foreach ( $leads as $lead ) {
			$rows[] = array(
				'lead_id'       => (int) $lead->id,
				'date'          => self::local_date( $lead->created_at ),
				'created_at'    => get_date_from_gmt( $lead->created_at, 'Y-m-d H:i:s' ),
				'status'        => $lead->status,
				'won_date'      => $lead->won_at ? self::local_date( $lead->won_at ) : '',
				'value'         => null !== $lead->value ? (float) $lead->value : '',
				'currency'      => $lead->currency,
				'form'          => $lead->form_name,
				'channel'       => Attribution::channel_label( $lead->channel ),
				'source'        => $lead->source,
				'medium'        => $lead->medium,
				'campaign'      => $lead->campaign,
				'last_channel'  => Attribution::channel_label( $lead->last_channel ),
				'last_source'   => $lead->last_source,
				'last_medium'   => $lead->last_medium,
				'last_campaign' => $lead->last_campaign,
				'landing_page'  => $lead->landing_page,
				'click_id'      => $lead->gclid ? 'gclid' : ( $lead->msclkid ? 'msclkid' : ( $lead->fbclid ? 'fbclid' : '' ) ),
				'device'        => $lead->device,
				'country'       => $lead->country,
				'city'          => $lead->city,
			);
		}

		return $rows;
	}

	/**
	 * One row per day, channel, source and campaign: visits, leads, won deals and revenue,
	 * each lead counted for the way it first came.
	 *
	 * @param string $period Period key.
	 * @return array[]
	 */
	public static function daily( $period ) {
		global $wpdb;

		list( $from, $to )            = Reports::range( $period );
		list( $start, $end )          = Reports::sql_range( $from, $to );
		list( $first_day, $last_day ) = Reports::sql_days( $from, $to );
		$rows                         = array();

		// Revenue in another currency than the site's gets a row of its own.
		$add = static function ( $day, $channel, $source, $campaign, $currency = '' ) use ( &$rows ) {
			$currency = '' !== (string) $currency ? (string) $currency : (string) Settings::get( 'currency' );
			$key      = $day . '|' . $channel . '|' . $source . '|' . $campaign . '|' . $currency;

			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = array(
					'date'     => $day,
					'channel'  => Attribution::channel_label( $channel ),
					'source'   => $source,
					'campaign' => $campaign,
					'visits'   => 0,
					'leads'    => 0,
					'won'      => 0,
					'revenue'  => 0,
					'currency' => $currency,
				);
			}

			return $key;
		};

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$visits = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT day, channel, source, campaign, SUM(visits) AS visits FROM %i WHERE day >= %s AND day <= %s GROUP BY day, channel, source, campaign',
				Installer::visits_table(),
				$first_day,
				$last_day
			)
		);

		foreach ( $visits as $visit ) {
			$key                     = $add( $visit->day, $visit->channel, $visit->source, $visit->campaign );
			$rows[ $key ]['visits'] += (int) $visit->visits;
		}

		// The day of each lead in the time zone of the site, also across a change of summer time.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$leads = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT created_at, channel, source, campaign, status, value, currency FROM %i WHERE status <> 'spam' AND created_at >= %s AND created_at < %s",
				Installer::table(),
				$start,
				$end
			)
		);

		foreach ( $leads as $lead ) {
			$key                    = $add( self::local_date( $lead->created_at ), $lead->channel, $lead->source, $lead->campaign, $lead->currency );
			$rows[ $key ]['leads'] += 1;

			if ( 'won' === $lead->status ) {
				$rows[ $key ]['won']    += 1;
				$rows[ $key ]['revenue'] = round( $rows[ $key ]['revenue'] + (float) $lead->value, 2 );
			}
		}

		/**
		 * Filters the daily rows, e.g. to add the ad spend of each campaign.
		 *
		 * @param array  $rows  Rows keyed by day|channel|source|campaign|currency.
		 * @param string $start Start, UTC.
		 * @param string $end   End, UTC.
		 */
		$rows = (array) apply_filters( 'dealroot_feed_daily', $rows, $start, $end );

		krsort( $rows );

		return array_slice( array_values( $rows ), 0, self::LIMIT );
	}

	/**
	 * Day of a UTC time in the time zone of the site.
	 *
	 * @param string $gmt Time, UTC.
	 * @return string
	 */
	private static function local_date( $gmt ) {
		return get_date_from_gmt( (string) $gmt, 'Y-m-d' );
	}

	/**
	 * A new key: the old addresses stop working.
	 */
	public function new_key() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'dealroot' ), 403 );
		}

		delete_option( self::OPTION );
		self::key();

		wp_safe_redirect( add_query_arg( 'dealroot_feed_key', 'new', wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}
}
