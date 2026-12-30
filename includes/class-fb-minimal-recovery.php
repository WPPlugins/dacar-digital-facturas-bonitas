<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Resumes only Minimal orders explicitly held before a central numbering request. */
final class FB_Minimal_Recovery
{
    private const META = '_dacar_fb_minimal_wait_v1';
    public const CRON_HOOK = 'dacar_fb_resume_waiting_minimal';
    private const BATCH_SIZE = 5;
    private const EARLY_ORDER_LIMIT = 128;

    private static $batch_ready = false;

    public static function init(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'resume_batch']);
    }

    public static function has(\WC_Order $order): bool
    {
        return $order->get_meta(self::META, true) !== '';
    }

    public static function remember(int $order_id): bool
    {
        try {
            return FB_Local_Emission_Store::locked($order_id, static function () use ($order_id): bool {
                $order = FB_Local_Emission_Store::order($order_id);
                if (self::has($order) || FB_Local_Emission_Store::has($order_id)) {
                    return true;
                }
                if (!$order->has_status('completed') || self::has_original($order_id)
                    || count($order->get_items('line_item')) > 10) {
                    return false;
                }
                $scope = self::scope();
                if ($scope === []) {
                    return false;
                }
                $state = FB_Entitlement_Provider::connection_state();
                if (!in_array($state, ['active', 'grace', 'degraded'], true)
                    || !in_array(FB_Entitlement_Provider::effective_entitlement()['license']['status'] ?? '', ['active', 'grace'], true)) {
                    return false;
                }
                if ($state === 'active' && (FB_Document_Mode_State::state()['status'] ?? '') === 'confirmed') {
                    $decision = FB_Document_Policy::resolve_for_woocommerce($order_id);
                    if (($decision['document_type'] ?? '') !== $scope['type']) {
                        return false;
                    }
                }
                self::save($order, ['state' => 'waiting', 'order_id' => $order_id, 'scope' => $scope],
                    'blocked', 'fb_minimal_waiting_for_bis');
                return true;
            });
        } catch (\RuntimeException $error) {
            return false;
        }
    }

    /** Called under the emission lock, before any new capture or number. */
    public static function authorize_capture(\WC_Order $order, bool $central, array $decision, string $series): void
    {
        if (!self::has($order)) {
            return;
        }
        $wait = self::read($order);
        if (($wait['state'] ?? '') === 'review') {
            throw new \RuntimeException('fb_minimal_wait_review_required');
        }
        if (!self::validate_wait($order, $wait)) {
            throw new \RuntimeException('fb_minimal_wait_review_required');
        }
        if (!$central || !self::can_retry() || (FB_Document_Mode_State::state()['status'] ?? '') !== 'confirmed') {
            throw new \RuntimeException('fb_minimal_waiting_for_bis');
        }
        if ($series !== $wait['scope']['series'] || ($decision['document_type'] ?? '') !== $wait['scope']['type']) {
            self::review($order, $wait, 'fb_minimal_wait_document_changed');
            throw new \RuntimeException('fb_minimal_wait_review_required');
        }
    }

    public static function can_retry(): bool
    {
        return self::$batch_ready && FB_Entitlement_Provider::connection_state() === 'active';
    }

    private static function ready_order(int $order_id): bool
    {
        try {
            return FB_Local_Emission_Store::locked($order_id, static function () use ($order_id): bool {
                $order = FB_Local_Emission_Store::order($order_id);
                $wait = self::read($order);
                return ($wait['state'] ?? '') === 'waiting'
                    && (FB_Local_Emission_Store::has($order_id) || self::validate_wait($order, $wait));
            });
        } catch (\RuntimeException $error) {
            return false;
        }
    }

    public static function mark_review(int $order_id, string $reason): bool
    {
        try {
            return FB_Local_Emission_Store::locked($order_id, static function () use ($order_id, $reason): bool {
                $order = FB_Local_Emission_Store::order($order_id);
                $wait = self::read($order);
                if (($wait['state'] ?? '') !== 'waiting' || FB_Local_Emission_Store::has($order_id)) {
                    return false;
                }
                self::review($order, $wait, $reason);
                return true;
            });
        } catch (\RuntimeException $error) {
            return false;
        }
    }

    private static function validate_wait(\WC_Order $order, array $wait): bool
    {
        $reason = '';
        if (($wait['state'] ?? '') !== 'waiting' || ($wait['order_id'] ?? 0) !== $order->get_id()) {
            $reason = 'fb_minimal_wait_invalid';
        } elseif (!$order->has_status('completed')) {
            $reason = 'fb_minimal_wait_order_not_completed';
        } elseif (count($order->get_items('line_item')) > 10) {
            $reason = 'fb_minimal_wait_document_changed';
        } elseif (in_array(FB_Entitlement_Provider::connection_state(), ['free', 'blocked'], true)) {
            $reason = 'fb_minimal_wait_authority_withdrawn';
        } elseif ($wait['scope'] !== self::scope()) {
            $reason = 'fb_minimal_wait_scope_changed';
        }
        if ($reason === '') {
            return true;
        }
        self::review($order, $wait, $reason);
        return false;
    }

    private static function scope(): array
    {
        $settings = FB_Settings::get();
        $owner = FB_Owner_Context::fingerprint();
        $installation = FB_Connection_Credentials_Store::installation_id();
        $credentials = FB_Connection_Credentials_Store::credentials();
        $mode = FB_Document_Mode_State::state();
        $projection = ($mode['status'] ?? '') === 'confirmed'
            ? ($mode['projection'] ?? [])
            : ($mode['last_confirmed_projection'] ?? []);
        if (($settings['document']['pdf_output'] ?? '') !== 'minimal'
            || $owner === '' || $installation === ''
            || ($credentials['domain'] ?? '') !== FB_Connection_Credentials_Store::current_domain()
            || ($credentials['environment'] ?? '') !== FB_Connection_Credentials_Store::current_environment()
            || ($mode['owner_fingerprint'] ?? '') !== $owner
            || !FB_Document_Policy::matches_base_country($projection)) {
            return [];
        }

        $selected = $projection['selected_mode'] ?? '';
        if ($selected === 'courtesy_document') {
            $kind = 'courtesy';
            $type = 'courtesy_document';
            $line = 'free_cortesia';
            $series = 'DCFR';
        } elseif (in_array($selected, ['simplified_invoice', 'legal_invoice'], true)
            && ($projection['country_code'] ?? '') === 'ES'
            && ($projection['allowed_document_types'] ?? []) === ['simplified']) {
            $kind = 'simplified';
            $type = 'simplified_invoice';
            $line = 'simplificada';
            $series = 'FSFR';
        } else {
            return [];
        }

        $billing = FB_Billing_Settings_Payload::build($settings);
        $intent = FB_Numbering_Series_Store::transfer_intent($line);
        $receipt = $intent['receipt'] ?? '';
        if (($intent['installation_id'] ?? '') !== $installation
            || ($intent['site_id'] ?? '') !== ($credentials['site_id'] ?? '')
            || ($intent['transfer']['document_type'] ?? '') !== $kind
            || ($billing['payload']['numbering'][$kind]['series'] ?? '') !== $series
            || !is_string($receipt) || preg_match('/^[a-f0-9]{64}$/D', $receipt) !== 1) {
            return [];
        }

        // Include the current issuer key in the scope without exposing fiscal data in the wait record.
        $issuer = $kind === 'simplified' ? ($billing['payload']['seller']['vat'] ?? '') : '';
        return [
            'authority' => hash('sha256', $owner . '|' . $installation . '|' . $receipt . '|' . $issuer),
            'mode' => $selected,
            'country' => $projection['country_code'],
            'type' => $type,
            'series' => $series,
        ];
    }

    private static function has_original(int $order_id): bool
    {
        return FB_Local_Document_Contract::existing($order_id)['kind'] !== 'absent'
            || FB_Local_Emission_Store::assignment($order_id, false)
            || FB_Local_Emission_Store::assignment($order_id, true)
            || FB_PDF_Output_Locator::get_current_invoice_path($order_id) !== ''
            || FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order_id) !== '';
    }

    public static function clear(\WC_Order $order): void
    {
        if (self::has($order)) {
            $order->delete_meta_data(self::META);
            $order->save_meta_data();
        }
    }

    private static function read(\WC_Order $order): array
    {
        $raw = $order->get_meta(self::META, true);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) && is_array($data['scope'] ?? null) ? $data : [];
    }

    private static function review(\WC_Order $order, array $wait, string $reason): void
    {
        $wait['state'] = 'review';
        $wait['scope'] = $wait['scope'] ?? [];
        $wait['reason'] = $reason;
        self::save($order, $wait, 'integrity_review', $reason);
    }

    private static function save(\WC_Order $order, array $wait, string $status, string $reason): void
    {
        $order->update_meta_data(self::META, wp_json_encode($wait));
        $order->update_meta_data('_dacar_fb_invoice_generation_status', $status);
        $order->update_meta_data('_dacar_fb_invoice_generation_error', $reason);
        $order->update_meta_data('_dacar_fb_invoice_generation_updated_at', current_time('mysql', true));
        $order->save_meta_data();
    }

    public static function schedule(): void
    {
        if (function_exists('wc_get_orders') && !wp_next_scheduled(self::CRON_HOOK) && self::waiting_ids(1) !== []) {
            wp_schedule_single_event((int) (floor(time() / 60) + 1) * 60, self::CRON_HOOK);
        }
    }

    public static function resume_batch(): void
    {
        if (!function_exists('wc_get_orders') || FB_Entitlement_Provider::connection_state() !== 'active') {
            return;
        }
        $ids = self::waiting_ids(self::BATCH_SIZE);
        $eligible = array_filter($ids, [self::class, 'ready_order']);
        try {
            $numbering = $eligible === [] ? '' : self::numbering_readiness();
        } catch (\RuntimeException $error) {
            return;
        }
        if ($numbering === 'conflict') {
            foreach ($eligible as $id) {
                self::mark_review((int) $id, 'fb_minimal_wait_series_unreconciled');
            }
        }
        if ($numbering === 'ready') {
            self::$batch_ready = true;
            try {
                foreach ($eligible as $id) {
                    do_action('dacar_fb_retry_invoice_generation', (int) $id);
                }
            } finally {
                self::$batch_ready = false;
            }
        }

        if (count($ids) === self::BATCH_SIZE) {
            foreach ($ids as $id) {
                $order = wc_get_order($id);
                if ($order instanceof \WC_Order && (self::read($order)['state'] ?? '') !== 'waiting') {
                    self::schedule();
                    break;
                }
            }
        }
    }

    private static function numbering_readiness(): string
    {
        $state = FB_Document_State_Coordinator::ensure_ready(false);
        if (($state['error_code'] ?? '') === 'fb_numbering_transfer_reconciliation_required') {
            return 'conflict';
        }
        if (empty($state['ok']) || (FB_Document_Mode_State::state()['status'] ?? '') !== 'confirmed') {
            return '';
        }
        $scope = self::scope();
        if ($scope === []) {
            return '';
        }
        $line = $scope['series'] === 'DCFR' ? 'free_cortesia' : 'simplificada';
        $transfer = FB_Numbering_Series_Store::transfer_intent($line);
        if (empty($transfer['receipt'])) {
            return '';
        }
        // Read-only preflight verifies the original transfer against the numbering database.
        $check = FB_Cerebro_Client::numbering_transfer(['preflight' => true, 'transfer' => $transfer['transfer']]);
        if (($check['error_code'] ?? '') === 'fb_numbering_transfer_reconciliation_required') {
            return 'conflict';
        }
        return !empty($check['ok']) && ($check['data']['eligible'] ?? false) === true ? 'ready' : '';
    }

    private static function waiting_ids(int $limit): array
    {
        $class = \Automattic\WooCommerce\Utilities\OrderUtil::class;
        $query = [
            'type' => 'shop_order', 'limit' => $limit, 'return' => 'ids', 'orderby' => 'ID', 'order' => 'ASC',
        ];
        $hpos = is_callable([$class, 'custom_orders_table_usage_is_enabled']) && $class::custom_orders_table_usage_is_enabled();
        $early_orders = wc_get_orders(array_replace($query, ['limit' => self::EARLY_ORDER_LIMIT]));
        if (is_array($early_orders) && $early_orders !== []) {
            $early_waiting = self::query_waiting_ids($query + ['post__in' => $early_orders], $hpos);
            if (count($early_waiting) === $limit && !array_diff($early_waiting, $early_orders)) {
                return $early_waiting;
            }
        }

        // A short probe is not proof of absence. Search the full set in numeric ID order.
        return self::query_waiting_ids($query + ['dacar_fb_minimal_order_by_meta' => true], $hpos);
    }

    private static function query_waiting_ids(array $query, bool $hpos): array
    {
        $meta = [['key' => self::META, 'value' => '"state":"waiting"', 'compare' => 'LIKE']];
        $query['dacar_fb_minimal_waiting_query'] = true;
        if ($hpos) {
            $orders_table = \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::get_orders_table_name();
            $order_id = $orders_table . '.id';
            $order_filter = static function (array $clauses, $order_query, array $args) use ($order_id): array {
                if (!empty($args['dacar_fb_minimal_order_by_meta']) && ($clauses['orderby'] ?? '') === $order_id . ' ASC') {
                    // Keep numeric ID order without encouraging a full scan in index order.
                    $clauses['orderby'] = $order_id . ' + 0 ASC';
                }
                return $clauses;
            };
            add_filter('woocommerce_orders_table_query_clauses', $order_filter, 10, 3);
            try {
                return wc_get_orders($query + ['meta_query' => $meta]);
            } finally {
                remove_filter('woocommerce_orders_table_query_clauses', $order_filter, 10);
            }
        }
        $filter = static function (array $args, array $vars) use ($meta): array {
            if (!empty($vars['dacar_fb_minimal_waiting_query'])) {
                $args['meta_query'] = $meta;
            }
            return $args;
        };
        $order_filter = static function (string $orderby, \WP_Query $post_query): string {
            global $wpdb;
            $order_id = $wpdb->posts . '.ID';
            return $post_query->get('dacar_fb_minimal_order_by_meta') && $orderby === $order_id . ' ASC'
                ? $order_id . ' + 0 ASC'
                : $orderby;
        };
        add_filter('woocommerce_order_data_store_cpt_get_orders_query', $filter, 10, 2);
        add_filter('posts_orderby', $order_filter, 10, 2);
        try {
            return wc_get_orders($query);
        } finally {
            remove_filter('posts_orderby', $order_filter, 10);
            remove_filter('woocommerce_order_data_store_cpt_get_orders_query', $filter, 10);
        }
    }
}
