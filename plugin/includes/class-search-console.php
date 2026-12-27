<?php
/**
 * What people searched for in Google before they wrote.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Google passes no search words to websites, for no visit from its results. Search Console knows
 * them for each page and day though: which searches brought clicks to a page. A lead that came
 * from Google search gets the searches that brought clicks to its landing page on the day of its
 * first visit, on the same kind of device. When there was one, it is what the person typed.
 *
 * The owner signs in to Google once, through Dealroot Cloud like Google Sheets; the permission is
 * to read Search Console, nothing else. The site asks Google itself, two days after the visit,
 * when Google has the numbers of the day.
 */
class Search_Console {

	const OPTION = 'dealroot_search';
	const ACCESS = 'dealroot_search_access';
	const HOOK   = 'dealroot_search_lookup';
	const API    = 'https://www.googleapis.com/webmasters/v3';

	/**
	 * Days Google needs for the searches of a day.
	 */
	const DELAY = 2;

	/**
	 * Days after which a lead without any search found is given up.
	 */
	const GIVE_UP = 6;

	/**
	 * Leads looked up per run.
	 */
	const BATCH = 20;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( self::HOOK, array( __CLASS__, 'lookup' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_filter( 'dealroot_lead_facts', array( __CLASS__, 'facts' ), 5, 2 );
		add_action( 'dealroot_lead_created', array( __CLASS__, 'keyword' ), 15 );
		add_action( 'admin_init', array( __CLASS__, 'start_backfill' ) );
		add_action( 'dealroot_fill_search_terms', array( __CLASS__, 'backfill' ) );

		foreach ( array( 'connect', 'return', 'disconnect' ) as $action ) {
			add_action( 'admin_post_dealroot_search_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Stored state.
	 *
	 * @return array{token: string, property: string, error: string}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'token'    => '',
				'property' => '',
				'error'    => '',
			)
		);
	}

	/**
	 * Changes parts of the state.
	 *
	 * @param array $changes Keys to change.
	 */
	private static function save( array $changes ) {
		update_option( self::OPTION, array_merge( self::state(), $changes ), false );
	}

	/**
	 * Whether Search Console is connected with a property of this site.
	 *
	 * @return bool
	 */
	public static function ready() {
		$state = self::state();

		return '' !== $state['token'] && '' !== $state['property'];
	}

	/**
	 * Looks up every hour while connected.
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::HOOK );

		if ( self::ready() && ! $next ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		} elseif ( ! self::ready() && $next ) {
			wp_unschedule_hook( self::HOOK );
		}
	}

	/**
	 * Finds the searches of the leads from Google search whose day Google has the numbers of.
	 *
	 * @return int Leads looked up.
	 */
	public static function lookup() {
		global $wpdb;

		if ( ! self::ready() ) {
			return 0;
		}

		$leads = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT * FROM %i WHERE searched IS NULL AND channel = 'organic_search' AND source = 'google' AND landing_page <> ''
					AND created_at < %s AND created_at > %s ORDER BY id DESC LIMIT %d",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - self::DELAY * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ),
				self::BATCH
			)
		);

		$done = 0;

		foreach ( (array) $leads as $lead ) {
			$searches = self::searches( $lead );

			if ( is_wp_error( $searches ) ) {
				break;
			}

			// Google may still add the day: an empty answer counts only after a few days.
			if ( ! $searches && strtotime( $lead->created_at . ' UTC' ) > time() - self::GIVE_UP * DAY_IN_SECONDS ) {
				continue;
			}

			$columns = array( 'searched' => (string) wp_json_encode( $searches ) );

			if ( $searches ) {
				$columns['search_term'] = $searches[0]['t'];
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( Installer::table(), $columns, array( 'id' => (int) $lead->id ) );
			++$done;
		}

		return $done;
	}

