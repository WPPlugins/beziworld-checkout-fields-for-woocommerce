<?php
/**
 * Translatable texts of the configuration.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Returns labels, placeholders and messages entered in the editor in the
 * language of the visitor. With WPML or Polylang the texts are registered as
 * translatable strings when the configuration is saved; other translation
 * plugins can use the bwcf/translate filter.
 */
class Labels {

	public const CONTEXT = 'Beziworld - Checkout Fields';

	/**
	 * Translates a configuration text.
	 *
	 * @param string $text Original text.
	 * @param string $name Unique string name, for example billing_nip.label.
	 * @return string
	 */
	public static function text( string $text, string $name ): string {
		if ( '' === $text ) {
			return '';
		}
		$translated = $text;
		if ( has_filter( 'wpml_translate_single_string' ) ) {
			$translated = (string) apply_filters( 'wpml_translate_single_string', $text, self::CONTEXT, $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public WPML string translation API.
		} elseif ( function_exists( 'pll__' ) ) {
			$translated = (string) pll__( $text );
		}

		/**
		 * Filters a translatable text of the configuration.
		 *
		 * @param string $translated Translated text.
		 * @param string $text       Original text.
		 * @param string $name       String name.
		 */
		return (string) apply_filters( 'bwcf/translate', $translated, $text, $name );
	}

	/**
	 * Label of a field.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	public static function label( array $field ): string {
		return self::text( (string) $field['label'], $field['key'] . '.label' );
	}

	/**
	 * Label of an option.
	 *
	 * @param array<string, mixed> $field  Field.
	 * @param array<string, mixed> $option Option.
	 * @return string
	 */
	public static function option( array $field, array $option ): string {
		return self::text( (string) $option['label'], $field['key'] . '.option.' . $option['value'] );
	}

	/**
	 * Registers every text of a configuration with WPML or Polylang.
	 *
	 * @param array<string, mixed> $config Configuration.
	 */
	public static function register( array $config ): void {
		$wpml = has_action( 'wpml_register_single_string' );
		$pll  = function_exists( 'pll_register_string' );
		if ( ! $wpml && ! $pll ) {
			return;
		}
		foreach ( self::strings( $config ) as $name => $text ) {
			if ( $wpml ) {
				do_action( 'wpml_register_single_string', self::CONTEXT, $name, $text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public WPML string translation API.
			} else {
				pll_register_string( $name, $text, self::CONTEXT, false );
			}
		}
	}

	/**
	 * Translatable texts of a configuration.
	 *
	 * @param array<string, mixed> $config Configuration.
	 * @return array<string, string> Name => text.
	 */
	public static function strings( array $config ): array {
		$out = array();
		foreach ( $config['sections'] as $section ) {
			if ( '' !== (string) $section['label'] ) {
				$out[ 'section.' . $section['id'] ] = (string) $section['label'];
			}
			foreach ( $section['fields'] as $field ) {
				$key = $field['key'];
				foreach ( array( 'label', 'placeholder', 'description', 'content', 'default' ) as $prop ) {
					if ( '' !== (string) $field[ $prop ] ) {
						$out[ $key . '.' . $prop ] = (string) $field[ $prop ];
					}
				}
				if ( '' !== (string) $field['validation']['message'] ) {
					$out[ $key . '.message' ] = (string) $field['validation']['message'];
				}
				if ( '' !== (string) $field['fee']['label'] ) {
					$out[ $key . '.fee' ] = (string) $field['fee']['label'];
				}
				if ( '' !== (string) $field['consent']['link_text'] ) {
					$out[ $key . '.link_text' ] = (string) $field['consent']['link_text'];
				}
				foreach ( $field['options'] as $option ) {
					$out[ $key . '.option.' . $option['value'] ] = (string) $option['label'];
				}
			}
		}
		return $out;
	}
}
