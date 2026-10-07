<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Orchestrator {

    private const FREE_MAX_PRODUCT_LINES = 10;
    private const FREE_LINE_LIMIT_ERROR = 'free_document_line_limit_exceeded';
    private const GENERATION_STATUS_META = '_dacar_fb_invoice_generation_status';
    private const GENERATION_ERROR_META = '_dacar_fb_invoice_generation_error';
    private const GENERATION_UPDATED_META = '_dacar_fb_invoice_generation_updated_at';
    private const GENERATION_FAILURE_NOTED_META = '_dacar_fb_invoice_generation_failure_noted';
    private const RETRY_HOOK = 'dacar_fb_retry_invoice_generation';
    private const RETRY_DELAY_SECONDS = 300;

    private const CONTEXT_COMPLETED = 'completed_hook';
    private const CONTEXT_AUTOMATIC_RETRY = 'automatic_retry';

    public static function init()
    {
        return true;
    }

    public static function generate_invoice($order_id)
    {
        return self::dispatch($order_id, self::CONTEXT_COMPLETED);
    }

    public static function retry_invoice_generation($order_id)
    {
        return self::dispatch($order_id, self::CONTEXT_AUTOMATIC_RETRY);
    }

    private static function dispatch($order_id, string $context)
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0) {
            return false;
        }

        return self::dispatch_local($order_id, $context);
    }

    private static function dispatch_local(int $order_id, string $context)
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Provider_Coordinator')) {
            return false;
        }

        if ($context !== self::CONTEXT_AUTOMATIC_RETRY && self::resolve_existing_invoice_path($order_id) !== '') {
            self::log('info', 'skip_existing_invoice', ['order_id' => $order_id]);
            return true;
        }

        $operation = $context === self::CONTEXT_AUTOMATIC_RETRY
            ? FB_Provider_Contract::DOCUMENT_OPERATION_REGENERATE
            : FB_Provider_Contract::DOCUMENT_OPERATION_GENERATE;
        $result = FB_Provider_Coordinator::execute_document(
            $operation,
            ['order_id' => $order_id]
        );
        if ($result) {
            self::clear_retry($order_id);
            return $result;
        }

        $generation_error = self::generation_error_code($order_id);
        if ($generation_error === self::FREE_LINE_LIMIT_ERROR) {
            self::mark_terminal_failure($order_id, $generation_error);
            self::clear_retry($order_id);
            return false;
        }

        if ($context === self::CONTEXT_AUTOMATIC_RETRY) {
            self::mark_terminal_failure($order_id, 'retry_generation_failed');
            self::clear_retry($order_id);
            return false;
        }

        if (self::schedule_retry($order_id, 'generation_failed') > 0) {
            self::set_generation_status($order_id, 'pending');
        } else {
            self::mark_terminal_failure($order_id, 'retry_schedule_failed');
        }

        return false;
    }

    private static function schedule_retry(int $order_id, string $reason = ''): int
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
            return 0;
        }
        $args = [$order_id];
        $scheduled_at = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
        if ($scheduled_at <= 0) {
            $target = time() + self::RETRY_DELAY_SECONDS;
            $result = wp_schedule_single_event($target, self::RETRY_HOOK, $args);
            if ($result === false || (function_exists('is_wp_error') && is_wp_error($result))) {
                $scheduled_at = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
                if ($scheduled_at <= 0) {
                    return 0;
                }
            }
            if ($scheduled_at <= 0) {
                $scheduled_at = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
            }
        }
        self::log('warning', 'schedule_retry', [
            'order_id' => $order_id,
            'reason' => sanitize_key($reason),
        ]);
        return $scheduled_at > 0 ? $scheduled_at : 0;
    }

    private static function clear_retry(int $order_id): void
    {
        if (!function_exists('wp_next_scheduled')) {
            return;
        }
        $args = [$order_id];
        $timestamp = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
        if ($timestamp > 0 && function_exists('wp_unschedule_event')) {
            wp_unschedule_event($timestamp, self::RETRY_HOOK, $args);
        }
    }

    private static function valid_order_id($order_id): int
    {
        $order_id = function_exists('absint') ? absint($order_id) : abs((int) $order_id);
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return 0;
        }
        return FB_Order_Meta::get_order($order_id) ? $order_id : 0;
    }

    private static function set_generation_status(int $order_id, string $status, string $error_code = ''): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order) {
            return;
        }
        $order->update_meta_data(self::GENERATION_STATUS_META, sanitize_key($status));
        if ($error_code !== '') {
            $order->update_meta_data(self::GENERATION_ERROR_META, sanitize_key($error_code));
        }
        $order->update_meta_data(self::GENERATION_UPDATED_META, self::now_mysql());
        $order->save();
    }

    private static function mark_terminal_failure(int $order_id, string $fallback_error): void
    {
        $error_code = self::generation_error_code($order_id);
        if ($error_code === '') {
            $error_code = sanitize_key($fallback_error);
        }
        self::set_generation_status($order_id, 'failed', $error_code);
        self::add_failure_note_once($order_id, $error_code);
        self::log('error', 'invoice_generation_failed_terminal', [
            'order_id' => $order_id,
            'reason' => $error_code,
        ]);
    }

    private static function generation_error_code(int $order_id): string
    {
        return class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
            ? sanitize_key((string) FB_Order_Meta::get($order_id, self::GENERATION_ERROR_META, true, ''))
            : '';
    }

    private static function add_failure_note_once(int $order_id, string $error_code): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order || FB_Order_Meta::get($order, self::GENERATION_FAILURE_NOTED_META, true, '')) {
            return;
        }
        if (method_exists($order, 'add_order_note')) {
            $message = __('Facturas Bonitas could not complete the document automatically. Check its status before trying again.', 'dacar-digital-facturas-bonitas');
            if ($error_code === self::FREE_LINE_LIMIT_ERROR) {
                $line_count = method_exists($order, 'get_items') ? count($order->get_items('line_item')) : 0;
                $message = sprintf(
                    /* translators: 1: maximum product lines per document, 2: product lines in this order. */
                    __('Facturas Bonitas Free supports up to %1$d product lines per document. This order contains %2$d lines; no document has been generated and no numbering has been used.', 'dacar-digital-facturas-bonitas'),
                    self::FREE_MAX_PRODUCT_LINES,
                    $line_count
                );
            }
            $order->add_order_note($message);
        }
        $order->update_meta_data(self::GENERATION_FAILURE_NOTED_META, 1);
        $order->save();
    }

    private static function resolve_existing_invoice_path(int $order_id): string
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Provider_Coordinator')) {
            return '';
        }

        $resolved = FB_Provider_Coordinator::execute_document(
            FB_Provider_Contract::DOCUMENT_OPERATION_LOCATE_OUTPUT,
            ['order_id' => $order_id]
        );

        return is_string($resolved) ? $resolved : '';
    }

    private static function now_mysql(): string
    {
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }

    private static function log($level, $event, array $context = []): void
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log($level, $event, $context);
        }
    }
}
