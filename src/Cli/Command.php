<?php
/**
 * WP-CLI commands.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Cli;

use Beziworld\CheckoutFields\Config\Schema;
use Beziworld\CheckoutFields\Fields\Labels;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the checkout fields configuration.
 *
 * ## EXAMPLES
 *
 *     wp bwcf list
 *     wp bwcf export > fields.json
 *     wp bwcf import fields.json
 *     wp bwcf validate fields.json
 *     wp bwcf reset --yes
 *     wp bwcf order-fields 123 --format=json
 */
class Command {

	/**
	 * Registers the command.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'bwcf', self::class );
		}
	}

	/**
	 * Lists the configured fields.
	 *
	 * ## OPTIONS
	 *
	 * [--section=<section>]
	 * : Only one section.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function list_( $args, $assoc ): void {
		unset( $args );
		$rows = array();
		foreach ( bwcf()->config()->get()['sections'] as $sid => $section ) {
			if ( ! empty( $assoc['section'] ) && $assoc['section'] !== $sid ) {
				continue;
			}
			foreach ( $section['fields'] as $field ) {
				$rows[] = array(
					'section'    => $sid,
					'key'        => $field['key'],
					'type'       => $field['type'],
					'origin'     => $field['origin'],
					'enabled'    => $field['enabled'] ? 'yes' : 'no',
					'required'   => $field['required'] ? 'yes' : 'no',
					'label'      => wp_strip_all_tags( Labels::label( $field ) ),
					'conditions' => count( $field['conditions']['rules'] ),
				);
			}
		}
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'section', 'key', 'type', 'origin', 'enabled', 'required', 'label', 'conditions' ) );
	}

	/**
	 * Prints the configuration as JSON.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function export( $args, $assoc ): void {
		unset( $args, $assoc );
		\WP_CLI::line( (string) wp_json_encode( bwcf()->config()->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Imports a configuration from a JSON file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the JSON file, or - for standard input.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function import( $args, $assoc ): void {
		unset( $assoc );
		$json   = $this->read( (string) ( $args[0] ?? '' ) );
		$result = bwcf()->config()->import( $json );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
		foreach ( $result['errors'] as $error ) {
			\WP_CLI::warning( $error );
		}
		\WP_CLI::success( 'Configuration imported.' );
	}

	/**
	 * Checks a JSON file without saving it.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the JSON file.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function validate( $args, $assoc ): void {
		unset( $assoc );
		$data = json_decode( $this->read( (string) ( $args[0] ?? '' ) ), true );
		if ( ! is_array( $data ) ) {
			\WP_CLI::error( 'The file is not valid JSON.' );
		}
		$errors = array();
		$config = Schema::sanitize( isset( $data['config'] ) ? $data['config'] : $data, $errors );
		$count  = 0;
		foreach ( $config['sections'] as $section ) {
			$count += count( $section['fields'] );
		}
		foreach ( $errors as $error ) {
			\WP_CLI::warning( $error );
		}
		\WP_CLI::success( sprintf( '%d sections, %d fields, %d problems.', count( $config['sections'] ), $count, count( $errors ) ) );
	}

	/**
	 * Restores the WooCommerce defaults.
	 *
	 * ## OPTIONS
	 *
	 * [--section=<section>]
	 * : Only one section.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function reset( $args, $assoc ): void {
		unset( $args );
		\WP_CLI::confirm( 'Restore the default checkout fields?', $assoc );
		bwcf()->config()->reset( (string) ( $assoc['section'] ?? '' ) );
		\WP_CLI::success( 'Defaults restored.' );
	}

	/**
	 * Prints the checkout field values of an order.
	 *
	 * ## OPTIONS
	 *
	 * <order>
	 * : Order id.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand order-fields
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function order_fields( $args, $assoc ): void {
		$rows = array();
		foreach ( bwcf_get_order_fields( absint( $args[0] ?? 0 ) ) as $entry ) {
			$rows[] = array(
				'key'     => $entry['key'],
				'label'   => $entry['label'],
				'value'   => $entry['value'],
				'display' => $entry['display'],
				'section' => $entry['section'],
			);
		}
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'key', 'label', 'value', 'display', 'section' ) );
	}

	/**
	 * Reads a file or standard input.
	 *
	 * @param string $path Path or -.
	 * @return string
	 */
	private function read( string $path ): string {
		if ( '-' === $path ) {
			return (string) file_get_contents( 'php://stdin' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading standard input in WP-CLI.
		}
		if ( '' === $path || ! is_readable( $path ) ) {
			\WP_CLI::error( 'The file cannot be read.' );
		}
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local file in WP-CLI.
	}
}
