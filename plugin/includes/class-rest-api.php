<?php
/**
 * Public REST endpoints used by the front-end script.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Receives form submissions without a dedicated integration and contact link clicks.
 */
class Rest_Api {

	const NAMESPACE_V1 = 'dealroot/v1';
	const MAX_FIELDS   = 50;
	const RATE_WINDOW  = 600;

	/**
	 * Addresses of a cart or checkout, in the languages of Dealroot.
	 */
	const CHECKOUT_PATH = '#/(checkout|kasse|warenkorb|cart|bezahlen|zahlung|payment|caisse|panier|carrito|pago|cassa|carrello|afrekenen|winkelwagen|koszyk|kasa|korzina|oformlenie-zakaza)(/|$)#iu';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * The tracker on the public pages of the site calls these routes for every visitor, logged in
	 * or not, and on pages served from a cache, where a nonce would be outdated, so they cannot
	 * ask for a nonce or a login. Instead, from_site() lets through only requests from the site's
	 * own pages, each callback limits the requests per visitor, and every value is sanitized
	 * before it is stored.
	 */
	public function routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/submit',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'form'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'fields' => array(
						'type'     => 'array',
						'required' => true,
					),
					'embed'  => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array_merge( array( '' ), array_keys( Forms\Registry::EMBEDS ) ),
					),
					'id'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'found'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'key'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'title'  => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/found',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'found' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'selector'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'form'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'newsletter' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'title'      => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/order',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'order' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'number'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'value'    => array(
						'type'     => 'number',
						'required' => true,
					),
					'currency' => array(
						'type'    => 'string',
						'default' => '',
					),
					'items'    => array(
						'type'    => 'array',
						'default' => array(),
					),
					'key'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'customer' => array(
						'type'    => 'object',
						'default' => array(),
					),
					'fields'   => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/contact',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'contact' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'fields' => array(
						'type'     => 'array',
						'required' => true,
					),
					'key'    => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/started',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'started' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'embed' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( Forms\Jotform::KEY ),
					),
					'id'    => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/visit',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'visit' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'touch' => array(
						'type'     => 'object',
						'required' => true,
					),
					'tz'    => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/live',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'live' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'id'          => array(
						'type'     => 'string',
						'required' => true,
					),
					'page'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'title'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'form'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'state'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'nudge'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'nudge_state' => array(
						'type'    => 'string',
						'default' => '',
					),
					'model'       => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/form',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'form' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'form'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'sent'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'field'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'source' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/click',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'click' ),
				'permission_callback' => array( $this, 'from_site' ),
				'args'                => array(
					'type'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_keys( Events::types() ),
					),
					'target' => array(
						'type'    => 'string',
						'default' => '',
					),
					'page'   => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Counts a form that was sent or left unfinished.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function form( \WP_REST_Request $request ) {
		if ( ! Settings::get( 'form_stats' ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		if ( Visits::is_bot( (string) $request->get_header( 'user_agent' ) ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$denied = $this->deny( $request, 'form', 60 );
		if ( $denied ) {
			return $denied;
		}

		$recorded = Form_Stats::record(
			sanitize_text_field( (string) $request->get_param( 'form' ) ),
			(bool) $request->get_param( 'sent' ),
			sanitize_text_field( (string) $request->get_param( 'field' ) ),
			sanitize_text_field( (string) $request->get_param( 'source' ) ),
			(bool) $request->get_param( 'paid' )
		);

		return new \WP_REST_Response( array( 'ok' => $recorded ), $recorded ? 201 : 200 );
	}

	/**
	 * Stores a form submission.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit( \WP_REST_Request $request ) {
		$denied = $this->deny( $request, 'submit', 10 );
		if ( $denied ) {
			return $denied;
		}

		$fields = array();
		foreach ( array_slice( (array) $request->get_param( 'fields' ), 0, self::MAX_FIELDS ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$value = $field['value'] ?? '';

			$fields[] = array(
				'label' => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
				'name'  => sanitize_text_field( (string) ( $field['name'] ?? '' ) ),
				'type'  => sanitize_key( (string) ( $field['type'] ?? '' ) ),
				'value' => is_array( $value ) ? array_map( 'sanitize_textarea_field', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ),
			);
		}

		if ( ! $fields || $this->seen_recently( 'submit', wp_json_encode( $fields ), 2 * MINUTE_IN_SECONDS ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$form  = mb_substr( sanitize_text_field( (string) $request->get_param( 'form' ) ), 0, 191 );
		$embed = sanitize_key( (string) $request->get_param( 'embed' ) );
		$found = (string) $request->get_param( 'found' );

		// A checkout is no enquiry, also when the payment fails and the buyer tries again: its
		// name and address are only kept for the order that may follow.
		if ( '' === $embed && self::is_checkout( (string) $request->get_header( 'referer' ) ) ) {
			if ( Orders::enabled() ) {
				Orders::checkout_contact( sanitize_key( (string) $request->get_param( 'key' ) ), Capture::contact_of( $fields ) );
			}

			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		// A form the scan did not find is only saved when it was switched on by itself or on
		// the Forms screen; a newsletter sign-up never is.
		if ( '' !== $found && ! Form_Discovery::record( $found, $form, (string) $request->get_header( 'referer' ), (string) $request->get_param( 'title' ), self::is_newsletter( $fields ) ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		Attribution::posted( $request->get_param( 'touch' ) );

		if ( isset( Forms\Registry::EMBEDS[ $embed ] ) ) {
			$form_id = mb_substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $request->get_param( 'id' ) ), 0, 64 );

			if ( Forms\Jotform::KEY === $embed ) {
				Forms\Jotform::remember_visit( $form_id, true );

				// The lead comes from Jotform itself, with the answers.
				if ( Forms\Jotform::is_connected( $form_id ) ) {
					return new \WP_REST_Response( array( 'ok' => true ), 200 );
				}
			}

			$lead_id = Capture::submission( $embed, $form_id, $form, $fields );

			if ( $lead_id && Forms\Jotform::KEY === $embed ) {
				Forms\Jotform::remember_lead( $form_id, $lead_id );
			}
		} else {
			$lead_id = Capture::submission( 'html', sanitize_title( $form ), $form, $fields );
		}

		Orders::remember( (string) $request->get_param( 'key' ), $lead_id );

		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * A visitor starts a form of a service that sends the answers from its own servers. Only the
	 * source of the visit is kept, for a few hours, until the submission arrives.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function started( \WP_REST_Request $request ) {
		$denied = $this->deny( $request, 'started', 20 );
		if ( $denied ) {
			return $denied;
		}

		Attribution::posted( $request->get_param( 'touch' ) );
		Forms\Jotform::remember_visit( (string) $request->get_param( 'id' ) );

		return new \WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Notes a form a visitor sent that is not saved as a lead, so it is listed on the Forms
	 * screen. Only its selector and name arrive, nothing that was typed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function found( \WP_REST_Request $request ) {
		$denied = $this->deny( $request, 'found', 10 );
		if ( $denied ) {
			return $denied;
		}

		$selector = (string) $request->get_param( 'selector' );

		if ( ! Form_Discovery::is_valid( $selector ) ) {
			return new \WP_Error( 'dealroot_invalid', 'Invalid form', array( 'status' => 400 ) );
		}

		Form_Discovery::record(
			$selector,
			(string) $request->get_param( 'form' ),
			(string) $request->get_header( 'referer' ),
			(string) $request->get_param( 'title' ),
			(bool) $request->get_param( 'newsletter' )
		);

		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Saves an order the shop reported as a purchase in the browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function order( \WP_REST_Request $request ) {
		if ( ! Orders::enabled() ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		$denied = $this->deny( $request, 'order', 5 );
		if ( $denied ) {
			return $denied;
		}

		$items = array();
		foreach ( array_slice( (array) $request->get_param( 'items' ), 0, 20 ) as $item ) {
			if ( is_scalar( $item ) ) {
				$items[] = mb_substr( sanitize_text_field( (string) $item ), 0, 200 );
			}
		}

		$customer = (array) $request->get_param( 'customer' );
		$buyer    = array_merge(
			Capture::contact_of( self::fields_of( $request ) ),
			array_filter(
				array(
					'name'  => sanitize_text_field( (string) ( $customer['name'] ?? '' ) ),
					'email' => sanitize_email( (string) ( $customer['email'] ?? '' ) ),
					'phone' => sanitize_text_field( (string) ( $customer['phone'] ?? '' ) ),
				),
				'strlen'
			)
		);

		$lead_id = Orders::save(
			sanitize_text_field( (string) $request->get_param( 'number' ) ),
			(float) $request->get_param( 'value' ),
			sanitize_text_field( (string) $request->get_param( 'currency' ) ),
			$items,
			sanitize_key( (string) $request->get_param( 'key' ) ),
			$buyer
		);

		return new \WP_REST_Response( array( 'ok' => $lead_id > 0 ), $lead_id ? 201 : 200 );
	}

	/**
	 * The filled-in checkout a visitor leaves for the payment, e.g. at PayPal: the name, email
	 * address and phone number are kept for a day for the order that may follow, never as a lead.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function contact( \WP_REST_Request $request ) {
		if ( ! Orders::enabled() ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		$denied = $this->deny( $request, 'contact', 10 );
		if ( $denied ) {
			return $denied;
		}

		Orders::checkout_contact( sanitize_key( (string) $request->get_param( 'key' ) ), Capture::contact_of( self::fields_of( $request ) ) );

		return new \WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Whether a page is the cart or checkout of a shop, by its address.
	 *
	 * @param string $url Address of the page the form was sent on.
	 * @return bool
	 */
	public static function is_checkout( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( '' === $path ) {
			return false;
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'checkout', 'cart' ) as $page ) {
				$link = get_permalink( wc_get_page_id( $page ) );

				if ( $link && untrailingslashit( (string) wp_parse_url( $link, PHP_URL_PATH ) ) === untrailingslashit( $path ) ) {
					return true;
				}
			}
		}

		return (bool) preg_match( self::CHECKOUT_PATH, rawurldecode( $path ) );
	}

	/**
	 * Sanitized fields of a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private static function fields_of( \WP_REST_Request $request ) {
		$fields = array();

		foreach ( array_slice( (array) $request->get_param( 'fields' ), 0, self::MAX_FIELDS ) as $field ) {
			if ( is_array( $field ) && is_scalar( $field['value'] ?? '' ) ) {
				$fields[] = array(
					'label' => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
					'name'  => sanitize_text_field( (string) ( $field['name'] ?? '' ) ),
					'type'  => sanitize_key( (string) ( $field['type'] ?? '' ) ),
					'value' => sanitize_text_field( (string) ( $field['value'] ?? '' ) ),
				);
			}
		}

		return $fields;
	}

	/**
	 * Whether a submission is a sign-up that asks for an email address and little else.
	 *
	 * @param array $fields Sanitized fields.
	 * @return bool
	 */
	private static function is_newsletter( array $fields ) {
		$filled = array_filter(
			$fields,
			static function ( $field ) {
				return ! in_array( $field['type'], array( 'hidden', 'checkbox', 'radio' ), true );
			}
		);

		$types = wp_list_pluck( $filled, 'type' );

		return count( $filled ) <= 2 && in_array( 'email', $types, true ) && ! array_intersect( array( 'tel', 'textarea' ), $types );
	}

	/**
	 * Notes that a page is open, for the live view.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function live( \WP_REST_Request $request ) {
		if ( ! Live::enabled() || Visits::is_bot( (string) $request->get_header( 'user_agent' ) ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		$denied = $this->deny( $request, 'live', 600 );
		if ( $denied ) {
			return $denied;
		}

		// The page is being closed or left.
		if ( $request->get_param( 'bye' ) ) {
			Live::leave( (string) $request->get_param( 'id' ), (string) $request->get_param( 'page' ), (int) $request->get_param( 'open' ), (bool) $request->get_param( 'fast' ) );

			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$answer = Live::record(
			(string) $request->get_param( 'id' ),
			array(
				'page'        => (string) $request->get_param( 'page' ),
				'title'       => (string) $request->get_param( 'title' ),
				'form'        => (string) $request->get_param( 'form' ),
				'state'       => (string) $request->get_param( 'state' ),
				'nudge'       => (string) $request->get_param( 'nudge' ),
				'nudge_state' => (string) $request->get_param( 'nudge_state' ),
				'open'        => (int) $request->get_param( 'open' ),
				'section'     => (string) $request->get_param( 'section' ),
				'staff'       => (int) $request->get_param( 'staff' ),
				'model'       => (string) $request->get_param( 'model' ),
			)
		);

		/**
		 * Filters the answer to a sign of an open page, e.g. that someone wants to follow this
		 * browser tab live, so its recording starts without waiting for a move.
		 *
		 * @param array  $answer Answer: ok, push and fast.
		 * @param string $key    Random key of the browser tab.
		 */
		$answer = (array) apply_filters( 'dealroot_live_answer', $answer, (string) $request->get_param( 'id' ) );

		return new \WP_REST_Response( $answer, 200 );
	}

	/**
	 * Counts the start of a visit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function visit( \WP_REST_Request $request ) {
		if ( ! Settings::get( 'count_visits' ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		$user_agent = (string) $request->get_header( 'user_agent' );
		if ( Visits::is_bot( $user_agent ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$denied = $this->deny( $request, 'visit', 60 );
		if ( $denied ) {
			return $denied;
		}

		$touch = Attribution::sanitize_touch( (array) $request->get_param( 'touch' ) );
		Visits::record( $touch, Visitor::columns( sanitize_text_field( (string) $request->get_param( 'tz' ) ) ) );

		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Stores a click on a phone, WhatsApp, email or similar link.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function click( \WP_REST_Request $request ) {
		if ( ! Settings::get( 'track_clicks' ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}

		$denied = $this->deny( $request, 'click', 30 );
		if ( $denied ) {
			return $denied;
		}

		$type   = sanitize_key( (string) $request->get_param( 'type' ) );
		$target = mb_substr( sanitize_text_field( (string) $request->get_param( 'target' ) ), 0, 191 );

		// A visitor double-tapping a button is one click.
		if ( $this->seen_recently( 'click', $type . '|' . $target, 30 ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		Events::insert( $type, $target, sanitize_text_field( (string) $request->get_param( 'page' ) ) );

		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Permission of the routes: only the pages of this site may call them. Browsers send the
	 * address of the page with every request, and a request without one is refused.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function from_site( \WP_REST_Request $request ) {
		$origin = $request->get_header( 'origin' );
		if ( ! $origin ) {
			$origin = $request->get_header( 'referer' );
		}

		$host = wp_parse_url( (string) $origin, PHP_URL_HOST );
		if ( ! $host || strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new \WP_Error( 'dealroot_forbidden', __( 'Only the pages of this site may send this.', 'dealroot' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Same-site and rate limit checks.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $bucket  Limit bucket.
	 * @param int              $limit   Requests per window.
	 * @return \WP_Error|null
	 */
	private function deny( \WP_REST_Request $request, $bucket, $limit ) {
		$site = $this->from_site( $request );
		if ( is_wp_error( $site ) ) {
			return $site;
		}

		// Counted per window of time: a count that went on with each request would never end for
		// a visitor who stays on the site.
		$key   = 'dealroot_rl_' . $bucket . '_' . md5( $this->client_ip() . wp_salt( 'nonce' ) . '|' . floor( time() / self::RATE_WINDOW ) );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return new \WP_Error( 'dealroot_rate_limited', 'Too many requests', array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return null;
	}

	/**
	 * Whether the same payload from the same visitor arrived within the window.
	 *
	 * @param string $bucket  Bucket.
	 * @param string $payload Payload.
	 * @param int    $seconds Window.
	 * @return bool
	 */
	private function seen_recently( $bucket, $payload, $seconds ) {
		$key = 'dealroot_dup_' . $bucket . '_' . md5( $this->client_ip() . '|' . $payload );

		if ( get_transient( $key ) ) {
			return true;
		}

		set_transient( $key, 1, $seconds );

		return false;
	}

	/**
	 * Visitor IP, used only to build short-lived hashed keys.
	 *
	 * @return string
	 */
	private function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
