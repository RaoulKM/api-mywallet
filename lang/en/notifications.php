<?php

return [
    'categories' => ['operations' => 'Operations', 'savings' => 'Savings', 'security' => 'Security'],
    'types' => [
        'transfer_success' => ['title' => 'Transfer successful', 'body' => ':name received :amount.'],
        'transfer_received' => ['title' => 'Money received', 'body' => ':name sent you :amount on your MoMo number.'],
        'transfer_failed' => ['title' => 'Transfer not completed', 'body' => 'The payment of :amount to :name was not approved. Nothing was debited.'],
        'transfer_refunded' => ['title' => 'Transfer refunded', 'body' => ':amount returned to your MoMo number.'],
        'refund_failed' => ['title' => 'Refund in progress', 'body' => 'Our team is completing the refund of :amount. We will let you know.'],
        'deposit_success' => ['title' => 'Deposit successful', 'body' => ':amount added to ":savings".'],
        'auto_deposit' => ['title' => 'Automatic deposit', 'body' => ':amount added to ":savings".'],
        'auto_deposit_failed' => ['title' => 'Automatic deposit not completed', 'body' => 'The deposit of :amount to ":savings" was not approved.'],
        'withdrawal_success' => ['title' => 'Withdrawal completed', 'body' => ':amount sent to your MoMo number from ":savings".'],
        'withdrawal_failed' => ['title' => 'Withdrawal not completed', 'body' => ':amount were put back on ":savings".'],
        'savings_unlock_soon' => ['title' => 'Savings unlocking soon', 'body' => '":savings" will be available on :date.'],
        'savings_unlocked' => ['title' => 'Savings unlocked', 'body' => '":savings" is available: you can withdraw your money.'],
        'goal_progress' => ['title' => 'Goal at :percent%', 'body' => 'Only :left left for ":savings".'],
        'goal_reached' => ['title' => 'Goal reached', 'body' => 'Well done! ":savings" reached :goal.'],
        'new_login' => ['title' => 'New sign-in', 'body' => 'Sign-in from a new device (:device).'],
        'biometric_enabled' => ['title' => 'Fingerprint enabled', 'body' => 'Fingerprint sign-in enabled on :device.'],
        'pin_changed' => ['title' => 'PIN changed', 'body' => 'Your PIN was changed. If this was not you, contact support.'],
        'pin_reset' => ['title' => 'PIN reset', 'body' => 'Transfers and withdrawals are blocked for 24 h for your security.'],
    ],
];
