<?php
/**
 * Server-side evaluation of conditional logic.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Conditions;

use Beziworld\CheckoutFields\Config\Repository;
use Beziworld\CheckoutFields\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a field is visible and required for a context. The
 * browser scripts implement the same rules for live feedback, but the
 * server result is what counts when an order is placed.
 */
class Evaluator {

	/**
	 * Configuration.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Creates the evaluator.
	 *
	 * @param Repository $repo Configuration.
	 */
	public function __construct( Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Whether a field has conditions.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return bool
	 */
	public static function has_rules( array $field ): bool {
		return ! empty( $field['conditions']['rules'] );
	}

	/**
	 * Whether the conditions depend on the cart (and are meaningless outside the checkout).
	 *
	 * @param array<string, mixed> $field Field.
	 * @return bool
	 */
	public static function depends_on_cart( array $field ): bool {
		foreach ( (array) ( $field['conditions']['rules'] ?? array() ) as $rule ) {
			if ( in_array( $rule['type'], array( 'product', 'category', 'cart_total', 'shipping_method', 'payment_method' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Visibility and requirement of a field.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param Context              $ctx   Context.
	 * @param int                  $depth Recursion depth for fields that depend on hidden fields.
	 * @return array{visible: bool, required: bool}
	 */
	public function state( array $field, Context $ctx, int $depth = 0 ): array {
		$required = ! empty( $field['required'] );
		if ( ! self::has_rules( $field ) ) {
			return array(
				'visible'  => true,
				'required' => $required,
			);
		}
		$match  = $this->matches( $field, $ctx, $depth );
		$action = (string) $field['conditions']['action'];
		if ( 'require' === $action ) {
			$state = array(
				'visible'  => true,
				'required' => $required || $match,
			);
		} else {
			$visible = 'show' === $action ? $match : ! $match;
			$state   = array(
				'visible'  => $visible,
				'required' => $required && $visible,
			);
		}

		/**
		 * Filters the evaluated state of a conditional field.
		 *
		 * @param array{visible: bool, required: bool} $state State.
		 * @param array<string, mixed>                 $field Field.
		 * @param Context                              $ctx   Context.
		 */
		return (array) apply_filters( 'bwcf/condition_state', $state, $field, $ctx );
	}

	/**
	 * Whether the rules of a field match.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param Context              $ctx   Context.
	 * @param int                  $depth Depth.
	 * @return bool
	 */
	public function matches( array $field, Context $ctx, int $depth = 0 ): bool {
		$any   = 'any' === $field['conditions']['match'];
		$rules = (array) $field['conditions']['rules'];
		if ( empty( $rules ) ) {
			return true;
		}
		foreach ( $rules as $rule ) {
			$result = $this->rule( $rule, $ctx, $depth );
			if ( $any && $result ) {
				return true;
			}
			if ( ! $any && ! $result ) {
				return false;
			}
		}
		return ! $any;
	}

	/**
	 * Evaluates one rule.
	 *
	 * @param array<string, mixed> $rule  Rule.
	 * @param Context              $ctx   Context.
	 * @param int                  $depth Depth.
	 * @return bool
	 */
	public function rule( array $rule, Context $ctx, int $depth = 0 ): bool {
		$op     = (string) $rule['operator'];
		$values = array_map( 'strval', (array) $rule['value'] );
		switch ( $rule['type'] ) {
			case 'field':
				return $this->field_rule( $rule, $ctx, $depth );
			case 'product':
				return self::set_rule( $op, array_map( 'strval', $ctx->products ), $values, ! $ctx->has_cart );
			case 'category':
				return self::set_rule( $op, array_map( 'strval', $ctx->categories ), $values, ! $ctx->has_cart );
			case 'cart_total':
				return self::number_rule( $op, $ctx->total, $values[0] ?? '0' );
			case 'shipping_method':
				$chosen = array();
				foreach ( $ctx->shipping as $rate ) {
					$chosen[] = $rate;
					$chosen[] = explode( ':', $rate )[0];
				}
				return self::set_rule( $op, $chosen, $values, ! $ctx->has_cart );
			case 'payment_method':
				return self::set_rule( $op, '' === $ctx->payment ? array() : array( $ctx->payment ), $values, ! $ctx->has_cart );
			case 'country':
				$country = 'shipping' === $rule['scope'] ? $ctx->shipping_country : $ctx->billing_country;
				return self::set_rule( $op, '' === $country ? array() : array( $country ), array_map( 'strtoupper', $values ), false );
			case 'role':
				return self::set_rule( $op, $ctx->roles, $values, false );
			default:
				/**
				 * Evaluates a condition type added through bwcf/condition_types.
				 *
				 * @param bool                 $result Result.
				 * @param array<string, mixed> $rule   Rule.
				 * @param Context              $ctx    Context.
				 */
				return (bool) apply_filters( 'bwcf/condition/' . $rule['type'], false, $rule, $ctx );
		}
	}

	/**
	 * Rule on another field.
	 *
	 * @param array<string, mixed> $rule  Rule.
	 * @param Context              $ctx   Context.
	 * @param int                  $depth Depth.
	 * @return bool
	 */
	private function field_rule( array $rule, Context $ctx, int $depth ): bool {
		$key   = (string) $rule['field'];
		$other = $this->repo->field( $key );
		$value = $ctx->values[ $key ] ?? '';
		if ( null !== $other && $depth < 5 && self::has_rules( $other ) && ! $this->state( $other, $ctx, $depth + 1 )['visible'] ) {
			$value = '';
		}
		$type  = null === $other ? 'text' : (string) $other['type'];
		$items = Types::is_multi( $type ) ? array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) ) : ( '' === $value ? array() : array( $value ) );
		$want  = array_map( 'strval', (array) $rule['value'] );
		switch ( (string) $rule['operator'] ) {
			case 'empty':
				return '' === $value;
			case 'not_empty':
				return '' !== $value;
			case 'checked':
				return in_array( strtolower( $value ), array( '1', 'yes', 'on', 'true' ), true );
			case 'unchecked':
				return ! in_array( strtolower( $value ), array( '1', 'yes', 'on', 'true' ), true );
			case 'contains':
				$needle = (string) ( $want[0] ?? '' );
				return '' !== $needle && false !== stripos( $value, $needle );
			case 'gte':
			case 'lte':
				return is_numeric( $value ) && self::number_rule( (string) $rule['operator'], (float) $value, $want[0] ?? '0' );
			case 'is_not':
			case 'not_in':
				return empty( array_intersect( $items, $want ) );
			case 'is':
			case 'in':
			default:
				return ! empty( array_intersect( $items, $want ) );
		}
	}

	/**
	 * Membership rule.
	 *
	 * @param string   $op      Operator.
	 * @param string[] $have    Values in the context.
	 * @param string[] $want    Values of the rule.
	 * @param bool     $unknown Whether the context lacks this data (then positive rules fail and negative rules pass).
	 * @return bool
	 */
	private static function set_rule( string $op, array $have, array $want, bool $unknown ): bool {
		$hit = ! $unknown && ! empty( array_intersect( $have, $want ) );
		switch ( $op ) {
			case 'is_not':
			case 'not_in':
				return ! $hit;
			case 'empty':
				return empty( $have );
			case 'not_empty':
				return ! empty( $have );
			default:
				return $hit;
		}
	}

	/**
	 * Numeric comparison.
	 *
	 * @param string $op    Operator.
	 * @param float  $have  Value.
	 * @param string $limit Limit.
	 * @return bool
	 */
	private static function number_rule( string $op, float $have, string $limit ): bool {
		$limit = (float) str_replace( ',', '.', $limit );
		switch ( $op ) {
			case 'lte':
				return $have <= $limit;
			case 'is':
				return abs( $have - $limit ) < 0.005;
			case 'is_not':
				return abs( $have - $limit ) >= 0.005;
			case 'gte':
			default:
				return $have >= $limit;
		}
	}
}
