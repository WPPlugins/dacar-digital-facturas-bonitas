<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Internal common runtime v1. Composition is not an entitlement. */
final class FB_Runtime_Core
{
    public const CONTRACT_VERSION = 1;
    private static $root = '';
    private static $state = 'unconfigured';
    private static $error = '';

    public static function configure(string $root, string $url, int $contract = self::CONTRACT_VERSION, string $version = '0.4.0'): bool
    {
        if ($contract !== self::CONTRACT_VERSION) {
            self::$error = 'runtime_contract_incompatible';
            return false;
        }
        $resolved = realpath($root);
        if ($resolved === false) { self::$error = 'runtime_source_missing'; return false; }
        $root = rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (self::$root !== '') {
            if (self::$root !== $root) { self::$error = 'runtime_owner_conflict'; return false; }
            return true;
        }
        if (defined('DACAR_FACTURAS_BONITAS_PATH')
            || function_exists(__NAMESPACE__ . '\fb_is_woocommerce_active')) {
            self::$error = 'runtime_owner_conflict';
            return false;
        }
        if (!is_readable(__DIR__ . '/common-functions.php')) { self::$error = 'runtime_helper_missing'; return false; }
        self::$root = $root;
        define('DACAR_FACTURAS_BONITAS_PATH', $root);
        define('DACAR_FACTURAS_BONITAS_URL', $url);
        define('DACAR_FACTURAS_BONITAS_VERSION', $version);
        require_once __DIR__ . '/common-functions.php';
        spl_autoload_register([self::class, 'autoload']);
        self::$state = 'configured';
        return true;
    }

    public static function status(): array
    {
        return ['state' => self::$state, 'error' => self::$error, 'contract' => self::CONTRACT_VERSION];
    }

    public static function start(): bool
    {
        if (self::$state === 'ready') { return true; }
        if (self::$state !== 'configured') { return false; }
        foreach (self::files() as $file => $class) {
            if (!is_readable(self::$root . $file)) {
                self::$error = 'runtime_dependency_missing:' . $file;
                return false;
            }
        }
        // Once effects start, do not retry within this request.
        self::$state = 'starting';
        try {
            foreach (self::files() as $file => $class) {
                require_once self::$root . $file;
                if ($class !== null && !class_exists($class, false)) {
                    throw new \RuntimeException('runtime_service_missing');
                }
            }
            if (!FB_Local_Storage_Migration::run()) {
                throw new \RuntimeException('local_storage_migration_blocked');
            }
            FB_Connection_Credentials_Store::ensure_local_identity();
            FB_Entitlement_Store::schedule_next(FB_Entitlement_Store::cached());
            FB_Free_License_UI::register();
            FB_Bonitas_Visual_Sync_State::init();
            add_action(FB_Entitlement_Store::CRON_HOOK, [FB_Entitlement_Provider::class, 'cron_refresh']);
            FB_Document_State_Coordinator::init();
            if (is_admin()) {
                FB_Privacy::init();
                FB_Admin::init();
                add_action('admin_init', [FB_Private_PDF_Storage::class, 'migrate_existing'], 5);
                add_action('admin_notices', [FB_Private_PDF_Storage::class, 'notice']);
                add_action('admin_init', [FB_Entitlement_Provider::class, 'refresh_if_available'], 20);
                add_action('admin_init', [FB_Remote_Recovery::class, 'maybe_recover_remote_obligations_after_upgrade'], 40);
            }
            if (fb_is_woocommerce_active()) {
                FB_Order_Meta_Migration::init();
                FB_Minimal_Recovery::init();
                FB_Integrations_WC::init();
                FB_PDF_Print::init();
                FB_PDF_Email_Attachments::init();
                FB_PDF_My_Account::init();
            } elseif (is_admin()) {
                add_action('admin_notices', [self::class, 'woocommerce_notice']);
            }
            self::$state = 'ready';
            self::$error = '';
            if (fb_is_woocommerce_active() && FB_Remote_Recovery::automatic_enabled()) {
                FB_Remote_Recovery::init_automatic();
            }
            return true;
        } catch (\Throwable $error) {
            self::$state = 'failed';
            // Do not log exception text: a dependency might include private data.
            self::$error = $error->getMessage() === 'local_storage_migration_blocked'
                ? 'local_storage_migration_blocked' : 'runtime_initialization_failed';
            self::disable_callbacks();
            return false;
        }
    }

