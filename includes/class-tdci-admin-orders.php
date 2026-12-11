<?php
/**
 * WooCommerce Order meta box, row actions, and single-order PDF / print views.
 *
 * @package TDCI_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Integrates Commercial Invoice workflows into WooCommerce Orders (HPOS & legacy).
 * Pro features (bulk export, CN22/CN23, email attachments) attach through the hooks below.
 */
final class TDCI_Admin_Orders {

	/**
	 * Track orders currently saving to avoid recursive save loops.
	 *
	 * @var array<int, bool>
	 */
	private static $saving_orders = array();

	/**
	 * Register WooCommerce admin order hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_order_meta_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_order_meta_box' ), 20, 2 );

		// Orders list row actions & admin styling.
		add_filter( 'woocommerce_admin_order_actions', array( __CLASS__, 'add_order_row_action' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_styles' ) );

		// Direct admin-post handlers for single PDF download & HTML print view.
		add_action( 'admin_post_tdci_download_pdf', array( __CLASS__, 'handle_download_pdf' ) );
		add_action( 'admin_post_tdci_print_html', array( __CLASS__, 'handle_print_html' ) );
	}

	/**
	 * Register the Customs Commercial Invoice meta box on both HPOS and legacy order screens.
	 */
	public static function register_order_meta_box() {
		$screen_ids = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop-order' );
			if ( $hpos_screen && ! in_array( $hpos_screen, $screen_ids, true ) ) {
				$screen_ids[] = $hpos_screen;
			}
		}

