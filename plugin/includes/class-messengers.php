<?php
/**
 * New leads in WhatsApp and Signal.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Sends each new lead to WhatsApp and Signal, like to Telegram, through CallMeBot: a free
 * service that writes to your own number once you allowed it from that number. Each person
 * gets a key for their number by sending one message to CallMeBot, so nobody else can be written
 * to. The message holds the same as the one in Telegram, without the buttons.
 */
class Messengers {

	const WHATSAPP = 'https://api.callmebot.com/whatsapp.php';
	const SIGNAL   = 'https://signal.callmebot.com/signal/send.php';

	/**
	 * Recipients of a messenger.
	 *
	 * @param string $messenger whatsapp or signal.
	 * @return array[] Each with phone and key.
	 */
	public static function recipients( $messenger ) {
		$list = array();

		foreach ( preg_split( '/\R/', (string) Settings::get( $messenger . '_to' ) ) as $line ) {
			$parts = preg_split( '/\s+/', trim( $line ) );

			if ( 2 === count( $parts ) ) {
				$list[] = array(
					'phone' => $parts[0],
					'key'   => $parts[1],
				);
			}
		}

		return $list;
	}

	/**
	 * Whether anyone gets leads in WhatsApp or Signal.
	 *
	 * @return bool
	 */
	public static function ready() {
		return self::recipients( 'whatsapp' ) || self::recipients( 'signal' );
	}

	/**
	 * Keeps the lines of number and key, e.g. "+49 151 2345678 123456".
	 *
	 * @param string $text Lines as typed.
	 * @return string
	 */
	public static function sanitize( $text ) {
		$lines = array();

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );

			// The key is the last word; everything before it is the number, with spaces or not.
			if ( ! preg_match( '/^(\+?[\d\s\-\/().]{6,24}?)\s+([A-Za-z0-9\-]{4,40})$/', $line, $match ) ) {
				continue;
			}

			$phone = (string) preg_replace( '/^00/', '+', (string) preg_replace( '/[^\d+]/', '', $match[1] ) );

			if ( strlen( ltrim( $phone, '+' ) ) >= 6 ) {
				$lines[] = ( 0 === strpos( $phone, '+' ) ? $phone : '+' . $phone ) . ' ' . $match[2];
			}
		}

		return implode( "\n", array_slice( array_unique( $lines ), 0, 10 ) );
	}

	/**
	 * Sends a new lead.
	 *
	 * @param object $lead Lead.
	 */
	public static function lead( $lead ) {
		self::send( Notifier::message( $lead ) );
	}

	/**
	 * Sends a text in the HTML of Telegram to everyone: bold and italics become those of WhatsApp,
	 * links are written out.
	 *
	 * @param string $html Message.
	 * @return int Messages sent.
	 */
	public static function send( $html ) {
		$sent = 0;

		foreach ( array( 'whatsapp', 'signal' ) as $messenger ) {
			$text = self::plain( $html, 'whatsapp' === $messenger );

			foreach ( self::recipients( $messenger ) as $recipient ) {
				if ( ! is_wp_error( self::deliver( $messenger, $recipient, $text ) ) ) {
					++$sent;
				}
			}
		}

		return $sent;
	}

	/**
	 * One message to one person.
	 *
	 * @param string $messenger whatsapp or signal.
	 * @param array  $recipient phone and key.
	 * @param string $text      Text.
	 * @return true|\WP_Error
	 */
	public static function deliver( $messenger, array $recipient, $text ) {
		$url = add_query_arg(
			array(
				'phone'  => rawurlencode( $recipient['phone'] ),
				'apikey' => rawurlencode( $recipient['key'] ),
				'text'   => rawurlencode( mb_substr( $text, 0, 3000 ) ),
			),
			'signal' === $messenger ? self::SIGNAL : self::WHATSAPP
		);

		$response = wp_remote_get( $url, array( 'timeout' => 20 ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) );

		// CallMeBot answers 200 also when the key does not fit; its page then says so.
		if ( $code >= 400 || preg_match( '/(invalid|not (?:valid|registered|activated)|error)/i', $body ) ) {
			return new \WP_Error( 'dealroot_messenger', '' !== trim( $body ) ? mb_substr( trim( $body ), 0, 200 ) : 'HTTP ' . $code );
		}

		return true;
	}

	/**
	 * Telegram's HTML as plain text.
	 *
	 * @param string $html     Message.
	 * @param bool   $markdown Bold as *text* and italics as _text_, which WhatsApp shows.
	 * @return string
	 */
	public static function plain( $html, $markdown ) {
		$text = (string) preg_replace_callback(
			'#<a\s+href="([^"]*)"[^>]*>(.*?)</a>#is',
			static function ( $match ) {
				return $match[2] . ': ' . html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
			},
			$html
		);

		$text = str_replace( array( '<b>', '</b>', '<i>', '</i>' ), $markdown ? array( '*', '*', '_', '_' ) : '', $text );
		$text = str_replace( ' · ', "\n", $text );

		return trim( html_entity_decode( wp_strip_all_tags( $text, false ), ENT_QUOTES, 'UTF-8' ) );
	}
}
