<?php

// Textes des e-mails envoyés par MyWallet (vues dans resources/views/mail).
return [
    'hello' => 'Bonjour :name,',
    'button_fallback' => 'Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :',
    'badge' => ['backoffice' => 'Back-office'],
    'footer' => [
        'auto' => 'Ceci est un message automatique, merci de ne pas y répondre.',
        'tagline' => 'Épargnez et envoyez de l’argent avec MTN MoMo.',
    ],
    'roles' => ['super_admin' => 'Super admin', 'admin' => 'Administrateur', 'support' => 'Support'],
    'admin_code' => [
        'subject' => 'Votre code de vérification MyWallet : :code',
        'title' => 'Votre code de connexion',
        'preheader' => 'Utilisez ce code pour terminer votre connexion au back-office. Valable 10 minutes.',
        'intro' => 'Saisissez ce code sur la page de vérification pour terminer votre connexion au back-office MyWallet.',
        'validity' => 'Valable 10 minutes',
        'note' => 'Ne communiquez jamais ce code. Si vous n’avez pas tenté de vous connecter, changez votre mot de passe sans attendre.',
        'text' => 'Votre code de vérification du back-office MyWallet est : :code (valable 10 minutes).',
    ],
    'admin_reset' => [
        'subject' => 'Réinitialisez votre mot de passe du back-office MyWallet',
        'title' => 'Choisissez un nouveau mot de passe',
        'preheader' => 'Le lien est valable 60 minutes.',
        'intro' => 'Une réinitialisation du mot de passe de votre compte back-office MyWallet a été demandée. Cliquez sur le bouton ci-dessous pour en choisir un nouveau. Le lien est valable 60 minutes et ne sert qu’une fois.',
        'button' => 'Choisir un nouveau mot de passe',
        'note' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail : votre mot de passe reste inchangé.',
        'text' => "Ouvrez ce lien pour choisir un nouveau mot de passe (valable 60 minutes) :\n:url",
    ],
    'admin_invite' => [
        'subject' => 'Vous êtes invité(e) sur le back-office MyWallet',
        'title' => 'Rejoignez l’équipe MyWallet',
        'preheader' => 'Créez votre accès au back-office. L’invitation est valable 7 jours.',
        'intro' => ':inviter vous invite sur le back-office MyWallet avec le rôle :role. Cliquez sur le bouton pour choisir votre nom et votre mot de passe.',
        'button' => 'Accepter l’invitation',
        'note' => 'Cette invitation est valable 7 jours. Si vous ne l’attendiez pas, ignorez cet e-mail.',
        'text' => "Vous êtes invité(e) sur le back-office MyWallet. Acceptez l’invitation ici (valable 7 jours) :\n:url",
    ],
];
