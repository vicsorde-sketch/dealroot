<?php
/**
 * Log-in and password forms, which are no enquiries.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * New submissions of such forms are no longer saved (see Capture::is_account()). The ones saved
 * by earlier versions are put aside once, as spam with the reason, so they leave the reports and
 * the list; "Not spam" brings one back.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Account_Forms {

	/**
	 * Option set once the earlier leads were checked.
	 *
	 * @var string
	 */
	const DONE = 'dealroot_account_forms_cleaned';

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( __CLASS__, 'clean_up' ) );
	}

	/**
	 * Puts aside the leads of account forms saved before, once.
	 */
	public static function clean_up() {
		global $wpdb;

		if ( get_option( self::DONE ) ) {
			return;
		}

		update_option( self::DONE, 1, false );

		$like = array();

		foreach ( array( 'user_login', 'rp_key', 'pwd', 'user_pass', 'pass1', 'new_password', 'confirm_password', 'coupon_code' ) as $name ) {
			$like[] = '%' . $wpdb->esc_like( '"name":"' . $name . '"' ) . '%';
		}

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The values come as one array.
				"SELECT id, form_name, fields FROM %i WHERE status <> 'spam' AND form_plugin NOT IN ('woocommerce', 'order', 'manual')
				AND ( fields LIKE %s OR fields LIKE %s OR fields LIKE %s OR fields LIKE %s OR fields LIKE %s OR fields LIKE %s OR fields LIKE %s OR fields LIKE %s
					OR form_name REGEXP %s ) LIMIT 2000",
				array_merge(
					array( Installer::table() ),
					$like,
					array( 'password|passwort|kennwort|mot de passe|wachtwoord|hasło|пароль|forgot|vergessen|log ?in|einloggen' )
				)
			)
		);

		foreach ( $rows as $row ) {
			if ( ! Capture::is_account( (string) $row->form_name, (array) json_decode( (string) $row->fields, true ) ) ) {
				continue;
			}

			$wpdb->update(
				Installer::table(),
				array(
					'status'       => 'spam',
					'spam_reasons' => (string) wp_json_encode( array( 'account' => array( 'score' => 10 ) ) ),
				),
				array( 'id' => (int) $row->id )
			);
		}
	}
}
