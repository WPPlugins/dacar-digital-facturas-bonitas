=== Facturas Bonitas – PDF Invoices for WooCommerce ===
Contributors: gabydacar
Tags: woocommerce, pdf invoices, invoicing, receipts, invoice templates
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

PDF invoices and order receipts for WooCommerce. Add your logo and colours with 4 cloud templates and 10 free cloud PDFs per store each month.

== Description ==

Give customers a PDF that looks like it came from your store. Choose one of four Bonitas cloud designs, add your logo and brand colours, and preview the result before sending it. Each connected store gets 10 free final PDFs per month, with no credit card required. Previews don’t use your monthly allowance.

Prefer to keep PDF generation in WordPress? The built-in Minimal template works locally without a DACAR Digital account. Stores based in Spain can issue simplified invoices or non-fiscal courtesy receipts. Stores based elsewhere can issue non-fiscal courtesy receipts.

= Generate PDFs in WordPress =

* Set up your issuer details and preview the Minimal template.
* Generate PDFs through the usual WooCommerce order workflow.
* Use a text logo and an optional text watermark. Minimal includes layouts for VAT-style and US sales-tax presentation.
* Use the PDF lookup to view, download or print an existing document by document number or WooCommerce order ID. When applicable, customers can receive the PDF with their WooCommerce email or access it from My Account.
* Generate and store local PDFs in your WordPress installation. This works without a DACAR Digital account and uses no cloud renders.

The local Minimal layout supports up to ten product lines. WooCommerce supplies the products, prices, discounts, shipping and taxes. Facturas Bonitas uses the saved order amounts in the PDF.

= Personalise your PDFs with Bonitas cloud =

Connect a free DACAR Digital account to save your design. Choose fonts, a watermark, a footer and a background to go with your logo and colours. DACAR Digital’s servers generate the cloud PDFs.

Generating a final cloud PDF uses one render. Downloading an existing PDF uses none. The free allowance renews on the first day of each calendar month at 00:00 UTC. Unused free renders expire at renewal. You can buy additional render packs from your DACAR Digital account.

Billing is a separate add-on for additional invoicing and document management features.

= Languages =

The interface follows your WordPress language settings. The plugin includes Spanish (Spain and eight Latin American variants), English (US and UK), French, German, Italian and Portuguese (Portugal and Brazil). Documents use the currency from the WooCommerce order.

== Installation ==

1. Install and activate WooCommerce and Facturas Bonitas.
2. Open **Facturas Bonitas** in the WordPress administration menu. In the **Welcome** tab, choose **Configure my invoice** to set up local PDF generation.
3. Complete your issuer details, check the document type and use the local preview.
4. To use Bonitas cloud, choose **Connect Bonitas for free**. Sign in to your DACAR Digital account or create one and confirm your email. Complete the connection for the store that started the request.

Requires WordPress 6.0 or later, an active WooCommerce installation and PHP 7.4 or later with DOM and mbstring.

== Frequently Asked Questions ==

= Can I use Facturas Bonitas without an account? =

Yes. Use Minimal to generate PDFs within WordPress. An account is required only to connect the optional Bonitas cloud service.

= Which document can my store issue? =

The store’s WooCommerce base country determines the options for new documents. Stores based in Spain can use simplified invoices or non-fiscal courtesy receipts. Stores based elsewhere use non-fiscal courtesy receipts for new documents. If you update from a version that allowed invoices outside Spain, this change applies to new documents. You can still look up and retrieve existing PDFs. Check the document and tax details required for your activity before issuing a fiscal document.

= What is a courtesy receipt? =

A courtesy receipt summarises a WooCommerce order and is labelled as a non-fiscal document. Use it when you want to share a record of the order without issuing a fiscal invoice.

= How do I retrieve an existing PDF? =

Open the PDF lookup in Facturas Bonitas and enter the document number or WooCommerce order ID. Choose the document type when the order has more than one document. You can view, download or print the original PDF when it is available. The lookup works with the base plugin.

= What happens when I reach the free cloud allowance? =

When your balance reaches zero, you can still preview cloud designs and download PDFs already stored on your site. Previews have their own technical limits. To generate a new PDF locally, choose Minimal in the invoice settings. Minimal PDFs do not use renders. The free allowance renews at the start of the next calendar month in UTC.

= What happens if my store loses its connection? =

Minimal works without a connection when your store uses local numbering. If your store has transferred numbering to DACAR Digital, new documents require the numbering service, even when you select Minimal for the PDF. Reconnect before issuing new documents in a transferred series. PDFs already stored on your site remain available.

== External Services ==

Bonitas cloud is provided by DACAR Digital. Its servers associate your store with your account, store cloud design settings and assets, generate PDF previews and final documents, and manage the render allowance. Connecting is optional and requires your authorisation.

