<?php
/**
 * Conditional logic as JSON schema rules of the checkout block.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Conditions;

use Beziworld\CheckoutFields\Config\Repository;
use Beziworld\CheckoutFields\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Translates field conditions into the JSON schema rules that the
 * Additional Checkout Fields API evaluates live in the checkout block
 * (the "hidden" and "required" options, WooCommerce 9.9 and later).
 *
 * Rules are folded: parts that are known when the page is built (the user
 * role) become true or false. A result of null means the conditions cannot
 * be expressed as a schema; the field is then registered without rules and
 * the server applies the conditions when the order is placed.
 */
class BlockRules {

	/**
	 * Configuration.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Block field ids, configured key => array( id, location ).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private $ids;

	/**
	 * Creates the translator.
	 *
	 * @param Repository                                 $repo Configuration.
	 * @param array<string, array{0: string, 1: string}> $ids  Registered block fields.
	 */
	public function __construct( Repository $repo, array $ids ) {
		$this->repo = $repo;
		$this->ids  = $ids;
	}

	/**
	 * Whether WooCommerce evaluates schema rules.
	 *
	 * @return bool
	 */
	public static function supported(): bool {
		return class_exists( 'Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFieldsSchema\\Validation' );
	}

	/**
	 * Registration options for a field with conditions.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array{hidden: mixed, required: mixed}|null
	 */
	public function options( array $field ): ?array {
		$parts = array();
		foreach ( (array) $field['conditions']['rules'] as $rule ) {
			$schema = $this->rule( $rule );
			if ( null === $schema ) {
				return null;
			}
			$parts[] = $schema;
		}
		$match    = 'any' === $field['conditions']['match'] ? self::any( $parts ) : self::all( $parts );
		$required = ! empty( $field['required'] );
		switch ( $field['conditions']['action'] ) {
			case 'require':
				return array(
					'hidden'   => false,
					'required' => $required ? true : $match,
				);
			case 'hide':
				$hidden = $match;
				break;
			default:
				$hidden = self::not( $match );
		}
		return array(
			'hidden'   => $hidden,
			'required' => $required ? self::not( $hidden ) : false,
		);
	}

	/**
	 * Schema of one rule.
	 *
	 * @param array<string, mixed> $rule Rule.
	 * @return array<string, mixed>|bool|null
	 */
	public function rule( array $rule ) {
		$op     = (string) $rule['operator'];
		$values = array_map( 'strval', (array) $rule['value'] );
		$neg    = in_array( $op, array( 'is_not', 'not_in' ), true );
		switch ( $rule['type'] ) {
			case 'role':
				$hit = ! empty( array_intersect( Context::roles( get_current_user_id() ), $values ) );
				return $neg ? ! $hit : $hit;
			case 'product':
			case 'category':
				$ids = 'product' === $rule['type'] ? self::product_ids( $values ) : self::category_product_ids( $values );
				if ( empty( $ids ) ) {
					return $neg;
				}
				$schema = self::at( array( 'cart', 'items' ), array( 'contains' => array( 'enum' => $ids ) ) );
				return $neg ? self::not( $schema ) : $schema;
			case 'cart_total':
				$minor = (int) round( (float) ( $values[0] ?? 0 ) * pow( 10, wc_get_price_decimals() ) );
				if ( 'lte' === $op ) {
					return self::at( array( 'cart', 'totals', 'total_price' ), array( 'maximum' => $minor ) );
				}
				if ( 'gte' === $op ) {
					return self::at( array( 'cart', 'totals', 'total_price' ), array( 'minimum' => $minor ) );
				}
				return null;
			case 'shipping_method':
				$any = array();
				foreach ( $values as $value ) {
					$any[] = false === strpos( $value, ':' ) ? array( 'pattern' => '^' . preg_quote( $value, '/' ) . ':' ) : array( 'enum' => array( $value ) );
				}
				if ( empty( $any ) ) {
					return $neg;
				}
				$schema = self::at( array( 'cart', 'shipping_rates' ), array( 'contains' => 1 === count( $any ) ? $any[0] : array( 'anyOf' => $any ) ) );
				return $neg ? self::not( $schema ) : $schema;
			case 'payment_method':
				if ( empty( $values ) ) {
					return $neg;
				}
				$schema = self::at( array( 'checkout', 'payment_method' ), array( 'enum' => $values ) );
				return $neg ? self::not( $schema ) : $schema;
			case 'country':
				if ( empty( $values ) ) {
					return $neg;
				}
				$schema = self::at( array( 'customer', 'shipping' === $rule['scope'] ? 'shipping_address' : 'billing_address', 'country' ), array( 'enum' => array_map( 'strtoupper', $values ) ) );
				return $neg ? self::not( $schema ) : $schema;
			case 'field':
				return $this->field_rule( $rule );
		}
		return null;
	}

