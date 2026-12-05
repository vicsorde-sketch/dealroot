<?php
/**
 * Phone number normalization.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * Converts phone numbers to international E.164 format for tel: and WhatsApp links.
 */
class Phone {

	/**
	 * Country calling codes by ISO 3166-1 alpha-2 code.
	 */
	const CALLING_CODES = array(
		'AD' => '376',
		'AE' => '971',
		'AF' => '93',
		'AL' => '355',
		'AM' => '374',
		'AO' => '244',
		'AR' => '54',
		'AT' => '43',
		'AU' => '61',
		'AZ' => '994',
		'BA' => '387',
		'BD' => '880',
		'BE' => '32',
		'BF' => '226',
		'BG' => '359',
		'BH' => '973',
		'BJ' => '229',
		'BN' => '673',
		'BO' => '591',
		'BR' => '55',
		'BT' => '975',
		'BW' => '267',
		'BY' => '375',
		'BZ' => '501',
		'CA' => '1',
		'CD' => '243',
		'CH' => '41',
		'CI' => '225',
		'CL' => '56',
		'CM' => '237',
		'CN' => '86',
		'CO' => '57',
		'CR' => '506',
		'CU' => '53',
		'CY' => '357',
		'CZ' => '420',
		'DE' => '49',
		'DK' => '45',
		'DO' => '1',
		'DZ' => '213',
		'EC' => '593',
		'EE' => '372',
		'EG' => '20',
		'ES' => '34',
		'ET' => '251',
		'FI' => '358',
		'FR' => '33',
		'GB' => '44',
		'GE' => '995',
		'GH' => '233',
		'GR' => '30',
		'GT' => '502',
		'HK' => '852',
		'HN' => '504',
		'HR' => '385',
		'HU' => '36',
		'ID' => '62',
		'IE' => '353',
		'IL' => '972',
		'IN' => '91',
		'IQ' => '964',
		'IR' => '98',
		'IS' => '354',
		'IT' => '39',
		'JM' => '1',
		'JO' => '962',
		'JP' => '81',
		'KE' => '254',
		'KG' => '996',
		'KH' => '855',
		'KR' => '82',
		'KW' => '965',
		'KZ' => '7',
		'LA' => '856',
		'LB' => '961',
		'LI' => '423',
		'LK' => '94',
		'LT' => '370',
		'LU' => '352',
		'LV' => '371',
		'LY' => '218',
		'MA' => '212',
		'MC' => '377',
		'MD' => '373',
		'ME' => '382',
		'MG' => '261',
		'MK' => '389',
		'ML' => '223',
		'MM' => '95',
		'MN' => '976',
		'MO' => '853',
		'MT' => '356',
		'MU' => '230',
		'MV' => '960',
		'MX' => '52',
		'MY' => '60',
		'MZ' => '258',
		'NA' => '264',
		'NG' => '234',
		'NI' => '505',
		'NL' => '31',
		'NO' => '47',
		'NP' => '977',
		'NZ' => '64',
		'OM' => '968',
		'PA' => '507',
		'PE' => '51',
		'PH' => '63',
		'PK' => '92',
		'PL' => '48',
		'PR' => '1',
		'PT' => '351',
		'PY' => '595',
		'QA' => '974',
		'RO' => '40',
		'RS' => '381',
		'RU' => '7',
		'RW' => '250',
		'SA' => '966',
		'SE' => '46',
		'SG' => '65',
		'SI' => '386',
		'SK' => '421',
		'SM' => '378',
		'SN' => '221',
		'SV' => '503',
		'SY' => '963',
		'TH' => '66',
		'TJ' => '992',
		'TM' => '993',
		'TN' => '216',
		'TR' => '90',
		'TT' => '1',
		'TW' => '886',
		'TZ' => '255',
		'UA' => '380',
		'UG' => '256',
		'US' => '1',
		'UY' => '598',
		'UZ' => '998',
		'VA' => '39',
		'VE' => '58',
		'VN' => '84',
		'YE' => '967',
		'ZA' => '27',
		'ZM' => '260',
		'ZW' => '263',
	);

	/**
	 * Countries where the leading zero is part of the number.
	 */
	const KEEP_LEADING_ZERO = array( 'IT', 'SM', 'VA' );

	/**
	 * Country guessed from the site language, e.g. de_DE => DE, uk => UA.
	 *
	 * @return string
	 */
	public static function default_country() {
		$locale = get_locale();
		$map    = array(
			'uk' => 'UA',
			'ja' => 'JP',
			'ko' => 'KR',
			'he' => 'IL',
			'el' => 'GR',
			'cs' => 'CZ',
			'da' => 'DK',
			'et' => 'EE',
			'ka' => 'GE',
			'kk' => 'KZ',
			'sq' => 'AL',
			'sr' => 'RS',
			'vi' => 'VN',
			'hy' => 'AM',
			'fa' => 'IR',
			'ar' => 'SA',
			'sv' => 'SE',
			'sl' => 'SI',
			'nb' => 'NO',
			'nn' => 'NO',
			'en' => 'US',
		);

		if ( preg_match( '/^[a-z]{2,3}_([A-Z]{2})/', $locale, $m ) ) {
			return $m[1];
		}

		$lang = strtolower( substr( $locale, 0, 2 ) );

		return $map[ $lang ] ?? strtoupper( $lang );
	}

	/**
	 * Converts a number to +E.164, or returns '' when that is not possible.
	 *
	 * @param string $raw     Number as entered.
	 * @param string $country Default country for national numbers.
	 * @return string
	 */
	public static function to_e164( $raw, $country = '' ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		// "+49 (0)511 …" – the bracketed trunk zero is not dialled from abroad.
		$raw    = str_replace( '(0)', '', $raw );
		$digits = preg_replace( '/\D/', '', $raw );

		if ( 0 === strpos( $raw, '+' ) ) {
			$international = $digits;
		} elseif ( 0 === strpos( $digits, '00' ) ) {
			$international = substr( $digits, 2 );
		} else {
			$country = strtoupper( '' !== $country ? $country : (string) Settings::get( 'phone_country' ) );
			$code    = self::CALLING_CODES[ $country ] ?? '';

			if ( '' === $code ) {
				return '';
			}

			$national = $digits;

			if ( '1' === $code && 11 === strlen( $national ) && '1' === $national[0] ) {
				$national = substr( $national, 1 );
			} elseif ( '7' === $code && 11 === strlen( $national ) && in_array( $national[0], array( '7', '8' ), true ) ) {
				$national = substr( $national, 1 );
			} elseif ( '375' === $code && 0 === strpos( $national, '80' ) ) {
				$national = substr( $national, 2 );
			} elseif ( '0' === ( $national[0] ?? '' ) && ! in_array( $country, self::KEEP_LEADING_ZERO, true ) ) {
				$national = ltrim( $national, '0' );
			}

			$international = $code . $national;
		}

		$length = strlen( $international );
		if ( $length < 8 || $length > 15 || '0' === $international[0] ) {
			return '';
		}

		return '+' . $international;
	}

	/**
	 * Link that opens a WhatsApp chat with the number.
	 *
	 * @param string $e164 Number in +E.164.
	 * @return string
	 */
	public static function whatsapp_url( $e164 ) {
		return '' === $e164 ? '' : 'https://wa.me/' . ltrim( $e164, '+' );
	}
}
