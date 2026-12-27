<?php
/**
 * Jotform.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Attribution;
use Dealroot\Capture;
use Dealroot\Clarity;
use Dealroot\Leads;
use Dealroot\Visitor;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Forms embedded from Jotform.
 *
 * Jotform sends the answers from its own servers, which know nothing of the visit. So the tracker
 * tells the site when a visitor starts an embedded form, and the site keeps the source of that
 * visit for a few hours under a hash of the form and the IP address. The webhook carries both,
 * which puts the answers and the source together without hidden fields in the form.
 */
class Jotform {

	const KEY    = 'jotform';
	const OPTION = 'dealroot_jotform';
	const ROUTE  = '/jotform';

	/**
	 * How long the source of a started form is kept.
	 */
	const KEEP = 6 * HOUR_IN_SECONDS;

	/**
	 * How long after "sent" a submission may come from another IP address of the same visitor,
	 * e.g. IPv6 on the site and IPv4 at Jotform.
	 */
	const SENT = 3 * MINUTE_IN_SECONDS;

	/**
	 * Submissions per hour.
	 */
	const LIMIT = 500;

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Route for the webhook. Jotform opens the address without a login, so the key in it is
	 * what counts.
	 */
	public function routes() {
		register_rest_route(
			\Dealroot\Rest_Api::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => 'GET, POST',
				'callback'            => array( $this, 'receive' ),
				'permission_callback' => array( $this, 'allowed' ),
			)
		);
	}

	/**
	 * Checks the key and the rate limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function allowed( WP_REST_Request $request ) {
		$key   = (string) ( self::state()['key'] ?? '' );
		$given = $request->get_query_params()['key'] ?? '';

		if ( '' === $key || ! is_string( $given ) || ! hash_equals( $key, $given ) ) {
			return new WP_Error( 'dealroot_unauthorized', 'The key is missing or wrong.', array( 'status' => 401 ) );
		}

		$window = 'dealroot_jf_hits_' . gmdate( 'YmdH' );
		$hits   = (int) get_transient( $window ) + 1;

		set_transient( $window, $hits, HOUR_IN_SECONDS );

		if ( $hits > self::LIMIT ) {
			return new WP_Error( 'dealroot_rate_limited', 'Too many requests. Try again in an hour.', array( 'status' => 429 ) );
		}

		return true;
	}

	/**
	 * Saves a submission as a lead with the source of the visit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function receive( WP_REST_Request $request ) {
		// Someone opened the address in a browser to see whether it works.
		if ( 'GET' === $request->get_method() ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$data    = (array) $request->get_body_params();
		$form_id = self::digits( $data['formID'] ?? '' );
		$entry   = self::digits( $data['submissionID'] ?? '' );
		$answers = is_string( $data['rawRequest'] ?? null ) ? json_decode( $data['rawRequest'], true ) : null;

		if ( '' === $form_id || '' === $entry || ! is_array( $answers ) ) {
			return new WP_Error( 'dealroot_invalid', 'This is not a submission of a Jotform form.', array( 'status' => 400 ) );
		}

		$title  = isset( $data['formTitle'] ) && is_string( $data['formTitle'] ) ? sanitize_text_field( $data['formTitle'] ) : '';
		$fields = self::fields( $answers, is_string( $data['pretty'] ?? null ) ? $data['pretty'] : '' );
		$seen   = 'dealroot_jf_done_' . $entry;

		self::connect( $form_id, $title );

		// Jotform sends a submission again when it is edited or an answer took too long.
		if ( ! $fields || get_transient( $seen ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		set_transient( $seen, 1, WEEK_IN_SECONDS );

		$visit = self::take_visit( $form_id, is_string( $data['ip'] ?? null ) ? trim( $data['ip'] ) : '' );

		// Until the first submission arrived here, the page alone reported that a form was sent;
		// that lead without answers gives way to this one, unless someone worked on it already.
		$bare = empty( $visit['lead'] ) ? null : Leads::get( (int) $visit['lead'] );

		if ( $bare && self::KEY === $bare->form_plugin && 'new' === $bare->status && '' === trim( (string) $bare->note ) ) {
			Leads::delete( array( (int) $bare->id ) );
		}

		Attribution::restore( $visit['attribution'] ?? null );

		$lead_id = Capture::submission(
			self::KEY,
			$form_id,
			'' !== $title ? $title : 'Jotform',
			$fields,
			array( 'clarity' => (string) ( $visit['clarity'] ?? '' ) )
		);

		Attribution::restore( null );

		return new WP_REST_Response(
			array(
				'ok'      => true,
				'lead_id' => (int) $lead_id,
			),
			201
		);
	}

	/**
	 * Keeps the source of the current visitor for the submission Jotform will send.
	 *
	 * @param string $form_id Form ID, '' when the page does not show it.
	 * @param bool   $sent    Whether the visitor has sent the form.
	 */
	public static function remember_visit( $form_id, $sent = false ) {
		$attribution = Attribution::from_request();

		if ( ! $attribution ) {
			return;
		}

		$attribution['visitor'] = Visitor::for_lead( $attribution );

		$form_id = self::digits( $form_id );
		$key     = self::visit_key( $form_id, \Dealroot\Geo::visitor_ip() );
		$before  = get_transient( $key );
		$used    = is_array( $before ) ? (int) ( $before['used'] ?? 0 ) : 0;

		set_transient(
			$key,
			array(
				'attribution' => $attribution,
				'clarity'     => Clarity::from_request(),
				'used'        => $used,
			),
			self::KEEP
		);

		// The answers are often here before the page reports the form as sent.
		if ( $sent && $used < time() - self::SENT ) {
			$list   = 'dealroot_jf_sent_' . $form_id;
			$recent = array_diff( (array) get_transient( $list ), array( $key, '' ) );

			set_transient( $list, array_slice( array_merge( array_values( $recent ), array( $key ) ), -10 ), self::SENT );
		}
	}

	/**
	 * Notes the lead made from the page's report alone, to replace it once the answers arrive.
	 *
	 * @param string $form_id Form ID.
	 * @param int    $lead_id Lead ID.
	 */
	public static function remember_lead( $form_id, $lead_id ) {
		$key   = self::visit_key( self::digits( $form_id ), \Dealroot\Geo::visitor_ip() );
		$visit = get_transient( $key );
		$visit = is_array( $visit ) ? $visit : array();

		$visit['lead'] = (int) $lead_id;

		set_transient( $key, $visit, self::KEEP );
	}

	/**
	 * The visit a submission belongs to, by form and IP address. Without a match, the only
	 * visitor who sent this form within the last minutes.
	 *
	 * @param string $form_id Form ID.
	 * @param string $ip      IP address Jotform saw.
	 * @return array
	 */
	private static function take_visit( $form_id, $ip ) {
		$list = 'dealroot_jf_sent_' . $form_id;
		$sent = array_values( array_filter( (array) get_transient( $list ) ) );
		$keys = '' !== $ip ? array( self::visit_key( $form_id, $ip ), self::visit_key( '', $ip ) ) : array();

		if ( 1 === count( $sent ) ) {
			$keys[] = $sent[0];
		}

		foreach ( $keys as $key ) {
			$visit = get_transient( $key );

			if ( is_array( $visit ) ) {
				$kept         = $visit;
				$kept['used'] = time();
				unset( $kept['lead'] );

				// Kept for a second submission of the same visitor.
				set_transient( $key, $kept, self::KEEP );
				set_transient( $list, array_values( array_diff( $sent, array( $key ) ) ), self::SENT );

				return $visit;
			}
		}

		return array();
	}

	/**
	 * Name under which a visit is kept. The IP address is only part of a hash.
	 *
	 * @param string $form_id Form ID.
	 * @param string $ip      IP address.
	 * @return string
	 */
	private static function visit_key( $form_id, $ip ) {
		return 'dealroot_jf_' . md5( $form_id . '|' . $ip . '|' . wp_salt( 'nonce' ) );
	}

	/**
	 * Whether the submissions of a form arrive here with their answers.
	 *
	 * @param string $form_id Form ID; '' for any form.
	 * @return bool
	 */
	public static function is_connected( $form_id = '' ) {
		$forms = (array) ( self::state()['forms'] ?? array() );

		return '' === $form_id ? (bool) $forms : isset( $forms[ 'f' . self::digits( $form_id ) ] );
	}

	/**
	 * Address to paste into Jotform, with a key made on first use.
	 *
	 * @return string
	 */
	public static function url() {
		$state = self::state();

		if ( empty( $state['key'] ) ) {
			$state['key'] = wp_generate_password( 32, false );
			update_option( self::OPTION, $state, false );
		}

		return add_query_arg( 'key', $state['key'], rest_url( \Dealroot\Rest_Api::NAMESPACE_V1 . self::ROUTE ) );
	}

	/**
	 * Notes that a form sends its submissions here.
	 *
	 * @param string $form_id Form ID.
	 * @param string $title   Form title.
	 */
	private static function connect( $form_id, $title ) {
		$state = self::state();
		$name  = 'f' . $form_id;

		if ( ( $state['forms'][ $name ] ?? null ) === $title ) {
			return;
		}

		$state['forms'][ $name ] = $title;
		$state['forms']          = array_slice( $state['forms'], -200, null, true );

		update_option( self::OPTION, $state, false );
	}

	/**
	 * Stored key and forms.
	 *
	 * @return array
	 */
	private static function state() {
		$state = get_option( self::OPTION, array() );

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Answers as fields. Jotform names them by position and unique name, e.g. "q3_email"; the
	 * labels are only in the readable summary it sends along.
	 *
	 * @param array  $answers Decoded rawRequest.
	 * @param string $pretty  Summary such as "Name:Jane Doe, Email:jane@example.com".
	 * @return array
	 */
	private static function fields( array $answers, $pretty ) {
		$fields = array();
		$offset = 0;

		foreach ( $answers as $key => $value ) {
			$question = preg_match( '/^q\d+_(.+)$/', (string) $key, $match );
			$name     = $question ? $match[1] : (string) $key;

			// Beside the answers there are technical values and the addresses of uploaded files.
			if ( ! $question && ! self::is_upload( $value ) ) {
				continue;
			}

			// Card details have no place in a lead.
			if ( is_array( $value ) && preg_grep( '/^cc_/', array_keys( $value ) ) ) {
				continue;
			}

			$text = self::text( $value );

			if ( '' === $text || 0 === strpos( $text, 'data:' ) ) {
				continue;
			}

			$fields[] = array(
				'label' => self::label( $name, self::pattern( $value, $text ), $pretty, $offset ),
				'name'  => $name,
				'type'  => self::type( $name, $value, $text ),
				'value' => $text,
			);
		}

		return $fields;
	}

	/**
	 * Whether a value lists files uploaded to Jotform.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_upload( $value ) {
		$first = is_array( $value ) ? reset( $value ) : '';

		return is_string( $first ) && (bool) preg_match( '#^https://([a-z0-9-]+\.)*jotform\.(com|eu)/uploads/#i', $first );
	}

	/**
	 * Readable text of an answer: names, phone numbers, dates and addresses come in parts.
	 *
	 * @param mixed $value Answer.
	 * @return string
	 */
	private static function text( $value ) {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}

		if ( isset( $value['full'] ) && is_string( $value['full'] ) ) {
			return trim( $value['full'] );
		}

		if ( isset( $value['year'], $value['month'], $value['day'] ) ) {
			$date = trim( implode( '-', array( $value['year'], $value['month'], $value['day'] ) ), '-' );
			$time = isset( $value['hour'], $value['min'] ) && '' !== (string) $value['hour'] ? ' ' . $value['hour'] . ':' . $value['min'] . ' ' . ( $value['ampm'] ?? '' ) : '';

			return trim( $date . $time );
		}

		$parts = array();
		array_walk_recursive(
			$value,
			static function ( $part ) use ( &$parts ) {
				if ( is_scalar( $part ) && '' !== trim( (string) $part ) ) {
					$parts[] = trim( (string) $part );
				}
			}
		);

		return implode( isset( $value['first'] ) || isset( $value['last'] ) || isset( $value['area'] ) ? ' ' : ', ', $parts );
	}

	/**
	 * Pattern that finds an answer in the summary, which writes dates the way the form does.
	 *
	 * @param mixed  $value Answer.
	 * @param string $text  Readable answer.
	 * @return string
	 */
	private static function pattern( $value, $text ) {
		if ( ! is_array( $value ) || ! isset( $value['year'], $value['month'], $value['day'] ) ) {
			return preg_quote( $text, '/' );
		}

		$orders = array();
		foreach ( array( array( 'month', 'day', 'year' ), array( 'day', 'month', 'year' ), array( 'year', 'month', 'day' ) ) as $order ) {
			$parts = array();
			foreach ( $order as $part ) {
				$parts[] = '0*' . preg_quote( ltrim( (string) $value[ $part ], '0' ), '/' );
			}
			$orders[] = implode( '[\s\/.-]+', $parts );
		}

		return '(?:' . implode( '|', $orders ) . ')[^,]*';
	}

	/**
	 * Kind of a field, so the contact details are found.
	 *
	 * @param string $name  Unique name.
	 * @param mixed  $value Answer.
	 * @param string $text  Readable answer.
	 * @return string
	 */
	private static function type( $name, $value, $text ) {
		if ( is_email( $text ) ) {
			return 'email';
		}

		if ( is_array( $value ) ) {
			if ( isset( $value['area'] ) || ( isset( $value['full'] ) && preg_match( '/^[\d\s().+\/-]{6,}$/', $text ) ) ) {
				return 'tel';
			}

			return isset( $value['first'] ) || isset( $value['last'] ) ? 'name' : '';
		}

		return false !== strpos( $text, "\n" ) || preg_match( '/message|comment|question/i', $name ) ? 'textarea' : '';
	}

	/**
	 * Label of an answer from the summary, else the unique name in words. The summary has the
	 * order of the form, so each search goes on where the last one ended.
	 *
	 * @param string $name   Unique name.
	 * @param string $answer Pattern of the answer.
	 * @param string $pretty Summary.
	 * @param int    $offset Position in the summary.
	 * @return string
	 */
	private static function label( $name, $answer, $pretty, &$offset ) {
		$pattern = '/(?:^|, |\G)((?:(?!, )[^:]){1,200}):\s*' . $answer . '(?=, |\s*$)/u';

		if ( preg_match( $pattern, $pretty, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$offset = $match[0][1] + strlen( $match[0][0] );

			return trim( $match[1][0] );
		}

		$words = strtolower( preg_replace( array( '/^q\d+_/', '/(?<=[a-z])(?=[A-Z])/', '/_+/', '/\d+$/' ), array( '', ' ', ' ', '' ), $name ) );

		return '' !== trim( $words ) ? ucfirst( trim( $words ) ) : $name;
	}

	/**
	 * An ID of Jotform, which has digits only.
	 *
	 * @param mixed $id ID.
	 * @return string
	 */
	private static function digits( $id ) {
		$id = is_scalar( $id ) ? (string) $id : '';

		return preg_match( '/^\d{1,30}$/', $id ) ? $id : '';
	}
}
