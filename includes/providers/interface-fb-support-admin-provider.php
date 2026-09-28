<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

interface FB_Support_Admin_Provider_Interface {
    public function provider_id();

    public function contract_version();

    public function tab_definition();

    public function render(array $context = []);
}
