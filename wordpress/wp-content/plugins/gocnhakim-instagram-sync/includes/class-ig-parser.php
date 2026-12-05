<?php
/**
 * Reads the product name, price and tags from an Instagram caption.
 *
 * This class makes no WordPress calls, so tests/instagram-sync/parser-test.php can run it on its own.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_IG_Parser {

	/** Emoji and joiners, removed from titles. */
	const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}\x{20E3}]/u';

	/** Words that come before a price, such as "Giá 350k" or "Price: $12". */
	const LABEL = '(?:giá|gia|price)';

	/** A number such as 350, 350.000, 1.250.000, 12.50 or 1,5. The (?!\d) stops a match from splitting digits. */
	const NUMBER = '(?<num>\d{1,3}(?:[.,]\d{3})+|\d+(?:[.,]\d{1,2})?)(?!\d)';

	/**
	 * Read the price from a caption. Returns the amount as a string ("350000", "12.50") or null.
	 *
	 * Forms recognised, first match wins:
	 *  - a label: "Giá 350k", "Giá: 350.000đ", "Price: $12.50"
	 *  - a number with a unit after it: "350k", "350.000đ", "350.000 VND", "12 USD"
	 *  - a dollar sign before the number: "$12.50"
	 *
	 * "k" means thousand, so "350k" is 350000 and "1.5k" is 1500.
	 * Dots and commas are thousand separators when they are followed by exactly three digits.
	 * Otherwise a dot or comma is a decimal point.
	 *
	 * @param string $caption Instagram caption.
	 * @return string|null
	 */
	public static function price( $caption ) {
		$caption = (string) $caption;

		$patterns = array(
			'/' . self::LABEL . '\s*[:：\-–]?\s*(?:từ\s*)?(?<dollar>\$)?\s*' . self::NUMBER . '\s*(?<unit>k|nghìn|ngàn|đ|₫|vnđ|vnd|usd)?(?!\p{L})/iu',
			'/' . self::NUMBER . '\s*(?<unit>k|nghìn|ngàn|đ|₫|vnđ|vnd|usd)(?!\p{L})/iu',
			'/(?<dollar>\$)\s*' . self::NUMBER . '/u',
		);

		foreach ( $patterns as $pattern ) {
			if ( ! preg_match( $pattern, $caption, $m ) ) {
				continue;
			}
			$unit  = isset( $m['unit'] ) ? mb_strtolower( $m['unit'] ) : '';
			$value = self::to_number( $m['num'], $unit );

			if ( null === $value || $value <= 0 || $value > 1000000000 ) {
				return null;
			}
			return self::format( $value );
		}

		return null;
	}

	/**
	 * The product name: the first line of the caption, without hashtags, mentions, emoji and the price.
	 *
	 * @param string $caption  Instagram caption.
	 * @param string $fallback Used when the caption has no usable text.
	 * @return string
	 */
	public static function title( $caption, $fallback ) {
		$lines = preg_split( '/\R/u', (string) $caption );
		foreach ( (array) $lines as $line ) {
			$clean = self::clean_line( $line );
			if ( '' !== $clean ) {
				return mb_substr( $clean, 0, 80 );
			}
		}
		return (string) $fallback;
	}

	/**
	 * Hashtags in the caption, lower-cased, without the #. At most 20.
	 *
	 * @param string $caption Instagram caption.
	 * @return string[]
	 */
	public static function hashtags( $caption ) {
		preg_match_all( '/#([\p{L}\p{N}_]+)/u', (string) $caption, $m );
		$tags = array_map( 'mb_strtolower', isset( $m[1] ) ? $m[1] : array() );
		return array_slice( array_values( array_unique( $tags ) ), 0, 20 );
	}

	/**
	 * @param string $line One line of the caption.
	 * @return string
	 */
	private static function clean_line( $line ) {
		$line = (string) preg_replace( '/' . self::LABEL . '\s*[:：\-–]?\s*\$?\s*\d.*$/iu', '', (string) $line );
		$line = (string) preg_replace( '/#[\p{L}\p{N}_]+/u', '', $line );
		$line = (string) preg_replace( '/@[\w.]+/u', '', $line );
		$line = (string) preg_replace( self::EMOJI, '', $line );
		$line = (string) preg_replace( '/\s+/u', ' ', $line );
		return trim( (string) preg_replace( '/^[\s\-–—:|•·.,;!*]+|[\s\-–—:|•·.,;!*]+$/u', '', $line ) );
	}

	/**
	 * The description line under the title, without price, hashtags or emoji. This is the shop's short
	 * description. Returns '' when the caption has no such line.
	 *
	 * @param string $caption Instagram caption.
	 * @return string
	 */
	public static function subtitle( $caption ) {
		$title = self::title( $caption, '' );
		foreach ( (array) preg_split( '/\R/u', (string) $caption ) as $line ) {
			$clean = self::clean_line( $line );
			if ( '' !== $clean && $clean !== $title ) {
				return mb_substr( $clean, 0, 120 );
			}
		}
		return '';
	}

	/**
	 * @param string $raw  The number as written, for example "350.000" or "1,5".
	 * @param string $unit Lower-case unit, or '' for none.
	 * @return float|null
	 */
	private static function to_number( $raw, $unit ) {
		if ( preg_match( '/^\d{1,3}([.,]\d{3})+$/', $raw ) ) {
			$value = (float) preg_replace( '/[.,]/', '', $raw );
		} else {
			$value = (float) str_replace( ',', '.', $raw );
		}

		if ( in_array( $unit, array( 'k', 'nghìn', 'ngàn' ), true ) ) {
			$value *= 1000;
		}

		return $value > 0 ? $value : null;
	}

	/**
	 * @param float $value Positive amount.
	 * @return string "350000" for whole amounts, "12.50" otherwise.
	 */
	private static function format( $value ) {
		if ( fmod( $value, 1.0 ) === 0.0 ) {
			return (string) (int) $value;
		}
		return number_format( $value, 2, '.', '' );
	}
}
