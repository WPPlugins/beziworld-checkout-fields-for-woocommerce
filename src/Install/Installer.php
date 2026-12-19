<?php
/**
 * Activation, upgrades and deactivation.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Install;

use Beziworld\CheckoutFields\Files\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin keeps its data in options and order meta, so no tables are
 * created. Activation schedules the clean-up of temporary uploads.
 */
class Installer {

	public const VERSION_OPTION = 'bwcf_version';

	/**
	 * Activation.
	 */
	public static function activate(): void {
		self::schedule();
		update_option( self::VERSION_OPTION, BWCF_VERSION, false );
	}

	/**
	 * Deactivation: stops the scheduled clean-up; data stays.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Uploads::CRON );
	}

	/**
	 * Runs after updates.
	 */
	public static function maybe_upgrade(): void {
		if ( BWCF_VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::schedule();
			update_option( self::VERSION_OPTION, BWCF_VERSION, false );
		}
	}

	/**
	 * Schedules the daily clean-up.
	 */
	private static function schedule(): void {
		if ( ! wp_next_scheduled( Uploads::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Uploads::CRON );
		}
	}
}
