<?php

// Strings of the e-mails sent by MyWallet (views in resources/views/mail).
return [
    'hello' => 'Hello :name,',
    'button_fallback' => 'If the button does not work, copy this link into your browser:',
    'badge' => ['backoffice' => 'Back-office'],
    'footer' => [
        'auto' => 'This is an automatic message, please do not reply.',
        'tagline' => 'Save and send money with MTN MoMo.',
    ],
    'roles' => ['super_admin' => 'Super admin', 'admin' => 'Administrator', 'support' => 'Support'],
    'admin_code' => [
        'subject' => 'Your MyWallet verification code: :code',
        'title' => 'Your sign-in code',
        'preheader' => 'Use this code to finish signing in to the back-office. Valid 10 minutes.',
        'intro' => 'Enter this code on the verification page to finish signing in to the MyWallet back-office.',
        'validity' => 'Valid for 10 minutes',
        'note' => 'Never share this code. If you did not try to sign in, change your password right away.',
        'text' => 'Your MyWallet back-office verification code is: :code (valid 10 minutes).',
    ],
    'admin_reset' => [
        'subject' => 'Reset your MyWallet back-office password',
        'title' => 'Choose a new password',
        'preheader' => 'The link is valid for 60 minutes.',
        'intro' => 'A password reset was requested for your MyWallet back-office account. Click the button below to choose a new one. The link is valid for 60 minutes and can be used once.',
        'button' => 'Choose a new password',
        'note' => 'If you did not ask for this, ignore this e-mail: your password stays unchanged.',
        'text' => "Open this link to choose a new password (valid 60 minutes):\n:url",
    ],
    'admin_invite' => [
        'subject' => 'You are invited to the MyWallet back-office',
        'title' => 'Join the MyWallet team',
        'preheader' => 'Create your back-office access. The invitation is valid 7 days.',
        'intro' => ':inviter invites you to the MyWallet back-office with the role :role. Click the button to choose your name and password.',
        'button' => 'Accept the invitation',
        'note' => 'This invitation is valid for 7 days. If you were not expecting it, ignore this e-mail.',
        'text' => "You are invited to the MyWallet back-office. Accept the invitation here (valid 7 days):\n:url",
    ],
];
