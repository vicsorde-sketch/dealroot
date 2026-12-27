<?php
/**
 * Turns form submissions into leads.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes submitted fields and stores the lead with its attribution.
 */
class Capture {

	const MAX_FIELD_LENGTH = 5000;

	/**
	 * Lead ID created during the current request, keyed by form plugin.
	 *
	 * @var array
	 */
	private static $created = array();

	/**
	 * Stores a submission.
	 *
	 * @param string $plugin    Form plugin key, e.g. "cf7".
	 * @param string $form_id   Form identifier.
	 * @param string $form_name Form title.
	 * @param array  $fields    List of fields: label, name, type, value.
	 * @param array  $extra     Optional column values such as status, value and currency.
	 * @return int Lead ID, 0 if skipped.
	 */
	public static function submission( $plugin, $form_id, $form_name, array $fields, array $extra = array() ) {
		// Forms switched off on the Forms screen, e.g. a newsletter sign-up.
		if ( Form_Selection::is_excluded( (string) $plugin, (string) $form_id ) || Form_Selection::is_excluded( (string) $plugin, 'all' ) ) {
			return 0;
		}

		// Log in, register or a forgotten password is never an enquiry, whichever plugin built it.
		if ( self::is_account( (string) $form_name, $fields ) ) {
			return 0;
		}

		$fields = self::normalize_fields( $fields );

		/**
		 * Allows skipping a submission, e.g. newsletter or search forms.
		 *
		 * @param bool   $capture   Whether to store the lead.
		 * @param string $plugin    Form plugin key.
		 * @param string $form_id   Form identifier.
		 * @param array  $fields    Normalized fields.
		 */
		if ( ! apply_filters( 'dealroot_capture_submission', true, $plugin, (string) $form_id, $fields ) ) {
			return 0;
		}

		$contact     = self::contact_details( $fields );
		$attribution = Attribution::from_request();

		$data = array_merge(
			Attribution::to_columns( $attribution ),
			Visitor::for_lead( $attribution ),
			$contact,
			array(
				'form_plugin' => sanitize_key( $plugin ),
				'form_id'     => mb_substr( sanitize_text_field( (string) $form_id ), 0, 64 ),
				'form_name'   => mb_substr( sanitize_text_field( (string) $form_name ), 0, 191 ),
				'fields'      => wp_json_encode( $fields ),
				'currency'    => Settings::get( 'currency' ),
				'clarity'     => Clarity::from_request(),
			),
			array_intersect_key( $extra, array_flip( array( 'status', 'value', 'currency', 'won_at', 'note', 'clarity' ) ) )
		);

		// A postcode or a town in the form places the lead more exactly than its connection.
		$place = Lead_Place::from_fields( $fields, (string) ( $data['country'] ?? '' ) );
		if ( $place ) {
			$data = array_merge( $data, $place );
		}

		/**
		 * Filters lead data before it is saved.
		 *
		 * @param array $data        Column values.
		 * @param array $fields      Normalized fields.
		 * @param array $attribution First and last touch, or null when not tracked.
		 */
		$data = apply_filters( 'dealroot_lead_data', $data, $fields, $attribution );

		// For a notification the form plugin sends later, in the background.
		Mail_Tags::remember( (string) ( $data['email'] ?? '' ), (string) ( $data['phone'] ?? '' ) );

		// The same person writing again while their enquiry is open: a message of that lead.
		$open = Messages::open_lead( $data );

		if ( $open ) {
			Messages::received( $open, $data, $fields );
			Live::sent( (int) $open->id, $data );
			self::$created[ $plugin ] = (int) $open->id;

			return (int) $open->id;
		}

		$lead_id = Leads::insert( $data );

		if ( $lead_id ) {
			self::$created[ $plugin ] = $lead_id;

			/**
			 * Fires after a lead is stored.
			 *
			 * @param int   $lead_id Lead ID.
			 * @param array $data    Stored column values.
			 */
			do_action( 'dealroot_lead_created', $lead_id, $data );
		}

		return $lead_id;
	}

	/**
	 * ID of the lead created for a form plugin during this request.
	 *
	 * @param string $plugin Form plugin key.
	 * @return int
	 */
	public static function created_in_request( $plugin ) {
		return self::$created[ $plugin ] ?? 0;
	}

	/**
	 * Name, email address and phone number in fields, e.g. of a checkout.
	 *
	 * @param array $fields Fields with label, name, type and value.
	 * @return array{name: string, email: string, phone: string}
	 */
	public static function contact_of( array $fields ) {
		return self::contact_details( self::normalize_fields( $fields ) );
	}

