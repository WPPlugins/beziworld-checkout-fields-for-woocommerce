# Beziworld - Checkout Fields: developer notes

## Reading values

```php
// All configured values of an order (key, label, value, display, section, type, file).
$fields = bwcf_get_order_fields( $order_id );
// Only the values marked for e-mails.
$fields = bwcf_get_order_fields( $order, 'emails' );
// One value; true returns option labels instead of option values.
$nip = bwcf_get_order_field( $order, 'billing_nip' );
$wrap = bwcf_get_order_field( $order, 'order_wrap', true );
// Polish identifiers and EU VAT numbers.
bwcf_validate_identifier( 'nip', '1234563218' );
```

Values are order meta named `_` + field name (for example `_billing_nip`), written with the WooCommerce CRUD API, so they
work with HPOS and with the posts storage. Multi-value fields store option values joined with `, `. Files keep their
original name in `_<field>` and a record in `_bwcf_file_<field>`.

REST: `GET /wp-json/wc/v3/orders/<id>` returns `bwcf_fields`; sending `"bwcf_fields": { "order_wrap": "gift" }` in an
order update stores validated values. The configuration is available at `/wp-json/bwcf/v1/config` (GET, PUT),
`/config/reset`, `/config/undo`, `/export`, `/import`, `/settings` and `/lookup`.

WP-CLI: `wp bwcf list`, `wp bwcf export`, `wp bwcf import <file>`, `wp bwcf validate <file>`, `wp bwcf reset --yes`,
`wp bwcf order-fields <order>`.

## Extension points

| Hook | Type | Purpose |
|---|---|---|
| `bwcf/loaded` | action | The container is ready (`bwcf()`). |
| `bwcf/service/{name}` | filter | Replace a service (config, builder, evaluator, classic, blocks, fees, uploads, orders, account). |
| `bwcf/capability` | filter | Capability for the editor and the REST API (default `manage_woocommerce`). |
| `bwcf/config`, `bwcf/pre_save_config`, `bwcf/config_saved` | filter, filter, action | Read, change or react to the configuration. |
| `bwcf/sanitize_field` | filter | Sanitise extra properties of a field. |
| `bwcf/field_types` | filter | Add field types (render them with `woocommerce_form_field_{wc_type}`). |
| `bwcf/validation_rules`, `bwcf/validate/{rule}`, `bwcf/validate_field` | filters | Add validation rules or change results. |
| `bwcf/condition_types`, `bwcf/condition/{type}`, `bwcf/condition_state` | filters | Add condition types or change the evaluated state. |
| `bwcf/form_field` | filter | WooCommerce form field built for a configured field (classic checkout). |
| `bwcf/block_field`, `bwcf/blocks_active` | filters | Options passed to `woocommerce_register_additional_checkout_field()`; whether the block integration is used. |
| `bwcf/fee` | filter | Change or skip a fee. |
| `bwcf/file_types`, `bwcf/check_file`, `bwcf/upload_rate_limit`, `bwcf/file_uploaded` | filters, action | File upload rules. |
| `bwcf/order_fields`, `bwcf/order_fields_saved`, `bwcf/display_value` | filters, action | Values shown on orders, e-mails, REST and exports. |
| `bwcf/translate` | filter | Translate texts entered in the editor (WPML and Polylang are supported out of the box). |
| `bwcf/section_positions` | filter | Positions of custom sections in the classic checkout. |
| `bwcf/script_fields`, `bwcf/admin_script_data` | filters | Data passed to the scripts. |
| `bwcf/admin_tabs`, `bwcf/admin/after_tab`, `bwcf/diagnostics`, `bwcf/setting` | filters, action | Admin screen. |
| `bwcf/template_path`, `bwcf/locate_template`, `bwcf/before_template`, `bwcf/after_template` | filters, actions | Templates. |

## Templates

Copy a file from `templates/` to `yourtheme/beziworld-checkout-fields-for-woocommerce/` and edit the copy:
`checkout/section.php`, `order/fields.php`, `emails/fields.php`, `emails/plain/fields.php`, `admin/order-fields.php`
and the admin tabs.

## Safe mode

`define( 'BWCF_SAFE_MODE', true );` in wp-config.php switches every checkout change off without touching the stored
configuration.
