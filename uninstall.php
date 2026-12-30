<?php
/**
 * Conservative removal: business records, connection identity and pending
 * obligations remain available for reinstallation. No remote cancellation.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }
$dacar_fb_clear_base_events = static function () {
    foreach ([
        'dacar_fb_entitlement_refresh_event', 'fb_entitlement_refresh_event',
        'dacar_fb_retry_invoice_generation', 'fb_retry_invoice_generation',
        'dacar_fb_finalize_remote_document', 'dacar_fb_order_meta_migration_batch',
        'dacar_fb_resume_cloud_documents',
    ] as $hook) {
        // All argument variants; wp_clear_scheduled_hook($hook) only clears [].
        wp_unschedule_hook($hook);
    }
    foreach ([
        'dacar_fb_cloud_recovery_signal', 'dacar_fb_cloud_recovery_progress_v1',
        'dacar_fb_cloud_recovery_wait_connection', 'dacar_fb_cloud_recovery_wait_courtesy',
        'dacar_fb_cloud_recovery_wait_invoices', 'dacar_fb_document_finalize_lock_0',
    ] as $option) {
        delete_option($option);
    }
};
if (is_multisite()) {
    delete_site_option('dacar_fb_cloud_recovery_network_signal');
    $dacar_fb_sites_offset = 0;
    do {
        $dacar_fb_sites = get_sites(['fields'=>'ids', 'number'=>100, 'offset'=>$dacar_fb_sites_offset]);
        foreach ($dacar_fb_sites as $dacar_fb_site_id) {
            switch_to_blog((int) $dacar_fb_site_id);
            $dacar_fb_clear_base_events();
            restore_current_blog();
        }
        $dacar_fb_sites_offset += count($dacar_fb_sites);
    } while (count($dacar_fb_sites) === 100);
} else { $dacar_fb_clear_base_events(); }
unset($dacar_fb_clear_base_events);