* **Connecting a store.** DACAR Digital processes your account details, store URL and technical installation identifiers to authenticate the account and link the store. A new account requires email confirmation.
* **Working on a cloud design.** The service receives the selected visual settings and assets, such as a logo, watermark or background image, to save the design and render previews.
* **Generating a final PDF.** The service receives the document data needed for generation, including issuer information, order lines, amounts and taxes, and billing or recipient details when used in the document. The plugin also uses the connection to check service access and render availability and to retrieve cloud PDFs.
* **Using Minimal locally.** WordPress generates and stores the PDF. A store with local numbering can generate it without contacting DACAR Digital.
* **Using DACAR Digital for numbering.** If the store has transferred its numbering, the service receives the issuer, order and document data needed to assign and verify the number. WordPress still generates the Minimal PDF on the store.
* **Disconnecting or uninstalling.** A confirmed disconnection removes local connection credentials. Uninstalling retains documents, numbering, settings and connection data for reinstallation.

[Bonitas cloud registration](https://dacardigital.com/bonitas-gratis/), [DACAR Digital terms](https://dacardigital.com/condiciones-generales-contratacion/) and [privacy policy](https://dacardigital.com/politica-privacidad/).

== Screenshots ==

1. Facturas Bonitas settings in WordPress, with sample issuer details.
2. A simplified invoice for a store based in Spain, generated with the local Minimal template.
3. A courtesy receipt with US-style amounts and a visible non-fiscal notice, generated with the local Minimal template.

== Changelog ==

= 0.5.0 =
* Add the optional Bonitas cloud connection, four cloud templates and 10 free final renders per connected store each month.
* Add a Welcome tab with separate entry points for Minimal and Bonitas cloud.
* Improve lookup of previously issued PDFs by document number or WooCommerce order ID.
* Limit new fiscal documents to stores based in Spain. Stores based elsewhere can issue non-fiscal courtesy receipts.
* Prepare compatibility with the separate Billing add-on.

= 0.4.1 =
* Add Spanish variants for Argentina, Mexico, Uruguay, Peru, Colombia, Chile, Puerto Rico and Ecuador to the interface and document labels, alongside the eight existing locales.
* Allow invoice or non-fiscal courtesy receipt selection for stores in every WooCommerce country; retain simplified invoices in Spain and use a generic invoice title elsewhere.
* Include the billing name, company and both address lines supplied to WooCommerce without introducing new required fields.
* Add guidance to review invoice content and taxes with a tax adviser; technical availability does not certify compliance in every country.
* Preserve existing PDFs, numbering and document identities; existing stores outside Spain retain courtesy receipts until the user selects invoice.

= 0.4.0 =
* Add eight supported locales for the Free interface and document labels, including regional English and Portuguese variants.
* Limit simplified invoicing to stores based in Spain and provide non-fiscal courtesy documents for stores elsewhere.
* Add the Minimal US sales-tax layout alongside the VAT-style layout, using saved WooCommerce amounts and taxes.
* Improve the ten-product layout, single-line main descriptions and courtesy notice placement.
* Fix the PDF attachment on the first completed-order email and improve shipping, discount and footer presentation.
* Preserve existing PDFs and document identities while improving the public description and adding real Free screenshots.

= 0.3.9 =
* Improve the public description, installation guidance, privacy explanation, and FAQ without changing the Free document workflow.

= 0.3.8 =
* Prepare cooperative runtime ownership for an optional compatible edition while keeping the Free plugin active.
* Add contextual links in the Templates and Bonitas settings to learn about available editions.
* Improve PDF pagination for product names and descriptions without leaving a page containing only the footer.
* Preserve existing courtesy documents when an ordinary generation event is repeated.
* Use one canonical WooCommerce fiscal reader for the saved net bases and tax amounts.

= 0.3.7 =
* Align the Free design controls with the features actually delivered by the plugin.
* Improve PHP 8.4 compatibility and load PDF dependencies only when a PDF is generated.
* Load administrative preview and print-window assets through the WordPress APIs.
* Strengthen settings sanitization and remove inactive legacy assets.
* Clarify that DCFR courtesy outputs are non-fiscal purchase receipts and standardize PDF dates as day/month/year.

= 0.3.6 =
* Limit the distributed product to the local Free document and design features.
* Align the plugin description, privacy guidance, settings, and translations with the Free runtime.
* Preserve local FSFR and DCFR generation, preview, download, print, email attachment, and My Account access.

= 0.3.5 =
* Adopt the DACAR Digital identity and WordPress.org translation domain.
* Improve WordPress.org compatibility and local PDF administration.

== Upgrade Notice ==

= 0.5.0 =
Adds optional Bonitas cloud. Stores outside Spain issue courtesy receipts for new orders. Existing PDFs remain available.

= 0.4.1 =
Adds eight Spanish variants, fuller WooCommerce billing details and invoice/courtesy choice in every country. Review local requirements. Existing PDFs are preserved.
