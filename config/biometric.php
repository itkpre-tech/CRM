<?php
// Device endpoint is configured on the SERVER, never supplied by a browser request.
return [
    'ams_odbc_dsn' => env('ATTENDANCE_AMS_ODBC_DSN', ''),
    'ams_user' => env('ATTENDANCE_AMS_USER', ''),
    'ams_password' => env('ATTENDANCE_AMS_PASSWORD', ''),
    'ip' => env('BIOMETRIC_IP', '10.0.0.8'),
    'port' => (int) env('BIOMETRIC_PORT', 4370),
    'password' => env('BIOMETRIC_DEVICE_PASSWORD', '0'),
    'python' => env('BIOMETRIC_PYTHON', 'python'),
    'days' => (int) env('BIOMETRIC_SYNC_DAYS', 60),
    'force_udp' => filter_var(env('BIOMETRIC_FORCE_UDP', false), FILTER_VALIDATE_BOOLEAN),
];
