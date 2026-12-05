<?php
/**
 * MailPoet.
 *
 * @package Dealroot
 */

namespace Dealroot\Forms;

use Dealroot\Capture;

defined( 'ABSPATH' ) || exit;

/**
 * Captures sign-ups through MailPoet forms once the subscriber was saved.
 */
class MailPoet extends Integration {

	/**
	 * {@inheritDoc}
	 */
	public static function is_available() {
		return defined( 'MAILPOET_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function key() {
		return 'mailpoet';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function label() {
		return 'MailPoet';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		add_action( 'mailpoet_subscription_after_subscribe', array( $this, 'capture' ), 10, 4 );
	}

	/**
	 * Stores the sign-up.
	 *
	 * @param object $subscriber  Subscriber.
	 * @param array  $data        Submitted values: email, first_name, last_name and cf_{id}.
	 * @param array  $segment_ids Lists.
	 * @param object $form        Form.
	 */
	public function capture( $subscriber, $data, $segment_ids = array(), $form = null ) {
		unset( $subscriber, $segment_ids );

		$labels = array(
			'email'      => __( 'Email', 'dealroot' ),
			'first_name' => __( 'First name', 'dealroot' ),
			'last_name'  => __( 'Last name', 'dealroot' ),
		);

		// Custom fields are named after their block, e.g. cf_3.
		if ( is_object( $form ) && method_exists( $form, 'getBlocksByTypes' ) && class_exists( '\\MailPoet\\Entities\\FormEntity' ) && defined( '\\MailPoet\\Entities\\FormEntity::FORM_FIELD_TYPES' ) ) {
			foreach ( (array) $form->getBlocksByTypes( \MailPoet\Entities\FormEntity::FORM_FIELD_TYPES ) as $block ) {
				$id = (string) ( $block['id'] ?? '' );

				if ( '' !== $id && ! empty( $block['params']['label'] ) ) {
					$labels[ ctype_digit( $id ) ? 'cf_' . $id : $id ] = (string) $block['params']['label'];
				}
			}
		}

		$fields = array();

		foreach ( (array) $data as $name => $value ) {
			$name     = (string) $name;
			$fields[] = array(
				'label' => $labels[ $name ] ?? $name,
				'name'  => $name,
				'type'  => 'email' === $name ? 'email' : '',
				'value' => $value,
			);
		}

		Capture::submission(
			self::key(),
			is_object( $form ) && method_exists( $form, 'getId' ) ? (string) $form->getId() : '',
			is_object( $form ) && method_exists( $form, 'getName' ) ? (string) $form->getName() : '',
			$fields
		);
	}
}
