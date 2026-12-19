<?php

return [
    'otp' => [
        // Disabled by default even in local environments. It must be
        // deliberately enabled together with the local-only simulation driver.
        'enabled' => env('CUSTOMER_TRACKING_SMS_OTP_ENABLED', false),
        'expires_minutes' => (int) env('CUSTOMER_TRACKING_SMS_OTP_EXPIRES_MINUTES', 5),
        'resend_cooldown_seconds' => (int) env('CUSTOMER_TRACKING_SMS_OTP_RESEND_COOLDOWN_SECONDS', 60),
        'max_attempts' => (int) env('CUSTOMER_TRACKING_SMS_OTP_MAX_ATTEMPTS', 5),
        'send_rate_per_hour' => (int) env('CUSTOMER_TRACKING_SMS_OTP_SEND_RATE_PER_HOUR', 5),
        'verify_rate_per_15_minutes' => (int) env('CUSTOMER_TRACKING_SMS_OTP_VERIFY_RATE_PER_15_MINUTES', 10),
    ],
];