		foreach ( $screen_ids as $screen_id ) {
			add_meta_box(
				'tdci_order_customs_box',
				__( 'Commercial Invoice & Customs', 'tariffdoc-customs-invoice' ),
				array( __CLASS__, 'render_order_meta_box' ),
				$screen_id,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the order customs meta box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Order object (HPOS) or WP_Post (legacy).
	 */
	public static function render_order_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		$payload     = TDCI_Order_Data::build_invoice_payload( $order );
		$is_intl     = (bool) $payload['is_international'];
		$dest_name   = (string) $payload['consignee']['country_name'];
		$item_count  = count( $payload['items'] );
		$missing_hs  = (int) $payload['totals']['missing_hs_count'];

		wp_nonce_field( 'tdci_save_order_meta', 'tdci_order_meta_nonce' );

		$pdf_url  = self::build_action_url( 'tdci_download_pdf', $order->get_id() );
		$html_url = self::build_action_url( 'tdci_print_html', $order->get_id(), array( 'format' => 'invoice' ) );
		?>
		<div class="tdci-meta-box">
			<p style="margin-top:0;">
				<?php if ( $is_intl ) : ?>
					<span style="display:inline-block;padding:3px 8px;border-radius:3px;background:#dbeafe;color:#1e40af;font-weight:600;font-size:11px;">
						<?php
						/* translators: %s: Destination country name */
						echo esc_html( sprintf( __( 'International Order (Ship to: %s)', 'tariffdoc-customs-invoice' ), $dest_name ) );
						?>
					</span>
				<?php else : ?>
					<span style="display:inline-block;padding:3px 8px;border-radius:3px;background:#f1f5f9;color:#475569;font-weight:600;font-size:11px;">
						<?php esc_html_e( 'Domestic Order', 'tariffdoc-customs-invoice' ); ?>
					</span>
				<?php endif; ?>
			</p>

			<p style="margin:6px 0 10px;padding:6px 8px;border-left:3px solid <?php echo $missing_hs > 0 ? '#d97706' : '#16a34a'; ?>;background:#f8fafc;font-size:12px;">
				<?php if ( 0 === $item_count ) : ?>
					<?php esc_html_e( 'No shippable line items on this order.', 'tariffdoc-customs-invoice' ); ?>
				<?php elseif ( 0 === $missing_hs ) : ?>
					<?php
					/* translators: %d: Number of line items */
					echo esc_html( sprintf( _n( 'All %d item has an HS tariff code.', 'All %d items have HS tariff codes.', $item_count, 'tariffdoc-customs-invoice' ), $item_count ) );
					?>
				<?php else : ?>
					<?php
					/* translators: %d: Number of items missing HS codes */
					echo esc_html( sprintf( _n( '%d item is missing an HS tariff code — add it on the product page before shipping.', '%d items are missing an HS tariff code — add them on the product pages before shipping.', $missing_hs, 'tariffdoc-customs-invoice' ), $missing_hs ) );
					?>
				<?php endif; ?>
			</p>

			<p style="display:flex;flex-direction:column;gap:6px;">
				<a class="button button-primary" style="text-align:center;" href="<?php echo esc_url( $pdf_url ); ?>">
					<?php esc_html_e( 'Download Commercial Invoice (PDF)', 'tariffdoc-customs-invoice' ); ?>
				</a>
				<a class="button" style="text-align:center;" target="_blank" rel="noopener" href="<?php echo esc_url( $html_url ); ?>">
					<?php esc_html_e( 'Print Commercial Invoice', 'tariffdoc-customs-invoice' ); ?>
				</a>
				<?php
				/**
				 * Lets add-on code print extra buttons under the invoice buttons.
				 *
				 * @param WC_Order $order Current order.
				 */
				do_action( 'tdci_order_meta_box_buttons', $order );
				?>
			</p>

			<?php if ( ! TDCI_Licensing::is_pro() ) : ?>
				<p style="margin:0 0 10px;font-size:12px;">
					<a href="<?php echo esc_url( TDCI_Licensing::get_upgrade_url() ); ?>"><?php esc_html_e( 'Upgrade to Pro for CN22 / CN23 forms, bulk PDF export and email attachments.', 'tariffdoc-customs-invoice' ); ?></a>
				</p>
			<?php endif; ?>

			<hr />

			<p>
				<label for="tdci_awb_number"><strong><?php esc_html_e( 'Air Waybill / Tracking No.', 'tariffdoc-customs-invoice' ); ?></strong></label><br />
				<input type="text" id="tdci_awb_number" name="tdci_awb_number" class="widefat" value="<?php echo esc_attr( (string) $order->get_meta( TDCI_Order_Data::META_AWB_NUMBER ) ); ?>" placeholder="e.g. 1Z999AA10123456784" />
			</p>

			<p>
				<label for="tdci_importer_tax_id"><strong><?php esc_html_e( 'Importer Tax / VAT / EORI ID', 'tariffdoc-customs-invoice' ); ?></strong></label><br />
				<input type="text" id="tdci_importer_tax_id" name="tdci_importer_tax_id" class="widefat" value="<?php echo esc_attr( (string) $order->get_meta( TDCI_Order_Data::META_IMPORTER_TAX_ID ) ); ?>" placeholder="Optional buyer tax ID" />
			</p>

			<p>
				<label for="tdci_incoterms_override"><strong><?php esc_html_e( 'Incoterms Override', 'tariffdoc-customs-invoice' ); ?></strong></label><br />
				<select id="tdci_incoterms_override" name="tdci_incoterms_override" class="widefat">
					<option value=""><?php esc_html_e( 'Use store default', 'tariffdoc-customs-invoice' ); ?></option>
					<?php $curr_incoterm = (string) $order->get_meta( TDCI_Order_Data::META_INCOTERMS ); ?>
					<?php foreach ( TDCI_Settings::get_incoterms_options() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $curr_incoterm, $code ); ?>><?php echo esc_html( $code ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label for="tdci_export_reason_override"><strong><?php esc_html_e( 'Export Reason Override', 'tariffdoc-customs-invoice' ); ?></strong></label><br />
				<select id="tdci_export_reason_override" name="tdci_export_reason_override" class="widefat">
					<option value=""><?php esc_html_e( 'Use store default', 'tariffdoc-customs-invoice' ); ?></option>
					<?php $curr_reason = (string) $order->get_meta( TDCI_Order_Data::META_EXPORT_REASON ); ?>
					<?php foreach ( TDCI_Settings::get_export_reason_options() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $curr_reason, $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
				<p style="margin:0;">
					<label for="tdci_gross_weight_kg"><strong><?php esc_html_e( 'Gross Wt (kg)', 'tariffdoc-customs-invoice' ); ?></strong></label><br />
					<input type="number" step="0.001" min="0" id="tdci_gross_weight_kg" name="tdci_gross_weight_kg" class="widefat" value="<?php echo esc_attr( (string) $order->get_meta( TDCI_Order_Data::META_GROSS_WEIGHT ) ); ?>" placeholder="<?php echo esc_attr( number_format( (float) $payload['totals']['total_gross_weight_kg'], 2 ) ); ?>" />
				</p>
				<p style="margin:0;">
					<label for="tdci_total_packages"><strong><?php esc_html_e( 'Packages', 'tariffdoc-customs-invoice' ); ?></strong></label><br />
					<input type="number" step="1" min="1" id="tdci_total_packages" name="tdci_total_packages" class="widefat" value="<?php echo esc_attr( (string) $order->get_meta( TDCI_Order_Data::META_PACKAGES_COUNT ) ); ?>" placeholder="1" />
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Save order customs overrides using WC_Order CRUD (HPOS-safe).
	 *
	 * @param int             $order_id      Order ID.
	 * @param WC_Order|object $post_or_order Order object if passed by WooCommerce.
	 */
	public static function save_order_meta_box( $order_id, $post_or_order = null ) {
		$order_id = absint( $order_id );
		if ( ! $order_id || isset( self::$saving_orders[ $order_id ] ) ) {
			return;
		}

		if ( ! isset( $_POST['tdci_order_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tdci_order_meta_nonce'] ) ), 'tdci_save_order_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		self::$saving_orders[ $order_id ] = true;

		if ( isset( $_POST['tdci_awb_number'] ) ) {
			$order->update_meta_data( TDCI_Order_Data::META_AWB_NUMBER, sanitize_text_field( wp_unslash( $_POST['tdci_awb_number'] ) ) );
		}
		if ( isset( $_POST['tdci_importer_tax_id'] ) ) {
			$order->update_meta_data( TDCI_Order_Data::META_IMPORTER_TAX_ID, sanitize_text_field( wp_unslash( $_POST['tdci_importer_tax_id'] ) ) );
		}
		if ( isset( $_POST['tdci_incoterms_override'] ) ) {
			$order->update_meta_data( TDCI_Order_Data::META_INCOTERMS, sanitize_text_field( wp_unslash( $_POST['tdci_incoterms_override'] ) ) );
		}
		if ( isset( $_POST['tdci_export_reason_override'] ) ) {
			$order->update_meta_data( TDCI_Order_Data::META_EXPORT_REASON, sanitize_text_field( wp_unslash( $_POST['tdci_export_reason_override'] ) ) );
		}
		if ( isset( $_POST['tdci_gross_weight_kg'] ) ) {
			$raw_wt = trim( sanitize_text_field( wp_unslash( $_POST['tdci_gross_weight_kg'] ) ) );
			$order->update_meta_data( TDCI_Order_Data::META_GROSS_WEIGHT, '' === $raw_wt ? '' : (string) max( 0.0, (float) $raw_wt ) );
		}
		if ( isset( $_POST['tdci_total_packages'] ) ) {
			$raw_pkg = trim( sanitize_text_field( wp_unslash( $_POST['tdci_total_packages'] ) ) );
			$order->update_meta_data( TDCI_Order_Data::META_PACKAGES_COUNT, '' === $raw_pkg ? '' : (string) max( 1, absint( $raw_pkg ) ) );
		}

		$order->save();
		unset( self::$saving_orders[ $order_id ] );
	}

	/**
	 * Add quick PDF action button in the WooCommerce Orders table Actions column.
	 *
	 * @param array    $actions Existing row actions.
	 * @param WC_Order $order   Current row order.
	 * @return array
	 */
	public static function add_order_row_action( $actions, $order ) {
		if ( ! $order instanceof WC_Order || ! current_user_can( 'manage_woocommerce' ) ) {
			return $actions;
		}

		if ( ! TDCI_Order_Data::should_generate_for_order( $order ) ) {
			return $actions;
		}

		$actions['tdci_commercial_invoice'] = array(
			'url'    => self::build_action_url( 'tdci_download_pdf', $order->get_id() ),
			'name'   => __( 'Download Commercial Invoice (PDF)', 'tariffdoc-customs-invoice' ),
			'action' => 'tdci-invoice-pdf',
		);

		return $actions;
	}

	/**
	 * Enqueue icon styling for the WooCommerce Orders row action button via WordPress's style API.
	 */
	public static function enqueue_admin_styles() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( false === strpos( (string) $screen->id, 'shop_order' ) && false === strpos( (string) $screen->id, 'wc-orders' ) ) ) {
			return;
		}

		wp_register_style( 'tdci-admin-orders', false, array(), TDCI_VERSION );
		wp_enqueue_style( 'tdci-admin-orders' );
		wp_add_inline_style(
			'tdci-admin-orders',
			'.wc-action-button-tdci-invoice-pdf::after { font-family: dashicons !important; content: "\f497" !important; }'
		);
	}

	/**
	 * Stream a single-order Commercial Invoice PDF download.
	 */
	public static function handle_download_pdf() {
		$order = self::verify_order_action_request( 'tdci_download_pdf' );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found or permission denied.', 'tariffdoc-customs-invoice' ), 403 );
		}

		$payload    = TDCI_Order_Data::build_invoice_payload( $order );
		$pdf_binary = TDCI_PDF_Generator::generate_pdf_binary( array( $payload ) );
		$filename   = sprintf( 'commercial-invoice-%s.pdf', $order->get_order_number() );

		TDCI_PDF_Generator::stream_download( $pdf_binary, $filename );
	}

	/**
	 * Render the print-ready Commercial Invoice HTML view (add-ons can add more formats).
	 */
	public static function handle_print_html() {
		$order = self::verify_order_action_request( 'tdci_print_html' );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found or permission denied.', 'tariffdoc-customs-invoice' ), 403 );
		}

		$format  = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'invoice'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$payload = TDCI_Order_Data::build_invoice_payload( $order );

		if ( 'invoice' !== $format ) {
			/**
			 * Lets add-on code render other print formats (for example CN22 / CN23).
			 * Handlers print the page and stop the request. Unknown formats fall through to the invoice.
			 *
			 * @param string                $format  Requested format slug.
			 * @param WC_Order              $order   Order being printed.
			 * @param array<string, mixed>  $payload Normalized invoice payload.
			 */
			do_action( 'tdci_print_html_format', $format, $order, $payload );
		}

		/**
		 * Optional link shown on the invoice print view to switch to another label format.
		 *
		 * @param string   $url   Link URL (empty hides the button).
		 * @param WC_Order $order Order being printed.
		 */
		$cn22_url = (string) apply_filters( 'tdci_cn22_url', '', $order );

		echo TDCI_HTML_Renderer::render_commercial_invoice( $payload, $cn22_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Build a nonce-protected admin-post URL for order actions.
	 *
	 * @param string               $action     admin-post action name.
	 * @param int                  $order_id   Order ID.
	 * @param array<string, mixed> $extra_args Optional query args.
	 * @return string
	 */
	public static function build_action_url( $action, $order_id, array $extra_args = array() ) {
		$args = array_merge(
			array(
				'action'   => $action,
				'order_id' => absint( $order_id ),
			),
			$extra_args
		);

		$url = add_query_arg( $args, admin_url( 'admin-post.php' ) );
		return wp_nonce_url( $url, $action . '_' . absint( $order_id ) );
	}

	/**
	 * Verify capability, nonce, and order existence for admin-post handlers.
	 *
	 * @param string $action Expected admin-post action.
	 * @return WC_Order|false
	 */
	private static function verify_order_action_request( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $order_id ) {
			return false;
		}

		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), $action . '_' . $order_id ) ) {
			return false;
		}

		return wc_get_order( $order_id );
	}
}
