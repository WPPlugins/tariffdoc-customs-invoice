<?php
/**
 * Zero-dependency Pure-PHP PDF 1.4 Commercial Invoice binary generator.
 *
 * Keeps the plugin package lightweight (~50 KB) with no Composer or external
 * SaaS dependencies while supporting multi-copy and multi-order bulk PDF exports.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generates standards-compliant PDF 1.4 Commercial Invoice documents.
 */
final class TDCI_PDF_Generator {

	/**
	 * A4 page dimensions in PDF points (72 pt = 1 inch).
	 */
	const PAGE_WIDTH  = 595.28;
	const PAGE_HEIGHT = 841.89;
	const MARGIN_X    = 34.0;
	const CONTENT_W   = 527.28;

	/**
	 * Copy labels for 1-copy vs. 3-copy carrier sets.
	 *
	 * @var array<int, string>
	 */
	private static $copy_labels = array(
		1 => 'ORIGINAL FOR CUSTOMS',
		2 => 'CARRIER COPY',
		3 => 'CONSIGNEE / IMPORTER COPY',
	);

	/**
	 * Generate a binary PDF for one or more invoice payloads.
	 *
	 * @param array<int, array<string, mixed>> $payloads List of normalized invoice payloads.
	 * @return string Raw PDF binary bytes.
	 */
	public static function generate_pdf_binary( array $payloads ) {
		$pages_streams = array();
		$sig_image_obj = null;

		foreach ( $payloads as $payload ) {
			if ( null === $sig_image_obj && ! empty( $payload['declaration']['signature_image_path'] ) ) {
				$sig_image_obj = self::load_jpeg_for_pdf( (string) $payload['declaration']['signature_image_path'] );
			}

			$copies = isset( $payload['copies_count'] ) ? max( 1, (int) $payload['copies_count'] ) : 1;
			for ( $copy_index = 1; $copy_index <= $copies; $copy_index++ ) {
				$copy_label = isset( self::$copy_labels[ $copy_index ] )
					? sprintf( 'Copy %d of %d — %s', $copy_index, $copies, self::$copy_labels[ $copy_index ] )
					: sprintf( 'Copy %d of %d', $copy_index, $copies );

				$copy_pages    = self::render_invoice_copy_pages( $payload, $copy_label, null !== $sig_image_obj );
				$pages_streams = array_merge( $pages_streams, $copy_pages );
			}
		}

		if ( empty( $pages_streams ) ) {
			$pages_streams[] = "BT /F2 12 Tf 40 780 Td (No international order items found.) Tj ET\n";
		}

		return self::assemble_pdf_document( $pages_streams, $sig_image_obj );
	}

	/**
	 * Stream a binary PDF download to the browser and exit.
	 *
	 * @param string $pdf_binary Raw PDF bytes.
	 * @param string $filename   Download file name.
	 */
	public static function stream_download( $pdf_binary, $filename ) {
		$safe_filename = preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $filename );
		if ( '' === $safe_filename ) {
			$safe_filename = 'commercial-invoice.pdf';
		}

