<?php
/**
 * Removes only ephemeral technical state owned exclusively by Free.
 *
 * Documents, numbering, order metadata and user settings are
 * intentionally preserved to avoid accidental loss of business records.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$dacar_fb_technical_options = [
    'dacar_fb_local_storage_migration_version',
    'dacar_fb_order_meta_migration_version',
    'dacar_fb_order_meta_migration_state_v1',
    'dacar_fb_order_meta_migration_lock_v1',
];

foreach ($dacar_fb_technical_options as $dacar_fb_option_name) {
    delete_option($dacar_fb_option_name);
}

wp_clear_scheduled_hook('dacar_fb_retry_invoice_generation');
wp_clear_scheduled_hook('fb_retry_invoice_generation');
wp_clear_scheduled_hook('dacar_fb_order_meta_migration_batch');
