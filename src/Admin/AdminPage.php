<?php
/**
 * Admin screen.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Admin;

use Beziworld\CheckoutFields\Config\Schema;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Fields\Types;
use Beziworld\CheckoutFields\Plugin;
use Beziworld\CheckoutFields\Rest\Controller;
use Beziworld\CheckoutFields\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce > Checkout Fields: one sidebar entry, every screen is a tab.
 * Views are templates in templates/admin/, overridable by the theme.
 */
class AdminPage {

	public const SLUG   = 'bwcf';
	public const PARENT = 'woocommerce';

	/**
	 * Author details shown on the "About the author" tab. Shown only, never sent anywhere.
	 */
	private const ABOUT = array(
		'company'   => 'Beziworld Kamil Ćwiertnia',
		'address'   => 'Mucharz 243, 34-106 Mucharz',
		'ids'       => 'NIP: 9452194786 · Regon: 364457565',
		'email'     => 'biuro@beziworld.eu',
		'site'      => 'https://beziworld.eu/',
		'product'   => 'https://beziworld.eu/projekty/checkout-fields',
		'support'   => 'https://beziworld.eu/#kontakt',
		'recipient' => 'Beziworld Kamil Ćwiertnia',
		'account'   => '81 1020 1433 0000 1902 0168 0610',
		'iban'      => 'PL81 1020 1433 0000 1902 0168 0610',
		'swift'     => 'BPKOPLPW',
	);

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Registers the menu entry, assets, form handlers and plugin links.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BWCF_FILE ), array( self::class, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
		foreach ( array( 'save_settings', 'import_config', 'export_config', 'reset_config', 'undo_config' ) as $action ) {
			add_action( 'admin_post_bwcf_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	/**
	 * Author details.
	 *
	 * @return array<string, string>
	 */
	public static function about(): array {
		return self::ABOUT;
	}

	/**
	 * Address of a tab.
	 *
	 * @param string               $tab  Tab.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( string $tab = 'fields', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Adds the submenu under WooCommerce.
	 */
	public static function menu(): void {
		$hook       = add_submenu_page(
			self::PARENT,
			__( 'Checkout Fields', 'beziworld-checkout-fields-for-woocommerce' ),
			__( 'Checkout Fields', 'beziworld-checkout-fields-for-woocommerce' ),
			Plugin::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Settings link in the plugins list.
	 *
	 * @param mixed $links Links.
	 * @return mixed
	 */
	public static function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Fields', 'beziworld-checkout-fields-for-woocommerce' ) ) );
		return $links;
	}

	/**
	 * "About the author" link in the plugin row.
	 *
	 * @param mixed $meta Row meta.
	 * @param mixed $file Plugin file.
	 * @return mixed
	 */
	public static function row_meta( $meta, $file ) {
		if ( ! is_array( $meta ) || plugin_basename( BWCF_FILE ) !== $file || ! current_user_can( Plugin::capability() ) ) {
			return $meta;
		}
		$meta[] = sprintf( '<a href="%s">%s</a>', esc_url( self::url( 'about' ) ), esc_html__( 'About the author', 'beziworld-checkout-fields-for-woocommerce' ) );
		return $meta;
	}

	/**
	 * Registered tabs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function tabs(): array {
		$tabs = array(
			'fields'      => array(
				'label'    => __( 'Fields', 'beziworld-checkout-fields-for-woocommerce' ),
				'template' => 'admin/tabs/fields.php',
			),
			'settings'    => array(
				'label'    => __( 'Settings', 'beziworld-checkout-fields-for-woocommerce' ),
				'template' => 'admin/tabs/settings.php',
			),
			'tools'       => array(
				'label'    => __( 'Import and export', 'beziworld-checkout-fields-for-woocommerce' ),
				'template' => 'admin/tabs/tools.php',
			),
			'diagnostics' => array(
				'label'    => __( 'Diagnostics', 'beziworld-checkout-fields-for-woocommerce' ),
				'template' => 'admin/tabs/diagnostics.php',
			),
			'about'       => array(
				'label'    => __( 'About the author', 'beziworld-checkout-fields-for-woocommerce' ),
				'template' => 'admin/tabs/about.php',
			),
		);

		/**
		 * Filters the tabs of the admin screen. Each tab has a label and a
		 * template (relative to templates/) or a callback printing the content.
		 *
		 * @param array $tabs Tabs.
		 */
		return (array) apply_filters( 'bwcf/admin_tabs', $tabs );
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	public static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'fields';
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'fields';
	}

	/**
	 * Data for the editor script.
	 *
	 * @return array<string, mixed>
	 */
	public static function editor_data(): array {
		$types = array();
		foreach ( Types::all() as $id => $def ) {
			$types[ $id ] = array(
				'label'   => (string) $def['label'],
				'group'   => (string) $def['group'],
				'options' => ! empty( $def['options'] ),
				'stores'  => ! empty( $def['stores'] ),
				'block'   => (string) $def['block'],
				'enhance' => (string) $def['enhance'],
			);
		}
		$shipping = array();
		foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
			$shipping[] = array(
				'id'    => (string) $id,
				'label' => sprintf(
					/* translators: %s: shipping method name. */
					__( 'Any "%s"', 'beziworld-checkout-fields-for-woocommerce' ),
					wp_strip_all_tags( (string) $method->get_method_title() )
				),
			);
		}
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$zones   = \WC_Shipping_Zones::get_zones();
			$zones[] = array(
				'zone_name'        => __( 'Locations not covered by your other zones', 'beziworld-checkout-fields-for-woocommerce' ),
				'shipping_methods' => ( new \WC_Shipping_Zone( 0 ) )->get_shipping_methods(),
			);
			foreach ( $zones as $zone ) {
				foreach ( (array) $zone['shipping_methods'] as $method ) {
					$shipping[] = array(
						'id'    => $method->id . ':' . $method->instance_id,
						'label' => wp_strip_all_tags( (string) $zone['zone_name'] . ': ' . $method->get_title() ),
					);
				}
			}
		}
		$payments = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			$payments[] = array(
				'id'    => (string) $id,
				'label' => wp_strip_all_tags( (string) $gateway->get_method_title() ),
			);
		}
		$roles = array(
			array(
				'id'    => 'guest',
				'label' => __( 'Guest (not logged in)', 'beziworld-checkout-fields-for-woocommerce' ),
			),
		);
		foreach ( wp_roles()->get_names() as $id => $name ) {
			$roles[] = array(
				'id'    => (string) $id,
				'label' => translate_user_role( (string) $name ),
			);
		}
		$countries = array();
		foreach ( WC()->countries->get_countries() as $code => $name ) {
			$countries[] = array(
				'id'    => (string) $code,
				'label' => html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ),
			);
		}
		$data = array(
			'restPath'       => '/' . Controller::NAMESPACE_ROUTE,
			'version'        => BWCF_VERSION,
			'types'          => $types,
			'coreSections'   => Schema::core_sections(),
			'positions'      => Schema::positions(),
			'rules'          => Schema::validation_rules(),
			'conditionTypes' => Schema::condition_types(),
			'operators'      => Schema::operators(),
			'fileTypes'      => array_keys( Schema::file_types() ),
			'defaults'       => Schema::field_defaults(),
			'shipping'       => $shipping,
			'payments'       => $payments,
			'roles'          => $roles,
			'countries'      => $countries,
			'blockRules'     => \Beziworld\CheckoutFields\Conditions\BlockRules::supported(),
			'blockActive'    => bwcf()->blocks()->active(),
			'currency'       => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'checkoutUrl'    => wc_get_checkout_url(),
		);

		/**
		 * Filters the data passed to the editor script as window.bwcfAdmin.
		 *
		 * @param array $data Data.
		 */
		return (array) apply_filters( 'bwcf/admin_script_data', $data );
	}

	/**
	 * Loads assets on the plugin screen.
	 *
	 * @param mixed $hook Hook suffix.
	 */
	public static function assets( $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'bwcf-admin-ui', BWCF_URL . 'assets/admin/beziworld-admin-ui.css', array(), BWCF_VERSION );
		wp_enqueue_script( 'bwcf-admin-ui', BWCF_URL . 'assets/admin/beziworld-admin-ui.js', array(), BWCF_VERSION, true );
		wp_enqueue_style( 'bwcf-admin', BWCF_URL . 'assets/admin/app.css', array( 'bwcf-admin-ui' ), BWCF_VERSION );
		wp_enqueue_script( 'bwcf-admin', BWCF_URL . 'assets/admin/app.js', array( 'wp-api-fetch', 'wp-i18n' ), BWCF_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'bwcf-admin', 'beziworld-checkout-fields-for-woocommerce', BWCF_DIR . 'languages' );
		if ( 'fields' === self::current_tab() ) {
			wp_add_inline_script( 'bwcf-admin', 'window.bwcfAdmin = ' . wp_json_encode( self::editor_data() ) . ';', 'before' );
		}
	}

	/**
	 * Prints the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage checkout fields.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$tab  = self::current_tab();
		$tabs = self::tabs();
		$args = array(
			'tab'     => $tab,
			'tabs'    => $tabs,
			'notice'  => self::notice(),
			'about'   => self::ABOUT,
			'version' => BWCF_VERSION,
		);
		Templates::render( 'admin/header.php', $args );
		$args = array_merge( $args, self::tab_args( $tab ) );
		if ( isset( $tabs[ $tab ]['callback'] ) && is_callable( $tabs[ $tab ]['callback'] ) ) {
			call_user_func( $tabs[ $tab ]['callback'], $args );
		} elseif ( ! empty( $tabs[ $tab ]['template'] ) ) {
			Templates::render( (string) $tabs[ $tab ]['template'], $args );
		}

		/**
		 * Fires after the content of a tab.
		 *
		 * @param string $tab  Tab id.
		 * @param array  $args Template variables.
		 */
		do_action( 'bwcf/admin/after_tab', $tab, $args );
		Templates::render( 'admin/footer.php', $args );
	}

	/**
	 * Template variables of a tab.
	 *
	 * @param string $tab Tab.
	 * @return array<string, mixed>
	 */
	private static function tab_args( string $tab ): array {
		switch ( $tab ) {
			case 'fields':
				return array(
					'problems' => bwcf()->config()->problems(),
					'safe'     => \Beziworld\CheckoutFields\Checkout\Classic::off(),
				);
			case 'settings':
				$classes = array( '' => __( 'Standard rate', 'beziworld-checkout-fields-for-woocommerce' ) );
				foreach ( \WC_Tax::get_tax_classes() as $name ) {
					$classes[ sanitize_title( $name ) ] = $name;
				}
				return array(
					'settings'    => Settings::all(),
					'tax_classes' => $classes,
				);
			case 'tools':
				$backup = get_option( \Beziworld\CheckoutFields\Config\Repository::BACKUP, null );
				return array(
					'has_backup' => is_array( $backup ),
					'stats'      => self::stats(),
				);
			case 'diagnostics':
				return array( 'checks' => Diagnostics::checks() );
			default:
				return array();
		}
	}

	/**
	 * Counts of the configuration.
	 *
	 * @return array<string, int>
	 */
	public static function stats(): array {
		$stats = array(
			'sections'   => 0,
			'custom'     => 0,
			'conditions' => 0,
			'fees'       => 0,
		);
		foreach ( bwcf()->config()->get()['sections'] as $section ) {
			++$stats['sections'];
			foreach ( $section['fields'] as $field ) {
				if ( 'custom' === $field['origin'] ) {
					++$stats['custom'];
				}
				if ( ! empty( $field['conditions']['rules'] ) ) {
					++$stats['conditions'];
				}
				if ( \Beziworld\CheckoutFields\Fields\Builder::has_fee( $field ) ) {
					++$stats['fees'];
				}
			}
		}
		return $stats;
	}

	/**
	 * Notice for the current request.
	 *
	 * @return array{type: string, message: string}|null
	 */
	private static function notice(): ?array {
		$key    = 'bwcf_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) ) {
			delete_transient( $key );
			return $notice;
		}
		return null;
	}

	/**
	 * Stores a notice for the next screen.
	 *
	 * @param string $type    success, error, warn or info.
	 * @param string $message Message.
	 */
	public static function flash( string $type, string $message ): void {
		set_transient(
			'bwcf_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS * 5
		);
	}

	/**
	 * Stops the request when the user lacks the plugin capability.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage checkout fields.', 'beziworld-checkout-fields-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Saves the settings form.
	 */
	public static function handle_save_settings(): void {
		self::guard();
		check_admin_referer( 'bwcf_save_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised in Settings::sanitize().
		$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
		Settings::save( $raw );
		bwcf()->blocks()->flush();
		self::flash( 'success', __( 'Settings saved.', 'beziworld-checkout-fields-for-woocommerce' ) );
		wp_safe_redirect( self::url( 'settings' ) );
		exit;
	}

	/**
	 * Imports a configuration from an uploaded JSON file.
	 */
	public static function handle_import_config(): void {
		self::guard();
		check_admin_referer( 'bwcf_import_config' );
		$file = isset( $_FILES['bwcf_config_file']['tmp_name'] ) ? sanitize_text_field( (string) $_FILES['bwcf_config_file']['tmp_name'] ) : '';
		$json = '' !== $file && is_uploaded_file( $file ) && filesize( $file ) < 2 * MB_IN_BYTES ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Small uploaded JSON file.
		$result = bwcf()->config()->import( $json );
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
			wp_safe_redirect( self::url( 'tools' ) );
			exit;
		}
		$message = __( 'Configuration imported.', 'beziworld-checkout-fields-for-woocommerce' );
		if ( ! empty( $result['errors'] ) ) {
			$message .= ' ' . implode( ' ', array_slice( $result['errors'], 0, 5 ) );
		}
		self::flash( empty( $result['errors'] ) ? 'success' : 'warn', $message );
		wp_safe_redirect( self::url( 'fields' ) );
		exit;
	}

	/**
	 * Downloads the configuration as JSON.
	 */
	public static function handle_export_config(): void {
		self::guard();
		check_admin_referer( 'bwcf_export_config' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bwcf-checkout-fields-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( bwcf()->config()->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Restores the defaults.
	 */
	public static function handle_reset_config(): void {
		self::guard();
		check_admin_referer( 'bwcf_reset_config' );
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		bwcf()->config()->reset( $section );
		self::flash( 'success', __( 'The default checkout fields are restored.', 'beziworld-checkout-fields-for-woocommerce' ) );
		wp_safe_redirect( self::url( 'fields' ) );
		exit;
	}

	/**
	 * Restores the previous configuration.
	 */
	public static function handle_undo_config(): void {
		self::guard();
		check_admin_referer( 'bwcf_undo_config' );
		if ( bwcf()->config()->undo() ) {
			self::flash( 'success', __( 'The previous configuration is restored.', 'beziworld-checkout-fields-for-woocommerce' ) );
		} else {
			self::flash( 'error', __( 'There is no earlier configuration to restore.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		wp_safe_redirect( self::url( 'tools' ) );
		exit;
	}

	/**
	 * Address of a form action with a nonce (GET downloads).
	 *
	 * @param string               $action Action without prefix.
	 * @param array<string, mixed> $args   Arguments.
	 * @return string
	 */
	public static function action_url( string $action, array $args = array() ): string {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'bwcf_' . $action ), $args ), admin_url( 'admin-post.php' ) ), 'bwcf_' . $action );
	}
}
