=== Beziworld - Checkout Fields for WooCommerce ===
Contributors: beziworld
Tags: woocommerce, checkout fields, checkout editor, conditional fields, nip
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Edit, reorder and add WooCommerce checkout fields in the classic and block checkout, with conditions, validation, fees and secure file uploads.

== Description ==

Beziworld - Checkout Fields lets you shape the WooCommerce checkout without code: change, reorder, hide and add fields, create your own sections, show fields only when they are needed, validate what customers type and charge a fee for extra services. Every feature is free. There is no paid version, no licence key and no locked option.

= A visual editor =

* Billing, shipping and order (additional information) fields, plus any number of custom sections.
* Drag and drop ordering, with Move up and Move down buttons for keyboard users.
* Change the label, placeholder, default value, description, width (full, left half, right half), CSS class and the required flag.
* Hide WooCommerce fields or switch them back on. Hiding the country keeps the store country as a hidden value, so taxes and shipping zones keep working.
* Fields added by other plugins (for example the NIP field of Beziworld GUS REGON or the invoice fields of Beziworld Invoices) are detected and listed. They are never removed; you can move, relabel or hide them.
* Restore the defaults of one section or of everything, and undo the last save.

= 19 field types =

Text, paragraph text, number, e-mail, phone, URL, select, multi-select, radio buttons, checkbox, multi-checkbox, date, time, colour, file upload, consent checkbox with a link, hidden value, heading and information text.

= Validation =

* Built in: e-mail, phone, postcode of the selected country, digits only, letters only.
* Polish identifiers with checksums: NIP, PESEL (with the birth date) and REGON (9 and 14 digits).
* EU VAT number formats of all member states and Northern Ireland, with the NIP checksum for Polish numbers.
* Custom regular expression, minimum and maximum length, number and date limits (also relative, for example "from tomorrow").
* Your own error message for every field.
* Values are checked while the customer types and again on the server; the server check cannot be bypassed.

= Conditional logic =

Show, hide or require a field depending on:

* the value of another field (is, is not, one of, empty, contains, checked, at least, at most),
* products or product categories in the cart,
* the cart total,
* the shipping method (any method of a type, or one method of one zone),
* the payment method,
* the billing or shipping country,
* the user role, including guests.

Rules can be combined with "all" or "any". The fields react immediately in the browser; the server applies the same rules when the order is placed, so a hidden field is never required and never stored.

= Fees =

* A fixed amount or a percentage of the cart subtotal when a field is filled or ticked (for example "Express handling").
* A price for every option of a select, radio, multi-select or multi-checkbox field (for example "Gift wrap +12.50").
* Negative amounts give discounts. Fees can be taxable with the tax class of your choice.
* In the checkout block the fees follow the customer's choices through the Store API, and the plugin recomputes them from the submitted values when the order is placed.

= Secure file uploads =

* Files are stored in a private directory with a random name, protected by deny rules for Apache and IIS, under random names with a .dat extension, and encrypted at rest, so a server that ignores the deny rules (for example Nginx) only exposes unreadable data.
* ZIP archives and DOCX, XLSX and ODT documents are inspected entry by entry: programs, scripts, office macros and nested archives are rejected. Word documents with macros are rejected too.
* The file type is checked from the content, not from the name; scripts, HTML and SVG are never accepted.
* Size limit and allowed types per field; temporary uploads of unfinished orders are deleted automatically.
* Files are downloaded only through signed links that expire, or by users who may edit orders. The store e-mail can contain the link.

= Classic checkout and checkout block =

The classic (shortcode) checkout uses every feature. For the checkout block the plugin uses the WooCommerce Additional Checkout Fields API (WooCommerce 8.9 and later), so the fields are rendered, validated and stored by WooCommerce itself. See "Checkout block parity" in the FAQ for the honest list of differences.

= Where the values appear =

* The order screen: billing and shipping fields in the editable address panels, all other fields and files in the "Checkout fields" box. Works with HPOS and with the posts storage.
* Order e-mails (HTML and plain text), the thank you page and My Account > Orders.
* My Account: custom address fields in the address forms, and fields marked "Remember for the customer" in Account details. They also prefill the next checkout.
* The REST API (`bwcf_fields` in `/wc/v3/orders`, also writable), WP-CLI (`wp bwcf order-fields`) and the PHP functions `bwcf_get_order_fields()` and `bwcf_get_order_field()` for invoices and exports.
* Values are stored as order meta with a leading underscore (`_billing_nip`), the same names Flexible Checkout Fields uses, so invoice and export plugins that read these keys keep working after a switch.

= Built to never break the checkout =

