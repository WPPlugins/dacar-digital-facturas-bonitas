<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minimal value object representing the source of the current document flow.
 */
class FB_Document_Origin {

    public const WOOCOMMERCE = 'woocommerce';
    public const MANUAL = 'manual';

    /** @var string */
    private $key;

    private function __construct($key)
    {
        $this->key = (string) $key;
    }

    public static function woocommerce()
    {
        return new self(self::WOOCOMMERCE);
    }

    public static function manual()
    {
        return new self(self::MANUAL);
    }

    public function key()
    {
        return $this->key;
    }
}
