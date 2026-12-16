<?php

return [

    /*
     * The DBADB licence's current version and where to read it. make:admin
     * asks to accept it; raising the version makes it ask again.
     */
    'version' => '1.0',
    'url' => 'https://memrego.eu/licence/',

    /*
     * The Memrego website's Ed25519 public key (base64): licence codes are
     * checked against it, offline. It cannot make a licence. The variable is
     * for testing against another key; without a key no code is accepted.
     */
    'public_key' => (string) env('LICENCE_PUBLIC_KEY', ''),

];
