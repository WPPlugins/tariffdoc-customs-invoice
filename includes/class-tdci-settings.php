<?php
/**
 * WooCommerce Shipping Settings section for Exporter & Customs Defaults.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Customs Invoice settings tab under WooCommerce > Settings > Shipping
 * and adds a direct shortcut under WooCommerce > Customs Invoice.
 */
final class TDCI_Settings {

	/**
	 * Settings section slug inside WooCommerce Shipping settings.
	 */
	const SECTION_ID = 'tdci_customs_invoice';

	/**
	 * Register WordPress and WooCommerce hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_sections_shipping', array( __CLASS__, 'add_shipping_section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( __CLASS__, 'get_shipping_settings' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'add_woocommerce_submenu' ), 60 );
	}

	/**
	 * Add "Customs Invoice" to WooCommerce > Settings > Shipping sub-navigation.
	 *
	 * @param array $sections Existing shipping sections.
	 * @return array
	 */
	public static function add_shipping_section( $sections ) {
		$sections[ self::SECTION_ID ] = __( 'Customs Invoice', 'tariffdoc-customs-invoice' );
		return $sections;
	}

	/**
	 * Add a direct shortcut link under the WooCommerce admin menu.
	 */
	public static function add_woocommerce_submenu() {
		global $submenu;

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! isset( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}

		$submenu['woocommerce'][] = array(
			__( 'Customs Invoice', 'tariffdoc-customs-invoice' ),
			'manage_woocommerce',
			admin_url( 'admin.php?page=wc-settings&tab=shipping&section=' . self::SECTION_ID ),
		);
	}

	/**
	 * Return available Incoterms options.
	 *
	 * @return array<string, string>
	 */
	public static function get_incoterms_options() {
		return array(
			'DAP' => __( 'DAP - Delivered at Place (buyer pays import duty/tax)', 'tariffdoc-customs-invoice' ),
			'DDP' => __( 'DDP - Delivered Duty Paid (seller pays import duty/tax)', 'tariffdoc-customs-invoice' ),
			'EXW' => __( 'EXW - Ex Works', 'tariffdoc-customs-invoice' ),
			'FCA' => __( 'FCA - Free Carrier', 'tariffdoc-customs-invoice' ),
			'CPT' => __( 'CPT - Carriage Paid To', 'tariffdoc-customs-invoice' ),
		);
	}

	/**
	 * Return standard customs export reasons.
	 *
	 * @return array<string, string>
	 */
	public static function get_export_reason_options() {
		return array(
			'Commercial Sale'   => __( 'Commercial Sale', 'tariffdoc-customs-invoice' ),
			'Commercial Sample' => __( 'Commercial Sample', 'tariffdoc-customs-invoice' ),
			'Gift'              => __( 'Gift', 'tariffdoc-customs-invoice' ),
			'Returned Goods'    => __( 'Returned Goods', 'tariffdoc-customs-invoice' ),
			'Repair / Warranty' => __( 'Repair / Warranty', 'tariffdoc-customs-invoice' ),
		);
	}

