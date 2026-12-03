<?php

return [
    'name' => 'SmartAulaUES',
    'version' => '0.3.2',
    'display_timezone' => env('SMARTAULAUES_DISPLAY_TIMEZONE', env('SIAA_DISPLAY_TIMEZONE', 'America/El_Salvador')),
    'trusted_proxies' => env('SMARTAULAUES_TRUSTED_PROXIES', ''),
];
