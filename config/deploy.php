<?php

// Used once by "php artisan app:first-setup" when a new, empty server is started

return [
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),

    // true: fill an empty database with the example users, products and reviews
    'demo_data' => env('DEMO_DATA', false),
];
