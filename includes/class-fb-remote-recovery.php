<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Common recovery; never creates another operation. */
final class FB_Remote_Recovery {
    public const CRON_HOOK = 'dacar_fb_resume_cloud_documents';
    private const SIGNAL_OPTION = 'dacar_fb_cloud_recovery_signal';
    private const NETWORK_SIGNAL_OPTION = 'dacar_fb_cloud_recovery_network_signal';
    private const BACKGROUND_STATE_OPTION = 'dacar_fb_cloud_recovery_progress_v1';
    private const DEPENDENCY_PREFIX = 'dacar_fb_cloud_recovery_wait_';
    private const DEPENDENCIES = ['connection', 'courtesy', 'invoices'];
    private const REMOTE_RECOVERY_META = '_dacar_fb_document_remote_obligation_v1';
    private const REMOTE_RECOVERY_STATE_TRANSIENT = 'dacar_fb_remote_recovery_scan_v1';
    private const REMOTE_RECOVERY_VERSION = 1;
    private const REMOTE_RECOVERY_SCAN_LIMIT = 150;
    private const REMOTE_RECOVERY_SCHEDULE_LIMIT = 10;
    private const REMOTE_RECOVERY_TIME_BUDGET_NS = 150000000;

    private static $remote_recovery_scanned_this_request = false;

    public static function automatic_enabled(): bool {
        return defined('DACAR_FB_PUBLIC_CLOUD_RECOVERY') && DACAR_FB_PUBLIC_CLOUD_RECOVERY;
    }

    public static function activate(bool $network_wide): void {
        if (is_multisite() && $network_wide) {
            update_site_option(self::NETWORK_SIGNAL_OPTION, wp_generate_uuid4());
        } else {
            update_option(self::SIGNAL_OPTION, wp_generate_uuid4(), false);
        }
        self::schedule_background();
    }

    public static function init_automatic(): void {
        add_action(self::CRON_HOOK, [self::class, 'resume_background']);
        $state = self::background_state();
        if (($state['signal'] ?? '') !== self::signal() || empty($state['complete'])) {
            self::schedule_background();
            return;
        }
        foreach (self::DEPENDENCIES as $dependency) {
            $option = self::DEPENDENCY_PREFIX . $dependency;
            if (get_option($option, false) && self::dependency_ready($dependency)
                && update_option(self::SIGNAL_OPTION, wp_generate_uuid4(), false)) {
                delete_option($option);
                self::schedule_background();
            }
        }
    }

    public static function wait_for_dependency(string $dependency): bool {
        if (!self::automatic_enabled() || !in_array($dependency, self::DEPENDENCIES, true)) {
            return false;
        }
        $option = self::DEPENDENCY_PREFIX . $dependency;
        update_option($option, 1, false);
        // Even if persistence fails, a local missing dependency is recoverable.
        // In that case leave a fresh sweep signal rather than fail the document.
        if ((int) get_option($option, 0) !== 1) {
            update_option(self::SIGNAL_OPTION, wp_generate_uuid4(), false);
            self::schedule_background(300);
        }
        return true;
    }

    public static function resume_background(): void {
        if (!self::automatic_enabled() || !function_exists('wc_get_orders')
            || (FB_Runtime_Core::status()['state'] ?? '') !== 'ready') {
            return;
        }
        $locked = FB_Orchestrator::with_remote_recovery_lock(static function () {
            $signal = self::signal();
            $state = self::background_state();
            $same = ($state['signal'] ?? '') === $signal;
            if ($same && !empty($state['complete'])) {
                return;
            }

            $after = $same ? max(0, (int) ($state['after'] ?? 0)) : 0;
            $result = self::run_remote_recovery_sweep(1, 0, 'ASC', $after);
            $next = [
                'signal' => $signal,
                'after' => (int) $result['next_id'],
                'complete' => !empty($result['complete']),
            ];
            if (!update_option(self::BACKGROUND_STATE_OPTION, $next, false) && self::background_state() !== $next) {
                self::schedule_background(300);
                return;
            }
            if (!$next['complete']) {
                self::schedule_background($result['status'] === 'ok' ? 5 : 300);
            }
        });
        if (!$locked) {
            self::schedule_background(120);
        }
    }

    private static function background_state(): array {
        $state = get_option(self::BACKGROUND_STATE_OPTION, []);
        return is_array($state) ? $state : [];
    }

