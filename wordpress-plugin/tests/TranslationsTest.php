<?php

use PHPUnit\Framework\TestCase;

/**
 * The plugin's strings are in English and Bangla (spec: Bangla scope includes the plugin's strings). Every string in
 * the source needs a Bangla translation with the same placeholders, written with Latin digits like the rest of the site.
 */
class TranslationsTest extends TestCase {

	const PLUGIN = __DIR__ . '/../trackr-bd';
	const PO     = self::PLUGIN . '/languages/trackr-bd-bn_BD.po';
	const MO     = self::PLUGIN . '/languages/trackr-bd-bn_BD.mo';

	/** @return string[] Every gettext string with the plugin's text domain. */
	private static function source_strings(): array {
		$lit     = '(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")';
		$pattern = '/\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*' . $lit . '\s*,\s*(?:\'trackr-bd\'|TRACKR_BD_TRANSLATION_DOMAIN)\s*\)/s';
		$strings = array();
		$files   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::PLUGIN, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			preg_match_all( $pattern, file_get_contents( $file->getPathname() ), $matches, PREG_SET_ORDER );
			foreach ( $matches as $m ) {
				$raw       = isset( $m[2] ) && '' !== $m[2] ? $m[2] : $m[1];
				$strings[] = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $raw );
			}
		}
		return array_values( array_unique( $strings ) );
	}


	private static function parse_po(): array {
		$entries = array();
		$text    = (string) @file_get_contents( self::PO );
		preg_match_all( '/^msgid ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)msgstr ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/m', $text, $matches, PREG_SET_ORDER );
		foreach ( $matches as $m ) {
			$join                       = function ( $block ) {
				preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $block, $parts );
				return stripcslashes( implode( '', $parts[1] ) );
			};
			$entries[ $join( $m[1] ) ] = $join( $m[2] );
		}
		unset( $entries[''] );
		return $entries;
	}

	private static function placeholders( string $text ): array {
		preg_match_all( '/%(?:\d+\$)?[sd]|<[^>]+>/', $text, $m );
		sort( $m[0] );
		return $m[0];
	}

	public function test_every_string_has_a_bangla_translation(): void {
		$this->assertFileExists( self::PO );
		$po      = self::parse_po();
		$missing = array_values( array_filter( self::source_strings(), fn( $s ) => ! isset( $po[ $s ] ) || '' === trim( $po[ $s ] ) ) );

		$this->assertSame( array(), $missing );
	}

	public function test_translations_keep_placeholders_and_markup(): void {
		$this->assertFileExists( self::PO );
		foreach ( self::parse_po() as $id => $str ) {
			$this->assertSame( self::placeholders( $id ), self::placeholders( $str ), $id );
		}
	}

	public function test_translations_use_latin_digits(): void {
		$this->assertFileExists( self::PO );
		foreach ( self::parse_po() as $id => $str ) {
			$this->assertDoesNotMatchRegularExpression( '/[০-৯]/u', $str, $id );
		}
	}

	public function test_the_compiled_mo_matches_the_po(): void {
		$this->assertFileExists( self::MO );
		$mo = file_get_contents( self::MO );
		$this->assertSame( 0x950412de, unpack( 'V', substr( $mo, 0, 4 ) )[1], 'little-endian .mo magic' );
		$count = unpack( 'V', substr( $mo, 8, 4 ) )[1];
		$this->assertSame( count( self::parse_po() ) + 1, $count, 'one entry per translation plus the header' );
	}
}