	/**
	 * The search a lead names itself: the keyword its ad link carried in utm_term, e.g. from
	 * {keyword} in Google Ads or {QueryString} in Microsoft Advertising. Reports group leads by it.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public static function keyword( $lead_id ) {
		global $wpdb;

		$lead = Leads::get( $lead_id );

		if ( ! $lead || '' !== (string) ( $lead->search_term ?? '' ) ) {
			return;
		}

		$keyword = mb_substr( mb_strtolower( trim( Attribution::keyword_of( (array) $lead ) ) ), 0, 120 );

		if ( '' !== $keyword && false === strpos( $keyword, '{' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( Installer::table(), array( 'search_term' => $keyword ), array( 'id' => (int) $lead_id ) );
		}
	}

	/**
	 * Once after the update: the leads that came before get their search for the reports too.
	 */
	public static function start_backfill() {
		if ( get_option( 'dealroot_search_terms_filled' ) ) {
			return;
		}

		update_option( 'dealroot_search_terms_filled', 1, false );
		wp_schedule_single_event( time(), 'dealroot_fill_search_terms' );
	}

	/**
	 * Gives the leads that came before their search, a batch at a time.
	 *
	 * @param int $after Last lead ID done.
	 */
	public static function backfill( $after = 0 ) {
		global $wpdb;

		$leads = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id, attribution, searched FROM %i WHERE id > %d AND search_term = '' AND ( searched IS NOT NULL OR attribution LIKE %s ) ORDER BY id LIMIT 300",
				Installer::table(),
				(int) $after,
				'%utm_term%'
			)
		);

		$last = 0;

		foreach ( (array) $leads as $lead ) {
			$last     = (int) $lead->id;
			$searched = json_decode( (string) $lead->searched, true );
			$term     = is_array( $searched ) && ! empty( $searched[0]['t'] ) ? (string) $searched[0]['t'] : Attribution::keyword_of( (array) $lead );
			$term     = mb_substr( mb_strtolower( trim( $term ) ), 0, 120 );

			if ( '' !== $term && false === strpos( $term, '{' ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( Installer::table(), array( 'search_term' => $term ), array( 'id' => $last ) );
			}
		}

		if ( 300 === count( (array) $leads ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'dealroot_fill_search_terms', array( $last ) );
		}
	}

	/**
	 * Searches that brought clicks to the landing page of a lead on the day of its first visit.
	 *
	 * @param object $lead Lead.
	 * @return array[]|\WP_Error Items with t (search) and c (clicks), most clicks first.
	 */
	public static function searches( $lead ) {
		$attribution = json_decode( (string) $lead->attribution, true );
		$visited     = (int) ( $attribution['first']['ts'] ?? 0 );
		$visited     = $visited > 0 ? $visited : strtotime( $lead->created_at . ' UTC' );

		// Search Console counts days in the time of Google's headquarters.
		$day  = wp_date( 'Y-m-d', $visited, new \DateTimeZone( 'America/Los_Angeles' ) );
		$page = strtok( (string) $lead->landing_page, '?#' );

		$filters = array(
			array(
				'dimension'  => 'page',
				'operator'   => 'equals',
				'expression' => $page,
			),
		);

		$devices = array(
			'mobile'  => 'MOBILE',
			'tablet'  => 'TABLET',
			'desktop' => 'DESKTOP',
		);

		if ( isset( $devices[ (string) ( $lead->device ?? '' ) ] ) ) {
			$filters[] = array(
				'dimension'  => 'device',
				'operator'   => 'equals',
				'expression' => $devices[ $lead->device ],
			);
		}

		$result = self::google(
			'POST',
			'/sites/' . rawurlencode( self::state()['property'] ) . '/searchAnalytics/query',
			array(
				'startDate'             => $day,
				'endDate'               => $day,
				'dimensions'            => array( 'query' ),
				'dimensionFilterGroups' => array( array( 'filters' => $filters ) ),
				'rowLimit'              => 10,
				'dataState'             => 'all',
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$items = array();

		foreach ( (array) ( $result['rows'] ?? array() ) as $row ) {
			$clicks = (int) ( $row['clicks'] ?? 0 );
			$term   = mb_substr( sanitize_text_field( (string) ( $row['keys'][0] ?? '' ) ), 0, 120 );

			if ( $clicks > 0 && '' !== $term ) {
				$items[] = array(
					't' => $term,
					'c' => $clicks,
				);
			}
		}

		usort(
			$items,
			static function ( $a, $b ) {
				return $b['c'] <=> $a['c'];
			}
		);

		return array_slice( $items, 0, 5 );
	}

	/**
	 * The search at the top of a lead from Google search.
	 *
	 * @param array  $facts Facts.
	 * @param object $lead  Lead.
	 * @return array
	 */
	public static function facts( $facts, $lead ) {
		$items = json_decode( (string) ( $lead->searched ?? '' ), true );

		if ( ! is_array( $items ) || ! $items ) {
			return $facts;
		}

		$list = implode(
			', ',
			array_map(
				static function ( $item ) {
					return '“' . $item['t'] . '” (' . number_format_i18n( (int) $item['c'] ) . ')';
				},
				$items
			)
		);

		$facts = (array) $facts;

		$facts['google'] = 1 === count( $items )
			? array(
				'label' => __( 'Searched for in Google', 'dealroot' ),
				'value' => $items[0]['t'],
				'note'  => __( 'The only search that brought clicks to this page that day, from Search Console.', 'dealroot' ),
				'after' => 'campaign',
			)
			: array(
				'label' => __( 'Searched for in Google, probably', 'dealroot' ),
				'value' => $items[0]['t'],
				/* translators: %s: searches with their clicks, e.g. “florist hannover” (3) */
				'note'  => sprintf( __( 'Google does not name the search of one visit. Searches that brought clicks to this page that day: %s', 'dealroot' ), $list ),
				'after' => 'campaign',
			);

		return $facts;
	}

	/**
	 * The Search Console property of this site among those of the Google account: the domain
	 * property first, as it holds every address of the site.
	 *
	 * @return string|\WP_Error
	 */
	private static function find_property() {
		$sites = self::google( 'GET', '/sites' );

		if ( is_wp_error( $sites ) ) {
			return $sites;
		}

		$host   = (string) preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$best   = '';
		$prefix = '';

		foreach ( (array) ( $sites['siteEntry'] ?? array() ) as $site ) {
			$url = (string) ( $site['siteUrl'] ?? '' );

			if ( 'siteUnverifiedUser' === ( $site['permissionLevel'] ?? '' ) ) {
				continue;
			}

			if ( 'sc-domain:' . $host === $url ) {
				$best = $url;
				break;
			}

			if ( '' === $prefix && preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $host ) {
				$prefix = $url;
			}
		}

		$property = '' !== $best ? $best : $prefix;

		if ( '' === $property ) {
			/* translators: %s: domain, e.g. example.com */
			return new \WP_Error( 'no_property', sprintf( __( 'This Google account has no Search Console property for %s. Sign in with the account that has it, or add the site in Search Console first.', 'dealroot' ), $host ) );
		}

		return $property;
	}

	/**
	 * A request to Search Console with an access token, fetched again once when it expired.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path below the API address.
	 * @param array|null $body   JSON body.
	 * @return array|\WP_Error
	 */
	private static function google( $method, $path, $body = null ) {
		foreach ( array( false, true ) as $fresh ) {
			$token = self::access( $fresh );

			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$response = wp_remote_request(
				self::API . $path,
				array(
					'method'  => $method,
					'timeout' => 20,
					'headers' => array_filter(
						array(
							'Authorization' => 'Bearer ' . $token,
							'Content-Type'  => null === $body ? '' : 'application/json',
						)
					),
					'body'    => null === $body ? null : wp_json_encode( $body ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( 401 !== $status ) {
				break;
			}
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();

		if ( $status >= 200 && $status < 300 ) {
			return $data;
		}

		/* translators: %s: error message from Google */
		$message = sprintf( __( 'Google reported an error: %s', 'dealroot' ), sanitize_text_field( (string) ( $data['error']['message'] ?? 'HTTP ' . $status ) ) );

		if ( 403 === $status ) {
			self::save( array( 'error' => $message ) );
		}

		return new \WP_Error( 'google_error', $message );
	}

	/**
	 * Access token for about an hour, from Dealroot Cloud.
	 *
	 * @param bool $fresh Ask again instead of using the kept one.
	 * @return string|\WP_Error
	 */
	private static function access( $fresh = false ) {
		$kept = $fresh ? false : get_transient( self::ACCESS );

		if ( is_string( $kept ) && '' !== $kept ) {
			return $kept;
		}

		$result = Ai::cloud( 'POST', '/v1/search/token', array( 'token' => self::state()['token'] ) );

		if ( is_wp_error( $result ) ) {
			if ( 'reconnect_required' === $result->get_error_code() ) {
				self::save(
					array(
						'token' => '',
						'error' => __( 'Access to Google was revoked or has expired. Please connect Search Console again.', 'dealroot' ),
					)
				);
			}

			return $result;
		}

		$token = (string) ( $result['access_token'] ?? '' );

		if ( '' === $token ) {
			return new \WP_Error( 'invalid_response', __( 'Dealroot Cloud did not answer as expected. Please try again later.', 'dealroot' ) );
		}

		set_transient( self::ACCESS, $token, max( 60, (int) ( $result['expires_in'] ?? 3600 ) - 300 ) );

		return $token;
	}

	/**
	 * Sends the browser to Google's sign-in.
	 */
	public static function handle_connect() {
		self::check( 'dealroot_search_connect' );

		$back   = wp_nonce_url( admin_url( 'admin-post.php?action=dealroot_search_return' ), 'dealroot_search_return' );
		$result = Ai::cloud( 'POST', '/v1/search/oauth/start', array( 'return_url' => html_entity_decode( $back, ENT_QUOTES ) ) );

		if ( is_wp_error( $result ) || empty( $result['url'] ) || 0 !== strpos( (string) $result['url'], 'https://accounts.google.com/' ) ) {
			self::back( is_wp_error( $result ) ? Ai::message( $result ) : __( 'Dealroot Cloud did not answer as expected. Please try again later.', 'dealroot' ) );
		}

		wp_safe_redirect( (string) $result['url'] );
		exit;
	}

	/**
	 * The browser comes back from Google: the site collects its token and finds its property.
	 */
	public static function handle_return() {
		self::check( 'dealroot_search_return' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified in self::check().
		$error = isset( $_GET['dealroot_search_error'] ) ? sanitize_key( wp_unslash( $_GET['dealroot_search_error'] ) ) : '';
		$grant = isset( $_GET['dealroot_search_grant'] ) ? sanitize_text_field( wp_unslash( $_GET['dealroot_search_grant'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' !== $error || '' === $grant ) {
			self::back( 'scope_denied' === $error ? __( 'Please allow Dealroot to read Search Console, and connect again.', 'dealroot' ) : __( 'Search Console was not connected.', 'dealroot' ) );
		}

		$claimed = Ai::cloud( 'POST', '/v1/search/oauth/claim', array( 'grant' => $grant ) );

		if ( is_wp_error( $claimed ) || empty( $claimed['token'] ) ) {
			self::back( is_wp_error( $claimed ) ? Ai::message( $claimed ) : __( 'Search Console was not connected.', 'dealroot' ) );
		}

		delete_transient( self::ACCESS );
		self::save(
			array(
				'token'    => (string) $claimed['token'],
				'property' => '',
				'error'    => '',
			)
		);

		$property = self::find_property();

		if ( is_wp_error( $property ) ) {
			self::save( array( 'error' => $property->get_error_message() ) );
			self::back( $property->get_error_message() );
		}

		self::save( array( 'property' => $property ) );
		self::schedule();

		self::back( '', 'connected' );
	}

	/**
	 * Disconnects and asks Google to revoke the access.
	 */
	public static function handle_disconnect() {
		self::check( 'dealroot_search_disconnect' );

		if ( '' !== self::state()['token'] ) {
			Ai::cloud( 'POST', '/v1/search/oauth/revoke', array( 'token' => self::state()['token'] ) );
		}

		delete_option( self::OPTION );
		delete_transient( self::ACCESS );
		wp_unschedule_hook( self::HOOK );

		self::back( '', 'disconnected' );
	}

	/**
	 * Checks the nonce and the user.
	 *
	 * @param string $action Nonce action.
	 */
	private static function check( $action ) {
		check_admin_referer( $action );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'dealroot' ), 403 );
		}
	}

	/**
	 * Back to the settings with the result.
	 *
	 * @param string $error Error message, empty on success.
	 * @param string $done  What was done.
	 */
	private static function back( $error, $done = '' ) {
		set_transient(
			'dealroot_search_result_' . get_current_user_id(),
			array(
				'error' => $error,
				'done'  => $done,
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin\Admin::SETTINGS_PAGE ) . '#dealroot-section-search' );
		exit;
	}

	/**
	 * The result of the last action, once.
	 *
	 * @return array|null
	 */
	public static function take_result() {
		$key    = 'dealroot_search_result_' . get_current_user_id();
		$result = get_transient( $key );

		delete_transient( $key );

		return is_array( $result ) ? $result : null;
	}
}
