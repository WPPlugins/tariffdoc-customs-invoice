<?php

/**
 * Plugin Name: TariffDoc: Commercial Invoice & HS Code PDF for WooCommerce
 * Description: Generate signed customs commercial invoices and CN22/CN23 forms with HS tariff codes, country of origin, EORI/IOSS, and Incoterms for international WooCommerce orders.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 7.4
 * WC tested up to: 9.6
 * Requires Plugins: woocommerce
 * Author: FirstOmega
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tariffdoc-customs-invoice
 *
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'tdci_fs' ) ) {
    tdci_fs()->set_basename( false, __FILE__ );
} else {
    /**
     * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
     * `function_exists` CALL ABOVE TO PROPERLY WORK.
     */
    if ( !function_exists( 'tdci_fs' ) ) {
        // Create a helper function for easy SDK access.
        function tdci_fs() {
            global $tdci_fs;
            if ( !isset( $tdci_fs ) ) {
                // Include Freemius SDK.
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $tdci_fs = fs_dynamic_init( array(
                    'id'               => '45292',
                    'slug'             => 'tariffdoc-customs-invoice',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_683c42c48e431fa45505731551625',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $tdci_fs;
        }

        // Init Freemius.
        tdci_fs();
        // Signal that SDK was initiated.
        do_action( 'tdci_fs_loaded' );
    }
    if ( !function_exists( 'tdci_uninstall_cleanup' ) ) {
        /**
         * Uninstall cleanup (runs through Freemius instead of uninstall.php).
         *
         * Only deletes plugin settings when the store owner explicitly opted in.
         * Product HS tariff codes, origin metadata, and order customs history are preserved.
         *
         * @return void
         */
        function tdci_uninstall_cleanup() {
            if ( 'yes' !== get_option( 'tdci_delete_data_on_uninstall', 'no' ) ) {
                return;
            }
            $option_keys = array(
                'tdci_exporter_company',
                'tdci_exporter_tax_id',
                'tdci_exporter_eori',
                'tdci_exporter_ioss',
                'tdci_exporter_contact_phone',
                'tdci_only_international',
                'tdci_default_incoterms',
                'tdci_default_export_reason',
                'tdci_default_country_origin',
                'tdci_default_hs_code',
                'tdci_invoice_copies',
                'tdci_packaging_tare_kg',
                'tdci_signer_name',
                'tdci_signer_title',
                'tdci_signature_image_url',
                'tdci_declaration_text',
                'tdci_auto_attach_emails',
                'tdci_delete_data_on_uninstall'
            );
            foreach ( $option_keys as $option_key ) {
                delete_option( $option_key );
            }
        }

    }
    tdci_fs()->add_action( 'after_uninstall', 'tdci_uninstall_cleanup' );
    define( 'TDCI_VERSION', '1.0.0' );
    define( 'TDCI_PLUGIN_FILE', __FILE__ );
    define( 'TDCI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'TDCI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    define( 'TDCI_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
    /**
     * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS)
     * and Cart/Checkout Blocks before WooCommerce initializes.
     */
    add_action( 'before_woocommerce_init', static function () {
        if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
        }
    } );
    /**
     * Main plugin bootstrapper.
     */
    final class TDCI_Plugin {
        /**
         * Singleton instance.
         *
         * @var self|null
         */
        private static $instance = null;

        /**
         * Return singleton instance.
         *
         * @return self
         */
        public static function instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Initialize hooks and load modules.
         */
        private function __construct() {
            add_action( 'plugins_loaded', array($this, 'init'), 20 );
            add_filter( 'plugin_action_links_' . TDCI_PLUGIN_BASENAME, array($this, 'add_plugin_action_links') );
        }

        /**
         * Load plugin classes once WooCommerce is confirmed active.
         */
        public function init() {
            if ( !class_exists( 'WooCommerce' ) ) {
                add_action( 'admin_notices', array($this, 'render_missing_woocommerce_notice') );
                return;
            }
            $this->include_files();
            TDCI_Licensing::init();
            TDCI_Settings::init();
            TDCI_Product_Fields::init();
            TDCI_Admin_Orders::init();
            $this->load_pro_features();
        }

        /**
         * Load required class files.
         */
        private function include_files() {
            $files = array(
                'includes/class-tdci-licensing.php',
                'includes/class-tdci-settings.php',
                'includes/class-tdci-product-fields.php',
                'includes/class-tdci-order-data.php',
                'includes/class-tdci-pdf-generator.php',
                'includes/class-tdci-html-renderer.php',
                'includes/class-tdci-admin-orders.php'
            );
            foreach ( $files as $relative_path ) {
                $full_path = TDCI_PLUGIN_DIR . $relative_path;
                if ( file_exists( $full_path ) ) {
                    require_once $full_path;
                }
            }
        }

        /**
         * Load Pro-only features.
         *
         * The includes/pro/ folder only exists in the paid download. It is removed from the
         * free version that is distributed through WordPress.org, so this does nothing there.
         * Even in the paid download, Pro features stay off until a valid license is active.
         */
        private function load_pro_features() {
            $pro_loader = TDCI_PLUGIN_DIR . 'includes/pro/class-tdci-pro.php';
            if ( !file_exists( $pro_loader ) || !TDCI_Licensing::is_pro() ) {
                return;
            }
            require_once $pro_loader;
            TDCI_Pro::init();
        }

        /**
         * Render admin notice when WooCommerce is not active.
         */
        public function render_missing_woocommerce_notice() {
            if ( !current_user_can( 'activate_plugins' ) ) {
                return;
            }
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'TariffDoc requires WooCommerce to be installed and active.', 'tariffdoc-customs-invoice' );
            echo '</p></div>';
        }

        /**
         * Add quick Settings link on the Plugins list page.
         *
         * @param array $links Existing action links.
         * @return array
         */
        public function add_plugin_action_links( $links ) {
            $settings_url = admin_url( 'admin.php?page=wc-settings&tab=shipping&section=tdci_customs_invoice' );
            $custom_link = sprintf( '<a href="%s">%s</a>', esc_url( $settings_url ), esc_html__( 'Customs Settings', 'tariffdoc-customs-invoice' ) );
            array_unshift( $links, $custom_link );
            return $links;
        }

    }

    TDCI_Plugin::instance();
}