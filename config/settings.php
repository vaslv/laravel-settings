<?php

declare(strict_types=1);

return [
    'table' => 'settings',

    'encryption' => [
        'enabled' => false,
    ],

    /*
     * Extra setting types, or overrides of the built-in ones: type name => class
     * implementing Vaslv\LaravelSettings\Casts\SettingCast.
     */
    'types' => [],

    'cache' => [
        'enabled' => true,
        'ttl' => 3600,
        'key' => 'settings',
    ],
];
