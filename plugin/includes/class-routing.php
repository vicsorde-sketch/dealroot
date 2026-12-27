<?php
/**
 * Emails about new leads by where they came from.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the email about a new enquiry to whoever looks after its source: the leads of Google
 * Ads to the person who runs the ads, those of a form to the team behind it. Each line of the
 * setting names a source and the addresses, e.g. "google ads: anna@example.com". A lead that
 * matches no line goes to the usual addresses.
 */
class Routing {

	/**
	 * Most lines kept.
	 */
	const MAX = 30;

	/**
	 * The rules, each with what it matches and the addresses.
	 *
	 * @return array[]
	 */
	public static function rules() {
		$rules = array();

		foreach ( preg_split( '/\R/', (string) Settings::get( 'notify_routes' ) ) as $line ) {
			$parts = explode( ':', $line, 2 );

			if ( 2 !== count( $parts ) ) {
				continue;
			}

			$emails = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $parts[1] ) ), 'is_email' );
			$match  = mb_strtolower( trim( $parts[0] ) );

			if ( '' !== $match && $emails ) {
				$rules[] = array(
					'match'  => $match,
					'emails' => array_values( $emails ),
				);
			}
		}

		return $rules;
	}

	/**
	 * Keeps the lines that name a source and at least one address.
	 *
	 * @param string $text Lines as typed.
	 * @return string
	 */
	public static function sanitize( $text ) {
		$lines = array();

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$parts = explode( ':', sanitize_text_field( $line ), 2 );

			if ( 2 !== count( $parts ) ) {
				continue;
			}

			$emails = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $parts[1] ) ), 'is_email' );
			$match  = mb_substr( trim( $parts[0] ), 0, 60 );

			if ( '' !== $match && $emails ) {
				$lines[] = $match . ': ' . implode( ', ', $emails );
			}
		}

		return implode( "\n", array_slice( $lines, 0, self::MAX ) );
	}

	/**
	 * Addresses for the email about a lead: those of every line it matches, otherwise the usual.
	 *
	 * @param object $lead Lead.
	 * @return string Addresses separated by commas.
	 */
	public static function recipients( $lead ) {
		$found = array();

		foreach ( self::rules() as $rule ) {
			if ( self::matches( $rule['match'], $lead ) ) {
				$found = array_merge( $found, $rule['emails'] );
			}
		}

		return $found ? implode( ', ', array_unique( $found ) ) : Digest::recipients();
	}

	/**
	 * Whether a lead comes from what a line names: its channel by key or name, e.g. "paid_search"
	 * or "Paid search", its source, e.g. "facebook", a word of its campaign, or its form.
	 *
	 * @param string $match Lowercase text of the line.
	 * @param object $lead  Lead.
	 * @return bool
	 */
	public static function matches( $match, $lead ) {
		$channel = (string) $lead->channel;
		$names   = array(
			$channel,
			Attribution::channel_label( $channel ),
			(string) $lead->source,
			Sources::label( Sources::key( (string) $lead->source ) ),
		);

		foreach ( $names as $name ) {
			if ( '' !== $name && mb_strtolower( $name ) === $match ) {
				return true;
			}
		}

		// Google Ads, Meta Ads and the like, as people say them.
		$paid = in_array( $channel, Sources::PAID_CHANNELS, true );

		$aliases = array(
			'meta'      => array( 'facebook', 'instagram', 'fb', 'ig', 'meta' ),
			'facebook'  => array( 'facebook', 'fb', 'meta' ),
			'instagram' => array( 'instagram', 'ig' ),
			'microsoft' => array( 'bing', 'microsoft' ),
			'bing'      => array( 'bing', 'microsoft' ),
		);

		if ( $paid && preg_match( '/^(.+?)\s+ads$/u', $match, $service ) ) {
			$source = mb_strtolower( (string) $lead->source );

			foreach ( $aliases[ $service[1] ] ?? array( $service[1] ) as $name ) {
				if ( false !== mb_strpos( $source, $name ) ) {
					return true;
				}
			}
		}

		foreach ( array( (string) $lead->campaign, (string) $lead->form_name ) as $text ) {
			if ( '' !== $text && false !== mb_strpos( mb_strtolower( $text ), $match ) ) {
				return true;
			}
		}

		return false;
	}
}