	/**
	 * Whether a form belongs to an account: log in, register, a forgotten or new password, the
	 * account's details or a coupon. Told by the names of its fields, a password field, or a name
	 * of the form that says so when nobody could write a message in it.
	 *
	 * @param string $form_name Form title.
	 * @param array  $fields    Raw fields: label, name, type, value.
	 * @return bool
	 */
	public static function is_account( $form_name, array $fields ) {
		$message = false;

		foreach ( $fields as $field ) {
			$type = strtolower( (string) ( $field['type'] ?? '' ) );
			$name = (string) ( $field['name'] ?? '' );

			if ( 'password' === $type || preg_match( '/^(user_login|log|pwd|pass[12]?|password\d?|user_pass(word)?|rp_key|new_?password|confirm_?password|password_?confirm(ation)?|current_?password|coupon_code|account_\w+)$/i', $name ) ) {
				return true;
			}

			$message = $message || 'textarea' === $type;
		}

		return ! $message && (bool) preg_match( '/(password|passwort|kennwort|mot de passe|contraseña|wachtwoord|hasło|пароль|\blog ?in\b|sign ?in|einloggen|connexion|iniciar sesión|accedi|inloggen|logowanie|вход|увійти|forgot|vergessen|oublié|olvidad|dimenticat|vergeten|zapomnia|забули|забыли)/iu', $form_name );
	}

	/**
	 * Fields as Dealroot stores them, e.g. of an entry saved before Dealroot.
	 *
	 * @param array $fields Raw fields: label, name, type, value.
	 * @return array
	 */
	public static function clean_fields( array $fields ) {
		return self::normalize_fields( $fields );
	}

	/**
	 * Cleans field values and drops empty or sensitive ones.
	 *
	 * @param array $fields Raw fields.
	 * @return array
	 */
	private static function normalize_fields( array $fields ) {
		$clean = array();

		foreach ( $fields as $field ) {
			$type  = sanitize_key( $field['type'] ?? '' );
			$value = $field['value'] ?? '';

			if ( in_array( $type, array( 'password', 'captcha', 'recaptcha', 'hcaptcha', 'turnstile', 'honeypot', 'submit', 'html', 'step', 'section', 'page' ), true ) ) {
				continue;
			}

			if ( is_array( $value ) ) {
				$value = implode( ', ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
			}

			$value = trim( sanitize_textarea_field( (string) $value ) );
			if ( '' === $value ) {
				continue;
			}

			$name  = sanitize_text_field( (string) ( $field['name'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );

			if ( 0 === strpos( $name, '_' ) || preg_match( '/^(g-recaptcha|cf-turnstile|h-captcha|dealroot_)/', $name ) ) {
				continue;
			}

			$clean[] = array(
				'label' => '' !== $label ? $label : $name,
				'name'  => $name,
				'type'  => $type,
				'value' => mb_substr( $value, 0, self::MAX_FIELD_LENGTH ),
			);
		}

		return $clean;
	}

	/**
	 * Whether a field holds a phone number: a phone field, or one named like it whose value looks
	 * like a number to call. A word inside another one does not count, so an order number
	 * ("Bestellnummer", which contains "tel") is not taken for a phone number.
	 *
	 * @param array  $field Normalized field.
	 * @param string $key   Name and label in lower case.
	 * @return bool
	 */
	private static function is_phone_field( array $field, $key ) {
		if ( in_array( $field['type'], array( 'tel', 'phone' ), true ) ) {
			return true;
		}

		return (bool) preg_match( '/(^|[^\\p{L}])(phone|telephone|tel|telefon|telefono|téléphone|mobil|mobile|handy|móvil|telefoon|telefonu?|телефон|номер)/u', $key )
			&& (bool) preg_match( '/^\+?[\d\s().\/-]{6,}$/', $field['value'] )
			&& strlen( (string) preg_replace( '/\D/', '', $field['value'] ) ) >= 6;
	}

	/**
	 * Picks name, email and phone from the fields.
	 *
	 * @param array $fields Normalized fields.
	 * @return array
	 */
	private static function contact_details( array $fields ) {
		$email = '';
		$phone = '';
		$first = '';
		$last  = '';
		$full  = '';

		foreach ( $fields as $field ) {
			$key   = strtolower( $field['name'] . ' ' . $field['label'] );
			$value = $field['value'];

			if ( '' === $email && ( 'email' === $field['type'] || is_email( $value ) ) ) {
				$email = sanitize_email( $value );
				continue;
			}

			if ( '' === $phone && self::is_phone_field( $field, $key ) ) {
				$phone = mb_substr( $value, 0, 64 );
				continue;
			}

			if ( preg_match( '/company|firma|unternehmen|компан|empresa|société|azienda|user/u', $key ) ) {
				continue;
			}

			if ( '' === $first && preg_match( '/first|vorname|fname|имя|ім.я|prénom|nombre|nome|imię|voornaam/u', $key ) && ! preg_match( '/last|nach|фамил|прізв/u', $key ) ) {
				$first = $value;
				continue;
			}

			if ( '' === $last && preg_match( '/last|nachname|surname|lname|фамил|прізвище|apellido|cognome|nazwisko|achternaam|nom de famille/u', $key ) ) {
				$last = $value;
				continue;
			}

			if ( '' === $full && ( 'name' === $field['type'] || preg_match( '/name|имя|ім.я|nom|nombre|nome|imię|naam/u', $key ) ) ) {
				$full = $value;
			}
		}

		$name = trim( $first . ' ' . $last );
		if ( '' === $name ) {
			$name = $full;
		}

		$e164 = Phone::to_e164( $phone );

		return array(
			'name'  => mb_substr( $name, 0, 191 ),
			'email' => mb_substr( $email, 0, 191 ),
			'phone' => '' !== $e164 ? $e164 : $phone,
		);
	}
}
