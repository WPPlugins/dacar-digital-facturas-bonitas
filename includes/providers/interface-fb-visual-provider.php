<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Contract for a visual provider connected to the shared Free matrix.
 */
interface FB_Visual_Provider_Interface {
    public function provider_id();

    public function contract_version();

    public function is_available(array $context = []);

    public function supports($operation);

    public function execute($operation, array $context = []);
}
