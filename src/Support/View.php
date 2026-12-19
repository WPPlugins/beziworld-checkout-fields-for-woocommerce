<?php
/**
 * Small markup helpers for the admin templates.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Prints form controls in the Beziworld Admin UI markup. Every value is
 * escaped here, so templates stay short and safe.
 */
class View {

	/**
	 * Prints HTML attributes.
	 *
	 * @param array<string, mixed> $attrs Attributes; true prints the bare name, false and null are skipped.
	 */
	public static function attrs( array $attrs ): void {
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			if ( true === $value ) {
				echo ' ' . esc_attr( (string) $name );
				continue;
			}
			echo ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
	}

	/**
	 * Opens a field with its label.
	 *
	 * @param string $id    Control id.
	 * @param string $label Label.
	 * @param string $class Extra classes.
	 */
	public static function field_open( string $id, string $label, string $class = '', string $show = '' ): void {
		echo '<div class="bw-field' . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '"' . ( '' !== $show ? ' data-show-when="' . esc_attr( $show ) . '"' : '' ) . '>';
		echo '<label class="bw-field__label" for="' . esc_attr( $id ) . '" title="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</label>';
	}

	/**
	 * Closes a field with an optional hint.
	 *
	 * @param string $hint Hint.
	 */
	public static function field_close( string $hint = '' ): void {
		if ( '' !== $hint ) {
			echo '<span class="bw-field__hint">' . esc_html( $hint ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Text input field.
	 *
	 * @param string               $name  Input name.
	 * @param mixed                $value Value.
	 * @param string               $label Label.
	 * @param string               $hint  Hint.
	 * @param array<string, mixed> $attrs Extra attributes (type, placeholder, class, wrap).
	 */
	public static function input( string $name, $value, string $label, string $hint = '', array $attrs = array() ): void {
		$id   = $attrs['id'] ?? self::id( $name );
		$wrap = (string) ( $attrs['wrap'] ?? '' );
		$show = (string) ( $attrs['show'] ?? '' );
		unset( $attrs['wrap'], $attrs['id'], $attrs['show'] );
		self::field_open( $id, $label, $wrap, $show );
		$class = 'bw-input' . ( isset( $attrs['class'] ) ? ' ' . $attrs['class'] : '' );
		unset( $attrs['class'] );
		echo '<input';
		self::attrs(
			array_merge(
				array(
					'type'  => 'text',
					'id'    => $id,
					'name'  => $name,
					'value' => is_scalar( $value ) ? (string) $value : '',
					'class' => $class,
				),
				$attrs
			)
		);
		echo '>';
		self::field_close( $hint );
	}

	/**
	 * Textarea field.
	 *
	 * @param string               $name  Name.
	 * @param mixed                $value Value.
	 * @param string               $label Label.
	 * @param string               $hint  Hint.
	 * @param array<string, mixed> $attrs Extra attributes.
	 */
	public static function textarea( string $name, $value, string $label, string $hint = '', array $attrs = array() ): void {
		$id   = $attrs['id'] ?? self::id( $name );
		$wrap = (string) ( $attrs['wrap'] ?? 'bw-field--wide' );
		$show = (string) ( $attrs['show'] ?? '' );
		unset( $attrs['wrap'], $attrs['id'], $attrs['show'] );
		self::field_open( $id, $label, $wrap, $show );
		$class = 'bw-textarea' . ( isset( $attrs['class'] ) ? ' ' . $attrs['class'] : '' );
		unset( $attrs['class'] );
		echo '<textarea';
		self::attrs(
			array_merge(
				array(
					'id'    => $id,
					'name'  => $name,
					'rows'  => 3,
					'class' => $class,
				),
				$attrs
			)
		);
		echo '>' . esc_textarea( is_scalar( $value ) ? (string) $value : '' ) . '</textarea>';
		self::field_close( $hint );
	}

	/**
	 * Select field.
	 *
	 * @param string                $name    Name.
	 * @param array<string, string> $options Value => label.
	 * @param mixed                 $value   Selected value.
	 * @param string                $label   Label.
	 * @param string                $hint    Hint.
	 * @param array<string, mixed>  $attrs   Extra attributes.
	 */
	public static function select( string $name, array $options, $value, string $label, string $hint = '', array $attrs = array() ): void {
		$id   = $attrs['id'] ?? self::id( $name );
		$wrap = (string) ( $attrs['wrap'] ?? '' );
		$show = (string) ( $attrs['show'] ?? '' );
		unset( $attrs['wrap'], $attrs['id'], $attrs['show'] );
		self::field_open( $id, $label, $wrap, $show );
		self::select_control( $name, $options, $value, array_merge( array( 'id' => $id ), $attrs ) );
		self::field_close( $hint );
	}

	/**
	 * Select control without a field wrapper.
	 *
	 * @param string                $name    Name.
	 * @param array<string, string> $options Value => label.
	 * @param mixed                 $value   Selected value.
	 * @param array<string, mixed>  $attrs   Attributes.
	 */
	public static function select_control( string $name, array $options, $value, array $attrs = array() ): void {
		$class = 'bw-select' . ( isset( $attrs['class'] ) ? ' ' . $attrs['class'] : '' );
		unset( $attrs['class'] );
		echo '<select';
		self::attrs(
			array_merge(
				array(
					'name'  => $name,
					'class' => $class,
				),
				$attrs
			)
		);
		echo '>';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( (string) $text ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Switch (checkbox) with a hidden zero so unchecked values are sent.
	 *
	 * @param string               $name    Name.
	 * @param mixed                $checked Checked state.
	 * @param string               $label   Label.
	 * @param array<string, mixed> $attrs   Extra attributes of the input.
	 */
	public static function toggle( string $name, $checked, string $label, array $attrs = array() ): void {
		echo '<label class="bw-switch">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
		echo '<input';
		self::attrs(
			array_merge(
				array(
					'type'    => 'checkbox',
					'name'    => $name,
					'value'   => '1',
					'checked' => ! empty( $checked ),
				),
				$attrs
			)
		);
		echo '>';
		echo '<span class="bw-switch__track" aria-hidden="true"></span>';
		echo '<span>' . esc_html( $label ) . '</span>';
		echo '</label>';
	}

	/**
	 * Id derived from a field name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function id( string $name ): string {
		return 'bwcf-' . trim( (string) preg_replace( '/[^a-z0-9_]+/i', '-', $name ), '-' );
	}

	/**
	 * Tags and attributes allowed by wp_kses() for the inline SVG markup
	 * returned by icon() and logo().
	 *
	 * Keys are lower case because wp_kses() compares names case-insensitively;
	 * the HTML parser restores the SVG casing of names such as viewBox.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_tags(): array {
		$shape = array(
			'd'               => true,
			'x'               => true,
			'y'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'rx'              => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);
		return array(
			'svg'            => array(
				'class'           => true,
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'role'            => true,
				'aria-hidden'     => true,
				'aria-label'      => true,
				'focusable'       => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'path'           => $shape,
			'circle'         => $shape,
			'rect'           => $shape,
			'defs'           => array(),
			'lineargradient' => array(
				'id'            => true,
				'gradientunits' => true,
				'x1'            => true,
				'y1'            => true,
				'x2'            => true,
				'y2'            => true,
			),
			'stop'           => array(
				'offset'     => true,
				'stop-color' => true,
			),
			'text'           => array(
				'x'            => true,
				'y'            => true,
				'fill'         => true,
				'font-size'    => true,
				'font-weight'  => true,
				'font-family'  => true,
				'textlength'   => true,
				'lengthadjust' => true,
			),
		);
	}

	/**
	 * Inline SVG icon from a small fixed set.
	 *
	 * @param string $name Icon name.
	 * @return string Static markup.
	 */
	public static function icon( string $name ): string {
		$paths = array(
			'play'     => '<path d="M7 4v16l13-8z"/>',
			'flask'    => '<path d="M9 3h6M10 3v6L4.5 18.5A1.7 1.7 0 0 0 6 21h12a1.7 1.7 0 0 0 1.5-2.5L14 9V3"/><path d="M7.5 15h9"/>',
			'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
			'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>',
			'download' => '<path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/>',
			'upload'   => '<path d="M12 20V9m-5 5 5-5 5 5M5 4h14"/>',
			'pause'    => '<path d="M8 5v14M16 5v14"/>',
			'trash'    => '<path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
			'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
			'stop'     => '<rect x="6" y="6" width="12" height="12" rx="2"/>',
			'list'     => '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
			'wand'     => '<path d="m4 20 11-11m2-5 .5 2 2 .5-2 .5L17 9l-.5-2-2-.5 2-.5zM19 13l.4 1.6 1.6.4-1.6.4L19 17l-.4-1.6L17 15l1.6-.4z"/>',
			'arrow'    => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
			'back'     => '<path d="M19 12H5m6-6-6 6 6 6"/>',
			'grip'     => '<path d="M9 5h.01M9 12h.01M9 19h.01M15 5h.01M15 12h.01M15 19h.01"/>',
			'up'       => '<path d="m6 15 6-6 6 6"/>',
			'down'     => '<path d="m6 9 6 6 6-6"/>',
			'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'reset'    => '<path d="M4 12a8 8 0 1 0 2.3-5.7M4 4v5h5"/>',
			'save'     => '<path d="M5 4h11l3 3v13H5z"/><path d="M8 4v5h8V4M8 20v-6h8v6"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="bw-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * The Beziworld logo as inline SVG; the word mark follows the text colour.
	 *
	 * @return string Static markup.
	 */
	public static function logo(): string {
		$p = 'bwcfLogo';
		return '<svg class="bw-header__logo" viewBox="0 0 164 40" width="148" height="36" role="img" aria-label="Beziworld" focusable="false">'
			. '<defs>'
			. '<linearGradient id="' . $p . 'A" gradientUnits="userSpaceOnUse" x1="15.49" y1="15.31" x2="25.69" y2="25.51"><stop offset="0" stop-color="#27CC7D"/><stop offset="1" stop-color="#14824D"/></linearGradient>'
			. '<linearGradient id="' . $p . 'B" gradientUnits="userSpaceOnUse" x1="25.69" y1="24.49" x2="15.49" y2="34.69"><stop offset="0" stop-color="#14824D"/><stop offset="1" stop-color="#29D4CB"/></linearGradient>'
			. '<linearGradient id="' . $p . 'C" gradientUnits="userSpaceOnUse" x1="16.51" y1="34.69" x2="6.31" y2="24.49"><stop offset="0" stop-color="#29D4CB"/><stop offset="0.34" stop-color="#32CAED"/><stop offset="0.7" stop-color="#0AACC6"/><stop offset="1" stop-color="#14CEA1"/></linearGradient>'
			. '<linearGradient id="' . $p . 'D" gradientUnits="userSpaceOnUse" x1="6.31" y1="25.51" x2="16.51" y2="15.31"><stop offset="0" stop-color="#14CEA1"/><stop offset="0.5" stop-color="#29EEBA"/><stop offset="1" stop-color="#27CC7D"/></linearGradient>'
			. '</defs>'
			. '<path d="M15.49 15.31A9.7 9.7 0 0 1 25.69 25.51" fill="none" stroke="url(#' . $p . 'A)" stroke-width="6.5"/>'
			. '<path d="M25.69 24.49A9.7 9.7 0 0 1 15.49 34.69" fill="none" stroke="url(#' . $p . 'B)" stroke-width="6.5"/>'
			. '<path d="M16.51 34.69A9.7 9.7 0 0 1 6.31 24.49" fill="none" stroke="url(#' . $p . 'C)" stroke-width="6.5"/>'
			. '<path d="M6.31 25.51A9.7 9.7 0 0 1 16.51 15.31" fill="none" stroke="url(#' . $p . 'D)" stroke-width="6.5"/>'
			. '<circle cx="2.7" cy="22.5" r="1.4" fill="#0BAB80"/><circle cx="2.7" cy="19.2" r="1.1" fill="#14B98C"/>'
			. '<circle cx="3.8" cy="15.7" r="2.5" fill="#2AC396"/><circle cx="2.0" cy="11.4" r="0.75" fill="#1FA97A"/>'
			. '<circle cx="4.2" cy="7.8" r="2.15" fill="#1FA97A"/><circle cx="3.1" cy="4.6" r="1.8" fill="#55B997"/>'
			. '<circle cx="5.6" cy="2.4" r="0.7" fill="#69E4BB"/>'
			. '<text x="45" y="30" fill="currentColor" font-size="23" font-weight="700" textLength="112" lengthAdjust="spacingAndGlyphs" font-family="-apple-system, BlinkMacSystemFont, &quot;Segoe UI&quot;, Roboto, Arial, sans-serif">Beziworld</text>'
			. '</svg>';
	}
}