		if ( ob_get_length() ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $safe_filename . '"' );
		header( 'Content-Length: ' . strlen( $pdf_binary ) );
		echo $pdf_binary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF stream.
		exit;
	}

	/**
	 * Render one invoice copy (1 or more pages if many line items) as PDF content streams.
	 *
	 * @param array<string, mixed> $payload           Normalized invoice payload.
	 * @param string               $copy_label        Header copy designation.
	 * @param bool                 $has_signature_img Whether a signature XObject is embedded.
	 * @return array<int, string>
	 */
	private static function render_invoice_copy_pages( array $payload, $copy_label, $has_signature_img ) {
		$items      = isset( $payload['items'] ) && is_array( $payload['items'] ) ? $payload['items'] : array();
		$item_count = count( $items );

		// Split long item lists cleanly across pages so the declaration footer never collides.
		$first_page_capacity = 14;
		$chunks              = array();
		if ( $item_count <= $first_page_capacity ) {
			$chunks[] = $items;
		} else {
			$chunks = array_chunk( $items, $first_page_capacity );
		}

		$total_pages = count( $chunks );
		$streams     = array();

		foreach ( $chunks as $chunk_index => $chunk_items ) {
			$is_last_page = ( $chunk_index === $total_pages - 1 );
			$streams[]    = self::render_single_page_stream(
				$payload,
				$chunk_items,
				$copy_label,
				$chunk_index + 1,
				$total_pages,
				$is_last_page,
				$has_signature_img
			);
		}

		return $streams;
	}

	/**
	 * Build the vector and text drawing commands for a single invoice page.
	 *
	 * @param array<string, mixed>           $payload           Invoice payload.
	 * @param array<int, array<string,mixed>> $items            Line items on this page.
	 * @param string                         $copy_label        Copy badge label.
	 * @param int                            $page_num          Current page within copy.
	 * @param int                            $total_pages       Total pages within copy.
	 * @param bool                           $is_last_page      Whether totals/declaration render on this page.
	 * @param bool                           $has_signature_img Whether embedded signature image exists.
	 * @return string
	 */
	private static function render_single_page_stream(
		array $payload,
		array $items,
		$copy_label,
		$page_num,
		$total_pages,
		$is_last_page,
		$has_signature_img
	) {
		$ops   = array();
		$left  = self::MARGIN_X;
		$width = self::CONTENT_W;
		$y     = 34.0;

		// Top dark header band.
		$ops[] = self::cmd_rect( $left, $y, $width, 46.0, array( 0.09, 0.14, 0.22 ), array( 0.09, 0.14, 0.22 ) );
		$ops[] = self::cmd_text( $left + 12, $y + 20, 'COMMERCIAL INVOICE', 'F2', 16.0, array( 1, 1, 1 ) );
		$ops[] = self::cmd_text( $left + 12, $y + 35, strtoupper( $copy_label ), 'F1', 8.0, array( 0.78, 0.84, 0.92 ) );

		$inv_meta_right = sprintf( 'Invoice #: %s   |   Order #: %s', (string) $payload['invoice_number'], (string) $payload['order_number'] );
		$ops[]          = self::cmd_text_right( $left + $width - 12, $y + 19, $inv_meta_right, 'F2', 9.5, array( 1, 1, 1 ) );
		$date_right     = sprintf( 'Date: %s   |   Currency: %s', (string) $payload['invoice_date'], (string) $payload['currency'] );
		$ops[]          = self::cmd_text_right( $left + $width - 12, $y + 34, $date_right, 'F1', 8.5, array( 0.85, 0.89, 0.94 ) );

		$y += 52.0;

		// Shipment Metadata strip.
		$ops[] = self::cmd_rect( $left, $y, $width, 28.0, array( 0.95, 0.96, 0.98 ), array( 0.80, 0.83, 0.88 ) );
		$awb   = '' !== (string) $payload['awb_number'] ? (string) $payload['awb_number'] : 'Pending carrier pickup';
		$ops[] = self::cmd_text( $left + 8, $y + 11, 'INCOTERMS:', 'F2', 7.5, array( 0.35, 0.40, 0.48 ) );
		$ops[] = self::cmd_text( $left + 8, $y + 22, (string) $payload['incoterms'], 'F2', 9.0, array( 0.09, 0.14, 0.22 ) );

		$ops[] = self::cmd_text( $left + 95, $y + 11, 'REASON FOR EXPORT:', 'F2', 7.5, array( 0.35, 0.40, 0.48 ) );
		$ops[] = self::cmd_text( $left + 95, $y + 22, (string) $payload['export_reason'], 'F1', 9.0, array( 0.09, 0.14, 0.22 ) );

		$ops[] = self::cmd_text( $left + 255, $y + 11, 'AIR WAYBILL / TRACKING NO.:', 'F2', 7.5, array( 0.35, 0.40, 0.48 ) );
		$ops[] = self::cmd_text( $left + 255, $y + 22, $awb, 'F3', 8.5, array( 0.09, 0.14, 0.22 ) );

		$ops[] = self::cmd_text_right( $left + $width - 8, $y + 17, sprintf( 'Page %d of %d', $page_num, $total_pages ), 'F1', 8.0, array( 0.35, 0.40, 0.48 ) );

		$y += 36.0;

		// Exporter & Consignee side-by-side boxes.
		$col_gap = 10.0;
		$col_w   = ( $width - $col_gap ) / 2.0;
		$box_h   = 118.0;

		$exporter  = $payload['exporter'];
		$consignee = $payload['consignee'];

		$ops[] = self::cmd_rect( $left, $y, $col_w, $box_h, null, array( 0.78, 0.81, 0.86 ) );
		$ops[] = self::cmd_rect( $left, $y, $col_w, 18.0, array( 0.92, 0.94, 0.96 ), array( 0.78, 0.81, 0.86 ) );
		$ops[] = self::cmd_text( $left + 8, $y + 12, 'EXPORTER / SHIPPER', 'F2', 8.0, array( 0.15, 0.20, 0.28 ) );

		$exp_lines   = array();
		$exp_lines[] = array( (string) $exporter['name'], 'F2', 9.0 );
		foreach ( (array) $exporter['address_lines'] as $addr_line ) {
			$exp_lines[] = array( (string) $addr_line, 'F1', 8.2 );
		}
		if ( ! empty( $exporter['phone'] ) ) {
			$exp_lines[] = array( 'Tel: ' . $exporter['phone'], 'F1', 8.0 );
		}
		$tax_bits = array_filter(
			array(
				! empty( $exporter['tax_id'] ) ? 'Tax ID: ' . $exporter['tax_id'] : '',
				! empty( $exporter['eori'] ) ? 'EORI: ' . $exporter['eori'] : '',
				! empty( $exporter['ioss'] ) ? 'IOSS: ' . $exporter['ioss'] : '',
			)
		);
		if ( ! empty( $tax_bits ) ) {
			$exp_lines[] = array( implode( ' | ', $tax_bits ), 'F2', 7.6 );
		}
		$ops = array_merge( $ops, self::render_box_lines( $left + 8, $y + 29, $col_w - 16, $exp_lines, 11.2 ) );

		// Consignee box.
		$right_x = $left + $col_w + $col_gap;
		$ops[]   = self::cmd_rect( $right_x, $y, $col_w, $box_h, null, array( 0.78, 0.81, 0.86 ) );
		$ops[]   = self::cmd_rect( $right_x, $y, $col_w, 18.0, array( 0.92, 0.94, 0.96 ), array( 0.78, 0.81, 0.86 ) );
		$ops[]   = self::cmd_text( $right_x + 8, $y + 12, 'CONSIGNEE / SHIP TO (IMPORTER)', 'F2', 8.0, array( 0.15, 0.20, 0.28 ) );

		$con_lines = array();
		$rec_title = ! empty( $consignee['company'] )
			? $consignee['company'] . ' (Attn: ' . $consignee['name'] . ')'
			: (string) $consignee['name'];
		$con_lines[] = array( $rec_title, 'F2', 9.0 );
		foreach ( (array) $consignee['address_lines'] as $addr_line ) {
			$con_lines[] = array( (string) $addr_line, 'F1', 8.2 );
		}
		if ( ! empty( $consignee['phone'] ) ) {
			$con_lines[] = array( 'Tel: ' . $consignee['phone'], 'F1', 8.0 );
		}
		if ( ! empty( $consignee['email'] ) ) {
			$con_lines[] = array( 'Email: ' . $consignee['email'], 'F1', 7.8 );
		}
		if ( ! empty( $consignee['importer_tax_id'] ) ) {
			$con_lines[] = array( 'Importer Tax / VAT ID: ' . $consignee['importer_tax_id'], 'F2', 7.8 );
		}
		$ops = array_merge( $ops, self::render_box_lines( $right_x + 8, $y + 29, $col_w - 16, $con_lines, 11.2 ) );

		$y += $box_h + 10.0;

		// Line-item Table Header.
		$cols = array(
			'qty'    => array( 'x' => $left, 'w' => 30.0, 'label' => 'QTY', 'align' => 'center' ),
			'desc'   => array( 'x' => $left + 30.0, 'w' => 205.0, 'label' => 'FULL DESCRIPTION OF GOODS', 'align' => 'left' ),
			'hs'     => array( 'x' => $left + 235.0, 'w' => 76.0, 'label' => 'HS CODE', 'align' => 'left' ),
			'origin' => array( 'x' => $left + 311.0, 'w' => 42.0, 'label' => 'ORIGIN', 'align' => 'center' ),
			'weight' => array( 'x' => $left + 353.0, 'w' => 54.0, 'label' => 'NET WT (KG)', 'align' => 'right' ),
			'unit'   => array( 'x' => $left + 407.0, 'w' => 58.0, 'label' => 'UNIT VALUE', 'align' => 'right' ),
			'total'  => array( 'x' => $left + 465.0, 'w' => 62.28, 'label' => 'TOTAL VALUE', 'align' => 'right' ),
		);

		$ops[] = self::cmd_rect( $left, $y, $width, 20.0, array( 0.14, 0.20, 0.30 ), array( 0.14, 0.20, 0.30 ) );
		foreach ( $cols as $col ) {
			if ( 'right' === $col['align'] ) {
				$ops[] = self::cmd_text_right( $col['x'] + $col['w'] - 5, $y + 13, $col['label'], 'F2', 7.3, array( 1, 1, 1 ) );
			} elseif ( 'center' === $col['align'] ) {
				$ops[] = self::cmd_text( $col['x'] + 6, $y + 13, $col['label'], 'F2', 7.3, array( 1, 1, 1 ) );
			} else {
				$ops[] = self::cmd_text( $col['x'] + 5, $y + 13, $col['label'], 'F2', 7.3, array( 1, 1, 1 ) );
			}
		}

		$y += 20.0;

		// Table Rows.
		$currency = (string) $payload['currency'];
		foreach ( $items as $row_index => $item ) {
			$desc_text  = (string) $item['customs_description'];
			if ( ! empty( $item['sku'] ) ) {
				$desc_text .= ' [SKU: ' . $item['sku'] . ']';
			}
			$desc_lines = self::wrap_text( $desc_text, 38 );
			$desc_lines = array_slice( $desc_lines, 0, 3 );
			$row_h      = max( 22.0, 8.0 + ( count( $desc_lines ) * 10.0 ) );

			$fill = ( 0 === $row_index % 2 ) ? array( 1, 1, 1 ) : array( 0.97, 0.98, 0.99 );
			$ops[] = self::cmd_rect( $left, $y, $width, $row_h, $fill, array( 0.85, 0.87, 0.90 ) );

			$ops[] = self::cmd_text( $cols['qty']['x'] + 10, $y + 13, (string) $item['qty'], 'F2', 8.5, array( 0.1, 0.1, 0.1 ) );

			$line_y = $y + 12.0;
			foreach ( $desc_lines as $dline ) {
				$ops[]   = self::cmd_text( $cols['desc']['x'] + 5, $line_y, $dline, 'F1', 8.2, array( 0.1, 0.1, 0.1 ) );
				$line_y += 10.0;
			}

			$hs_val = '' !== (string) $item['hs_code'] ? (string) $item['hs_code'] : 'MISSING';
			$hs_col = '' !== (string) $item['hs_code'] ? array( 0.1, 0.1, 0.1 ) : array( 0.72, 0.12, 0.12 );
			$ops[]  = self::cmd_text( $cols['hs']['x'] + 5, $y + 13, $hs_val, 'F3', 8.2, $hs_col );

			$orig  = '' !== (string) $item['country_of_origin'] ? (string) $item['country_of_origin'] : '--';
			$ops[] = self::cmd_text( $cols['origin']['x'] + 14, $y + 13, $orig, 'F2', 8.5, array( 0.1, 0.1, 0.1 ) );

			$ops[] = self::cmd_text_right( $cols['weight']['x'] + $cols['weight']['w'] - 5, $y + 13, number_format( (float) $item['line_weight_kg'], 3 ), 'F1', 8.2 );
			$ops[] = self::cmd_text_right( $cols['unit']['x'] + $cols['unit']['w'] - 5, $y + 13, number_format( (float) $item['unit_value'], 2 ), 'F1', 8.2 );
			$ops[] = self::cmd_text_right( $cols['total']['x'] + $cols['total']['w'] - 5, $y + 13, number_format( (float) $item['line_total'], 2 ), 'F2', 8.2 );

			$y += $row_h;
		}

		// Footer Totals & Signed Declaration Block on last page of copy.
		if ( $is_last_page ) {
			$totals      = $payload['totals'];
			$declaration = $payload['declaration'];

			$footer_y = max( $y + 12.0, 560.0 );

			// Weight & Package Summary (Left) + Value Totals (Right).
			$summary_w = 248.0;
			$totals_w  = $width - $summary_w - 12.0;
			$totals_x  = $left + $summary_w + 12.0;
			$summary_h = 84.0;

			$ops[] = self::cmd_rect( $left, $footer_y, $summary_w, $summary_h, array( 0.97, 0.98, 0.99 ), array( 0.78, 0.81, 0.86 ) );
			$ops[] = self::cmd_text( $left + 8, $footer_y + 15, 'SHIPMENT WEIGHT & PACKAGES', 'F2', 8.0, array( 0.15, 0.20, 0.28 ) );
			$ops[] = self::cmd_text( $left + 8, $footer_y + 33, 'Total Number of Packages:', 'F1', 8.5 );
			$ops[] = self::cmd_text_right( $left + $summary_w - 10, $footer_y + 33, (string) $totals['total_packages'], 'F2', 8.5 );
			$ops[] = self::cmd_text( $left + 8, $footer_y + 50, 'Total Net Weight:', 'F1', 8.5 );
			$ops[] = self::cmd_text_right( $left + $summary_w - 10, $footer_y + 50, number_format( (float) $totals['total_net_weight_kg'], 3 ) . ' kg', 'F2', 8.5 );
			$ops[] = self::cmd_text( $left + 8, $footer_y + 67, 'Total Gross Weight:', 'F1', 8.5 );
			$ops[] = self::cmd_text_right( $left + $summary_w - 10, $footer_y + 67, number_format( (float) $totals['total_gross_weight_kg'], 3 ) . ' kg', 'F2', 8.5 );

			$ops[] = self::cmd_rect( $totals_x, $footer_y, $totals_w, $summary_h, array( 0.97, 0.98, 0.99 ), array( 0.78, 0.81, 0.86 ) );
			$ops[] = self::cmd_text( $totals_x + 10, $footer_y + 18, 'Subtotal (Goods Value):', 'F1', 8.5 );
			$ops[] = self::cmd_text_right( $totals_x + $totals_w - 10, $footer_y + 18, $currency . ' ' . number_format( (float) $totals['subtotal_goods'], 2 ), 'F1', 8.5 );

			$ops[] = self::cmd_text( $totals_x + 10, $footer_y + 35, 'Freight / Shipping:', 'F1', 8.5 );
			$ops[] = self::cmd_text_right( $totals_x + $totals_w - 10, $footer_y + 35, $currency . ' ' . number_format( (float) $totals['shipping_total'], 2 ), 'F1', 8.5 );

			$ops[] = self::cmd_text( $totals_x + 10, $footer_y + 51, 'Insurance:', 'F1', 8.5 );
			$ops[] = self::cmd_text_right( $totals_x + $totals_w - 10, $footer_y + 51, $currency . ' ' . number_format( (float) $totals['insurance_total'], 2 ), 'F1', 8.5 );

			$ops[] = self::cmd_rect( $totals_x, $footer_y + 60, $totals_w, 24.0, array( 0.09, 0.14, 0.22 ), array( 0.09, 0.14, 0.22 ) );
			$ops[] = self::cmd_text( $totals_x + 10, $footer_y + 75, 'TOTAL DECLARED VALUE:', 'F2', 8.5, array( 1, 1, 1 ) );
			$ops[] = self::cmd_text_right( $totals_x + $totals_w - 10, $footer_y + 75, $currency . ' ' . number_format( (float) $totals['total_declared_value'], 2 ), 'F2', 9.5, array( 1, 1, 1 ) );

			// Signed Exporter Declaration Box.
			$decl_y = $footer_y + 96.0;
			$ops[]  = self::cmd_rect( $left, $decl_y, $width, 108.0, null, array( 0.78, 0.81, 0.86 ) );
			$ops[]  = self::cmd_text( $left + 10, $decl_y + 15, 'EXPORTER DECLARATION', 'F2', 8.0, array( 0.15, 0.20, 0.28 ) );

			$decl_lines = self::wrap_text( (string) $declaration['statement'], 96 );
			$dy         = $decl_y + 29.0;
			foreach ( array_slice( $decl_lines, 0, 3 ) as $dline ) {
				$ops[] = self::cmd_text( $left + 10, $dy, $dline, 'F1', 8.0, array( 0.2, 0.24, 0.3 ) );
				$dy   += 10.5;
			}

			// Signature block.
			if ( $has_signature_img ) {
				$sig_bottom_pdf_y = self::PAGE_HEIGHT - ( $decl_y + 84.0 );
				$ops[]            = sprintf( "q 120 0 0 32 %.2F %.2F cm /Sig1 Do Q\n", $left + 14.0, $sig_bottom_pdf_y );
			}

			$line_top_y = $decl_y + 85.0;
			$ops[]      = self::cmd_line( $left + 10, $line_top_y, $left + 250, $line_top_y );
			$ops[]      = self::cmd_text(
				$left + 10,
				$decl_y + 98,
				sprintf( 'Authorized Signature: %s (%s)', (string) $declaration['signer_name'], (string) $declaration['signer_title'] ),
				'F2',
				8.0
			);

			$ops[] = self::cmd_line( $left + 320, $line_top_y, $left + 480, $line_top_y );
			$ops[] = self::cmd_text( $left + 320, $decl_y + 98, 'Date: ' . (string) $payload['invoice_date'], 'F1', 8.0 );
		} else {
			$ops[] = self::cmd_text_right( $left + $width, $y + 18, 'Continued on next page...', 'F2', 8.5, array( 0.35, 0.40, 0.48 ) );
		}

		return implode( '', $ops );
	}

	/**
	 * Render an array of styled lines inside a bordered box with wrapping.
	 *
	 * @param float $x          Starting X coordinate.
	 * @param float $y          Starting top-down Y coordinate.
	 * @param float $max_w      Box text width in points.
	 * @param array $lines_spec List of [text, font, size].
	 * @param float $step_y     Vertical step per wrapped line.
	 * @return array<int, string>
	 */
	private static function render_box_lines( $x, $y, $max_w, array $lines_spec, $step_y ) {
		$cmds     = array();
		$curr_y   = $y;
		$max_char = max( 26, (int) floor( $max_w / 4.35 ) );

		foreach ( $lines_spec as $spec ) {
			$wrapped = self::wrap_text( (string) $spec[0], $max_char );
			foreach ( $wrapped as $wline ) {
				$cmds[]  = self::cmd_text( $x, $curr_y, $wline, (string) $spec[1], (float) $spec[2] );
				$curr_y += $step_y;
			}
		}

		return $cmds;
	}

	/**
	 * Word-wrap text safely for fixed-width PDF columns.
	 *
	 * @param string $text     Input string.
	 * @param int    $max_char Max characters per line.
	 * @return array<int, string>
	 */
	private static function wrap_text( $text, $max_char ) {
		$clean = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
		if ( '' === $clean ) {
			return array();
		}

		return explode( "\n", wordwrap( $clean, max( 10, (int) $max_char ), "\n", true ) );
	}

	/**
	 * Convert UTF-8 string to safe single-byte PDF WinAnsiEncoding and escape PDF parens.
	 *
	 * @param string $text Input text.
	 * @return string
	 */
	private static function pdf_escape( $text ) {
		$replacements = array(
			"\xE2\x80\x94" => '--',
			"\xE2\x80\x93" => '-',
			"\xE2\x80\x98" => "'",
			"\xE2\x80\x99" => "'",
			"\xE2\x80\x9C" => '"',
			"\xE2\x80\x9D" => '"',
			"\xE2\x82\xAC" => 'EUR ',
			"\xC2\xA3"     => 'GBP ',
		);
		$normalized = strtr( (string) $text, $replacements );

		if ( function_exists( 'iconv' ) ) {
			$converted = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $normalized );
			if ( false !== $converted ) {
				$normalized = $converted;
			}
		}

		$normalized = preg_replace( '/[^\x20-\xFF]/', ' ', (string) $normalized );

		return str_replace(
			array( '\\', '(', ')' ),
			array( '\\\\', '\\(', '\\)' ),
			(string) $normalized
		);
	}

	/**
	 * Build a PDF text drawing command at top-down coordinates.
	 *
	 * @param float        $x     X coordinate.
	 * @param float        $top_y Top-down Y coordinate.
	 * @param string       $text  Text to render.
	 * @param string       $font  Font key (F1, F2, F3).
	 * @param float        $size  Font size in pt.
	 * @param array<float> $rgb   RGB 0..1 array.
	 * @return string
	 */
	private static function cmd_text( $x, $top_y, $text, $font = 'F1', $size = 9.0, array $rgb = array( 0.1, 0.12, 0.16 ) ) {
		$pdf_y   = self::PAGE_HEIGHT - $top_y;
		$escaped = self::pdf_escape( $text );

		return sprintf(
			"BT %.3F %.3F %.3F rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
			$rgb[0],
			$rgb[1],
			$rgb[2],
			$font,
			$size,
			$x,
			$pdf_y,
			$escaped
		);
	}

	/**
	 * Estimate text width in PDF points for Helvetica / Helvetica-Bold / Courier.
	 *
	 * @param string $text Input text.
	 * @param string $font Font key (F1, F2, F3).
	 * @param float  $size Font size in pt.
	 * @return float
	 */
	private static function estimate_text_width( $text, $font, $size ) {
		$str = (string) $text;
		if ( 'F3' === $font ) {
			return strlen( $str ) * $size * 0.60;
		}

		$bold_scale = ( 'F2' === $font ) ? 1.07 : 1.0;
		$units      = 0.0;
		$len        = strlen( $str );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $str[ $i ];
			if ( false !== strpos( ' ilIjt.,:;|/!\'', $ch ) ) {
				$units += 0.28;
			} elseif ( false !== strpos( 'MWmw@%', $ch ) ) {
				$units += 0.86;
			} elseif ( $ch >= 'A' && $ch <= 'Z' ) {
				$units += 0.68;
			} elseif ( $ch >= '0' && $ch <= '9' ) {
				$units += 0.56;
			} else {
				$units += 0.50;
			}
		}

		return $units * $size * $bold_scale;
	}

	/**
	 * Build a right-aligned PDF text drawing command using per-glyph Helvetica width estimation.
	 *
	 * @param float        $right_x Right edge X coordinate.
	 * @param float        $top_y   Top-down Y coordinate.
	 * @param string       $text    Text to render.
	 * @param string       $font    Font key.
	 * @param float        $size    Font size.
	 * @param array<float> $rgb     RGB color.
	 * @return string
	 */
	private static function cmd_text_right( $right_x, $top_y, $text, $font = 'F1', $size = 9.0, array $rgb = array( 0.1, 0.12, 0.16 ) ) {
		$est_w   = self::estimate_text_width( $text, $font, $size );
		$start_x = max( self::MARGIN_X, $right_x - $est_w );

		return self::cmd_text( $start_x, $top_y, $text, $font, $size, $rgb );
	}

	/**
	 * Build a filled and/or stroked PDF rectangle command from top-down coordinates.
	 *
	 * @param float             $x      Left X.
	 * @param float             $top_y  Top Y.
	 * @param float             $w      Width.
	 * @param float             $h      Height.
	 * @param array<float>|null $fill   Fill RGB or null.
	 * @param array<float>|null $stroke Stroke RGB or null.
	 * @return string
	 */
	private static function cmd_rect( $x, $top_y, $w, $h, $fill = null, $stroke = null ) {
		$pdf_y = self::PAGE_HEIGHT - $top_y - $h;
		$cmd   = "q 0.6 w\n";

		if ( is_array( $fill ) ) {
			$cmd .= sprintf( "%.3F %.3F %.3F rg\n", $fill[0], $fill[1], $fill[2] );
		}
		if ( is_array( $stroke ) ) {
			$cmd .= sprintf( "%.3F %.3F %.3F RG\n", $stroke[0], $stroke[1], $stroke[2] );
		}

		$op   = ( is_array( $fill ) && is_array( $stroke ) ) ? 'B' : ( is_array( $fill ) ? 'f' : 'S' );
		$cmd .= sprintf( "%.2F %.2F %.2F %.2F re %s\nQ\n", $x, $pdf_y, $w, $h, $op );

		return $cmd;
	}

	/**
	 * Build a stroked horizontal/diagonal line command.
	 *
	 * @param float $x1 Start X.
	 * @param float $y1 Start top-down Y.
	 * @param float $x2 End X.
	 * @param float $y2 End top-down Y.
	 * @return string
	 */
	private static function cmd_line( $x1, $y1, $x2, $y2 ) {
		$py1 = self::PAGE_HEIGHT - $y1;
		$py2 = self::PAGE_HEIGHT - $y2;

		return sprintf( "q 0.6 w 0.45 0.49 0.55 RG %.2F %.2F m %.2F %.2F l S Q\n", $x1, $py1, $x2, $py2 );
	}

	/**
	 * Load a local JPEG image (or convert PNG via GD if available) as raw DCT JPEG bytes for PDF embedding.
	 *
	 * @param string $path Local filesystem path to signature image.
	 * @return array{width: int, height: int, data: string}|null
	 */
	private static function load_jpeg_for_pdf( $path ) {
		if ( '' === $path || ! is_readable( $path ) || ! function_exists( 'getimagesize' ) ) {
			return null;
		}

		$info = @getimagesize( $path );
		if ( false === $info || empty( $info[0] ) || empty( $info[1] ) ) {
			return null;
		}

		if ( IMAGETYPE_JPEG === $info[2] ) {
			$bytes = @file_get_contents( $path );
			if ( false !== $bytes ) {
				return array(
					'width'  => (int) $info[0],
					'height' => (int) $info[1],
					'data'   => $bytes,
				);
			}
		}

		if ( IMAGETYPE_PNG === $info[2] && function_exists( 'imagecreatefrompng' ) && function_exists( 'imagejpeg' ) ) {
			$png = @imagecreatefrompng( $path );
			if ( false !== $png ) {
				$bg = imagecreatetruecolor( (int) $info[0], (int) $info[1] );
				if ( false !== $bg ) {
					$white = imagecolorallocate( $bg, 255, 255, 255 );
					imagefill( $bg, 0, 0, $white );
					imagecopy( $bg, $png, 0, 0, 0, 0, (int) $info[0], (int) $info[1] );
					ob_start();
					imagejpeg( $bg, null, 90 );
					$jpeg_bytes = ob_get_clean();
					imagedestroy( $bg );
					imagedestroy( $png );

					if ( is_string( $jpeg_bytes ) && '' !== $jpeg_bytes ) {
						return array(
							'width'  => (int) $info[0],
							'height' => (int) $info[1],
							'data'   => $jpeg_bytes,
						);
					}
				}
				imagedestroy( $png );
			}
		}

		return null;
	}

	/**
	 * Assemble PDF 1.4 objects, cross-reference table, and trailer.
	 *
	 * @param array<int, string>                                   $page_streams  Raw page content streams.
	 * @param array{width: int, height: int, data: string}|null    $sig_image_obj Optional JPEG signature XObject.
	 * @return string
	 */
	private static function assemble_pdf_document( array $page_streams, $sig_image_obj ) {
		$objects     = array();
		$next_obj_id = 6;

		// Placeholder for Catalog (1) and Pages (2).
		$objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
		$objects[2] = '';
		$objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
		$objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
		$objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>";

		$xobject_resource = '';
		if ( is_array( $sig_image_obj ) ) {
			$sig_id               = $next_obj_id++;
			$sig_len              = strlen( $sig_image_obj['data'] );
			$objects[ $sig_id ]   = sprintf(
				"<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
				$sig_image_obj['width'],
				$sig_image_obj['height'],
				$sig_len,
				$sig_image_obj['data']
			);
			$xobject_resource = sprintf( ' /XObject << /Sig1 %d 0 R >>', $sig_id );
		}

		$kid_refs = array();
		foreach ( $page_streams as $stream_content ) {
			$content_id = $next_obj_id++;
			$page_id    = $next_obj_id++;

			$objects[ $content_id ] = sprintf(
				"<< /Length %d >>\nstream\n%sendstream",
				strlen( $stream_content ),
				$stream_content
			);

			$objects[ $page_id ] = sprintf(
				"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >>%s >> /Contents %d 0 R >>",
				self::PAGE_WIDTH,
				self::PAGE_HEIGHT,
				$xobject_resource,
				$content_id
			);

			$kid_refs[] = $page_id . ' 0 R';
		}

		$objects[2] = sprintf( '<< /Type /Pages /Kids [%s] /Count %d >>', implode( ' ', $kid_refs ), count( $kid_refs ) );
		ksort( $objects );

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();

		foreach ( $objects as $obj_id => $body ) {
			$offsets[ $obj_id ] = strlen( $pdf );
			$pdf               .= $obj_id . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref_offset = strlen( $pdf );
		$total_objs  = count( $objects ) + 1;
		$pdf        .= sprintf( "xref\n0 %d\n0000000000 65535 f \n", $total_objs );

		for ( $i = 1; $i < $total_objs; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", isset( $offsets[ $i ] ) ? $offsets[ $i ] : 0 );
		}

		$pdf .= sprintf(
			"trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n",
			$total_objs,
			$xref_offset
		);

		return $pdf;
	}
}