	/**
	 * Schema of a rule on another field.
	 *
	 * @param array<string, mixed> $rule Rule.
	 * @return array<string, mixed>|bool|null
	 */
	private function field_rule( array $rule ) {
		$key   = (string) $rule['field'];
		$other = $this->repo->field( $key );
		$path  = $this->path( $key );
		$op    = (string) $rule['operator'];
		$want  = array_values( array_map( 'strval', (array) $rule['value'] ) );
		$type  = null === $other ? 'text' : (string) $other['type'];
		if ( null === $path ) {
			// The field does not exist in the checkout block, so its value is always empty.
			return in_array( $op, array( 'empty', 'unchecked', 'is_not', 'not_in' ), true );
		}
		$bool = in_array( $type, array( 'checkbox', 'consent' ), true );
		switch ( $op ) {
			case 'checked':
				return self::at( $path, array( 'enum' => array( true, 1, '1' ) ) );
			case 'unchecked':
				return self::not( self::at( $path, array( 'enum' => array( true, 1, '1' ) ) ) );
			case 'not_empty':
				return self::at( $path, $bool ? array( 'enum' => array( true, 1, '1' ) ) : array( 'minLength' => 1 ) );
			case 'empty':
				return self::not( self::at( $path, $bool ? array( 'enum' => array( true, 1, '1' ) ) : array( 'minLength' => 1 ) ) );
			case 'contains':
				return '' === ( $want[0] ?? '' ) ? false : self::at( $path, array( 'pattern' => self::js_quote( $want[0] ) ) );
			case 'gte':
			case 'lte':
				return null;
			case 'is_not':
			case 'not_in':
			case 'is':
			case 'in':
			default:
				if ( empty( $want ) ) {
					return in_array( $op, array( 'is_not', 'not_in' ), true );
				}
				if ( Types::is_multi( $type ) ) {
					$any = array();
					foreach ( $want as $value ) {
						$any[] = array( 'pattern' => '(^|, )' . self::js_quote( $value ) . '(,|$)' );
					}
					$leaf = 1 === count( $any ) ? $any[0] : array( 'anyOf' => $any );
				} else {
					$leaf = array( 'enum' => $want );
				}
				$schema = self::at( $path, $leaf );
				return in_array( $op, array( 'is_not', 'not_in' ), true ) ? self::not( $schema ) : $schema;
		}
	}

	/**
	 * Path of a field in the checkout document, or null when the field is not in the block.
	 *
	 * @param string $key Field key.
	 * @return string[]|null
	 */
	public function path( string $key ): ?array {
		$field = $this->repo->field( $key );
		if ( null !== $field && 'custom' !== $field['origin'] ) {
			if ( 0 === strpos( $key, 'billing_' ) ) {
				return array( 'customer', 'billing_address', substr( $key, 8 ) );
			}
			if ( 0 === strpos( $key, 'shipping_' ) ) {
				return array( 'customer', 'shipping_address', substr( $key, 9 ) );
			}
			if ( 'order_comments' === $key ) {
				return array( 'checkout', 'customer_note' );
			}
			return null;
		}
		if ( ! isset( $this->ids[ $key ] ) ) {
			return null;
		}
		list( $id, $location ) = $this->ids[ $key ];
		if ( 'address' === $location ) {
			$section = $this->repo->section_of( $key );
			return array( 'customer', 'shipping' === $section ? 'shipping_address' : 'billing_address', $id );
		}
		if ( 'contact' === $location ) {
			return array( 'customer', 'additional_fields', $id );
		}
		return array( 'checkout', 'additional_fields', $id );
	}

