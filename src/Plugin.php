<?php
/**
 * Plugin bootstrap and service container.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields;

use Beziworld\CheckoutFields\Account\Account;
use Beziworld\CheckoutFields\Admin\AdminPage;
use Beziworld\CheckoutFields\Checkout\Blocks;
use Beziworld\CheckoutFields\Checkout\Classic;
use Beziworld\CheckoutFields\Checkout\Fees;
use Beziworld\CheckoutFields\Cli\Command;
use Beziworld\CheckoutFields\Conditions\Evaluator;
use Beziworld\CheckoutFields\Config\Repository;
use Beziworld\CheckoutFields\Fields\Builder;
use Beziworld\CheckoutFields\Fields\Detector;
use Beziworld\CheckoutFields\Files\Uploads;
use Beziworld\CheckoutFields\Install\Installer;
use Beziworld\CheckoutFields\Order\OrderFields;
use Beziworld\CheckoutFields\Privacy\Privacy;
use Beziworld\CheckoutFields\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress and holds the shared services.
 *
 * Every service is created lazily and can be replaced with the
 * bwcf/service/<name> filter, for example to swap the configuration
 * repository in an add-on.
 */
class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Created services.
	 *
	 * @var array<string, object>
	 */
	private $services = array();

	/**
	 * Shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new static();
		}
		return self::$instance;
	}

	/**
	 * Boots the plugin once WooCommerce is loaded.
	 */
	public static function boot(): void {
		add_filter( 'lang_dir_for_domain', array( self::class, 'bundled_languages' ), 10, 3 );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce_notice' ) );
			return;
		}

		$plugin = self::instance();
		Installer::maybe_upgrade();
		$plugin->classic()->register();
		$plugin->blocks()->register();
		$plugin->fees()->register();
		$plugin->uploads()->register();
		$plugin->orders()->register();
		$plugin->account()->register();
		$plugin->privacy()->register();
		Controller::register();
		Command::register();
		if ( is_admin() ) {
			AdminPage::register();
		}

		/**
		 * Fires when the plugin is loaded and its services are available
		 * through bwcf(). Add-ons register their extensions here.
		 *
		 * @param Plugin $plugin Service container.
		 */
		do_action( 'bwcf/loaded', $plugin );
	}

	/**
	 * Returns a lazily created service.
	 *
	 * @param string   $name    Service name.
	 * @param callable $factory Factory.
	 * @return object
	 */
	protected function service( string $name, callable $factory ) {
		if ( ! isset( $this->services[ $name ] ) ) {
			/**
			 * Filters a service instance of the plugin container.
			 *
			 * @param object $service Default instance.
			 * @param Plugin $plugin  Container.
			 */
			$this->services[ $name ] = apply_filters( "bwcf/service/{$name}", call_user_func( $factory ), $this );
		}
		return $this->services[ $name ];
	}

	/**
	 * Replaces or removes a service (tests and add-ons).
	 *
	 * @param string      $name    Service name.
	 * @param object|null $service Instance, null to reset.
	 */
	public function set( string $name, $service ): void {
		if ( null === $service ) {
			unset( $this->services[ $name ] );
			return;
		}
		$this->services[ $name ] = $service;
	}

	/**
	 * Configuration repository.
	 *
	 * @return Repository
	 */
	public function config(): Repository {
		return $this->service(
			'config',
			static function () {
				return new Repository();
			}
		);
	}

	/**
	 * Form field builder.
	 *
	 * @return Builder
	 */
	public function builder(): Builder {
		return $this->service(
			'builder',
			function () {
				return new Builder( $this->config() );
			}
		);
	}

	/**
	 * Condition evaluator.
	 *
	 * @return Evaluator
	 */
	public function evaluator(): Evaluator {
		return $this->service(
			'evaluator',
			function () {
				return new Evaluator( $this->config() );
			}
		);
	}

	/**
	 * Field detection for the editor.
	 *
	 * @return Detector
	 */
	public function detector(): Detector {
		return $this->service(
			'detector',
			function () {
				return new Detector( $this->config() );
			}
		);
	}

	/**
	 * Classic checkout.
	 *
	 * @return Classic
	 */
	public function classic(): Classic {
		return $this->service(
			'classic',
			function () {
				return new Classic( $this );
			}
		);
	}

	/**
	 * Checkout block.
	 *
	 * @return Blocks
	 */
	public function blocks(): Blocks {
		return $this->service(
			'blocks',
			function () {
				return new Blocks( $this );
			}
		);
	}

	/**
	 * Fees.
	 *
	 * @return Fees
	 */
	public function fees(): Fees {
		return $this->service(
			'fees',
			function () {
				return new Fees( $this->config(), $this->evaluator() );
			}
		);
	}

	/**
	 * File uploads.
	 *
	 * @return Uploads
	 */
	public function uploads(): Uploads {
		return $this->service(
			'uploads',
			function () {
				return new Uploads( $this->config() );
			}
		);
	}

	/**
	 * Order values.
	 *
	 * @return OrderFields
	 */
	public function orders(): OrderFields {
		return $this->service(
			'orders',
			function () {
				return new OrderFields( $this );
			}
		);
	}

	/**
	 * Account fields.
	 *
	 * @return Account
	 */
	public function account(): Account {
		return $this->service(
			'account',
			function () {
				return new Account( $this );
			}
		);
	}

	/**
	 * Privacy tools.
	 *
	 * @return Privacy
	 */
	public function privacy(): Privacy {
		return $this->service(
			'privacy',
			function () {
				return new Privacy( $this );
			}
		);
	}

	/**
	 * Capability required to manage the configuration.
	 *
	 * @return string
	 */
	public static function capability(): string {
		/**
		 * Filters the capability required to edit the checkout fields.
		 *
		 * @param string $capability Default manage_woocommerce.
		 */
		return (string) apply_filters( 'bwcf/capability', 'manage_woocommerce' );
	}

	/**
	 * Uses the translations shipped in languages/ when WordPress has none
	 * for the current locale in wp-content/languages/plugins/.
	 *
	 * @param mixed  $path   Directory WordPress found, or false.
	 * @param string $domain Text domain.
	 * @param string $locale Locale.
	 * @return mixed
	 */
	public static function bundled_languages( $path, $domain, $locale ) {
		if ( 'beziworld-checkout-fields-for-woocommerce' !== $domain || ( is_string( $path ) && '' !== $path ) ) {
			return $path;
		}
		$dir = BWCF_DIR . 'languages/';
		return is_readable( $dir . 'beziworld-checkout-fields-for-woocommerce-' . $locale . '.mo' ) ? $dir : $path;
	}

	/**
	 * Notice shown when WooCommerce is not active.
	 */
	public static function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Beziworld - Checkout Fields for WooCommerce needs WooCommerce to be installed and active.', 'beziworld-checkout-fields-for-woocommerce' )
		);
	}
}
