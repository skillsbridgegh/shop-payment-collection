<?php

return [
    // From your Hubtel merchant account.
    'pos_sales_id' => env('HUBTEL_POS_SALES_ID'),
    'api_id' => env('HUBTEL_API_ID'),
    'api_key' => env('HUBTEL_API_KEY'),

    'base_url' => env('HUBTEL_BASE_URL', 'https://rip.hubtel.com/api/proxy'),

    // Subscription price in GHS, charged every month.
    'price' => (float) env('SUBSCRIPTION_PRICE', 150),

    // Password for /admin. The admin area stays closed while this is empty.
    'admin_password' => env('ADMIN_PASSWORD'),
];
