<?php
/**
 * Print-ready HTML Commercial Invoice renderer.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders print-optimized Commercial Invoices.
 */
final class TDCI_HTML_Renderer {

	/**
	 * Output the Commercial Invoice print view HTML.
	 *
	 * @param array<string, mixed> $payload  Normalized invoice payload.
	 * @param string               $cn22_url Optional link to switch to CN22/CN23 label.
	 * @return string
	 */
	public static function render_commercial_invoice( array $payload, $cn22_url = '' ) {
		$copies      = isset( $payload['copies_count'] ) ? max( 1, (int) $payload['copies_count'] ) : 1;
		$copy_labels = array(
			1 => __( 'Original for Customs', 'tariffdoc-customs-invoice' ),
			2 => __( 'Carrier Copy', 'tariffdoc-customs-invoice' ),
			3 => __( 'Consignee / Importer Copy', 'tariffdoc-customs-invoice' ),
		);

		ob_start();
		?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<title><?php echo esc_html( 'Commercial Invoice ' . $payload['invoice_number'] ); ?></title>
	<?php
	if ( function_exists( 'wp_register_style' ) && function_exists( 'wp_print_styles' ) ) {
		wp_register_style( 'tdci-invoice-print', TDCI_PLUGIN_URL . 'assets/css/tdci-invoice-print.css', array(), TDCI_VERSION );
		wp_print_styles( 'tdci-invoice-print' );
	}
	?>
</head>
<body>
	<div class="toolbar">
		<div>
			<strong><?php echo esc_html( $payload['invoice_number'] ); ?></strong>:
			<?php echo esc_html( sprintf( '%d copy/copies ready to print', $copies ) ); ?>
		</div>
		<div>
			<button type="button" class="btn-primary" onclick="window.print()">Print / Save PDF</button>
			<?php if ( '' !== $cn22_url ) : ?>
				<a class="btn-secondary" href="<?php echo esc_url( $cn22_url ); ?>">Open CN22 / CN23 Form</a>
			<?php endif; ?>
		</div>
	</div>

	<?php for ( $c = 1; $c <= $copies; $c++ ) : ?>
		<?php $copy_label = isset( $copy_labels[ $c ] ) ? $copy_labels[ $c ] : sprintf( 'Copy %d', $c ); ?>
		<div class="page">
			<div class="header">
				<div>
					<h1>COMMERCIAL INVOICE</h1>
					<div class="copy-tag"><?php echo esc_html( sprintf( 'Copy %d of %d: %s', $c, $copies, $copy_label ) ); ?></div>
				</div>
				<div class="meta-right">
					<div><strong>Invoice #:</strong> <?php echo esc_html( $payload['invoice_number'] ); ?></div>
					<div><strong>Order #:</strong> <?php echo esc_html( $payload['order_number'] ); ?> &nbsp;|&nbsp; <strong>Date:</strong> <?php echo esc_html( $payload['invoice_date'] ); ?></div>
					<div><strong>Currency:</strong> <?php echo esc_html( $payload['currency'] ); ?></div>
				</div>
			</div>

			<div class="strip">
				<div>
					<span class="label">Incoterms</span>
					<strong><?php echo esc_html( $payload['incoterms'] ); ?></strong>
				</div>
				<div>
					<span class="label">Reason for Export</span>
					<strong><?php echo esc_html( $payload['export_reason'] ); ?></strong>
				</div>
				<div>
					<span class="label">Air Waybill / Tracking No.</span>
					<strong class="mono"><?php echo esc_html( '' !== $payload['awb_number'] ? $payload['awb_number'] : 'Pending carrier pickup' ); ?></strong>
				</div>
			</div>

			<div class="parties">
				<div class="party-box">
					<div class="party-title">Exporter / Shipper</div>
					<div class="party-body">
						<strong><?php echo esc_html( $payload['exporter']['name'] ); ?></strong><br />
						<?php foreach ( $payload['exporter']['address_lines'] as $line ) : ?>
							<?php echo esc_html( $line ); ?><br />
						<?php endforeach; ?>
						<?php if ( '' !== $payload['exporter']['phone'] ) : ?>
							Tel: <?php echo esc_html( $payload['exporter']['phone'] ); ?><br />
						<?php endif; ?>
						<?php if ( '' !== $payload['exporter']['tax_id'] ) : ?>
							<strong>Tax ID / EIN:</strong> <?php echo esc_html( $payload['exporter']['tax_id'] ); ?><br />
						<?php endif; ?>
						<?php if ( '' !== $payload['exporter']['eori'] ) : ?>
							<strong>EORI:</strong> <?php echo esc_html( $payload['exporter']['eori'] ); ?><br />
						<?php endif; ?>
						<?php if ( '' !== $payload['exporter']['ioss'] ) : ?>
							<strong>EU IOSS:</strong> <?php echo esc_html( $payload['exporter']['ioss'] ); ?>
						<?php endif; ?>
					</div>
				</div>

				<div class="party-box">
					<div class="party-title">Consignee / Ship To (Importer)</div>
					<div class="party-body">
						<strong>
							<?php
							echo esc_html(
								'' !== $payload['consignee']['company']
									? $payload['consignee']['company'] . ' (Attn: ' . $payload['consignee']['name'] . ')'
									: $payload['consignee']['name']
							);
							?>
						</strong><br />
						<?php foreach ( $payload['consignee']['address_lines'] as $line ) : ?>
							<?php echo esc_html( $line ); ?><br />
						<?php endforeach; ?>
						<?php if ( '' !== $payload['consignee']['phone'] ) : ?>
							Tel: <?php echo esc_html( $payload['consignee']['phone'] ); ?><br />
						<?php endif; ?>
						<?php if ( '' !== $payload['consignee']['email'] ) : ?>
							Email: <?php echo esc_html( $payload['consignee']['email'] ); ?><br />
						<?php endif; ?>
						<?php if ( '' !== $payload['consignee']['importer_tax_id'] ) : ?>
							<strong>Importer Tax / VAT ID:</strong> <?php echo esc_html( $payload['consignee']['importer_tax_id'] ); ?>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<table class="items">
				<thead>
					<tr>
						<th class="center" style="width:45px;">Qty</th>
						<th>Full Customs Description</th>
						<th style="width:110px;">HS Code</th>
						<th class="center" style="width:65px;">Origin</th>
						<th class="num" style="width:85px;">Net Wt (kg)</th>
						<th class="num" style="width:90px;">Unit Value</th>
						<th class="num" style="width:95px;">Total Value</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $payload['items'] as $item ) : ?>
						<tr>
							<td class="center"><strong><?php echo esc_html( (string) $item['qty'] ); ?></strong></td>
							<td>
								<?php echo esc_html( $item['customs_description'] ); ?>
								<?php if ( '' !== $item['sku'] ) : ?>
									<div style="font-size:10.5px;color:#64748b;">SKU: <?php echo esc_html( $item['sku'] ); ?></div>
								<?php endif; ?>
							</td>
							<td class="mono <?php echo $item['missing_hs_code'] ? 'missing-hs' : ''; ?>">
								<?php echo esc_html( '' !== $item['hs_code'] ? $item['hs_code'] : 'MISSING' ); ?>
							</td>
							<td class="center"><strong><?php echo esc_html( '' !== $item['country_of_origin'] ? $item['country_of_origin'] : '--' ); ?></strong></td>
							<td class="num"><?php echo esc_html( number_format( (float) $item['line_weight_kg'], 3 ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format( (float) $item['unit_value'], 2 ) ); ?></td>
							<td class="num"><strong><?php echo esc_html( number_format( (float) $item['line_total'], 2 ) ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="summary-grid">
				<div class="summary-box">
					<div style="font-weight:700;font-size:11px;text-transform:uppercase;margin-bottom:8px;">Shipment Weight &amp; Packages</div>
					<div class="summary-row"><span>Total Packages</span><strong><?php echo esc_html( (string) $payload['totals']['total_packages'] ); ?></strong></div>
					<div class="summary-row"><span>Total Net Weight</span><strong><?php echo esc_html( number_format( (float) $payload['totals']['total_net_weight_kg'], 3 ) ); ?> kg</strong></div>
					<div class="summary-row"><span>Total Gross Weight</span><strong><?php echo esc_html( number_format( (float) $payload['totals']['total_gross_weight_kg'], 3 ) ); ?> kg</strong></div>
				</div>
				<div class="summary-box">
					<div class="summary-row"><span>Subtotal (Goods Value)</span><span><?php echo esc_html( $payload['currency'] . ' ' . number_format( (float) $payload['totals']['subtotal_goods'], 2 ) ); ?></span></div>
					<div class="summary-row"><span>Freight / Shipping</span><span><?php echo esc_html( $payload['currency'] . ' ' . number_format( (float) $payload['totals']['shipping_total'], 2 ) ); ?></span></div>
					<div class="summary-row"><span>Insurance</span><span><?php echo esc_html( $payload['currency'] . ' ' . number_format( (float) $payload['totals']['insurance_total'], 2 ) ); ?></span></div>
					<div class="summary-total">
						<span>TOTAL DECLARED VALUE</span>
						<span><?php echo esc_html( $payload['currency'] . ' ' . number_format( (float) $payload['totals']['total_declared_value'], 2 ) ); ?></span>
					</div>
				</div>
			</div>

			<div class="declaration">
				<div style="font-weight:700;font-size:11px;text-transform:uppercase;margin-bottom:4px;">Exporter Declaration</div>
				<div><?php echo esc_html( $payload['declaration']['statement'] ); ?></div>
				<div class="sig-row">
					<div>
						<?php if ( '' !== $payload['declaration']['signature_image_url'] ) : ?>
							<img class="sig-img" src="<?php echo esc_url( $payload['declaration']['signature_image_url'] ); ?>" alt="Authorized Exporter Signature" />
						<?php endif; ?>
						<div class="sig-block">
							<strong>Authorized Signature:</strong> <?php echo esc_html( $payload['declaration']['signer_name'] ); ?>
							(<?php echo esc_html( $payload['declaration']['signer_title'] ); ?>)
						</div>
					</div>
					<div class="sig-block" style="max-width:180px;">
						<strong>Date:</strong> <?php echo esc_html( $payload['invoice_date'] ); ?>
					</div>
				</div>
			</div>
		</div>
	<?php endfor; ?>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}
}
