<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Neutral output lookup used by all Free-owned delivery hooks. */
final class FB_Document_Output_Facade
{
    public const API_VERSION = '1.0.0';

    public static function locate($order_or_id)
    {
        $order_id = $order_or_id instanceof \WC_Order
            ? (int) $order_or_id->get_id()
            : (function_exists('absint') ? absint($order_or_id) : abs((int) $order_or_id));
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Provider_Coordinator')) {
            return '';
        }

        $path = FB_Provider_Coordinator::execute_document(
            FB_Provider_Contract::DOCUMENT_OPERATION_LOCATE_OUTPUT,
            ['order_id' => $order_id]
        );

        return is_string($path) && class_exists(__NAMESPACE__ . '\\FB_Storage')
            && FB_Storage::is_safe_path($path)
            ? $path
            : '';
    }

    public static function attach($order_or_id)
    {
        $order_id = $order_or_id instanceof \WC_Order
            ? (int) $order_or_id->get_id()
            : (function_exists('absint') ? absint($order_or_id) : abs((int) $order_or_id));
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Provider_Coordinator')) {
            return '';
        }
        $path = FB_Provider_Coordinator::execute_document(
            FB_Provider_Contract::DOCUMENT_OPERATION_LOCATE_OUTPUT,
            ['order_id' => $order_id]
        );

        return is_string($path) && class_exists(__NAMESPACE__ . '\\FB_Storage')
            && FB_Storage::is_safe_path($path)
            ? $path
            : '';
    }
}
