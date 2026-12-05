<?php
/**
 * What the visits before an enquiry say about how ready someone is to buy.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the path to an enquiry the tracker already keeps: how often the person came, how long they
 * stayed the last time, and whether they looked at prices, references or the work done. "Third
 * visit in five days, looked at the prices" tells who is close to buying. Counted, not guessed.
 */
class Lead_Signals {

	/**
	 * Kinds of pages, found in the address or the title, in the languages of Dealroot.
	 */
	const PAGES = array(
		'prices'     => '(preis|kosten|tarif|price|pricing|cost|prix|tarifs|precio|tarifa|prezz|costi|prijs|tarieven|cennik|цен|варт|прайс)',
		'references' => '(referenz|bewertung|kundenstimm|erfahrung|review|testimonial|case-stud|avis|temoignage|opinion|testimonio|recension|testimonianz|ervaring|beoordeling|opini|referencj|отзыв|відгук)',
		'work'       => '(galerie|gallery|portfolio|projekt|project|arbeiten|our-work|realisation|proyecto|progett|realizacj|работ|проект|роботи)',
	);

	/**
	 * Visits before a lead counts as coming back often.
	 */
	const OFTEN = 3;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'dealroot_lead_is_promising', array( __CLASS__, 'promising' ), 10, 2 );
	}

	/**
	 * The signals of a lead.
	 *
	 * @param object $lead Lead.
	 * @return array{visits: int, days: int, minutes: int, pages: string[]}|null
	 */
	public static function read( $lead ) {
		$attribution = json_decode( (string) ( $lead->attribution ?? '' ), true );
		$journey     = is_array( $attribution['journey'] ?? null ) ? $attribution['journey'] : null;

		if ( ! $journey ) {
			return null;
		}

		$sent   = (int) strtotime( $lead->created_at . ' UTC' );
		$visits = max( 1, (int) ( $journey['n'] ?? 1 ) );
		$first  = (int) ( $journey['f'] ?? $sent );
		$times  = array();
		$found  = array();

		foreach ( (array) ( $journey['p'] ?? array() ) as $page ) {
			$path = strtolower( rawurldecode( (string) ( $page[0] ?? '' ) ) );
			$time = (int) ( $page[1] ?? 0 );

			// The pages of the last stay, up to two hours before the enquiry.
			if ( $time && $time <= $sent + 60 && $time >= $sent - 2 * HOUR_IN_SECONDS ) {
				$times[] = $time;
			}

			$about = $path . ' ' . strtolower( Pages::title( (string) ( $page[0] ?? '' ) ) );

			foreach ( self::PAGES as $kind => $pattern ) {
				if ( preg_match( '/' . $pattern . '/u', $about ) ) {
					$found[ $kind ] = true;
				}
			}
		}

		return array(
			'visits'  => $visits,
			'days'    => $first && $sent > $first ? (int) floor( ( $sent - $first ) / DAY_IN_SECONDS ) + 1 : 1,
			'minutes' => $times ? (int) round( ( max( $times ) - min( $times ) ) / MINUTE_IN_SECONDS ) : 0,
			'pages'   => array_keys( $found ),
		);
	}

	/**
	 * The signals in one sentence, or "" when there is nothing to say.
	 *
	 * @param object $lead Lead.
	 * @return string
	 */
	public static function line( $lead ) {
		$signals = self::read( $lead );

		if ( ! $signals ) {
			return '';
		}

		$parts = array();

		if ( $signals['visits'] >= 2 ) {
			$parts[] = $signals['days'] > 1
				/* translators: 1: number of visits, 2: number of days */
				? sprintf( _n( '%1$s visit in %2$s days before writing', '%1$s visits in %2$s days before writing', $signals['visits'], 'dealroot' ), number_format_i18n( $signals['visits'] ), number_format_i18n( $signals['days'] ) )
				/* translators: %s: number of visits */
				: sprintf( _n( '%s visit on the same day', '%s visits on the same day', $signals['visits'], 'dealroot' ), number_format_i18n( $signals['visits'] ) );
		}

		if ( $signals['minutes'] >= 3 ) {
			/* translators: %s: minutes */
			$parts[] = sprintf( _n( 'stayed %s minute before writing', 'stayed %s minutes before writing', $signals['minutes'], 'dealroot' ), number_format_i18n( $signals['minutes'] ) );
		}

		$names = array(
			'prices'     => __( 'the prices', 'dealroot' ),
			'references' => __( 'references and reviews', 'dealroot' ),
			'work'       => __( 'examples of your work', 'dealroot' ),
		);
		$seen  = array_intersect_key( $names, array_flip( $signals['pages'] ) );

		if ( $seen ) {
			/* translators: %s: kinds of pages, e.g. "the prices, references and reviews" */
			$parts[] = sprintf( __( 'looked at %s', 'dealroot' ), implode( ', ', $seen ) );
		}

		if ( ! $parts ) {
			return '';
		}

		$line = implode( '; ', $parts ) . '.';

		return mb_strtoupper( mb_substr( $line, 0, 1 ) ) . mb_substr( $line, 1 );
	}

	/**
	 * Whether the visits show someone close to buying: back often, or the prices seen.
	 *
	 * @param object $lead Lead.
	 * @return bool
	 */
	public static function ready( $lead ) {
		$signals = self::read( $lead );

		return $signals && ( $signals['visits'] >= self::OFTEN || in_array( 'prices', $signals['pages'], true ) );
	}

	/**
	 * Someone who came back often or looked at the prices is a promising enquiry too.
	 *
	 * @param bool   $promising Whether it is.
	 * @param object $lead      Lead.
	 * @return bool
	 */
	public static function promising( $promising, $lead ) {
		if ( $promising || 'spam' === $lead->status || in_array( (string) ( $lead->ai_kind ?? '' ), array( 'spam', 'job' ), true ) || ! empty( $lead->ai_abusive ) || '' !== (string) ( $lead->privacy_request ?? '' ) ) {
			return $promising;
		}

		return self::ready( $lead );
	}
}
