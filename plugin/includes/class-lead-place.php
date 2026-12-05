<?php
/**
 * Place of a lead from its address.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * A postcode or a town typed into a form, or the billing address of an order, says where the
 * person is much better than the internet connection does: providers often route a whole region
 * through one town, and phones through a city hundreds of kilometres away. When a lead brings
 * such an address, its place on the map comes from there.
 */
class Lead_Place {

	/**
	 * Names and labels of postcode fields.
	 */
	const POSTCODE = '/(post(al)?[\s_-]*code|zip|plz|postleitzahl|code[\s_-]*postal|c[oó]digo[\s_-]*postal|(^|[^a-z])cap([^a-z]|$)|kod[\s_-]*pocztowy|postnummer|postnr|ir[aá]ny[ií]t[oó]sz[aá]m|почтов|індекс|индекс)/iu';

	/**
	 * Names and labels of town fields.
	 */
	const TOWN = '/(^|[^\p{L}])(city|town|ort|wohnort|stadt|ville|ciudad|localidad|citt[àa]|comune|plaats|woonplaats|miasto|miejscowo[śs][ćc]|місто|город|населённый|населенный)([^\p{L}]|$)/iu';

	/**
	 * Names and labels of address fields, which may hold postcode and town in one line.
	 */
	const ADDRESS = '/(address|adresse|anschrift|stra(ss|ß)e|direcci[oó]n|indirizzo|adres|адрес|адреса)/iu';

	/**
	 * Names and labels of country fields.
	 */
	const COUNTRY = '/(country|(^|[^\p{L}])land([^\p{L}]|$)|pays|pa[ií]s|paese|kraj|країна|страна)/iu';

	/**
	 * Place of the address in the fields of a form.
	 *
	 * @param array  $fields  Normalized fields: label, name, type, value.
	 * @param string $country Country of the visitor, if known.
	 * @return array{country: string, city: string, lat: float, lon: float, geo: string}|null
	 */
	public static function from_fields( array $fields, $country = '' ) {
		if ( ! Settings::get( 'geo_cities' ) ) {
			return null;
		}

		$postcodes = array();
		$towns     = array();

		foreach ( $fields as $field ) {
			$value = trim( (string) ( $field['value'] ?? '' ) );
			$about = (string) ( $field['name'] ?? '' ) . ' ' . (string) ( $field['label'] ?? '' );

			if ( '' === $value || mb_strlen( $value ) > 300 || in_array( $field['type'] ?? '', array( 'email', 'tel', 'password', 'hidden' ), true ) ) {
				continue;
			}

			$is_postcode = (bool) preg_match( self::POSTCODE, $about );
			$is_town     = (bool) preg_match( self::TOWN, $about );

			if ( preg_match( self::COUNTRY, $about ) && preg_match( '/^[A-Za-z]{2}$/', $value ) ) {
				$country = strtoupper( $value );
				continue;
			}

			if ( $is_postcode && $is_town && preg_match( '/^\s*([A-Z]{0,2}[\s-]?[0-9][A-Z0-9 -]{1,8}?)[\s,]+(\D.*)$/iu', $value, $match ) ) {
				// "PLZ / Ort": 20095 Hamburg.
				$postcodes[] = $match[1];
				$towns[]     = $match[2];
			} elseif ( $is_postcode ) {
				$postcodes[] = $value;
			} elseif ( $is_town ) {
				$towns[] = $value;
			} elseif ( preg_match( self::ADDRESS, $about ) && preg_match( '/(?:^|[\s,])(\d{4,5}|\d{2}-\d{3})\s+(\p{L}[\p{L} .\'-]{1,60})/u', $value, $match ) ) {
				// "Musterstraße 1, 20095 Hamburg".
				$postcodes[] = $match[1];
				$towns[]     = $match[2];
			}
		}

		if ( ! $postcodes && ! $towns ) {
			return null;
		}

		$country = Geo::code( '' !== (string) $country ? $country : Postcodes::site_country() );

		if ( '' === $country ) {
			return null;
		}

		if ( ! Postcodes::ready( $country ) ) {
			// The list comes in the background; the lead is placed again once it is there.
			Postcodes::request( $country );
			return null;
		}

		$place = null;
		foreach ( $postcodes as $postcode ) {
			$place = Postcodes::find( $country, $postcode );
			if ( $place ) {
				break;
			}
		}

		foreach ( $place ? array() : $towns as $town ) {
			$place = Postcodes::find( $country, '', $town );
			if ( $place ) {
				break;
			}
		}

		if ( ! $place ) {
			return null;
		}

		return array(
			'country' => $country,
			'city'    => mb_substr( Geo::clean_city( $place['city'] ), 0, 100 ),
			'lat'     => round( $place['lat'], 2 ),
			'lon'     => round( $place['lon'], 2 ),
			'geo'     => 'address',
		);
	}

	/**
	 * Places recent leads from their addresses again, after the postcode list of their country
	 * arrived.
	 *
	 * @param string[] $countries Countries whose list is new.
	 * @return int Leads placed.
	 */
	public static function refine( array $countries ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$leads = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, country, fields FROM %i WHERE geo <> 'address' AND status <> 'spam' AND created_at >= %s ORDER BY id DESC LIMIT 1000",
				Installer::table(),
				gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS )
			)
		);

		$placed = 0;

		foreach ( (array) $leads as $lead ) {
			$fields = json_decode( (string) $lead->fields, true );
			$place  = is_array( $fields ) ? self::from_fields( $fields, (string) $lead->country ) : null;

			if ( $place && in_array( $place['country'], $countries, true ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( Installer::table(), $place, array( 'id' => (int) $lead->id ) );
				++$placed;
			}
		}

		return $placed;
	}
}
