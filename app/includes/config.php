<?php
// Vercel-friendly config:
// - Use environment variables for DB
// - Base URL defaults to "" (root) so links work on Vercel preview/prod domains

return [
  'db' => [
    'host'    => getenv('DB_HOST') ?: 'localhost',
    'port'    => getenv('DB_PORT') ?: 3306,
    'name'    => getenv('DB_NAME') ?: 'dental_clinic',
    'user'    => getenv('DB_USER') ?: 'root',
    'pass'    => getenv('DB_PASS') ?: '',
    'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
  ],
  'app' => [
    // Example: https://your-app.vercel.app (optional)
    // Leave empty to make URLs relative to current domain.
    'base_url' => getenv('APP_BASE_URL') ?: '',
  ],
];
