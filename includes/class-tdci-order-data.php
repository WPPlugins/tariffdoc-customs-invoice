<?php
/**
 * HPOS-safe order data extraction and Commercial Invoice payload builder.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Extracts and normalizes WooCommerce order, address, weight, and customs data.
 * Uses WC_Order CRUD methods exclusively for full HPOS compatibility.
 */
final class TDCI_Order_Data {

	const META_AWB_NUMBER      = '_tdci_awb_number';
	const META_IMPORTER_TAX_ID = '_tdci_importer_tax_id';
	const META_INCOTERMS       = '_tdci_incoterms_override';
	const META_EXPORT_REASON   = '_tdci_export_reason_override';
	const META_GROSS_WEIGHT    = '_tdci_gross_weight_kg';
	const META_PACKAGES_COUNT  = '_tdci_total_packages';

	/**
	 * Determine whether an order ships outside the store base country.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return bool
	 */
	public static function is_international_order( WC_Order $order ) {
		$base_country = WC()->countries ? WC()->countries->get_base_country() : '';
		$dest_country = self::get_destination_country( $order );

		if ( '' === $base_country || '' === $dest_country ) {
			return false;
		}

		return strtoupper( $dest_country ) !== strtoupper( $base_country );
	}

	/**
	 * Check whether customs paperwork should be active for a given order based on settings.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return bool
	 */
	public static function should_generate_for_order( WC_Order $order ) {
		if ( 'yes' !== get_option( 'tdci_only_international', 'yes' ) ) {
			return true;
		}

		return self::is_international_order( $order );
	}

	/**
	 * Return shipping country code, falling back to billing country for virtual/local edge cases.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return string
	 */
	public static function get_destination_country( WC_Order $order ) {
		$shipping = (string) $order->get_shipping_country();
		if ( '' !== $shipping ) {
			return strtoupper( $shipping );
		}

		return strtoupper( (string) $order->get_billing_country() );
	}

