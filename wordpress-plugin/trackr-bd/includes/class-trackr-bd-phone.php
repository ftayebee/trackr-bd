<?php
/**
 * Phone numbers the way Meta and Google match them.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes a phone number as digits only, with its country calling code. A number that doesn't fit its country's rule
 * keeps the digits it was typed with: a wrong country code would be worse than none.
 */
class Trackr_BD_Phone {
	/**
	 * Country => calling code, trunk prefix dropped from local numbers, and the length of a number without either.
	 *
	 * Only countries whose local numbers can be told apart by length are listed.
	 */
	const COUNTRIES = array(
		'BD' => array( '880', '0', 10, 10 ),
		'US' => array( '1', '1', 10, 10 ),
		'CA' => array( '1', '1', 10, 10 ),
		'AE' => array( '971', '0', 8, 9 ),
		'AU' => array( '61', '0', 9, 9 ),
		'ES' => array( '34', '', 9, 9 ),
		'FR' => array( '33', '0', 9, 9 ),
		'GB' => array( '44', '0', 10, 10 ),
		'IN' => array( '91', '0', 10, 10 ),
		'NL' => array( '31', '0', 9, 9 ),
		'PK' => array( '92', '0', 10, 10 ),
		'SA' => array( '966', '0', 9, 9 ),
		'SG' => array( '65', '', 8, 8 ),
		'ZA' => array( '27', '0', 9, 9 ),
	);

	/**
	 * Country for a number that comes without an address: the shop's setting, else WooCommerce's store country, else
	 * Bangladesh.
	 *
	 * @return string Two-letter country code.
	 */
	public static function default_country() {
		$country = (string) get_option( TRACKR_BD_FIELD_PHONE_COUNTRY, '' );
		if ( isset( self::COUNTRIES[ $country ] ) ) {
			return $country;
		}

		if ( function_exists( 'WC' ) && isset( WC()->countries ) && is_object( WC()->countries ) ) {
			$country = (string) WC()->countries->get_base_country();
			if ( '' !== $country ) {
				return $country;
			}
		}

		return 'BD';
	}

	/**
	 * Sanitize the setting: a listed country, or '' for automatic.
	 *
	 * @param  mixed $value Posted value.
	 * @return string
	 */
	public static function sanitize_country( $value ) {
		return is_string( $value ) && isset( self::COUNTRIES[ $value ] ) ? $value : '';
	}

	/**
	 * Normalise a phone number.
	 *
	 * @param  string $raw     Phone number as the shopper typed it.
	 * @param  string $country Two-letter country code of its address; '' uses the default country.
	 * @return string Digits, or '' when it can't be a phone number.
	 */
	public static function normalize( $raw, $country = '' ) {
		$digits = self::with_country_code( $raw, $country );

		// No number with its country code is shorter than 8 or longer than 15 digits, and 0000000000 is a filler. Left
		// out rather than sent: it can't match anyone.
		return preg_match( '/^\d{8,15}$/', $digits ) && ! preg_match( '/^(\d)\1*$/', $digits ) ? $digits : '';
	}

	/**
	 * Add the calling code to a number typed without one.
	 *
	 * @param  string $raw     Phone number as the shopper typed it.
	 * @param  string $country Two-letter country code of its address; '' uses the default country.
	 * @return string Digits, or '' when there are none.
	 */
	private static function with_country_code( $raw, $country ) {
		$raw     = trim( (string) $raw );
		$country = strtoupper( trim( (string) $country ) );
		if ( '' === $country ) {
			$country = self::default_country();
		}

		// "555-123-4567 ext. 89": the extension is not part of the number.
		$raw    = preg_replace( '/\s*(?:extension|ext\.?|x|#)\s*\d+\s*$/i', '', $raw );
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( '' === $digits ) {
			return '';
		}

		if ( 'BD' === $country ) {
			return Trackr_BD_Helpers::normalize_bd_phone( $raw );
		}

		// Typed with a country code: +44…, 0044…, or 01144… as dialled from the US and Canada.
		$dial_out = in_array( $country, array( 'US', 'CA' ), true ) ? '/^(?:00|011)/' : '/^00/';
		if ( preg_match( '/^\(?\+/', $raw ) || preg_match( $dial_out, $digits ) ) {
			return self::drop_trunk_after_code( preg_match( '/^\(?\+/', $raw ) ? $digits : preg_replace( $dial_out, '', $digits ) );
		}

		if ( ! isset( self::COUNTRIES[ $country ] ) ) {
			return $digits;
		}

		list( $code, $trunk, $min, $max ) = self::COUNTRIES[ $country ];

		if ( '' !== $trunk && 0 === strpos( $digits, $trunk ) && self::fits( substr( $digits, strlen( $trunk ) ), $min, $max ) ) {
			return $code . substr( $digits, strlen( $trunk ) );
		}

		// A local number written without its trunk prefix. One that starts with it is not a whole number.
		if ( self::fits( $digits, $min, $max ) && ( '' === $trunk || 0 !== strpos( $digits, $trunk ) ) ) {
			return $code . $digits;
		}

		$with_code = self::drop_trunk_after_code( $digits );
		if ( 0 === strpos( $with_code, $code ) && self::fits( substr( $with_code, strlen( $code ) ), $min, $max ) ) {
			return $with_code;
		}

		// A Bangladeshi shop that left WooCommerce on another country still gets its customers' mobiles matched.
		if ( preg_match( '/^01[3-9]\d{8}$/', $digits ) ) {
			return '88' . $digits;
		}

		return $digits;
	}

	/**
	 * Drop the local 0 people keep after a country code, as in +44 (0)20 7946 0958.
	 *
	 * @param  string $digits Digits starting with a country code.
	 * @return string
	 */
	private static function drop_trunk_after_code( $digits ) {
		foreach ( self::COUNTRIES as $rule ) {
			list( $code, $trunk, $min, $max ) = $rule;
			if ( '0' !== $trunk || 0 !== strpos( $digits, $code . '0' ) ) {
				continue;
			}

			$rest = substr( $digits, strlen( $code ) + 1 );
			if ( self::fits( $rest, $min, $max ) ) {
				return $code . $rest;
			}
		}

		return $digits;
	}

	/**
	 * Whether a number has a length its country uses.
	 *
	 * @param  string $digits Digits.
	 * @param  int    $min    Shortest.
	 * @param  int    $max    Longest.
	 * @return bool
	 */
	private static function fits( $digits, $min, $max ) {
		return strlen( $digits ) >= $min && strlen( $digits ) <= $max;
	}
}
