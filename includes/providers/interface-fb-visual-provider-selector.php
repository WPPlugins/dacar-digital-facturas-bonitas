<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Selects one visual provider for the complete request. */
interface FB_Visual_Provider_Selector_Interface {
    public function select(array $context = []);
}