* The configuration is validated on every save and on every load. A damaged option or an error inside a filter falls back to the WooCommerce core fields and is reported on the Diagnostics tab.
* Safe mode switches every change off with one click, or with `define( 'BWCF_SAFE_MODE', true );` in wp-config.php.

= For developers =

* JSON import and export, a REST API for the configuration (`/wp-json/bwcf/v1/config`), WP-CLI commands (`wp bwcf list|export|import|validate|reset|order-fields`).
* Filters and actions at every decision point: `bwcf/field_types`, `bwcf/validation_rules`, `bwcf/validate/{rule}`, `bwcf/condition_types`, `bwcf/condition/{type}`, `bwcf/form_field`, `bwcf/block_field`, `bwcf/fee`, `bwcf/order_fields`, `bwcf/config`, `bwcf/capability` and more.
* Every front-end and e-mail output is a template that can be copied to the theme (`yourtheme/beziworld-checkout-fields-for-woocommerce/`).
* Labels are registered with WPML and Polylang string translation.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. Open WooCommerce > Checkout Fields, choose a section and edit the fields. Save the changes.
4. Open the checkout in another tab to see the result.

== Frequently Asked Questions ==

= Does it work with the checkout block? =

Yes. The fields are registered with the WooCommerce Additional Checkout Fields API. The Diagnostics tab lists, field by field, what works differently in the block.

= Checkout block parity =

What the WooCommerce API cannot do, and how the plugin handles it:

* Address fields: WooCommerce shows a custom address field in both the billing and the shipping address form and stores it per address. A field you add only to the billing section therefore also appears in the shipping form of the block. Choose "Contact information" or "Order area" as its place in the block if you want it once.
* Headings and information texts have no place in the checkout block and are shown in the classic checkout only.
* Radio buttons are shown as a select list. Paragraph text is a single line input.
* Number, e-mail, phone, URL, time, colour, multi-select, multi-checkbox and file fields are registered as text fields and turned into the right control in the browser. Without JavaScript they stay text fields; the server still validates them.
* Conditions are shown live through WooCommerce schema rules (WooCommerce 9.9 and later). Comparisons of numbers in other fields, and all conditions on older WooCommerce versions, are applied when the order is placed instead.
* Conditions on WooCommerce core fields (for example hiding the company field) apply to the classic checkout. Core field labels, the required flag, the order and hiding work in both checkouts.
* The consent checkbox gets its link added in the browser, because block labels are plain text.

= Where are the values stored? =

As order meta named after the field with a leading underscore, for example `_billing_nip` or `_gift_message`, through the WooCommerce CRUD API. Billing and shipping fields are also stored in the customer address by WooCommerce. Files are stored in the private directory; the order keeps the file name and a record of the stored file.

= I used Flexible Checkout Fields. Can I switch? =

Yes. Use the same field names in the editor (for example `billing_nip`); the values of old orders are read from the same meta keys. Deactivate the other field editor first: two editors changing the same fields conflict.

= Does it work with Beziworld GUS REGON and Beziworld Invoices? =

Yes. Their fields are detected as fields of another plugin and left in place; you can reorder them. If you add your own NIP field, use a different name than the one the other plugin uses.

= Something broke the checkout. What now? =

Switch on safe mode on the Settings tab (or add `define( 'BWCF_SAFE_MODE', true );` to wp-config.php). The checkout then uses the WooCommerce core fields only, and your configuration stays for later. The Diagnostics tab shows the last errors.

= Are uploaded files public? =

No. They are stored outside the media library in a protected directory with random names and are available only through signed, expiring links or to users who may edit orders.

= Is the plugin translated? =

The plugin is fully translatable and includes a complete Polish translation.

== Privacy ==

The plugin stores the answers customers give in the configured checkout fields with the order and, for fields marked "Remember for the customer", in the customer account. Uploaded files are stored on your server in a private directory. Nothing is sent to external services. The values are included in the WordPress personal data export and erasure tools. A suggested text for your privacy policy is added to Settings > Privacy.

== Screenshots ==

1. The field editor: sections, drag and drop ordering, WooCommerce fields, fields of other plugins and your own fields.
2. Conditional logic: show the VAT number only for invoices and outside the US and the UK.
3. A radio field with a price for every option, added to the cart as a fee.
4. The classic checkout with a custom section, choice fields, date and time, file upload and a consent link.
5. Settings: classic and block checkout, files, fees, safe mode and data removal.
6. Diagnostics: the store setup and the honest list of checkout block differences.
7. The checkout block with the same fields, registered through the WooCommerce Additional Checkout Fields API.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
