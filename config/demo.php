<?php

/**
 * Demo / seed data configuration.
 *
 * The seeded dataset is fictional staff on the undeliverable hospital.com
 * domain, so seeded notifications cannot reach a real inbox. The one
 * exception is an optional real administrator account, kept in config so its
 * email address stays out of version control and can be overridden in tests.
 *
 * Set REAL_ADMIN_EMAIL in .env to create it; leave it blank to skip.
 */
return [

    'real_admin_email' => env('REAL_ADMIN_EMAIL', ''),
    'real_admin_name' => env('REAL_ADMIN_NAME', 'System Administrator'),
    'real_admin_department' => env('REAL_ADMIN_DEPARTMENT', 'Information Technology'),
    'real_admin_emp_id' => env('REAL_ADMIN_EMP_ID', 'EMP-0000'),
    'real_admin_password' => env('REAL_ADMIN_PASSWORD', 'password'),

];