    private static function signal(): string {
        $local = (string) get_option(self::SIGNAL_OPTION, '');
        $network = is_multisite() ? (string) get_site_option(self::NETWORK_SIGNAL_OPTION, '') : '';
        return hash('sha256', DACAR_FACTURAS_BONITAS_VERSION . '/' . $local . '/' . $network);
    }

    private static function schedule_background(int $delay = 5): void {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + $delay, self::CRON_HOOK);
        }
    }

    private static function dependency_ready(string $dependency): bool {
        if ($dependency === 'connection') {
            return FB_Connection_Credentials_Store::has_credentials();
        }
        return FB_Storage::private_pdf_ready($dependency === 'courtesy');
    }

    /**
     * Versioned, resumable recovery after an update. It only schedules the
     * existing finalizer and never performs remote HTTP in the admin request.
     *
     * @return array<string,int|string|bool>
     */
    public static function maybe_recover_remote_obligations_after_upgrade(): array {
        if (!current_user_can('manage_options')) {
            return self::empty_remote_recovery_result('forbidden');
        }
        if (self::$remote_recovery_scanned_this_request) {
            return self::empty_remote_recovery_result('already_ran');
        }

        $state = get_transient(self::REMOTE_RECOVERY_STATE_TRANSIENT);
        if (is_array($state)
            && (int) ($state['version'] ?? 0) === self::REMOTE_RECOVERY_VERSION
            && ($state['status'] ?? '') === 'complete') {
            return self::empty_remote_recovery_result('complete');
        }

        $page = is_array($state) ? max(1, absint($state['page'] ?? 1)) : 1;
        $offset = is_array($state) ? max(0, absint($state['offset'] ?? 0)) : 0;
        self::$remote_recovery_scanned_this_request = true;
        $result = self::run_remote_recovery_sweep($page, $offset, 'ASC');

        $ttl = defined('MONTH_IN_SECONDS') ? MONTH_IN_SECONDS : 2592000;
        $next_state = [
            'version' => self::REMOTE_RECOVERY_VERSION,
            'status' => !empty($result['complete']) ? 'complete' : 'running',
            'page' => (int) $result['next_page'],
            'offset' => (int) $result['next_offset'],
            'updated_at' => time(),
        ];
        set_transient(self::REMOTE_RECOVERY_STATE_TRANSIENT, $next_state, $ttl);
        return $result;
    }

    /** Safety net for a lost event when an authorized user opens Documents. */
    public static function recover_remote_obligations_for_documents(): array {
        if (!current_user_can('manage_options')) {
            return self::empty_remote_recovery_result('forbidden');
        }
        if (self::$remote_recovery_scanned_this_request) {
            return self::empty_remote_recovery_result('already_ran');
        }
        self::$remote_recovery_scanned_this_request = true;
        return self::run_remote_recovery_sweep(1, 0, 'DESC');
    }

    /**
     * @return array<string,int|string|bool>
     */
    private static function run_remote_recovery_sweep(int $page, int $offset, string $order, ?int $after = null): array {
        $result = self::empty_remote_recovery_result('ok');
        $result['next_id'] = $after ?? 0;
        $result['next_page'] = max(1, $page);
        $result['next_offset'] = max(0, $offset);
        if (!function_exists('wc_get_orders') || !class_exists(FB_Orchestrator::class)) {
            $result['status'] = 'unavailable';
            return $result;
        }

        $query = [
            'limit' => self::REMOTE_RECOVERY_SCAN_LIMIT,
            'paged' => max(1, $page),
            'orderby' => 'ID',
            'order' => $order === 'DESC' ? 'DESC' : 'ASC',
            'return' => 'ids',
            'meta_query' => [
                [
                    'key' => self::REMOTE_RECOVERY_META,
                    'compare' => 'EXISTS',
                ],
            ],
        ];
        if (function_exists('wc_get_order_statuses')) {
            $query['status'] = array_map(static function ($status) {
                return strpos($status, 'wc-') === 0 ? substr($status, 3) : $status;
            }, array_keys(wc_get_order_statuses()));
        }

        $ids = self::find_order_ids($query, $after ?? 0);
        if (!is_array($ids)) {
            $result['status'] = 'query_invalid';
            return $result;
        }
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        $started = self::remote_recovery_clock_ns();
        $count = count($ids);
        $index = min(max(0, $offset), $count);

        for (; $index < $count; $index++) {
            if ($result['scanned'] > 0
                && self::remote_recovery_clock_ns() - $started >= self::REMOTE_RECOVERY_TIME_BUDGET_NS) {
                $result['bounded_by'] = 'time';
                break;
            }

            $recovery = FB_Orchestrator::recover_remote_obligation($ids[$index], $after !== null);
            $status = sanitize_key((string) ($recovery['status'] ?? 'invalid'));
            $result['scanned']++;
            if ($after !== null && $status === 'schedule_failed') {
                $result['status'] = 'schedule_failed';
                return $result;
            }
            $result['next_id'] = $ids[$index];
            if (in_array($status, ['scheduled', 'already_scheduled'], true)) {
                $result['eligible']++;
            }
            if ($status === 'scheduled') {
                $result['scheduled']++;
            } elseif ($status === 'already_scheduled') {
                $result['already_scheduled']++;
            } elseif ($status === 'already_generated') {
                $result['already_generated']++;
            } elseif ($status === 'pending_specialized') {
                $result['pending_specialized']++;
            } elseif ($status === 'skipped_terminal') {
                $result['skipped_terminal']++;
            } elseif (in_array($status, ['invalid', 'absent', 'schedule_failed', 'persist_failed'], true)) {
                $result['invalid']++;
            }

            if ($result['scheduled'] >= self::REMOTE_RECOVERY_SCHEDULE_LIMIT) {
                $index++;
                $result['bounded_by'] = 'schedule';
                break;
            }
        }

        $result['elapsed_ms'] = (int) floor((self::remote_recovery_clock_ns() - $started) / 1000000);
        if ($index >= $count) {
            $result['next_offset'] = 0;
            if ($count < self::REMOTE_RECOVERY_SCAN_LIMIT) {
                $result['complete'] = true;
            } else {
                $result['next_page'] = max(1, $page) + 1;
            }
        } else {
            $result['next_offset'] = $index;
        }
        return $result;
    }

    private static function find_order_ids(array $query, int $after) {
        $util = \Automattic\WooCommerce\Utilities\OrderUtil::class;
        if (is_callable([$util, 'custom_orders_table_usage_is_enabled']) && $util::custom_orders_table_usage_is_enabled()) {
            if ($after > 0) {
                $query['field_query'] = [['field' => 'id', 'value' => $after, 'compare' => '>']];
            }
            return wc_get_orders($query);
        }

        $meta = $query['meta_query'];
        unset($query['meta_query']);
        $query['dacar_fb_cloud_recovery_query'] = true;
        $query_args = static function (array $args, array $vars) use ($meta, $after): array {
            if (!empty($vars['dacar_fb_cloud_recovery_query'])) {
                $args['meta_query'][] = $meta[0];
                $args['dacar_fb_cloud_recovery_cursor'] = $after;
            }
            return $args;
        };
        $where = static function (string $where, \WP_Query $wp_query) use ($after): string {
            if ($after > 0 && (int) $wp_query->get('dacar_fb_cloud_recovery_cursor') === $after) {
                global $wpdb;
                $where .= $wpdb->prepare(" AND {$wpdb->posts}.ID > %d", $after);
            }
            return $where;
        };
        add_filter('woocommerce_order_data_store_cpt_get_orders_query', $query_args, 10, 2);
        add_filter('posts_where', $where, 10, 2);
        try {
            return wc_get_orders($query);
        } finally {
            remove_filter('woocommerce_order_data_store_cpt_get_orders_query', $query_args, 10);
            remove_filter('posts_where', $where, 10);
        }
    }

    /** @return array<string,int|string|bool> */
    private static function empty_remote_recovery_result(string $status): array {
        return [
            'status' => $status,
            'scanned' => 0,
            'eligible' => 0,
            'scheduled' => 0,
            'already_scheduled' => 0,
            'already_generated' => 0,
            'skipped_terminal' => 0,
            'pending_specialized' => 0,
            'invalid' => 0,
            'elapsed_ms' => 0,
            'next_page' => 1,
            'next_offset' => 0,
            'complete' => false,
            'bounded_by' => '',
        ];
    }

    private static function remote_recovery_clock_ns(): int {
        if (function_exists('hrtime')) {
            return (int) hrtime(true);
        }
        return (int) round(microtime(true) * 1000000000);
    }

}
