<?php
/**
 * Google Sheets.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps every lead as a row of a Google Sheet, both ways: a change in WordPress changes the row,
 * a deleted lead loses its row, and what the team changes in the sheet comes back every few
 * minutes: name, email, phone, status, value and currency, and a deleted row deletes the lead.
 * The owner signs in to Google once; Dealroot creates the sheet in their Drive.
 *
 * The sign-in goes through Dealroot Cloud, which holds the OAuth client secret. The site keeps a
 * sealed refresh token that only works through the cloud, gets an access token for an hour from
 * there, and sends the rows to Google itself. The permission is drive.file: only the sheets
 * Dealroot created, nothing else in Drive.
 */
class Sheets {

	const OPTION = 'dealroot_sheets';
	const HOOK   = 'dealroot_send_sheets';
	const PULL   = 'dealroot_sheets_pull';
	const ACCESS = 'dealroot_sheets_access';
	const SEEN   = 'dealroot_sheets_seen';
	const API    = 'https://sheets.googleapis.com/v4/spreadsheets';

	/**
	 * Columns the team can change in the sheet, by their index in the row.
	 */
	const EDITABLE = array(
		2 => 'name',
		3 => 'email',
		4 => 'phone',
		6 => 'status',
		7 => 'value',
		8 => 'currency',
	);

	/**
	 * Seconds between two looks at the sheet.
	 */
	const PULL_EVERY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Most leads deleted at once because their rows are gone. More missing rows look like a
	 * cleared or replaced sheet rather than deleted leads, so nothing is deleted then.
	 */
	const DELETE_LIMIT = 10;

