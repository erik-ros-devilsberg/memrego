<?php

/*
| Limits on abuse: request rates on the human API, mail and uploads, and the
| size of an uploaded image. The agent API's per-token rate is in sanctum.php.
*/
return [

    // Requests per minute one signed-in user may make on the human API (the
    // `api` limiter; per IP for the public routes). Generous: the dashboard
    // fires a burst of loads after sign-in.
    'api_per_minute' => (int) env('API_RATE_LIMIT', 300),

    // Mail the hub sends on request (password-reset links, member invites), an
    // hour: per sender (the user, or the IP while signed out) and per target
    // address, so nobody floods an inbox through the hub.
    'mail_per_sender_per_hour' => (int) env('MAIL_RATE_LIMIT_SENDER', 20),
    'mail_per_address_per_hour' => (int) env('MAIL_RATE_LIMIT_ADDRESS', 5),

    // Image uploads (request images on both API surfaces, the logo) one user
    // may make an hour; one budget across the human and the agent API.
    'uploads_per_hour' => (int) env('UPLOAD_RATE_LIMIT', 60),

    // The largest image file one may upload (request images, the logo), in
    // MB. The SPA reads it from the installation payload.
    'image_max_mb' => (int) env('IMAGE_MAX_MB', 3),

    // The largest image one may upload, in megapixels (width x height as the
    // file declares it). Checked before decoding: a 3 MB PNG can declare a
    // canvas that takes gigabytes to decode.
    'image_max_megapixels' => (int) env('IMAGE_MAX_MEGAPIXELS', 40),

];
