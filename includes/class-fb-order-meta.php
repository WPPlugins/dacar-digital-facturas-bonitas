<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FB_Order_Meta
 *
 * Helper unico para leer/escribir meta de pedidos via WC_Order CRUD.
 */
class FB_Order_Meta {

    public static function get_order($order_id)
    {
        if (!$order_id || !function_exists('wc_get_order')) {
            return null;
        }

        $order = wc_get_order($order_id);
        return $order instanceof \WC_Order ? $order : null;
    }

    public static function get($order_or_id, $key, $single = true, $default = null)
    {
        $order = $order_or_id instanceof \WC_Order ? $order_or_id : self::get_order($order_or_id);
        if (!$order) {
            return $default;
        }

        if (class_exists(__NAMESPACE__ . '\\FB_Order_Meta_Migration')) {
            $migration = FB_Order_Meta_Migration::migrate_for_read($order, (string) $key);
            if ($migration['handled']) {
                return $migration['ok'] ? $migration['value'] : $default;
            }
        }

        return $order->get_meta($key, true);
    }

    public static function set($order_or_id, $key, $value)
    {
        $order = $order_or_id instanceof \WC_Order ? $order_or_id : self::get_order($order_or_id);
        if (!$order) {
            return false;
        }

        $order->update_meta_data($key, $value);
        $order->save();
        return true;
    }

    public static function set_no_save($order_or_id, $key, $value)
    {
        $order = $order_or_id instanceof \WC_Order ? $order_or_id : self::get_order($order_or_id);
        if (!$order) {
            return false;
        }

        $order->update_meta_data($key, $value);
        return true;
    }

    public static function delete($order_or_id, $key)
    {
        $order = $order_or_id instanceof \WC_Order ? $order_or_id : self::get_order($order_or_id);
        if (!$order) {
            return false;
        }

        $order->delete_meta_data($key);
        $order->save();
        return true;
    }

    public static function save($order_or_id)
    {
        $order = $order_or_id instanceof \WC_Order ? $order_or_id : self::get_order($order_or_id);
        if (!$order) {
            return false;
        }

        $order->save();
        return true;
    }
}