	/**
	 * True while changes from the sheet are written, so they are not sent back to it.
	 *
	 * @var bool
	 */
	private static $pulling = false;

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
		add_action( 'dealroot_lead_updated', array( $this, 'queue' ), 20 );
		add_action( 'dealroot_leads_deleted', array( $this, 'remove' ), 20 );
		add_action( self::HOOK, array( $this, 'deliver' ) );
		add_action( self::PULL, array( __CLASS__, 'pull' ) );
		add_action( 'init', array( __CLASS__, 'schedule_pull' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Five minutes, the sheet is read once then.
		add_filter( 'allowed_redirect_hosts', array( $this, 'redirect_hosts' ) );

		foreach ( array( 'connect', 'return', 'disconnect', 'fill', 'new_sheet', 'deletes' ) as $action ) {
			add_action( 'admin_post_dealroot_sheets_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	/**
	 * Stored state.
	 *
	 * @return array{token: string, id: string, url: string, tab: string, title: string, error: string, gid: string, deletes: bool, pulled: int, checks: bool}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'token'   => '',
				'id'      => '',
				'url'     => '',
				'tab'     => '',
				'title'   => '',
				'error'   => '',
				'gid'     => '',
				'deletes' => true,
				'pulled'  => 0,
				'checks'  => false,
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
		if ( ! self::$pulling && self::ready() && ! wp_next_scheduled( self::HOOK, array( (int) $lead_id ) ) ) {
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
			// A lead marked as spam leaves the sheet; marked as not spam, it comes back.
			if ( $lead && isset( self::seen()[ (int) $lead_id ] ) ) {
				self::forget( array( (int) $lead_id ) );
				self::delete_rows( array( (int) $lead_id ) );
			}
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
			Clock::date( $format, (int) strtotime( $lead->created_at . ' UTC' ) ),
			(string) $lead->name,
			(string) $lead->email,
			(string) $lead->phone,
			(string) $lead->form_name,
			$statuses[ $lead->status ] ?? $lead->status,
			null === $lead->value ? '' : (float) $lead->value,
			(string) $lead->currency,
			$lead->won_at ? Clock::date( $format, (int) strtotime( $lead->won_at . ' UTC' ) ) : '',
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
		$lines = self::lines();

		if ( is_wp_error( $lines ) ) {
			return $lines;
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

		$seen = self::seen();

		foreach ( $rows as $row ) {
			$seen[ (int) $row[0] ] = self::signature( $row );
		}

		self::keep_seen( $seen );

		return true;
	}

	/**
	 * Removes the rows of deleted leads.
	 *
	 * @param int[] $ids Lead IDs.
	 */
	public function remove( $ids ) {
		$ids = array_map( 'intval', (array) $ids );

		if ( ! $ids || ! self::ready() ) {
			return;
		}

		self::forget( $ids );

		// The rows of leads deleted because their rows are gone are gone already.
		if ( ! self::$pulling ) {
			self::delete_rows( $ids );
		}
	}

	/**
	 * Drops the fingerprints of rows that are no longer in the sheet.
	 *
	 * @param int[] $ids Lead IDs.
	 */
	private static function forget( array $ids ) {
		$seen = self::seen();

		foreach ( $ids as $id ) {
			unset( $seen[ (int) $id ] );
		}

		self::keep_seen( $seen );
	}

	/**
	 * Deletes the rows of the given leads from the sheet.
	 *
	 * @param int[] $ids Lead IDs.
	 * @return int Rows deleted.
	 */
	private static function delete_rows( array $ids ) {
		if ( ! $ids || ! self::ready() ) {
			return 0;
		}

		$state = self::state();
		$gid   = self::gid();
		$lines = self::lines();

		if ( is_wp_error( $gid ) || is_wp_error( $lines ) ) {
			return 0;
		}

		$requests = array();
		$found    = array();

		foreach ( $ids as $id ) {
			if ( isset( $lines[ (string) $id ] ) && $lines[ (string) $id ] > 1 ) {
				$found[] = $lines[ (string) $id ];
			}
		}

		// From the bottom up, so the lines above keep their numbers.
		rsort( $found );

		foreach ( $found as $line ) {
			$requests[] = array(
				'deleteDimension' => array(
					'range' => array(
						'sheetId'    => (int) $gid,
						'dimension'  => 'ROWS',
						'startIndex' => $line - 1,
						'endIndex'   => $line,
					),
				),
			);
		}

		if ( ! $requests ) {
			return 0;
		}

		$result = self::google( 'POST', '/' . rawurlencode( $state['id'] ) . ':batchUpdate', array( 'requests' => $requests ) );

		return is_wp_error( $result ) ? 0 : count( $requests );
	}

	/**
	 * Line of each lead in the sheet, by its ID.
	 *
	 * @return array<string, int>|\WP_Error
	 */
	private static function lines() {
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

		return $lines;
	}

	/**
	 * Number of the tab of the leads, which Google needs to delete rows and to add checks.
	 *
	 * @return string|\WP_Error
	 */
	private static function gid() {
		$state = self::state();

		if ( '' !== $state['gid'] ) {
			return $state['gid'];
		}

		$sheet = self::google( 'GET', '/' . rawurlencode( $state['id'] ) . '?fields=sheets.properties(sheetId,title)' );

		if ( is_wp_error( $sheet ) ) {
			return $sheet;
		}

		foreach ( (array) ( $sheet['sheets'] ?? array() ) as $tab ) {
			if ( ( $tab['properties']['title'] ?? '' ) === $state['tab'] ) {
				$gid = (string) (int) ( $tab['properties']['sheetId'] ?? 0 );
				self::save( array( 'gid' => $gid ) );

				return $gid;
			}
		}

		return new \WP_Error( 'tab_missing', __( 'The tab of the leads is missing in the sheet.', 'dealroot' ) );
	}

	/**
	 * Every five minutes for WordPress's scheduler.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['dealroot_five_minutes'] = array(
			'interval' => self::PULL_EVERY,
			'display'  => __( 'Every five minutes', 'dealroot' ),
		);

		return $schedules;
	}

	/**
	 * Looks at the sheet every five minutes while one is connected.
	 */
	public static function schedule_pull() {
		$next = wp_next_scheduled( self::PULL );

		if ( self::ready() && ! $next ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'dealroot_five_minutes', self::PULL );
		} elseif ( ! self::ready() && $next ) {
			wp_unschedule_hook( self::PULL );
		}
	}

	/**
	 * Takes what the team changed in the sheet: the editable columns of a row that differ from
	 * what Dealroot last wrote or read there, and leads whose rows were deleted.
	 *
	 * @return int|\WP_Error Leads changed or deleted.
	 */
	public static function pull() {
		if ( ! self::ready() ) {
			return 0;
		}

		$state  = self::state();
		$tab    = "'" . str_replace( "'", "''", $state['tab'] ) . "'";
		$values = self::google( 'GET', '/' . rawurlencode( $state['id'] ) . '/values/' . rawurlencode( $tab . '!A2:I' ) . '?valueRenderOption=UNFORMATTED_VALUE' );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		if ( ! $state['checks'] ) {
			self::add_checks();
		}

		$rows     = (array) ( $values['values'] ?? array() );
		$statuses = Leads::statuses( array_map( 'intval', array_column( $rows, 0 ) ) );
		$seen     = self::seen();
		$first    = ! $seen;
		$present  = array();
		$stale    = array();
		$changed  = 0;

		self::$pulling = true;

		foreach ( $rows as $row ) {
			$id = (int) ( $row[0] ?? 0 );

			if ( $id <= 0 ) {
				continue;
			}

			// Rows of leads deleted or marked as spam in WordPress, e.g. while Google could not be
			// reached, are cleared from the sheet rather than read.
			$present[ $id ] = true;

			if ( $statuses && ( ! isset( $statuses[ $id ] ) || 'spam' === $statuses[ $id ] ) ) {
				$stale[] = $id;
				continue;
			}

			$signature      = self::signature( $row );

			if ( ( $seen[ $id ] ?? '' ) === $signature ) {
				continue;
			}

			// A row Dealroot has not seen before is taken as it is: only later changes count.
			if ( isset( $seen[ $id ] ) && self::apply( $id, $row ) ) {
				++$changed;
			}

			$seen[ $id ] = $signature;
		}

		$missing = $first ? array() : array_keys( array_diff_key( $seen, $present ) );

		if ( $missing && count( $missing ) > self::DELETE_LIMIT ) {
			self::save(
				array(
					/* translators: %s: number of rows */
					'error' => sprintf( __( '%s rows are missing in the sheet at once. To be safe, Dealroot deleted none of their leads. Add the existing leads again below if the sheet was cleared.', 'dealroot' ), number_format_i18n( count( $missing ) ) ),
				)
			);
		} elseif ( $missing ) {
			foreach ( $missing as $id ) {
				unset( $seen[ $id ] );
			}

			if ( $state['deletes'] ) {
				$existing = array_filter( $missing, array( Leads::class, 'get' ) );
				$changed += Leads::delete( $existing );
			}
		}

		self::$pulling = false;

		// A few at a time, the rest at the next look.
		$stale = array_slice( $stale, 0, self::DELETE_LIMIT );

		foreach ( $stale as $id ) {
			unset( $seen[ $id ] );
		}

		self::keep_seen( $seen );

		if ( $stale ) {
			self::delete_rows( $stale );
		}

		self::save( array( 'pulled' => time() ) );

		return $changed;
	}

	/**
	 * Writes what changed in a row to its lead.
	 *
	 * @param int   $id  Lead ID.
	 * @param array $row Row of the sheet.
	 * @return bool Whether the lead changed.
	 */
	private static function apply( $id, array $row ) {
		$lead = Leads::get( $id );

		if ( ! $lead ) {
			return false;
		}

		$changes = array();

		foreach ( self::EDITABLE as $index => $key ) {
			$cell = trim( (string) ( $row[ $index ] ?? '' ) );

			switch ( $key ) {
				case 'status':
					$status = self::status_of( $cell );

					if ( '' !== $status && $status !== $lead->status ) {
						$changes['status'] = $status;
					}
					break;

				case 'value':
					$value = '' === $cell ? null : self::number( $cell );

					if ( ( null === $value ) !== ( null === $lead->value ) || ( null !== $value && abs( $value - (float) $lead->value ) >= 0.005 ) ) {
						$changes['value'] = $value;
					}
					break;

				case 'currency':
					if ( '' !== $cell && strtoupper( $cell ) !== (string) $lead->currency ) {
						$changes['currency'] = strtoupper( $cell );
					}
					break;

				default:
					if ( $cell !== (string) $lead->{$key} ) {
						$changes[ $key ] = $cell;
					}
			}
		}

		return $changes && Leads::update( $id, $changes );
	}

	/**
	 * Status from the text of its cell: its name in the language of the site, or its key, which
	 * is its English name.
	 *
	 * @param string $text Cell.
	 * @return string Key, empty when unknown.
	 */
	private static function status_of( $text ) {
		$text = mb_strtolower( trim( $text ) );

		if ( in_array( $text, Leads::STATUSES, true ) ) {
			return $text;
		}

		foreach ( Leads::status_labels() as $key => $label ) {
			if ( mb_strtolower( $label ) === $text ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Number from a cell, which Google gives as a number or, when typed as text, e.g. "1.250,50".
	 *
	 * @param mixed $cell Cell.
	 * @return float|null
	 */
	private static function number( $cell ) {
		if ( is_numeric( $cell ) ) {
			return round( (float) $cell, 2 );
		}

		$text = preg_replace( '/[^\d,.\-]/', '', (string) $cell );

		// The last of comma and dot is the decimal mark.
		if ( strrpos( $text, ',' ) > strrpos( $text, '.' ) ) {
			$text = str_replace( array( '.', ',' ), array( '', '.' ), $text );
		} else {
			$text = str_replace( ',', '', $text );
		}

		return is_numeric( $text ) ? round( (float) $text, 2 ) : null;
	}

	/**
	 * Fingerprint of the editable columns of a row, the same for what Dealroot writes and what
	 * Google gives back.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function signature( array $row ) {
		$parts = array();

		foreach ( self::EDITABLE as $index => $key ) {
			$cell    = $row[ $index ] ?? '';
			$parts[] = 'value' === $key ? ( '' === $cell || null === $cell ? '' : (string) self::number( $cell ) ) : trim( (string) $cell );
		}

		return substr( md5( implode( "\x1f", $parts ) ), 0, 12 );
	}

	/**
	 * Fingerprints of the rows as Dealroot last wrote or read them, by lead ID.
	 *
	 * @return array<int, string>
	 */
	private static function seen() {
		$seen = get_option( self::SEEN, array() );

		return is_array( $seen ) ? $seen : array();
	}

	/**
	 * Keeps the fingerprints.
	 *
	 * @param array<int, string> $seen Fingerprints.
	 */
	private static function keep_seen( array $seen ) {
		update_option( self::SEEN, $seen, false );
	}

	/**
	 * Makes the status column a list to choose from, so a status typed by hand is always one
	 * Dealroot knows.
	 */
	private static function add_checks() {
		$state = self::state();
		$gid   = self::gid();

		if ( is_wp_error( $gid ) ) {
			return;
		}

		$options = array();

		foreach ( Leads::status_labels() as $label ) {
			$options[] = array( 'userEnteredValue' => $label );
		}

		$result = self::google(
			'POST',
			'/' . rawurlencode( $state['id'] ) . ':batchUpdate',
			array(
				'requests' => array(
					array(
						'setDataValidation' => array(
							'range' => array(
								'sheetId'          => (int) $gid,
								'startRowIndex'    => 1,
								'startColumnIndex' => 6,
								'endColumnIndex'   => 7,
							),
							'rule'  => array(
								'condition'    => array(
									'type'   => 'ONE_OF_LIST',
									'values' => $options,
								),
								'strict'       => true,
								'showCustomUi' => true,
							),
						),
					),
				),
			)
		);

		if ( ! is_wp_error( $result ) ) {
			self::save( array( 'checks' => true ) );
		}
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
				'tab'    => $tab,
				'title'  => $title,
				'error'  => '',
				'gid'    => '',
				'checks' => false,
			)
		);

		delete_option( self::SEEN );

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
		delete_option( self::SEEN );
		delete_transient( self::ACCESS );
		wp_unschedule_hook( self::HOOK );
		wp_unschedule_hook( self::PULL );
	}

	/**
	 * Turns on or off that a deleted row deletes its lead.
	 */
	public function handle_deletes() {
		self::check( 'dealroot_sheets_deletes' );

		self::save( array( 'deletes' => ! self::state()['deletes'] ) );

		self::back( '' );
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
