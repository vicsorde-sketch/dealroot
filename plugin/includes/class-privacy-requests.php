<?php
/**
 * Requests about personal data that arrive through a form.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Notices when someone asks in an enquiry to delete their data or for a copy of it, as the GDPR
 * allows (Art. 15 and 17). Such a request has to be answered within a month. The lead says so, with
 * the date, and one click starts the request in the privacy tools of WordPress, which confirm the
 * address by email and then export or erase the data, Dealroot leads included.
 *
 * The words are recognised in the text of the form; the AI assistant, when it is on, catches the
 * other ways of saying it.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Privacy_Requests {

	/**
	 * Words for a request to delete the data, as regular expressions.
	 */
	const DELETE = array(
		'(daten|angaben)\W+(\w+\W+){0,3}(löschen|entfernen)',
		'löschung\W+(\w+\W+){0,2}(daten|angaben)',
		'(lösch|entfern)\w*\W+(\w+\W+){0,3}(meine|unsere|alle)\W+(\w+\W+){0,1}(daten|angaben)',
		'(delete|erase|remove)\W+(\w+\W+){0,2}(data|details|information)',
		'right\W+to\W+(be\W+forgotten|erasure)',
		'recht\W+auf\W+(löschung|vergessenwerden)',
		'(supprimer|effacer)\W+(\w+\W+){0,2}(données|informations)',
		'(borrar|eliminar|suprimir)\W+(\w+\W+){0,2}datos',
		'(cancellare|eliminare)\W+(\w+\W+){0,2}dati',
		'(verwijder|wis)\w*\W+(\w+\W+){0,2}gegevens',
		'(usu[nń]|skasowa[cć])\w*\W+(\w+\W+){0,2}dan',
		'(удалит|видалит)\w*\W+(\w+\W+){0,2}(данн|дан)',
	);

	/**
	 * Words for a request for a copy of the data.
	 */
	const ACCESS = array(
		'auskunft\W+(\w+\W+){0,3}(dsgvo|art\W*15|daten)',
		'(dsgvo|datenschutz)\w*\W+(\w+\W+){0,2}auskunft',
		'datenauskunft',
		'(subject\W+)?access\W+request',
		'(copy|access)\W+(\w+\W+){0,1}(of|to)\W+(\w+\W+){0,1}(my|the)\W+(personal\W+)?data',
		'what\W+(personal\W+)?data\W+(\w+\W+){0,2}(hold|keep|store)',
		'droit\W+d\W*acc[eè]s',
		'derecho\W+de\W+acceso',
		'diritto\W+di\W+accesso',
		'inzage\w*\W+(\w+\W+){0,2}gegevens',
	);

	/**
	 * Days within which the request is answered, by the rule of one month.
	 */
	const DAYS = 30;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'dealroot_lead_created', array( __CLASS__, 'detect' ), 5 );
		add_action( 'wp_ajax_dealroot_privacy_request', array( $this, 'ajax_start' ) );
		add_filter( 'dealroot_attention_items', array( __CLASS__, 'attention' ) );
	}

	/**
	 * What a text asks for: "delete", "access" or "".
	 *
	 * @param string $text Text of the form.
	 * @return string
	 */
	public static function kind( $text ) {
		$text = mb_strtolower( (string) $text );

		foreach ( array(
			'delete' => self::DELETE,
			'access' => self::ACCESS,
		) as $kind => $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( preg_match( '/(*UCP)' . $pattern . '/u', $text ) ) {
					return $kind;
				}
			}
		}

		return '';
	}

	/**
	 * Looks at a new lead.
	 *
	 * @param int $lead_id Lead ID.
	 */
	public static function detect( $lead_id ) {
		$lead = Leads::get( (int) $lead_id );

		if ( ! $lead || in_array( $lead->form_plugin, array( 'manual', 'woocommerce' ), true ) ) {
			return;
		}

		$kind = self::kind( Ai::text( $lead ) );

		if ( '' !== $kind ) {
			self::set( (int) $lead->id, array( 'privacy_request' => $kind ) );
		}
	}

	/**
	 * Last day to answer, as a timestamp.
	 *
	 * @param object $lead Lead.
	 * @return int
	 */
	public static function deadline( $lead ) {
		return (int) strtotime( $lead->created_at . ' UTC' ) + self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Where the request stands in WordPress: "", "pending", "confirmed", "completed" or "failed".
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function status( $lead ) {
		if ( empty( $lead->privacy_request_id ) || ! function_exists( 'wp_get_user_request' ) ) {
			return '';
		}

		$request = wp_get_user_request( (int) $lead->privacy_request_id );

		return $request ? str_replace( 'request-', '', (string) $request->status ) : '';
	}

	/**
	 * Starts the request in the privacy tools of WordPress and sends the person the link to
	 * confirm it, so the data goes only to whoever owns the address.
	 *
	 * @param object $lead Lead.
	 * @return int|\WP_Error ID of the request.
	 */
	public static function start( $lead ) {
		if ( ! in_array( (string) $lead->privacy_request, array( 'delete', 'access' ), true ) || ! is_email( $lead->email ) ) {
			return new \WP_Error( 'dealroot_privacy', __( 'This lead has no email address, so the request cannot be confirmed. Answer it by phone or letter.', 'dealroot' ) );
		}

		if ( ! empty( $lead->privacy_request_id ) && '' !== self::status( $lead ) ) {
			return (int) $lead->privacy_request_id;
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$action  = 'delete' === $lead->privacy_request ? 'remove_personal_data' : 'export_personal_data';
		$request = wp_create_user_request( $lead->email, $action );

		// One is open already, e.g. started by hand under Tools.
		if ( is_wp_error( $request ) && 'duplicate_request' === $request->get_error_code() ) {
			$found   = get_posts(
				array(
					'post_type'   => 'user_request',
					'post_name'   => $action,
					'title'       => $lead->email,
					'post_status' => array( 'request-pending', 'request-confirmed' ),
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			$request = $found ? (int) $found[0] : $request;
		} elseif ( ! is_wp_error( $request ) ) {
			wp_send_user_request( $request );
		}

		if ( is_wp_error( $request ) ) {
			return $request;
		}

		self::set( (int) $lead->id, array( 'privacy_request_id' => (int) $request ) );

		return (int) $request;
	}

	/**
	 * The page of the privacy tools for a request.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function tools_url( $lead ) {
		return admin_url( 'delete' === $lead->privacy_request ? 'erase-personal-data.php' : 'export-personal-data.php' );
	}

	/**
	 * Starts the request from the lead screen.
	 */
	public function ajax_start() {
		check_ajax_referer( 'dealroot_privacy_request', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only an administrator can start this.', 'dealroot' ) ), 403 );
		}

		$lead = Leads::get( isset( $_POST['lead'] ) ? absint( $_POST['lead'] ) : 0 );

		if ( ! $lead ) {
			wp_send_json_error( array( 'message' => __( 'This lead was deleted, or the link is not complete.', 'dealroot' ) ), 404 );
		}

		$request = self::start( $lead );

		if ( is_wp_error( $request ) ) {
			wp_send_json_error( array( 'message' => $request->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				/* translators: %s: email address */
				'message' => sprintf( __( 'Started. %s got an email to confirm the request. Once confirmed, finish it under Tools with one click.', 'dealroot' ), $lead->email ),
				'url'     => self::tools_url( $lead ),
			)
		);
	}

	/**
	 * Requests nobody took care of yet, the oldest first.
	 *
	 * @return object[]
	 */
	public static function open() {
		global $wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, email, created_at, privacy_request FROM %i WHERE privacy_request <> '' AND privacy_request_id = 0 AND created_at >= %s ORDER BY created_at ASC LIMIT 20",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - 2 * self::DAYS * DAY_IN_SECONDS )
			)
		);
	}

	/**
	 * Open requests in "Needs your attention".
	 *
	 * @param array[] $items Items.
	 * @return array[]
	 */
	public static function attention( $items ) {
		$open = self::open();

		if ( ! $open ) {
			return $items;
		}

		array_unshift(
			$items,
			array(
				'tone'   => 'alert',
				'count'  => count( $open ),
				/* translators: %s: number of requests */
				'title'  => sprintf( _n( '%s request about personal data', '%s requests about personal data', count( $open ), 'dealroot' ), number_format_i18n( count( $open ) ) ),
				'text'   => sprintf(
					/* translators: %s: date */
					__( 'Someone asked to delete their data or for a copy of it. Answer by %s at the latest.', 'dealroot' ),
					Clock::date( get_option( 'date_format' ), self::deadline( $open[0] ) )
				),
				'url'    => Admin\Shell::url( Admin\Admin::PAGE, array( 'lead' => (int) $open[0]->id ) ),
				'action' => __( 'Open', 'dealroot' ),
			)
		);

		return $items;
	}

	/**
	 * The line for Telegram and the marks.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function line( $lead ) {
		if ( 'delete' === $lead->privacy_request ) {
			/* translators: %s: date */
			return sprintf( __( 'Asks to delete their personal data (GDPR). Answer by %s.', 'dealroot' ), Clock::date( get_option( 'date_format' ), self::deadline( $lead ) ) );
		}

		if ( 'access' === $lead->privacy_request ) {
			/* translators: %s: date */
			return sprintf( __( 'Asks what personal data you keep about them (GDPR). Answer by %s.', 'dealroot' ), Clock::date( get_option( 'date_format' ), self::deadline( $lead ) ) );
		}

		return '';
	}

	/**
	 * Stores columns of a lead.
	 *
	 * @param int   $lead_id Lead ID.
	 * @param array $columns Columns.
	 */
	private static function set( $lead_id, array $columns ) {
		global $wpdb;

		$wpdb->update( Installer::table(), $columns, array( 'id' => (int) $lead_id ) );
	}
}
