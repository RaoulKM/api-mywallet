<?php

return [
    // Currency shown and stored everywhere (app, PDF, admin). The MoMo API currency is separate
    // (config/momo.php): the MTN sandbox only accepts EUR, production uses XAF.
    'currency' => env('APP_CURRENCY', 'XAF'),

    // Public URL of the admin app (password reset links in e-mails)
    'admin_url' => env('ADMIN_APP_URL', 'http://localhost:3001'),

    'otp' => [
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'resend_cooldown_seconds' => 60,
        // En développement : le code est écrit dans les logs et renvoyé dans la réponse (dev_code).
        'expose_in_response' => env('OTP_EXPOSE_IN_RESPONSE', false),
    ],
    'pin' => [
        'max_attempts' => 5,
        'lock_minutes' => 30,
    ],
    'pin_reset_lock_hours' => 24,
    'country_code' => '237',

    // Valeurs par défaut des paramètres modifiables dans le back-office (table settings)
    'settings_defaults' => [
        'limits.deposit_min' => 100,
        'limits.transfer_min' => 100,
        'limits.transfer_max' => 500000,
        'limits.transfer_daily' => 1000000,
        'limits.withdrawal_max' => 500000,
        'fees.transfer_percent' => 0,
        'fees.transfer_fixed' => 0,
        'momo.max_disbursement_attempts' => 3,
        'momo.poll_timeout_minutes' => 5,
        'momo.max_refund_attempts' => 3,
    ],
];