    /** Only the named callback owners composed above; no global hook snapshot/rollback. */
    private static function disable_callbacks(): void
    {
        $owners = [
            self::class, FB_Free_License_UI::class, FB_Bonitas_Visual_Sync_State::class,
            FB_Entitlement_Provider::class, FB_Document_State_Coordinator::class,
            FB_Privacy::class, FB_Admin::class, FB_Private_PDF_Storage::class, FB_Remote_Recovery::class, FB_Order_Meta_Migration::class,
            FB_Minimal_Recovery::class,
            FB_Integrations_WC::class, FB_Orchestrator::class, FB_PDF_Print::class,
            FB_PDF_Email_Attachments::class, FB_PDF_My_Account::class,
        ];
        foreach ($GLOBALS['wp_filter'] ?? [] as $tag => $hook) {
            foreach ($hook->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $row) {
                    $callback = $row['function'];
                    if (is_array($callback) && is_string($callback[0])
                        && in_array($callback[0], $owners, true)) {
                        remove_filter($tag, $callback, $priority);
                    }
                }
            }
        }
    }

    public static function woocommerce_notice(): void
    {
        echo '<div class="notice notice-error"><p>' .
            esc_html_x('WooCommerce is inactive. Facturas Bonitas remains loaded in its limited local mode.', 'plugin interface', 'dacar-digital-facturas-bonitas') .
            '</p></div>';
    }

    private static function files(): array
    {
        return (is_admin() ? ['admin/class-fb-admin.php' => FB_Admin::class] : []) + [
            'includes/runtime/class-fb-module-access.php' => FB_Module_Access::class,
            'includes/class-fb-logger.php' => FB_Logger::class,
            'includes/class-fb-local-storage-migration.php' => FB_Local_Storage_Migration::class,
            'includes/class-fb-privacy.php' => FB_Privacy::class,
            'includes/entitlement/class-fb-entitlement-provider.php' => FB_Entitlement_Provider::class,
            'includes/class-fb-capability-contract.php' => FB_Capability_Contract::class,
            'includes/class-fb-capabilities.php' => FB_Capabilities::class,
            'includes/class-fb-plan.php' => FB_Plan::class,
            'includes/numbering/class-fb-numbering-series.php' => FB_Numbering_Series::class,
            'includes/documents/class-fb-store-territory.php' => FB_Store_Territory::class,
            'includes/class-fb-settings.php' => FB_Settings::class,
            'includes/class-fb-templates.php' => FB_Templates::class,
            'includes/class-fb-order-meta.php' => FB_Order_Meta::class,
            'includes/class-fb-order-meta-migration.php' => FB_Order_Meta_Migration::class,
            'includes/class-fb-woo-order-context.php' => FB_Woo_Order_Context::class,
            'includes/class-fb-wc-document-adapter.php' => FB_WC_Document_Adapter::class,
            'includes/class-fb-payload.php' => FB_Payload::class,
            'includes/class-fb-payload-wc.php' => FB_Payload_WC::class,
            'includes/class-fb-payload-view.php' => FB_Payload_View::class,
            'includes/i18n/class-fb-premium-document-i18n.php' => FB_Premium_Document_I18n::class,
            'includes/i18n/local/bootstrap.php' => null,
            'includes/documents/class-fb-document-submit-payload.php' => FB_Document_Submit_Payload::class,
            'includes/documents/class-fb-billing-settings-payload.php' => FB_Billing_Settings_Payload::class,
            'includes/documents/class-fb-billing-settings-sync.php' => FB_Billing_Settings_Sync::class,
            'includes/class-fb-render-switch.php' => FB_Render_Switch::class,
            'includes/class-fb-builder.php' => FB_Builder::class,
            'includes/class-fb-renderer.php' => FB_Renderer::class,
            'includes/class-fb-pdf.php' => FB_PDF::class,
            'includes/class-fb-private-pdf-storage.php' => FB_Private_PDF_Storage::class,
            'includes/class-fb-storage.php' => FB_Storage::class,
            'includes/documents/class-fb-local-output-commit.php' => FB_Local_Output_Commit::class,
            'includes/class-fb-invoice.php' => FB_Invoice::class,
            'includes/class-fb-orchestrator.php' => FB_Orchestrator::class,
            'includes/class-fb-integrations-wc.php' => FB_Integrations_WC::class,
            'includes/connector/class-fb-connection-credentials-store.php' => FB_Connection_Credentials_Store::class,
            'includes/connector/class-fb-owner-context.php' => FB_Owner_Context::class,
            'includes/connector/class-fb-reconnect-store.php' => FB_Reconnect_Store::class,
            'includes/entitlement/class-fb-entitlement-public-keyring.php' => FB_Entitlement_Public_Keyring::class,
            'includes/entitlement/class-fb-entitlement-verifier.php' => FB_Entitlement_Verifier::class,
            'includes/entitlement/class-fb-entitlement-store.php' => FB_Entitlement_Store::class,
            'includes/connector/class-fb-cerebro-client.php' => FB_Cerebro_Client::class,
            'includes/connector/class-fb-cloud-proof.php' => FB_Cloud_Proof::class,
            'includes/connector/class-fb-free-license-ui.php' => FB_Free_License_UI::class,
            'includes/connector/class-fb-reconnect-lifecycle.php' => FB_Reconnect_Lifecycle::class,
            'includes/documents/class-fb-document-mode-state.php' => FB_Document_Mode_State::class,
            'includes/numbering/class-fb-document-number-normalizer.php' => FB_Document_Number_Normalizer::class,
            'includes/bonitas/settings/class-fb-bonitas-capabilities.php' => FB_Bonitas_Capabilities::class,
            'includes/bonitas/settings/class-fb-bonitas-settings.php' => FB_Bonitas_Settings::class,
            'includes/bonitas/features/class-fb-bonitas-feature-logo.php' => FB_Bonitas_Feature_Logo::class,
            'includes/bonitas/features/class-fb-bonitas-feature-colors.php' => FB_Bonitas_Feature_Colors::class,
            'includes/bonitas/features/class-fb-bonitas-feature-background-free.php' => FB_Bonitas_Feature_Background_Free::class,
            'includes/bonitas/features/class-fb-bonitas-feature-corporate-background.php' => FB_Bonitas_Feature_Corporate_Background::class,
            'includes/bonitas/features/class-fb-bonitas-feature-watermark.php' => FB_Bonitas_Feature_Watermark::class,
            'includes/bonitas/features/class-fb-bonitas-feature-typography.php' => FB_Bonitas_Feature_Typography::class,
            'includes/bonitas/features/class-fb-bonitas-feature-footer.php' => FB_Bonitas_Feature_Footer::class,
            'includes/bonitas/features/class-fb-bonitas-features.php' => FB_Bonitas_Features::class,
            'includes/bonitas/context/class-fb-bonitas-context.php' => FB_Bonitas_Context::class,
            'includes/bonitas/assets/class-fb-bonitas-visual-asset-transport.php' => FB_Bonitas_Visual_Asset_Transport::class,
            'includes/bonitas/visual/class-fb-bonitas-visual-config-payload.php' => FB_Bonitas_Visual_Config_Payload::class,
            'includes/bonitas/visual/class-fb-bonitas-visual-sync-state.php' => FB_Bonitas_Visual_Sync_State::class,
            'includes/bonitas/visual/class-fb-bonitas-visual-draft.php' => FB_Bonitas_Visual_Draft::class,
            'includes/documents/class-fb-document-state-coordinator.php' => FB_Document_State_Coordinator::class,
            'includes/bonitas/preview/class-fb-bonitas-preview-context.php' => FB_Bonitas_Preview_Context::class,
            'includes/bonitas/preview/class-fb-bonitas-preview-renderer.php' => FB_Bonitas_Preview_Renderer::class,
            'includes/bonitas/class-fb-bonitas.php' => FB_Bonitas::class,
            'includes/pdf-output/class-fb-pdf-output-locator.php' => FB_PDF_Output_Locator::class,
            'includes/pdf-output/class-fb-pdf-print.php' => FB_PDF_Print::class,
            'includes/pdf-output/class-fb-pdf-email-attachments.php' => FB_PDF_Email_Attachments::class,
            'includes/pdf-output/class-fb-pdf-my-account.php' => FB_PDF_My_Account::class,
            'includes/pdf-output/class-fb-courtesy-output-locator.php' => FB_Courtesy_Output_Locator::class,
            'includes/class-fb-remote-recovery.php' => FB_Remote_Recovery::class,
            'includes/class-fb-minimal-recovery.php' => FB_Minimal_Recovery::class,
            'includes/i18n/local/historical-validators.php' => LocalHistory\FB_Document_I18n_Snapshot::class,
            'includes/i18n/local/class-fb-local-i18n-store.php' => FB_Local_I18n_Store::class,
            'includes/i18n/local/class-fb-local-document-i18n.php' => FB_Local_Document_I18n::class,
            'includes/i18n/local/class-fb-local-document-contract.php' => FB_Local_Document_Contract::class,
            'includes/i18n/local/class-fb-local-document-view.php' => FB_Local_Document_View::class,
            'includes/i18n/local/class-fb-local-emission-store.php' => FB_Local_Emission_Store::class,
        ];
    }

    public static function autoload($class): void
    {
        if (in_array($class, [
            FB_VF_Facts::class, FB_VF_Decimal::class, FB_VF_Operator::class,
            FB_VF_Operator_Context::class, FB_Admin::class, FB_Manual_Documents::class,
            FB_PDF_Bulk_Zip::class, FB_PDF_Admin_Resend::class,
        ], true)) { return; }
        $prefix = 'DacarDigital\\FacturasBonitas\\';

        if (strpos($class, $prefix) !== 0) {
            return;
        }

        $relative = strtolower(str_replace([$prefix, '\\'], ['', '/'], $class));
        $relative = str_replace('_', '-', $relative);

        $paths = [
            'includes/class-' . $relative . '.php',
            'includes/numbering/class-' . $relative . '.php',
            'includes/numbering-local/class-' . $relative . '.php',
            'includes/numbering-free/class-' . $relative . '.php',
            'includes/documents/class-' . $relative . '.php',
            'includes/pdf-output/class-' . $relative . '.php',
            'includes/bonitas/class-' . $relative . '.php',
            'includes/bonitas/context/class-' . $relative . '.php',
            'includes/bonitas/preview/class-' . $relative . '.php',
            'includes/bonitas/visual/class-' . $relative . '.php',
            'includes/bonitas/features/class-' . $relative . '.php',
            'includes/bonitas/settings/class-' . $relative . '.php',
            'includes/bonitas/assets/class-' . $relative . '.php',
            'includes/connector/class-' . $relative . '.php',
        ];

        foreach ($paths as $path) {
            $file = DACAR_FACTURAS_BONITAS_PATH . $path;
            if (file_exists($file)) {
                require_once $file;
                return;
            }
        }
    }
}