	/**
	 * Schema that requires a value at a path to match a leaf schema.
	 *
	 * @param string[]             $path Path.
	 * @param array<string, mixed> $leaf Leaf schema.
	 * @return array<string, mixed>
	 */
	public static function at( array $path, array $leaf ): array {
		$schema = $leaf;
		foreach ( array_reverse( $path ) as $name ) {
			$schema = array(
				'type'       => 'object',
				'properties' => array( $name => $schema ),
				'required'   => array( $name ),
			);
		}
		return $schema;
	}

	/**
	 * Conjunction with folding.
	 *
	 * @param array<int, mixed> $parts Parts.
	 * @return array<string, mixed>|bool
	 */
	public static function all( array $parts ) {
		$keep = array();
		foreach ( $parts as $part ) {
			if ( false === $part ) {
				return false;
			}
			if ( true !== $part ) {
				$keep[] = $part;
			}
		}
		if ( empty( $keep ) ) {
			return true;
		}
		return 1 === count( $keep ) ? $keep[0] : array( 'allOf' => $keep );
	}

	/**
	 * Disjunction with folding.
	 *
	 * @param array<int, mixed> $parts Parts.
	 * @return array<string, mixed>|bool
	 */
	public static function any( array $parts ) {
		$keep = array();
		foreach ( $parts as $part ) {
			if ( true === $part ) {
				return true;
			}
			if ( false !== $part ) {
				$keep[] = $part;
			}
		}
		if ( empty( $keep ) ) {
			return false;
		}
		return 1 === count( $keep ) ? $keep[0] : array( 'anyOf' => $keep );
	}

	/**
	 * Negation with folding.
	 *
	 * @param array<string, mixed>|bool $part Part.
	 * @return array<string, mixed>|bool
	 */
	public static function not( $part ) {
		if ( is_bool( $part ) ) {
			return ! $part;
		}
		if ( isset( $part['not'] ) && 1 === count( $part ) ) {
			return $part['not'];
		}
		return array( 'not' => $part );
	}

	/**
	 * Escapes a literal for an ECMAScript regular expression.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function js_quote( string $value ): string {
		return (string) preg_replace( '/[.*+?^${}()|[\]\\\\\/-]/', '\\\\$0', $value );
	}

	/**
	 * Product ids, with the variations of variable products.
	 *
	 * @param string[] $values Ids.
	 * @return int[]
	 */
	public static function product_ids( array $values ): array {
		$ids = array();
		foreach ( $values as $value ) {
			$id = absint( $value );
			if ( ! $id ) {
				continue;
			}
			$ids[] = $id;
			// Variations are read as posts: the fields are registered while WooCommerce is still initialising.
			$children = get_posts(
				array(
					'post_type'      => 'product_variation',
					'post_parent'    => $id,
					'post_status'    => array( 'publish', 'private' ),
					'fields'         => 'ids',
					'posts_per_page' => 200,
					'no_found_rows'  => true,
				)
			);
			$ids = array_merge( $ids, array_map( 'intval', $children ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Ids of the products (and variations) in categories, including subcategories.
	 *
	 * @param string[] $values Category ids.
	 * @return int[]
	 */
	public static function category_product_ids( array $values ): array {
		$terms = array_filter( array_map( 'absint', $values ) );
		if ( empty( $terms ) || ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}
		$cache = 'bwcf_cat_' . md5( implode( ',', $terms ) . '|' . (string) get_option( 'bwcf_product_version', '0' ) );
		$ids   = wp_cache_get( $cache, 'bwcf' );
		if ( is_array( $ids ) ) {
			return $ids;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Runs once per request and is cached.
				'tax_query'      => array(
					array(
						'taxonomy'         => 'product_cat',
						'terms'            => $terms,
						'include_children' => true,
					),
				),
			)
		);
		$ids = self::product_ids( array_map( 'strval', $ids ) );
		wp_cache_set( $cache, $ids, 'bwcf', HOUR_IN_SECONDS );
		return $ids;
	}
}
