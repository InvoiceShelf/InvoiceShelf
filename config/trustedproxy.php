<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | The addresses that may name the original client and host in X-Forwarded-*
    | headers, separated by commas. The default trusts every caller, which is
    | what an install behind a proxy of an unknown address needs. Name your
    | proxy here when it has a fixed one.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '*'),

];
