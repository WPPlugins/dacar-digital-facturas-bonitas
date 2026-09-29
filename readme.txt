=== DACAR Digital Facturas Bonitas ===
Contributors: gabydacar
Tags: woocommerce, invoice, pdf, invoicing, documents
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.3.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Simplified invoices and courtesy PDF documents for WooCommerce, generated and stored locally in your store.

== Description ==

= Your documents are part of the purchase experience =

Your store looks after every detail of a purchase. The documents customers receive are also part of that experience. DACAR Digital Facturas Bonitas turns WooCommerce orders into simplified invoices and courtesy PDF documents that are generated and stored locally in WordPress.

WooCommerce remains the source of customers, products, amounts, and taxes. Facturas Bonitas uses that information to compose the document; it does not recalculate or invent order data.

= Useful documents inside your store =

* Generate simplified invoices from WooCommerce orders.
* Optionally enable a separate line of non-fiscal courtesy documents that do not replace an invoice.
* Use an included local template with a text logo, left or centre alignment, two included backgrounds, and an optional text watermark.
* Check the result in a preview, then view, download, or print the PDF.
* Attach the document to the applicable WooCommerce email.
* Give customers access from My Account and authorised administrators access through a document list.

= Local generation and privacy =

PDFs and their references are generated and kept locally with the order in your WordPress installation. The Free edition does not send orders or their documents to DACAR Digital to create the PDF.

Personal data used by the plugin belongs to the WooCommerce order and follows WooCommerce privacy and retention tools. Facturas Bonitas adds suggested privacy-policy text for the store owner to review and adapt; it does not publish or change the site's policy automatically.

= WooCommerce and tax responsibility =

Facturas Bonitas represents the data supplied by WooCommerce. The store owner must review the configuration, the accuracy of that data, and the tax and legal obligations that apply in the store's jurisdiction. Installing the plugin does not by itself guarantee compliance.

== Requirements ==

* WordPress 6.0 or later.
* An active, compatible version of WooCommerce.
* PHP 7.4 or later with the DOM and mbstring extensions.

== Installation ==

1. Install and activate WooCommerce.
2. Install Facturas Bonitas from WordPress, or upload its ZIP from Plugins > Add New Plugin.
3. Activate Facturas Bonitas.
4. Open Facturas Bonitas in the administration menu.
5. Complete the issuer details and review the document and design settings available in Free.

== Usage ==

1. Enter the issuer information under General settings.
2. Review the fixed simplified-invoice line.
3. Optionally enable the non-fiscal courtesy-document line.
4. Configure the available visual settings and check the preview.
5. Complete a WooCommerce order to create the applicable local PDF.
6. View, download, or print the document from Facturas Bonitas or My Account.

== Frequently Asked Questions ==

= What is the difference between a simplified invoice and a courtesy document? =

The simplified invoice is the main document line in Free. The courtesy document is optional and non-fiscal: it can serve as a purchase receipt, but it does not replace an invoice.

= Does Facturas Bonitas change order amounts or taxes? =

No. It reads the lines, amounts, and taxes calculated by WooCommerce and represents them in the document.

= Where are PDFs stored? =

PDFs and their references are stored locally and linked to the corresponding WooCommerce order.

= Is order data sent to DACAR Digital? =

Not to generate Free documents. The PDF is created locally in the WordPress installation.

= How can a document be viewed, downloaded, or printed? =

Authorised users can access documents from the Facturas Bonitas list. When applicable, customers can also find their document in My Account. The viewer opens the PDF, and the file can be downloaded or printed.

= What happens when the plugin is uninstalled? =

Technical tasks are cleared. Documents, numbering, order references, and settings are retained to prevent accidental loss of business records.

= Does installing the plugin guarantee tax compliance? =

No. The validity of a document depends on its data, configuration, and the obligations that apply to the store in its jurisdiction.

== Changelog ==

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
