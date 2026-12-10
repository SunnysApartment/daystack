<?php

return [
    'require_verified_email' => (bool) env('DAYSTACK_REQUIRE_VERIFIED_EMAIL', false),
    'page_size' => 20,
    'cron_secret' => env('CRON_SECRET'),
];
