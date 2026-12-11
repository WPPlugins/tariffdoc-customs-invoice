=== TariffDoc: Commercial Invoice & HS Code PDF for WooCommerce ===
Contributors: firstomega, freemius
Tags: woocommerce, commercial invoice, customs invoice, hs code, cn22
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.4
WC tested up to: 9.6
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customs commercial invoice PDFs with HS tariff codes, country of origin, EORI/IOSS and Incoterms for international WooCommerce orders.

== Description ==

When your WooCommerce store ships across borders, carriers and customs brokers ask for a Commercial Invoice that lists each item's HS tariff code, country of origin, unit weight, and declared value. TariffDoc adds these customs fields to your products and generates carrier-ready Commercial Invoice PDFs with a signed exporter declaration.

This plugin works alongside your existing domestic receipt plugin. By default, it stays inactive on domestic orders and generates customs documents only when the shipping country differs from your store base country.

= Free features =

* Generate PDF 1.4 Commercial Invoices directly in PHP on your own store host with no third-party API accounts.
* Add HS Tariff Code, Country of Origin, and Customs Description inputs under Product Data > Shipping.
* Store your legal company name, Tax ID / EIN / VAT, UK/EU EORI, EU IOSS, contact phone, default Incoterms (DAP, DDP, EXW, FCA, CPT), and export reason.
* Declare full compatibility with WooCommerce High-Performance Order Storage (HPOS) and Cart/Checkout Blocks.
* Check HS code readiness on every order screen and override Air Waybill / tracking numbers, Importer Tax ID, gross weight, or package counts.
* Print either 1 copy or a 3-copy carrier set (Original for Customs, Carrier Copy, Consignee / Importer Copy).

= Pro features (paid upgrade) =

* Set a default HS Tariff Code, Country of Origin, and Customs Description on any Product Category so similar SKUs inherit them automatically.
* Override HS codes and countries of origin on individual product variations.
* Select multiple international orders in WooCommerce > Orders and download one combined multi-page Commercial Invoice PDF.
* Attach the Commercial Invoice PDF to New Order, Processing Order, or Completed Order emails for international shipments.
* Stamp an uploaded transparent PNG or JPEG signature inside the exporter declaration box.
* Print 4x6 inch (A6) CN22 / CN23 postal customs declaration labels for USPS, Royal Mail, Canada Post, and national postal services.

= Four-level customs lookup order =

When generating an invoice for an order line item, the plugin resolves each item's HS Tariff Code and Country of Origin in this order:

1. Product variation override (Pro)
2. Parent or simple product customs fields
3. Product category default (Pro)
4. Store-wide fallback settings under WooCommerce > Settings > Shipping > Customs Invoice

== Installation ==

1. Upload `tariffdoc-customs-invoice.zip` under **Plugins > Add New > Upload Plugin**, or extract it into `/wp-content/plugins/tariffdoc-customs-invoice/`.
2. Activate the plugin in **Plugins > Installed Plugins**.
3. Go to **WooCommerce > Settings > Shipping > Customs Invoice** (or **WooCommerce > Customs Invoice** in the sidebar).
4. Enter your Exporter Company Name, Tax ID, EORI / IOSS numbers, contact phone, and default Country of Origin.
5. Add HS Tariff Codes to your products under **Product Data > Shipping** (or to product categories if Pro is active).
6. Open any international order and click **Download Commercial Invoice (PDF)**.

== Frequently Asked Questions ==

= Can I keep using my existing domestic invoice plugin? =

Yes. This plugin does not alter your customer tax receipts. When **International Orders Only** is checked in settings, customs actions appear only for cross-border shipments.

= Does it require Composer or external PDF APIs? =

No. The plugin includes a self-contained pure-PHP PDF 1.4 generator and print-ready HTML templates, so your order and invoice PDFs are generated locally on your server without external PDF APIs. For optional licensing and update telemetry, see "Does the plugin send any data to a third party?" below.

= Is it compatible with WooCommerce High-Performance Order Storage (HPOS)? =

Yes. It declares `custom_order_tables` and `cart_checkout_blocks` compatibility and reads all order metadata through `WC_Order` methods.

= How do I get the Pro features? =

Open **WooCommerce > Settings > Shipping > Customs Invoice** and click **See Pro plans**. After checkout you can download the Pro version of the plugin and activate it with your license key.

= Does the plugin send any data to a third party? =

Only if you choose to. The plugin includes the Freemius SDK, which handles licensing and Pro updates. Nothing is shared until you opt in on the Freemius screen, and you can skip it. See the "Third-party service" section below.

== Screenshots ==

1. Order edit sidebar box showing international shipment status, HS code check, per-order overrides, and PDF/print buttons.
2. Carrier-compliant 3-copy Commercial Invoice PDF with HS tariff codes, origin, net/gross weight, and signed exporter declaration.
3. WooCommerce > Settings > Shipping > Customs Invoice exporter profile and defaults.
4. 4x6 inch CN22 / CN23 postal customs declaration label.

== Third-party service ==

This plugin uses [Freemius](https://freemius.com) to manage licensing and Pro updates. If you opt in, Freemius receives basic site details (site URL, WordPress and plugin versions, and your WordPress admin name and email) so it can provide license activation, updates and optional usage tracking. If you skip the opt-in, no data is sent. Freemius [Terms of Service](https://freemius.com/terms/) and [Privacy Policy](https://freemius.com/privacy/) apply.

== Changelog ==

= 1.0.0 =
* Initial release with HPOS compatibility, 4-level HS code fallback resolver, pure-PHP PDF 1.4 Commercial Invoice generator, CN22/CN23 HTML print view, bulk order export, and email attachment support.
