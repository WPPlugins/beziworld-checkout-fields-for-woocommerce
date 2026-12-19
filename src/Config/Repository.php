<?php
/**
 * Storage of the field configuration.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Config;

use Beziworld\CheckoutFields\Fields\Labels;

defined( 'ABSPATH' ) || exit;

/**
 * Loads, validates and saves the configuration (option bwcf_config).
 *
 * The stored configuration is validated again on every load. When the
 * option is damaged, the plugin falls back to an empty configuration, which
 * means the WooCommerce core fields without changes, and reports the problem
 * on the Diagnostics tab. The checkout never breaks because of a bad option.
 */
class Repository {

	public const OPTION  = 'bwcf_config';
	public const BACKUP  = 'bwcf_config_backup';
	public const PROBLEM = 'bwcf_config_problem';

	/**
	 * Loaded configuration.
	 *
	 * @var array<string, mixed>|null
	 */
	private $config = null;

	/**
	 * Flat index: field key => array( section id, position ).
	 *
	 * @var array<string, array{0: string, 1: int}>|null
	 */
	private $index = null;

	/**
	 * Problems found while loading.
	 *
	 * @var string[]
	 */
	private $problems = array();

	/**
	 * Current configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function get(): array {
		if ( null !== $this->config ) {
			return $this->config;
		}
		$raw = get_option( self::OPTION, null );
		if ( null === $raw || '' === $raw || false === $raw ) {
			$this->config = Schema::empty_config();
		} elseif ( ! is_array( $raw ) ) {
			$this->problems = array( __( 'The stored configuration is damaged. WooCommerce core fields are used until the configuration is saved or imported again.', 'beziworld-checkout-fields-for-woocommerce' ) );
			$this->config   = Schema::empty_config();
		} else {
			$errors = array();
			try {
				$this->config = Schema::sanitize( $raw, $errors );
			} catch ( \Throwable $e ) {
				$errors       = array( $e->getMessage() );
				$this->config = Schema::empty_config();
			}
			$this->problems = $errors;
		}

		/**
		 * Filters the configuration used for this request.
		 *
		 * @param array<string, mixed> $config Configuration.
		 */
		$filtered = apply_filters( 'bwcf/config', $this->config );
		if ( is_array( $filtered ) && isset( $filtered['sections'] ) && is_array( $filtered['sections'] ) ) {
			$this->config = $filtered;
		}
		return $this->config;
	}

	/**
	 * Problems found in the stored configuration.
	 *
	 * @return string[]
	 */
	public function problems(): array {
		$this->get();
		return $this->problems;
	}

	/**
	 * Validates and saves a configuration.
	 *
	 * @param mixed $raw Configuration input.
	 * @return array{config: array<string, mixed>, errors: string[]}
	 */
	public function save( $raw ): array {
		$errors = array();
		$config = Schema::sanitize( $raw, $errors );

		/**
		 * Filters the configuration before it is saved.
		 *
		 * @param array<string, mixed> $config Sanitised configuration.
		 * @param mixed                $raw    Input.
		 */
		$config = (array) apply_filters( 'bwcf/pre_save_config', $config, $raw );

		$previous = get_option( self::OPTION, null );
		if ( is_array( $previous ) ) {
			update_option( self::BACKUP, $previous, false );
		}
		update_option( self::OPTION, $config, true );
		$this->flush();
		Labels::register( $config );

		/**
		 * Fires after the configuration is saved.
		 *
		 * @param array<string, mixed> $config Configuration.
		 * @param string[]             $errors Problems corrected while saving.
		 */
		do_action( 'bwcf/config_saved', $config, $errors );

		return array(
			'config' => $config,
			'errors' => $errors,
		);
	}

	/**
	 * Restores the defaults of one section or of everything.
	 *
	 * @param string $section Section id, empty for all.
	 * @return array<string, mixed> New configuration.
	 */
	public function reset( string $section = '' ): array {
		if ( '' === $section ) {
			return $this->save( Schema::empty_config() )['config'];
		}
		$config = $this->get();
		if ( isset( $config['sections'][ $section ] ) ) {
			if ( ! empty( $config['sections'][ $section ]['custom'] ) ) {
				unset( $config['sections'][ $section ] );
			} else {
				$config['sections'][ $section ]['fields'] = array();
				$config['sections'][ $section ]['label']  = '';
			}
		}
		return $this->save( $config )['config'];
	}

	/**
	 * Restores the configuration saved before the last change.
	 *
	 * @return bool
	 */
	public function undo(): bool {
		$backup = get_option( self::BACKUP, null );
		if ( ! is_array( $backup ) ) {
			return false;
		}
		$this->save( $backup );
		return true;
	}

	/**
	 * Export document.
	 *
	 * @return array<string, mixed>
	 */
	public function export(): array {
		return array(
			'plugin'   => 'beziworld-checkout-fields-for-woocommerce',
			'version'  => BWCF_VERSION,
			'exported' => gmdate( 'c' ),
			'config'   => $this->get(),
		);
	}

	/**
	 * Imports an export document or a bare configuration.
	 *
	 * @param string $json JSON text.
	 * @return array{config: array<string, mixed>, errors: string[]}|\WP_Error
	 */
	public function import( string $json ) {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'bwcf_import_json', __( 'The file is not valid JSON.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		if ( isset( $data['config'] ) && is_array( $data['config'] ) ) {
			$data = $data['config'];
		}
		if ( ! isset( $data['sections'] ) || ! is_array( $data['sections'] ) ) {
			return new \WP_Error( 'bwcf_import_shape', __( 'The file does not contain a checkout fields configuration.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		return $this->save( $data );
	}

	/**
	 * Clears the cached configuration.
	 */
	public function flush(): void {
		$this->config   = null;
		$this->index    = null;
		$this->problems = array();
	}

	/**
	 * Builds the key index.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	private function index(): array {
		if ( null === $this->index ) {
			$this->index = array();
			foreach ( $this->get()['sections'] as $sid => $section ) {
				foreach ( $section['fields'] as $pos => $field ) {
					$this->index[ $field['key'] ] = array( (string) $sid, (int) $pos );
				}
			}
		}
		return $this->index;
	}

	/**
	 * One field by key.
	 *
	 * @param string $key Field key.
	 * @return array<string, mixed>|null
	 */
	public function field( string $key ): ?array {
		$index = $this->index();
		if ( ! isset( $index[ $key ] ) ) {
			return null;
		}
		list( $sid, $pos ) = $index[ $key ];
		return $this->get()['sections'][ $sid ]['fields'][ $pos ] ?? null;
	}

	/**
	 * Section of a field.
	 *
	 * @param string $key Field key.
	 * @return string Section id, empty when unknown.
	 */
	public function section_of( string $key ): string {
		$index = $this->index();
		return isset( $index[ $key ] ) ? $index[ $key ][0] : '';
	}

	/**
	 * One section.
	 *
	 * @param string $id Section id.
	 * @return array<string, mixed>|null
	 */
	public function section( string $id ): ?array {
		return $this->get()['sections'][ $id ] ?? null;
	}

	/**
	 * Custom sections.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function custom_sections(): array {
		return array_filter(
			$this->get()['sections'],
			static function ( $section ) {
				return ! empty( $section['custom'] );
			}
		);
	}

	/**
	 * Enabled fields added by the owner (not core, not other plugins), with their section id.
	 *
	 * @param bool $storing_only Only types that store a value.
	 * @return array<string, array<string, mixed>> Key => field with a section entry.
	 */
	public function custom_fields( bool $storing_only = true ): array {
		$out = array();
		foreach ( $this->get()['sections'] as $sid => $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( 'custom' !== $field['origin'] || empty( $field['enabled'] ) ) {
					continue;
				}
				if ( $storing_only && ! \Beziworld\CheckoutFields\Fields\Types::stores( (string) $field['type'] ) ) {
					continue;
				}
				$field['section']      = (string) $sid;
				$out[ $field['key'] ] = $field;
			}
		}
		return $out;
	}
}
