<?php

// The UI-check account `npm run shots` signs in with (UiCheckSeeder creates it).
// The password has no default: set UI_CHECK_PASSWORD in .env before seeding.
return [
    'email' => env('UI_CHECK_EMAIL', 'ui-check@memrego.local'),
    'password' => env('UI_CHECK_PASSWORD'),
];
