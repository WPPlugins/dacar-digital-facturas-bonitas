<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Selects one provider for a new document operation without WordPress hooks. */
interface FB_Document_Provider_Selector_Interface
{
    /**
     * @return array{provider_id:string,hard_block:bool,reason_code:string}
     */
    public function select(array $context = []);
}