	/**
	 * Return WooCommerce settings fields when our section is active.
	 *
	 * @param array  $settings        Existing settings.
	 * @param string $current_section Current section slug.
	 * @return array
	 */
	public static function get_shipping_settings( $settings, $current_section ) {
		if ( self::SECTION_ID !== $current_section ) {
			return $settings;
		}

		$countries    = WC()->countries ? WC()->countries->get_countries() : array();
		$base_country = WC()->countries ? WC()->countries->get_base_country() : 'US';
		$country_opts = array_merge(
			array( '' => __( 'Select country...', 'tariffdoc-customs-invoice' ) ),
			$countries
		);

		$fields = array(
			array(
				'title' => __( 'Exporter & Tax Identification', 'tariffdoc-customs-invoice' ),
				'type'  => 'title',
				'desc'  => __( 'These details print in the Shipper / Exporter block of every Commercial Invoice PDF and CN22/CN23 label. Store street address comes from WooCommerce > Settings > General.', 'tariffdoc-customs-invoice' ),
				'id'    => 'tdci_exporter_section',
			),
			array(
				'title'   => __( 'Exporter Legal Company Name', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_exporter_company',
				'type'    => 'text',
				'default' => get_bloginfo( 'name' ),
				'desc'    => __( 'Legal business name printed as the exporter of record.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'       => __( 'Exporter Tax ID / EIN / ABN / VAT', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_exporter_tax_id',
				'type'        => 'text',
				'placeholder' => __( 'e.g. EIN 84-1234567 or GB123456789', 'tariffdoc-customs-invoice' ),
				'desc'        => __( 'Required by most customs brokers for commercial shipments.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'       => __( 'EORI Number (UK / EU)', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_exporter_eori',
				'type'        => 'text',
				'placeholder' => __( 'e.g. GB123456789000 or DE123456789012345', 'tariffdoc-customs-invoice' ),
				'desc'        => __( 'Economic Operators Registration and Identification number for UK and EU customs.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'       => __( 'EU IOSS Number', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_exporter_ioss',
				'type'        => 'text',
				'placeholder' => __( 'e.g. IM2760000000', 'tariffdoc-customs-invoice' ),
				'desc'        => __( 'Import One-Stop Shop number for VAT-prepaid EU shipments up to EUR 150.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'       => __( 'Exporter Contact Phone', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_exporter_contact_phone',
				'type'        => 'text',
				'placeholder' => __( 'e.g. +1 555-234-5678', 'tariffdoc-customs-invoice' ),
				'desc'        => __( 'Carriers require a daytime shipper phone number on customs paperwork.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tdci_exporter_section',
			),

			array(
				'title' => __( 'Customs Rules & Defaults', 'tariffdoc-customs-invoice' ),
				'type'  => 'title',
				'desc'  => __( 'Default values used when a product or order does not specify its own customs override.', 'tariffdoc-customs-invoice' ),
				'id'    => 'tdci_defaults_section',
			),
			array(
				'title'   => __( 'International Orders Only', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_only_international',
				'type'    => 'checkbox',
				'default' => 'yes',
				'desc'    => __( 'Show customs actions and auto-attach Commercial Invoices only when the shipping country differs from your store country.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'   => __( 'Default Incoterms', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_default_incoterms',
				'type'    => 'select',
				'default' => 'DAP',
				'options' => self::get_incoterms_options(),
			),
			array(
				'title'   => __( 'Default Reason for Export', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_default_export_reason',
				'type'    => 'select',
				'default' => 'Commercial Sale',
				'options' => self::get_export_reason_options(),
			),
			array(
				'title'   => __( 'Default Country of Origin', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_default_country_origin',
				'type'    => 'select',
				'default' => $base_country,
				'options' => $country_opts,
				'desc'    => __( 'Used when neither the product nor its category has a Country of Origin.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'       => __( 'Fallback HS Tariff Code', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_default_hs_code',
				'type'        => 'text',
				'placeholder' => __( 'e.g. 6109.10.00', 'tariffdoc-customs-invoice' ),
				'desc'        => __( 'Optional fallback code when no variation, product, or category HS code is set.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'   => __( 'Copies Per Commercial Invoice PDF', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_invoice_copies',
				'type'    => 'select',
				'default' => '3',
				'options' => array(
					'3' => __( '3 copies (Customs Original, Carrier Copy, Consignee Copy)', 'tariffdoc-customs-invoice' ),
					'1' => __( '1 copy (Original for Customs only)', 'tariffdoc-customs-invoice' ),
				),
				'desc'    => __( 'DHL, FedEx, and UPS typically request 3 signed copies inside the exterior shipping pouch.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'             => __( 'Default Packaging Tare Weight (kg)', 'tariffdoc-customs-invoice' ),
				'id'                => 'tdci_packaging_tare_kg',
				'type'              => 'number',
				'default'           => '0.15',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
				'desc'              => __( 'Added to item net weight to calculate total gross shipment weight unless overridden on the order.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tdci_defaults_section',
			),

			array(
				'title' => __( 'Declaration & Signature', 'tariffdoc-customs-invoice' ),
				'type'  => 'title',
				'desc'  => __( 'Configure the signed customs declaration block printed on every Commercial Invoice.', 'tariffdoc-customs-invoice' ),
				'id'    => 'tdci_declaration_section',
			),
			array(
				'title'       => __( 'Authorized Signer Name', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_signer_name',
				'type'        => 'text',
				'placeholder' => __( 'e.g. Alex Morgan', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title'       => __( 'Authorized Signer Title', 'tariffdoc-customs-invoice' ),
				'id'          => 'tdci_signer_title',
				'type'        => 'text',
				'default'     => __( 'Export Manager', 'tariffdoc-customs-invoice' ),
			),
			array(
				'title' => __( 'Customs Declaration Statement', 'tariffdoc-customs-invoice' ),
				'id'    => 'tdci_declaration_text',
				'type'  => 'textarea',
				'css'   => 'min-width:420px;min-height:70px;',
				'default' => 'I declare that the information on this commercial invoice is true and correct, and that the contents and value of this shipment are as stated above.',
			),
		);

		/**
		 * Lets add-on code add more fields to the Declaration & Signature section.
		 *
		 * @param array<int, array<string, mixed>> $pro_fields WooCommerce settings fields.
		 */
		$pro_fields = (array) apply_filters( 'tdci_declaration_pro_settings', array() );

		$tail = array(
			array(
				'title'   => __( 'Delete Settings on Uninstall', 'tariffdoc-customs-invoice' ),
				'id'      => 'tdci_delete_data_on_uninstall',
				'type'    => 'checkbox',
				'default' => 'no',
				'desc'    => __( 'Remove plugin settings from wp_options when deleting the plugin. Product HS codes and order customs metadata are always kept.', 'tariffdoc-customs-invoice' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tdci_declaration_section',
			),
		);

		$fields = array_merge( $fields, $pro_fields, $tail );

		if ( ! TDCI_Licensing::is_pro() ) {
			$items = '';
			foreach ( TDCI_Licensing::get_pro_features() as $feature_label ) {
				$items .= '<li>' . esc_html( $feature_label ) . '</li>';
			}

			$fields[] = array(
				'title' => __( 'Upgrade to Pro', 'tariffdoc-customs-invoice' ),
				'type'  => 'title',
				'desc'  => '<ul style="list-style-type:disc;margin-left:20px;">' . $items . '</ul><p><a class="button button-primary" href="' . esc_url( TDCI_Licensing::get_upgrade_url() ) . '">' . esc_html__( 'See Pro plans', 'tariffdoc-customs-invoice' ) . '</a></p>',
				'id'    => 'tdci_upgrade_section',
			);
			$fields[] = array(
				'type' => 'sectionend',
				'id'   => 'tdci_upgrade_section',
			);
		}

		return $fields;
	}
}
