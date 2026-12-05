<?php
/**
 * Spam that needs no AI assistant to be recognised.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Sorts out the plainest spam before the AI assistant reads an enquiry: offers of SEO, links and
 * traffic, several links in one message, the openings of mass mailings. Only messages with
 * several such signs count, so a real enquiry that mentions one of them is still read.
 *
 * Also finds a second copy of the same message from the same address, e.g. a form sent twice,
 * so the assistant reads it once.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 */
class Spam_Check {

	/**
	 * Signs needed before a message counts as spam.
	 */
	const THRESHOLD = 3;

	/**
	 * Words of mass mailings and offers, as regular expressions.
	 */
	const PHRASES = array(
		'seo (services|agency|expert|packages?)',
		'search engine optimi[sz]ation',
		'rank(ing)? (your|the) (website|site|business)',
		'(first|1st|top) page of google',
		'back ?links?',
		'link ?building',
		'guest ?posts?',
		'(increase|boost|more) (your )?(website )?traffic',
		'(website|web) (re)?design (services|offer)',
		'dear (sir|madam|website owner|business owner|site owner)',
		'(we|i) (noticed|found) (that )?your (website|site)',
		'outsourc',
		'crypto|bitcoin|forex|casino|viagra|cialis',
		'(reply|respond) (with )?["“]?(stop|no|unsubscribe)',
		'to unsubscribe',
	);

	/**
	 * How many signs of spam a text has.
	 *
	 * @param string $text Text of the form.
	 * @return int
	 */
	public static function score( $text ) {
		$text  = mb_strtolower( (string) $text );
		$links = preg_match_all( '#https?://|www\.|\[url=#u', $text );
		$score = $links >= 3 ? 2 : ( $links > 0 ? 1 : 0 );

		foreach ( self::PHRASES as $phrase ) {
			if ( preg_match( '/' . $phrase . '/u', $text ) ) {
				++$score;
			}
		}

		/**
		 * Filters how many signs of spam a message has; three or more sort it out.
		 *
		 * @param int    $score Signs.
		 * @param string $text  Text of the form.
		 */
		return (int) apply_filters( 'dealroot_spam_score', $score, $text );
	}

	/**
	 * Whether a lead is plain spam.
	 *
	 * @param object $lead Lead.
	 * @param string $text What the assistant would read.
	 * @return bool
	 */
	public static function is_spam( $lead, $text ) {
		if ( '' !== (string) ( $lead->privacy_request ?? '' ) || in_array( $lead->form_plugin, array( 'manual', 'woocommerce' ), true ) ) {
			return false;
		}

		return self::score( $text ) >= self::THRESHOLD;
	}

	/**
	 * What the assistant found in the same message sent from the same address in the last day.
	 *
	 * @param object $lead Lead.
	 * @return object|null Earlier lead.
	 */
	public static function earlier_copy( $lead ) {
		global $wpdb;

		if ( '' === (string) $lead->email && '' === (string) $lead->phone ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE id <> %d AND ai_state = 'done' AND fields = %s AND ( ( email <> '' AND email = %s ) OR ( phone <> '' AND phone = %s ) ) AND created_at >= %s ORDER BY id DESC LIMIT 1",
				Installer::table(),
				(int) $lead->id,
				(string) $lead->fields,
				(string) $lead->email,
				(string) $lead->phone,
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			)
		);
	}
}
