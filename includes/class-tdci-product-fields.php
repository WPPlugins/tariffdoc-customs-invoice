<?php
/**
 * Product customs fields plus the 4-level fallback resolver.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages HS Tariff Code, Country of Origin, and Customs Description inputs
 * on WooCommerce products. Variation and category fields are added by the Pro add-on code.
 */
final class TDCI_Product_Fields {

	const META_HS_CODE     = '_tdci_hs_code';
	const META_ORIGIN      = '_tdci_country_of_origin';
	const META_DESCRIPTION = '_tdci_customs_description';

	const TERM_META_HS_CODE     = '_tdci_cat_hs_code';
	const TERM_META_ORIGIN      = '_tdci_cat_country_of_origin';
	const TERM_META_DESCRIPTION = '_tdci_cat_customs_description';

	/**
	 * Register WooCommerce product and taxonomy hooks.
	 */
	public static function init() {
		// Simple / Parent Product Shipping tab.
		add_action( 'woocommerce_product_options_shipping', array( __CLASS__, 'render_product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product_fields' ) );
	}

	/**
	 * Sanitize an HS tariff code to digits and dots only.
	 *
	 * @param string $raw Raw HS code input.
	 * @return string
	 */
	public static function sanitize_hs_code( $raw ) {
		$clean = preg_replace( '/[^0-9.]/', '', (string) $raw );
		return trim( (string) $clean, '.' );
	}

	/**
	 * Sanitize an ISO 3166-1 alpha-2 country code.
	 *
	 * @param string $raw Raw country code.
	 * @return string
	 */
	public static function sanitize_country_code( $raw ) {
		$code = strtoupper( substr( sanitize_text_field( (string) $raw ), 0, 2 ) );
		return preg_match( '/^[A-Z]{2}$/', $code ) ? $code : '';
	}

	/**
	 * Render customs fields inside Product Data > Shipping.
	 */
	public static function render_product_fields() {
		global $product_object;

		$product = $product_object instanceof WC_Product ? $product_object : wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return;
		}

		$country_options = array( '' => __( 'Use category or store default', 'tariffdoc-customs-invoice' ) ) + WC()->countries->get_countries();

		echo '<div class="options_group">';

		woocommerce_wp_text_input(
			array(
				'id'          => self::META_HS_CODE,
				'value'       => (string) $product->get_meta( self::META_HS_CODE ),
				'label'       => __( 'HS Tariff Code', 'tariffdoc-customs-invoice' ),
				'placeholder' => __( 'e.g. 6109.10.00', 'tariffdoc-customs-invoice' ),
				'desc_tip'    => true,
				'description' => __( '6 to 10 digit Harmonized System code used on customs invoices.', 'tariffdoc-customs-invoice' ),
			)
		);

		woocommerce_wp_select(
			array(
				'id'          => self::META_ORIGIN,
				'value'       => (string) $product->get_meta( self::META_ORIGIN ),
				'label'       => __( 'Country of Origin', 'tariffdoc-customs-invoice' ),
				'options'     => $country_options,
				'desc_tip'    => true,
				'description' => __( 'Country where this product was manufactured or assembled.', 'tariffdoc-customs-invoice' ),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'          => self::META_DESCRIPTION,
				'value'       => (string) $product->get_meta( self::META_DESCRIPTION ),
				'label'       => __( 'Customs Description', 'tariffdoc-customs-invoice' ),
				'placeholder' => __( "e.g. Men's 100% cotton knitted t-shirt", 'tariffdoc-customs-invoice' ),
				'desc_tip'    => true,
				'description' => __( 'Plain description of the item for customs officers. Leaves out brand nicknames that delay clearance.', 'tariffdoc-customs-invoice' ),
			)
		);

