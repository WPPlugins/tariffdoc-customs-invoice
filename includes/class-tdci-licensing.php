<?php
/**
 * Freemius licensing and Free vs. Pro feature checks.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles license checks and the list of Pro capabilities.
 *
 * The Pro code itself lives in a separate Pro folder that is only present in the paid download.
 */
final class TDCI_Licensing {

	/**
	 * Feature identifiers that belong to Pro.
	 *
	 * @var array<string, string>
	 */
	private static $pro_features = array(
		'category_defaults'   => 'Category-level default HS Tariff Code and Country of Origin',
		'variation_overrides' => 'Product variation HS Tariff Code and Country of Origin overrides',
		'bulk_pdf_export'     => 'Bulk multi-order Commercial Invoice PDF export from the Orders screen',
		'auto_email_attach'   => 'Attach Commercial Invoice PDF automatically to international order emails',
		'signature_stamp'     => 'Stamp uploaded signature image onto Commercial Invoices',
		'cn22_cn23_forms'     => 'Printable CN22 and CN23 postal customs declaration labels',
	);

	/**
	 * Fire a hook once licensing is ready.
	 */
	public static function init() {
		do_action( 'tdci_licensing_loaded' );
	}

	/**
	 * Check whether this site is running the paid code with an active license.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		if ( ! function_exists( 'tdci_fs' ) ) {
			return false;
		}

		$fs = tdci_fs();

		return is_object( $fs ) && method_exists( $fs, 'can_use_premium_code' ) && $fs->can_use_premium_code();
	}

	/**
	 * Check whether a specific feature can be used on the current site.
	 *
	 * @param string $feature Feature slug.
	 * @return bool
	 */
	public static function can_use_feature( $feature ) {
		if ( ! isset( self::$pro_features[ $feature ] ) ) {
			return true;
		}

		return self::is_pro();
	}

	/**
	 * Return human-readable list of Pro features for the settings page upgrade box.
	 *
	 * @return array<string, string>
	 */
	public static function get_pro_features() {
		return self::$pro_features;
	}

	/**
	 * Return the Freemius upgrade / pricing URL.
	 *
	 * @return string
	 */
	public static function get_upgrade_url() {
		if ( function_exists( 'tdci_fs' ) ) {
			$fs = tdci_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
				return (string) $fs->get_upgrade_url();
			}
		}

		return admin_url( 'admin.php?page=wc-settings&tab=shipping&section=tdci_customs_invoice#tdci_upgrade_section' );
	}
}
