<?php

return [
    // Units deducted per successful URL validation call.
    'cost_per_call' => (int) env('UNITS_PER_URL_VALIDATION', 2),

    // Metric name written to usage_events so billing sees the same units.
    'metric' => 'url_validation',

    // Endpoint recorded in the transaction history.
    'endpoint' => '/api/v1/customer/url-validations',
];
