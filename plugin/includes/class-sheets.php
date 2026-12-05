<?php
/**
 * Google Sheets.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Writes every lead as a row into a Google Sheet, and updates the row when its status or value
 * changes. The owner signs in to Google once; Dealroot creates the sheet in their Drive.
 *
 * The sign-in goes through Dealroot Cloud, which holds the OAuth client secret. The site keeps a
 * sealed refresh token that only works through the cloud, gets an access token for an hour from
 * there, and sends the rows to Google itself. The permission is drive.file: only the sheets
 * Dealroot created, nothing else in Drive.
 */
class Sheets {

	const OPTION = 'dealroot_sheets';
	const HOOK   = 'dealroot_send_sheets';
	const ACCESS = 'dealroot_sheets_access';
	const API    = 'https://sheets.googleapis.com/v4/spreadsheets';

	/**
	 * Rows per request when the existing leads are added.
	 */
	const BATCH = 200;

	/**
	 * Most leads added at once.
	 */
	const FILL_LIMIT = 2000;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'dealroot_lead_created', array( $this, 'queue' ), 20 );
		add_action( 'dealroot_lead_status_changed', array( $this, 'queue' ), 20 );
		add_action( self::HOOK, array( $this, 'deliver' ) );
		add_filter( 'allowed_redirect_hosts', array( $this, 'redirect_hosts' ) );

		foreach ( array( 'connect', 'return', 'disconnect', 'fill', 'new_sheet' ) as $action ) {
			add_action( 'admin_post_dealroot_sheets_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	/**
	 * Stored state.
	 *
	 * @return array{token: string, id: string, url: string, tab: string, title: string, error: string}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'token' => '',
				'id'    => '',
				'url'   => '',
				'tab'   => '',
				'title' => '',
				'error' => '',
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
	 * Whether a Google account is connected.
	 *
	 * @return bool
	 */
	public static function connected() {
		return '' !== self::state()['token'];
	}

	/**
	 * Whether leads go to a sheet.
	 *
	 * @return bool
	 */
	public static function ready() {
		$state = self::state();

		return '' !== $state['token'] && '' !== $state['id'];
	}

	/**
	 * Lets the browser go to Google's sign-in.
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public function redirect_hosts( $hosts ) {
		$hosts[] = 'accounts.google.com';

		return $hosts;
	}

	/**
	 * Queues a lead, so visitors and admins never wait for Google.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public function queue( $lead_id ) {
		if ( self::ready() && ! wp_next_scheduled( self::HOOK, array( (int) $lead_id ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( (int) $lead_id ) );
		}
	}

	/**
	 * Sends a queued lead.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public function deliver( $lead_id ) {
		$lead = Leads::get( $lead_id );

		if ( ! $lead || 'spam' === $lead->status ) {
			return;
		}

		$result = self::send( array( self::row( $lead ) ) );

		if ( is_wp_error( $result ) && ! empty( $result->get_error_data()['retry'] ) && ! wp_next_scheduled( self::HOOK, array( (int) $lead_id ) ) ) {
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::HOOK, array( (int) $lead_id ) );
		}
	}

	/**
	 * Column names, in the language of the site.
	 *
	 * @return string[]
	 */
	public static function headers() {
		return array(
			__( 'ID', 'dealroot' ),
			__( 'Date', 'dealroot' ),
			__( 'Name', 'dealroot' ),
			__( 'Email', 'dealroot' ),
			__( 'Phone', 'dealroot' ),
			__( 'Form', 'dealroot' ),
			__( 'Status', 'dealroot' ),
			__( 'Value', 'dealroot' ),
			__( 'Currency', 'dealroot' ),
			__( 'Won on', 'dealroot' ),
			__( 'Channel', 'dealroot' ),
			__( 'Source', 'dealroot' ),
			__( 'Medium', 'dealroot' ),
			__( 'Campaign', 'dealroot' ),
			__( 'Keyword', 'dealroot' ),
			__( 'Landing page', 'dealroot' ),
			__( 'Message', 'dealroot' ),
			__( 'Open in WordPress', 'dealroot' ),
		);
	}

	/**
	 * One lead as a row, in the order of the headers. The values are sent as they are, so a
	 * text starting with "=" stays text and is never run as a formula.
	 *
	 * @param object $lead Lead row.
	 * @return array
	 */
	public static function row( $lead ) {
		$statuses = Leads::status_labels();
		$fields   = array();
		$format   = 'Y-m-d H:i';

		foreach ( (array) json_decode( (string) $lead->fields, true ) as $field ) {
			$value    = $field['value'] ?? '';
			$fields[] = ( $field['label'] ?? '' ) . ': ' . ( is_scalar( $value ) ? $value : implode( ', ', array_map( 'strval', (array) $value ) ) );
		}

		return array(
			(int) $lead->id,
			wp_date( $format, (int) strtotime( $lead->created_at . ' UTC' ) ),
			(string) $lead->name,
			(string) $lead->email,
			(string) $lead->phone,
			(string) $lead->form_name,
			$statuses[ $lead->status ] ?? $lead->status,
			null === $lead->value ? '' : (float) $lead->value,
			(string) $lead->currency,
			$lead->won_at ? wp_date( $format, (int) strtotime( $lead->won_at . ' UTC' ) ) : '',
			Attribution::channel_label( $lead->channel ),
			(string) $lead->source,
			(string) $lead->medium,
			(string) $lead->campaign,
			Attribution::keyword_of( (array) $lead ),
			(string) $lead->landing_page,
			mb_substr( implode( "\n", $fields ), 0, 40000 ),
			admin_url( 'admin.php?page=dealroot&lead=' . (int) $lead->id ),
		);
	}

	/**
	 * Writes rows: a lead already in the sheet gets its row replaced, a new one is added below.
	 *
	 * @param array[] $rows Rows.
	 * @return true|\WP_Error
	 */
	public static function send( array $rows ) {
		if ( ! self::ready() ) {
			return new \WP_Error( 'not_connected', __( 'Google Sheets is not connected.', 'dealroot' ) );
		}

		$state = self::state();
		$tab   = "'" . str_replace( "'", "''", $state['tab'] ) . "'";
		$ids   = self::google( 'GET', '/' . rawurlencode( $state['id'] ) . '/values/' . rawurlencode( $tab . '!A:A' ) );

		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$lines = array();

		foreach ( (array) ( $ids['values'] ?? array() ) as $index => $cell ) {
			$lines[ (string) ( $cell[0] ?? '' ) ] = $index + 1;
		}

		$update = array();
		$append = array();

		foreach ( $rows as $row ) {
			$line = $lines[ (string) $row[0] ] ?? 0;

			if ( $line > 1 ) {
				$update[] = array(
					'range'  => $tab . '!A' . $line,
					'values' => array( $row ),
				);
			} else {
				$append[] = $row;
			}
		}

		if ( $update ) {
			$result = self::google(
				'POST',
				'/' . rawurlencode( $state['id'] ) . '/values:batchUpdate',
				array(
					'valueInputOption' => 'RAW',
					'data'             => $update,
				)
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( $append ) {
			$result = self::google(
				'POST',
				'/' . rawurlencode( $state['id'] ) . '/values/' . rawurlencode( $tab . '!A1' ) . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS',
				array( 'values' => $append )
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( '' !== $state['error'] ) {
			self::save( array( 'error' => '' ) );
		}

		return true;
	}

	/**
	 * Creates the sheet, with the column names in bold and the first row frozen.
	 *
	 * @return true|\WP_Error
	 */
	public static function create() {
		$tab = __( 'Leads', 'dealroot' );
		/* translators: %s: site name */
		$title  = sprintf( __( 'Leads of %s', 'dealroot' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		$header = array();

		foreach ( self::headers() as $name ) {
			$header[] = array(
				'userEnteredValue'  => array( 'stringValue' => $name ),
				'userEnteredFormat' => array( 'textFormat' => array( 'bold' => true ) ),
			);
		}

		$sheet = self::google(
			'POST',
			'',
			array(
				'properties' => array( 'title' => $title ),
				'sheets'     => array(
					array(
						'properties' => array(
							'title'          => $tab,
							'gridProperties' => array( 'frozenRowCount' => 1 ),
						),
						'data'       => array(
							array(
								'startRow'    => 0,
								'startColumn' => 0,
								'rowData'     => array( array( 'values' => $header ) ),
							),
						),
					),
				),
			)
		);

		if ( is_wp_error( $sheet ) ) {
			return $sheet;
		}

		if ( empty( $sheet['spreadsheetId'] ) ) {
			return new \WP_Error( 'invalid_response', __( 'Google did not create the sheet. Please try again.', 'dealroot' ) );
		}

		self::save(
			array(
				'id'    => sanitize_text_field( (string) $sheet['spreadsheetId'] ),
				'url'   => esc_url_raw( (string) ( $sheet['spreadsheetUrl'] ?? '' ) ),
				'tab'   => $tab,
				'title' => $title,
				'error' => '',
			)
		);

		return true;
	}

	/**
	 * A request to the Sheets API with an access token, fetched again once when it expired.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path below the spreadsheets address.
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
				return new \WP_Error( 'unreachable', __( 'Google cannot be reached right now. The leads are sent later.', 'dealroot' ), array( 'retry' => true ) );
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

		if ( 404 === $status || 403 === $status ) {
			$message = __( 'The sheet was deleted or can no longer be opened. Create a new sheet below.', 'dealroot' );
			self::save(
				array(
					'id'    => '',
					'error' => $message,
				)
			);

			return new \WP_Error( 'sheet_missing', $message );
		}

		return new \WP_Error(
			'google_error',
			/* translators: %s: error message from Google */
			sprintf( __( 'Google reported an error: %s', 'dealroot' ), sanitize_text_field( (string) ( $data['error']['message'] ?? 'HTTP ' . $status ) ) ),
			array( 'retry' => 429 === $status || $status >= 500 )
		);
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

		$result = Ai::cloud( 'POST', '/v1/sheets/token', array( 'token' => self::state()['token'] ) );

		if ( is_wp_error( $result ) ) {
			if ( 'reconnect_required' === $result->get_error_code() ) {
				$message = __( 'Access to Google was revoked or has expired. Please connect Google Sheets again.', 'dealroot' );
				self::save(
					array(
						'token' => '',
						'error' => $message,
					)
				);

				return new \WP_Error( 'reconnect_required', $message );
			}

			return new \WP_Error( $result->get_error_code(), Ai::message( $result ), array( 'retry' => true ) );
		}

		$token = (string) ( $result['access_token'] ?? '' );

		if ( '' === $token ) {
			return new \WP_Error( 'invalid_response', __( 'Dealroot Cloud did not answer as expected. Please try again later.', 'dealroot' ), array( 'retry' => true ) );
		}

		set_transient( self::ACCESS, $token, max( 60, (int) ( $result['expires_in'] ?? 3600 ) - 300 ) );

		return $token;
	}

	/**
	 * Sends the browser to Google's sign-in.
	 */
	public function handle_connect() {
		self::check( 'dealroot_sheets_connect' );

		$back   = wp_nonce_url( admin_url( 'admin-post.php?action=dealroot_sheets_return' ), 'dealroot_sheets_return' );
		$result = Ai::cloud( 'POST', '/v1/sheets/oauth/start', array( 'return_url' => html_entity_decode( $back, ENT_QUOTES ) ) );

		if ( is_wp_error( $result ) || empty( $result['url'] ) || 0 !== strpos( (string) $result['url'], 'https://accounts.google.com/' ) ) {
			self::back( is_wp_error( $result ) ? Ai::message( $result ) : __( 'Dealroot Cloud did not answer as expected. Please try again later.', 'dealroot' ) );
		}

		wp_safe_redirect( (string) $result['url'] );
		exit;
	}

	/**
	 * The browser comes back from Google: the site collects its token and creates the sheet.
	 */
	public function handle_return() {
		self::check( 'dealroot_sheets_return' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified in self::check().
		$error = isset( $_GET['dealroot_sheets_error'] ) ? sanitize_key( wp_unslash( $_GET['dealroot_sheets_error'] ) ) : '';
		$grant = isset( $_GET['dealroot_sheets_grant'] ) ? sanitize_text_field( wp_unslash( $_GET['dealroot_sheets_grant'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' !== $error || '' === $grant ) {
			self::back( 'scope_denied' === $error ? __( 'Please allow Dealroot to create and edit its own sheets, and connect again.', 'dealroot' ) : __( 'Google Sheets was not connected.', 'dealroot' ) );
		}

		$claimed = Ai::cloud( 'POST', '/v1/sheets/oauth/claim', array( 'grant' => $grant ) );

		if ( is_wp_error( $claimed ) || empty( $claimed['token'] ) ) {
			self::back( is_wp_error( $claimed ) ? Ai::message( $claimed ) : __( 'Google Sheets was not connected.', 'dealroot' ) );
		}

		delete_transient( self::ACCESS );
		self::save(
			array(
				'token' => (string) $claimed['token'],
				'id'    => '',
				'error' => '',
			)
		);

		$created = self::create();
		$added   = is_wp_error( $created ) ? $created : self::fill();

		self::back( is_wp_error( $added ) ? $added->get_error_message() : '', 'connected', is_wp_error( $added ) ? 0 : $added );
	}

	/**
	 * Creates a new sheet, e.g. after the old one was deleted.
	 */
	public function handle_new_sheet() {
		self::check( 'dealroot_sheets_new_sheet' );

		$created = self::create();
		$added   = is_wp_error( $created ) ? $created : self::fill();

		self::back( is_wp_error( $added ) ? $added->get_error_message() : '', 'connected', is_wp_error( $added ) ? 0 : $added );
	}

	/**
	 * Disconnects. The sheet stays in the owner's Drive.
	 */
	public function handle_disconnect() {
		self::check( 'dealroot_sheets_disconnect' );

		self::disconnect();

		self::back( '', 'disconnected' );
	}

	/**
	 * Forgets the connection and asks Google to revoke the access.
	 */
	public static function disconnect() {
		if ( self::connected() ) {
			Ai::cloud( 'POST', '/v1/sheets/oauth/revoke', array( 'token' => self::state()['token'] ) );
		}

		delete_option( self::OPTION );
		delete_transient( self::ACCESS );
		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * Adds the existing leads to the sheet.
	 */
	public function handle_fill() {
		self::check( 'dealroot_sheets_fill' );

		$added = self::fill();

		self::back( is_wp_error( $added ) ? $added->get_error_message() : '', 'filled', is_wp_error( $added ) ? 0 : $added );
	}

	/**
	 * Writes the existing leads, the oldest first, up to the limit.
	 *
	 * @return int|\WP_Error Number of leads.
	 */
	public static function fill() {
		$rows  = array();
		$page  = 1;
		$added = 0;

		do {
			$batch = Leads::query(
				array(
					'per_page' => self::BATCH,
					'page'     => $page,
					'orderby'  => 'created_at',
					'order'    => 'ASC',
				)
			);

			foreach ( $batch['items'] as $lead ) {
				$rows[] = self::row( $lead );
			}

			$added += count( $batch['items'] );
			++$page;
		} while ( $batch['items'] && $added < $batch['total'] && $added < self::FILL_LIMIT );

		foreach ( array_chunk( $rows, self::BATCH ) as $chunk ) {
			$result = self::send( $chunk );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return count( $rows );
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
	 * @param int    $count Leads added.
	 */
	private static function back( $error, $done = '', $count = 0 ) {
		set_transient(
			'dealroot_sheets_result_' . get_current_user_id(),
			array(
				'error' => $error,
				'done'  => $done,
				'count' => (int) $count,
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin\Admin::SETTINGS_PAGE ) . '#dealroot-section-sheets' );
		exit;
	}

	/**
	 * The result of the last action, once.
	 *
	 * @return array|null
	 */
	public static function take_result() {
		$key    = 'dealroot_sheets_result_' . get_current_user_id();
		$result = get_transient( $key );

		delete_transient( $key );

		return is_array( $result ) ? $result : null;
	}
}