		echo '</div>';
	}

	/**
	 * Save product customs metadata through WC_Product CRUD (HPOS-safe).
	 *
	 * @param WC_Product $product Product object being saved.
	 */
	public static function save_product_fields( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		if ( isset( $_POST[ self::META_HS_CODE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Handled by WooCommerce product save nonce.
			$hs_code = self::sanitize_hs_code( wp_unslash( $_POST[ self::META_HS_CODE ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$product->update_meta_data( self::META_HS_CODE, $hs_code );
		}

		if ( isset( $_POST[ self::META_ORIGIN ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$origin = self::sanitize_country_code( wp_unslash( $_POST[ self::META_ORIGIN ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$product->update_meta_data( self::META_ORIGIN, $origin );
		}

		if ( isset( $_POST[ self::META_DESCRIPTION ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$description = sanitize_text_field( wp_unslash( $_POST[ self::META_DESCRIPTION ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$product->update_meta_data( self::META_DESCRIPTION, $description );
		}
	}

	/**
	 * Resolve customs data for a line item using the 4-level cascade:
	 * 1. Variation meta (Pro)
	 * 2. Parent/Simple Product meta
	 * 3. Primary product_cat term meta (Pro)
	 * 4. Store-wide default settings
	 *
	 * @param WC_Product|false     $product Resolved product or variation.
	 * @param WC_Order_Item_Product $item   WooCommerce order line item.
	 * @return array{
	 *   hs_code: string,
	 *   country_of_origin: string,
	 *   customs_description: string,
	 *   unit_weight_kg: float,
	 *   missing_hs_code: bool,
	 *   source: string
	 * }
	 */
	public static function resolve_item_customs_data( $product, $item ) {
		$hs_code     = '';
		$origin      = '';
		$description = '';
		$source      = 'store_default';
		$parent      = null;

		if ( $product instanceof WC_Product ) {
			if ( $product->is_type( 'variation' ) ) {
				/**
				 * Level 1: variation-specific HS code and country of origin.
				 *
				 * @param array{hs_code?: string, country_of_origin?: string} $override Override values (empty by default).
				 * @param WC_Product                                          $product  Variation product.
				 */
				$override   = apply_filters( 'tdci_variation_customs_override', array(), $product );
				$var_hs     = isset( $override['hs_code'] ) ? self::sanitize_hs_code( (string) $override['hs_code'] ) : '';
				$var_origin = isset( $override['country_of_origin'] ) ? self::sanitize_country_code( (string) $override['country_of_origin'] ) : '';
				if ( '' !== $var_hs ) {
					$hs_code = $var_hs;
					$source  = 'variation';
				}
				if ( '' !== $var_origin ) {
					$origin = $var_origin;
				}
				$parent = wc_get_product( $product->get_parent_id() );
			} else {
				$parent = $product;
			}

			// Level 2: Parent or Simple Product meta.
			if ( $parent instanceof WC_Product ) {
				if ( '' === $hs_code ) {
					$prod_hs = self::sanitize_hs_code( (string) $parent->get_meta( self::META_HS_CODE ) );
					if ( '' !== $prod_hs ) {
						$hs_code = $prod_hs;
						$source  = 'product';
					}
				}
				if ( '' === $origin ) {
					$origin = self::sanitize_country_code( (string) $parent->get_meta( self::META_ORIGIN ) );
				}
				$description = trim( sanitize_text_field( (string) $parent->get_meta( self::META_DESCRIPTION ) ) );
			}

			if ( $parent instanceof WC_Product ) {
				/**
				 * Level 3: category-level defaults.
				 *
				 * @param array{hs_code?: string, country_of_origin?: string, customs_description?: string} $defaults Default values (empty by default).
				 * @param WC_Product                                                                         $parent   Parent or simple product.
				 */
				$cat_defaults = apply_filters( 'tdci_category_customs_defaults', array(), $parent );
				if ( is_array( $cat_defaults ) ) {
					if ( '' === $hs_code && ! empty( $cat_defaults['hs_code'] ) ) {
						$cat_hs = self::sanitize_hs_code( (string) $cat_defaults['hs_code'] );
						if ( '' !== $cat_hs ) {
							$hs_code = $cat_hs;
							$source  = 'category';
						}
					}
					if ( '' === $origin && ! empty( $cat_defaults['country_of_origin'] ) ) {
						$origin = self::sanitize_country_code( (string) $cat_defaults['country_of_origin'] );
					}
					if ( '' === $description && ! empty( $cat_defaults['customs_description'] ) ) {
						$description = trim( sanitize_text_field( (string) $cat_defaults['customs_description'] ) );
					}
				}
			}
		}

		// Level 4: Store-wide defaults.
		if ( '' === $hs_code ) {
			$hs_code = self::sanitize_hs_code( (string) get_option( 'tdci_default_hs_code', '' ) );
		}
		if ( '' === $origin ) {
			$default_origin = get_option( 'tdci_default_country_origin', WC()->countries ? WC()->countries->get_base_country() : 'US' );
			$origin         = self::sanitize_country_code( (string) $default_origin );
		}
		if ( '' === $description ) {
			$description = trim( sanitize_text_field( $item->get_name() ) );
		}

		$raw_weight = ( $product instanceof WC_Product && '' !== $product->get_weight() )
			? (float) $product->get_weight()
			: 0.0;

		$unit_weight_kg = $raw_weight > 0 ? (float) wc_get_weight( $raw_weight, 'kg' ) : 0.0;

		return array(
			'hs_code'             => $hs_code,
			'country_of_origin'   => $origin,
			'customs_description' => $description,
			'unit_weight_kg'      => round( $unit_weight_kg, 3 ),
			'missing_hs_code'     => ( '' === $hs_code ),
			'source'              => $source,
		);
	}
}
