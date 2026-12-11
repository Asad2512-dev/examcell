<?php

return [
    'enabled' => env('AUTOMATION_ENABLED', true),
    'tries' => (int) env('AUTOMATION_TRIES', 3),
    'timeout' => 300,
    'email' => env('AUTOMATION_EMAIL', false),
    'rules' => [
        'prepare' => ['name' => 'Prepare date sheet', 'description' => 'Validate papers, enrollments and teachers; generate a conflict-free draft.', 'trigger' => 'Completed examination setup'],
        'arrange' => ['name' => 'Seating and invigilation', 'description' => 'Seat students and assign department teachers and reserve cover.', 'trigger' => 'Approved date sheet'],
        'admit' => ['name' => 'Admit cards', 'description' => 'Generate private QR cards in a queued batch and notify eligible students.', 'trigger' => 'Published examination'],
        'remind' => ['name' => 'Examination and marks reminders', 'description' => 'Send upcoming exam reminders and deadline/overdue notices.', 'trigger' => 'Daily'],
        'results' => ['name' => 'Draft results', 'description' => 'Calculate complete submitted marks using approved grading rules.', 'trigger' => 'All marks submitted'],
        'publish' => ['name' => 'Scheduled result publication', 'description' => 'Publish only approved results at the configured publication time.', 'trigger' => 'Approved results due for release'],
        'summary' => ['name' => 'Examination summary', 'description' => 'Record progress, missing marks and result totals for administrator review.', 'trigger' => 'Daily'],
    ],
];