	/**
	 * Build normalized payload consumed by both the PDF engine and HTML/CN22 renderer.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array<string, mixed>
	 */
	public static function build_invoice_payload( WC_Order $order ) {
		$countries        = WC()->countries ? WC()->countries->get_countries() : array();
		$base_country     = WC()->countries ? WC()->countries->get_base_country() : 'US';
		$base_country_str = isset( $countries[ $base_country ] ) ? $countries[ $base_country ] : $base_country;

		$exporter_name = trim( (string) get_option( 'tdci_exporter_company', '' ) );
		if ( '' === $exporter_name ) {
			$exporter_name = get_bloginfo( 'name' );
		}

		$exporter_address_parts = array_filter(
			array(
				WC()->countries ? WC()->countries->get_base_address() : '',
				WC()->countries ? WC()->countries->get_base_address_2() : '',
				trim(
					implode(
						', ',
						array_filter(
							array(
								WC()->countries ? WC()->countries->get_base_city() : '',
								WC()->countries ? WC()->countries->get_base_state() : '',
								WC()->countries ? WC()->countries->get_base_postcode() : '',
							)
						)
					)
				),
				$base_country_str,
			)
		);

		$dest_country      = self::get_destination_country( $order );
		$dest_country_name = isset( $countries[ $dest_country ] ) ? $countries[ $dest_country ] : $dest_country;

		$consignee_name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
		if ( '' === $consignee_name ) {
			$consignee_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		}

		$consignee_company = (string) $order->get_shipping_company();
		if ( '' === $consignee_company ) {
			$consignee_company = (string) $order->get_billing_company();
		}

		$addr_1    = (string) ( $order->get_shipping_address_1() ?: $order->get_billing_address_1() );
		$addr_2    = (string) ( $order->get_shipping_address_2() ?: $order->get_billing_address_2() );
		$city      = (string) ( $order->get_shipping_city() ?: $order->get_billing_city() );
		$state     = (string) ( $order->get_shipping_state() ?: $order->get_billing_state() );
		$postcode  = (string) ( $order->get_shipping_postcode() ?: $order->get_billing_postcode() );
		$phone     = (string) ( $order->get_shipping_phone() ?: $order->get_billing_phone() );
		$email     = (string) $order->get_billing_email();

		$importer_tax_id = self::resolve_importer_tax_id( $order );

		// Build items array.
		$items             = array();
		$subtotal_goods    = 0.0;
		$total_net_weight  = 0.0;
		$missing_hs_count  = 0;

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$qty = max( 1, (int) $item->get_quantity() );
			// Subtract refunds if any.
			$refunded_qty = abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) );
			$net_qty      = $qty - $refunded_qty;
			if ( $net_qty <= 0 ) {
				continue;
			}

			$product      = $item->get_product();
			$customs      = TDCI_Product_Fields::resolve_item_customs_data( $product, $item );
			$line_total   = (float) $item->get_total();
			$unit_value   = $qty > 0 ? round( $line_total / $qty, 2 ) : 0.0;
			$adj_total    = round( $unit_value * $net_qty, 2 );
			$line_weight  = round( $customs['unit_weight_kg'] * $net_qty, 3 );

			if ( $customs['missing_hs_code'] ) {
				$missing_hs_count++;
			}

			$subtotal_goods   += $adj_total;
			$total_net_weight += $line_weight;

			$items[] = array(
				'sku'                 => $product ? (string) $product->get_sku() : '',
				'name'                => (string) $item->get_name(),
				'customs_description' => $customs['customs_description'],
				'hs_code'             => $customs['hs_code'],
				'country_of_origin'   => $customs['country_of_origin'],
				'qty'                 => $net_qty,
				'unit_weight_kg'      => $customs['unit_weight_kg'],
				'line_weight_kg'      => $line_weight,
				'unit_value'          => $unit_value,
				'line_total'          => $adj_total,
				'missing_hs_code'     => $customs['missing_hs_code'],
			);
		}

		$shipping_total  = round( (float) $order->get_shipping_total(), 2 );
		$insurance_total = 0.0;
		foreach ( $order->get_fees() as $fee ) {
			if ( false !== stripos( $fee->get_name(), 'insurance' ) ) {
				$insurance_total += (float) $fee->get_total();
			}
		}
		$insurance_total = round( $insurance_total, 2 );

		$tare_kg              = max( 0.0, (float) get_option( 'tdci_packaging_tare_kg', '0.15' ) );
		$gross_weight_override = (float) $order->get_meta( self::META_GROSS_WEIGHT );
		$total_gross_weight   = $gross_weight_override > 0
			? round( $gross_weight_override, 3 )
			: round( $total_net_weight + $tare_kg, 3 );

		$packages_override = absint( $order->get_meta( self::META_PACKAGES_COUNT ) );
		$total_packages    = $packages_override > 0 ? $packages_override : 1;

		$incoterms = trim( (string) $order->get_meta( self::META_INCOTERMS ) );
		if ( '' === $incoterms ) {
			$incoterms = (string) get_option( 'tdci_default_incoterms', 'DAP' );
		}

		$export_reason = trim( (string) $order->get_meta( self::META_EXPORT_REASON ) );
		if ( '' === $export_reason ) {
			$export_reason = (string) get_option( 'tdci_default_export_reason', 'Commercial Sale' );
		}

		$created_date = $order->get_date_created();
		$invoice_date = $created_date ? $created_date->date_i18n( 'Y-m-d' ) : gmdate( 'Y-m-d' );

		/**
		 * Signature image URL to stamp onto the declaration (empty unless add-on code supplies one).
		 *
		 * @param string $signature_url Signature image URL.
		 */
		$signature_url  = esc_url_raw( (string) apply_filters( 'tdci_signature_image_url', '' ) );
		$signature_path = '' !== $signature_url ? self::resolve_local_upload_path( $signature_url ) : '';

		$copies_count = (int) get_option( 'tdci_invoice_copies', '3' );
		if ( ! in_array( $copies_count, array( 1, 3 ), true ) ) {
			$copies_count = 3;
		}

		$billing_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$buyer_differs = (
			$billing_name !== $consignee_name ||
			(string) $order->get_billing_address_1() !== $addr_1 ||
			(string) $order->get_billing_country() !== $dest_country
		);

		$buyer = null;
		if ( $buyer_differs && '' !== $billing_name ) {
			$b_country      = strtoupper( (string) $order->get_billing_country() );
			$b_country_name = isset( $countries[ $b_country ] ) ? $countries[ $b_country ] : $b_country;
			$buyer          = array(
				'name'          => $billing_name,
				'company'       => (string) $order->get_billing_company(),
				'address_lines' => array_values(
					array_filter(
						array(
							(string) $order->get_billing_address_1(),
							(string) $order->get_billing_address_2(),
							trim(
								implode(
									', ',
									array_filter(
										array(
											(string) $order->get_billing_city(),
											(string) $order->get_billing_state(),
											(string) $order->get_billing_postcode(),
										)
									)
								)
							),
							$b_country_name,
						)
					)
				),
				'phone'         => (string) $order->get_billing_phone(),
				'email'         => $email,
			);
		}

		return array(
			'invoice_number'   => 'CI-' . $order->get_order_number(),
			'order_id'         => $order->get_id(),
			'order_number'     => (string) $order->get_order_number(),
			'invoice_date'     => $invoice_date,
			'currency'         => (string) $order->get_currency(),
			'incoterms'        => $incoterms,
			'export_reason'    => $export_reason,
			'awb_number'       => (string) $order->get_meta( self::META_AWB_NUMBER ),
			'copies_count'     => $copies_count,
			'is_international' => self::is_international_order( $order ),
			'exporter'         => array(
				'name'          => $exporter_name,
				'address_lines' => array_values( $exporter_address_parts ),
				'country_code'  => $base_country,
				'country_name'  => $base_country_str,
				'phone'         => (string) get_option( 'tdci_exporter_contact_phone', '' ),
				'email'         => (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ),
				'tax_id'        => (string) get_option( 'tdci_exporter_tax_id', '' ),
				'eori'          => (string) get_option( 'tdci_exporter_eori', '' ),
				'ioss'          => (string) get_option( 'tdci_exporter_ioss', '' ),
			),
			'consignee'        => array(
				'name'            => $consignee_name,
				'company'         => $consignee_company,
				'address_1'       => $addr_1,
				'address_2'       => $addr_2,
				'city'            => $city,
				'state'           => $state,
				'postcode'        => $postcode,
				'country_code'    => $dest_country,
				'country_name'    => $dest_country_name,
				'address_lines'   => array_values(
					array_filter(
						array(
							$addr_1,
							$addr_2,
							trim( implode( ', ', array_filter( array( $city, $state, $postcode ) ) ) ),
							$dest_country_name,
						)
					)
				),
				'phone'           => $phone,
				'email'           => $email,
				'importer_tax_id' => $importer_tax_id,
			),
			'buyer'            => $buyer,
			'items'            => $items,
			'totals'           => array(
				'subtotal_goods'       => round( $subtotal_goods, 2 ),
				'shipping_total'       => $shipping_total,
				'insurance_total'      => $insurance_total,
				'total_declared_value' => round( $subtotal_goods + $shipping_total + $insurance_total, 2 ),
				'total_net_weight_kg'  => round( $total_net_weight, 3 ),
				'total_gross_weight_kg' => $total_gross_weight,
				'total_packages'       => $total_packages,
				'missing_hs_count'     => $missing_hs_count,
			),
			'declaration'      => array(
				'statement'            => (string) get_option(
					'tdci_declaration_text',
					'I declare that the information on this commercial invoice is true and correct, and that the contents and value of this shipment are as stated above.'
				),
				'signer_name'          => (string) get_option( 'tdci_signer_name', $exporter_name ),
				'signer_title'         => (string) get_option( 'tdci_signer_title', 'Export Manager' ),
				'signature_image_url'  => $signature_url,
				'signature_image_path' => $signature_path,
			),
		);
	}

	/**
	 * Resolve importer Tax / VAT / EORI ID from plugin meta or common checkout VAT plugins.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return string
	 */
	private static function resolve_importer_tax_id( WC_Order $order ) {
		$candidate_keys = array(
			self::META_IMPORTER_TAX_ID,
			'_billing_vat_number',
			'_shipping_vat_number',
			'_vat_number',
			'_billing_eu_vat_number',
			'_shipping_tax_id',
			'_billing_tax_id',
		);

		foreach ( $candidate_keys as $key ) {
			$val = trim( (string) $order->get_meta( $key ) );
			if ( '' !== $val ) {
				return $val;
			}
		}

		return '';
	}

	/**
	 * Resolve a local filesystem path if a signature URL points to WordPress uploads.
	 *
	 * @param string $url Image URL.
	 * @return string Empty string if not local or unreadable.
	 */
	private static function resolve_local_upload_path( $url ) {
		if ( '' === $url ) {
			return '';
		}

		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['baseurl'] ) || empty( $upload_dir['basedir'] ) ) {
			return '';
		}

		if ( 0 !== strpos( $url, $upload_dir['baseurl'] ) ) {
			return '';
		}

		$relative = ltrim( substr( $url, strlen( $upload_dir['baseurl'] ) ), '/' );
		$path     = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) . $relative );

		return is_readable( $path ) ? $path : '';
	}
}
