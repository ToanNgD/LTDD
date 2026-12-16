<?php

return [
    'meal_registration_days' => (int) env('MEAL_REGISTRATION_DAYS', 7),
    'meal_registration_cutoff' => env('MEAL_REGISTRATION_CUTOFF', '08:00'),
    'meal_service_start' => env('MEAL_SERVICE_START', '11:30'),
    'meal_distribution_minutes' => (int) env('MEAL_DISTRIBUTION_MINUTES', 60),
];
