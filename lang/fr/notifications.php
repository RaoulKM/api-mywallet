<?php

return [
    'categories' => ['operations' => 'Opérations', 'savings' => 'Épargne', 'security' => 'Sécurité'],
    'types' => [
        'transfer_success' => ['title' => 'Transfert réussi', 'body' => ':name a reçu :amount.'],
        'transfer_received' => ['title' => 'Argent reçu', 'body' => ':name vous a envoyé :amount sur votre numéro MoMo.'],
        'transfer_failed' => ['title' => 'Transfert non abouti', 'body' => "Le paiement de :amount vers :name n'a pas été validé. Rien n'a été débité."],
        'transfer_refunded' => ['title' => 'Transfert remboursé', 'body' => ':amount rendus sur votre numéro MoMo.'],
        'refund_failed' => ['title' => 'Remboursement en cours', 'body' => 'Notre équipe finalise le remboursement de :amount. Vous serez prévenu.'],
        'deposit_success' => ['title' => 'Versement réussi', 'body' => ':amount versés sur « :savings ».'],
        'auto_deposit' => ['title' => 'Versement automatique', 'body' => ':amount versés sur « :savings ».'],
        'auto_deposit_failed' => ['title' => 'Versement automatique non abouti', 'body' => "Le versement de :amount sur « :savings » n'a pas été validé."],
        'withdrawal_success' => ['title' => 'Retrait effectué', 'body' => ':amount envoyés sur votre numéro MoMo depuis « :savings ».'],
        'withdrawal_failed' => ['title' => 'Retrait non abouti', 'body' => ':amount ont été remis sur « :savings ».'],
        'savings_unlock_soon' => ['title' => 'Épargne bientôt débloquée', 'body' => '« :savings » sera disponible le :date.'],
        'savings_unlocked' => ['title' => 'Épargne débloquée', 'body' => '« :savings » est disponible : vous pouvez retirer votre argent.'],
        'goal_progress' => ['title' => 'Objectif à :percent %', 'body' => 'Plus que :left pour « :savings ».'],
        'goal_reached' => ['title' => 'Objectif atteint', 'body' => 'Bravo ! « :savings » a atteint :goal.'],
        'new_login' => ['title' => 'Nouvelle connexion', 'body' => 'Connexion depuis un nouvel appareil (:device).'],
        'biometric_enabled' => ['title' => 'Empreinte activée', 'body' => 'Connexion par empreinte activée sur :device.'],
        'pin_changed' => ['title' => 'Code secret modifié', 'body' => "Votre code secret a été modifié. Si ce n'est pas vous, contactez le support."],
        'pin_reset' => ['title' => 'Code secret réinitialisé', 'body' => 'Transferts et retraits sont bloqués 24 h par sécurité.'],
    ],
];
