<?php

return [
    'meal_cost' => (int) env('MEAL_COST', 60000),
    'meal_registration_days' => (int) env('MEAL_REGISTRATION_DAYS', 14),
    'meal_registration_cutoff' => env('MEAL_REGISTRATION_CUTOFF', '08:00'),
];
