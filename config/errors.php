<?php

/*
|--------------------------------------------------------------------------
| API error catalogue
|--------------------------------------------------------------------------
| Every error returned by the API has a stable code (used by the mobile app
| and the back-office), an HTTP status and a message in English and French.
| Placeholders such as :min are replaced at runtime.
|
| Usage: throw new ApiException('SAVINGS_LOCKED', ['date' => '31/12/2026']);
*/

return [

    // ---------- Generic ----------
    'VALIDATION_ERROR' => ['status' => 422, 'en' => 'Some fields are invalid.', 'fr' => 'Certains champs sont invalides.'],
    'UNAUTHENTICATED' => ['status' => 401, 'en' => 'Please sign in to continue.', 'fr' => 'Veuillez vous connecter pour continuer.'],
    'FORBIDDEN' => ['status' => 403, 'en' => 'You are not allowed to perform this action.', 'fr' => 'Vous n\'êtes pas autorisé à effectuer cette action.'],
    'NOT_FOUND' => ['status' => 404, 'en' => 'The requested resource was not found.', 'fr' => 'La ressource demandée est introuvable.'],
    'METHOD_NOT_ALLOWED' => ['status' => 405, 'en' => 'This method is not allowed on this route.', 'fr' => 'Cette méthode n\'est pas autorisée sur cette route.'],
    'TOO_MANY_REQUESTS' => ['status' => 429, 'en' => 'Too many requests. Please try again in a moment.', 'fr' => 'Trop de requêtes. Réessayez dans un instant.'],
    'HTTP_ERROR' => ['status' => 400, 'en' => 'The request could not be processed.', 'fr' => 'La requête n\'a pas pu être traitée.'],
    'SERVER_ERROR' => ['status' => 500, 'en' => 'An unexpected error occurred. Please try again later.', 'fr' => 'Une erreur inattendue est survenue. Réessayez plus tard.'],
    'SERVICE_UNAVAILABLE' => ['status' => 503, 'en' => 'The service is temporarily unavailable.', 'fr' => 'Le service est temporairement indisponible.'],

    // ---------- Phone / OTP ----------
    'INVALID_PHONE' => ['status' => 422, 'en' => 'Invalid phone number.', 'fr' => 'Numéro de téléphone invalide.'],
    'OPERATOR_NOT_SUPPORTED' => ['status' => 422, 'en' => 'Operator not supported yet. MyWallet only works with MTN Mobile Money numbers.', 'fr' => "Opérateur non pris en charge pour l'instant. MyWallet fonctionne uniquement avec les numéros MTN Mobile Money."],
    'INVALID_RECIPIENT_PHONE' => ['status' => 422, 'en' => 'Invalid recipient phone number.', 'fr' => 'Numéro du destinataire invalide.'],
    'OTP_COOLDOWN' => ['status' => 429, 'en' => 'Please wait before requesting a new code.', 'fr' => 'Veuillez patienter avant de redemander un code.'],
    'OTP_EXPIRED' => ['status' => 422, 'en' => 'This code has expired. Request a new one.', 'fr' => 'Code expiré. Demandez un nouveau code.'],
    'OTP_TOO_MANY_ATTEMPTS' => ['status' => 429, 'en' => 'Too many attempts. Request a new code.', 'fr' => 'Trop de tentatives. Demandez un nouveau code.'],
    'SMS_SEND_FAILED' => ['status' => 503, 'en' => 'We could not send the SMS. Please try again in a moment.', 'fr' => "Impossible d'envoyer le SMS. Réessayez dans un instant."],
    'OTP_INVALID' => ['status' => 422, 'en' => 'Incorrect code.', 'fr' => 'Code incorrect.'],
    'VERIFICATION_EXPIRED' => ['status' => 422, 'en' => 'Verification expired. Please start again.', 'fr' => 'Vérification expirée. Recommencez.'],

    // ---------- Account / PIN ----------
    'PHONE_TAKEN' => ['status' => 409, 'en' => 'An account already exists with this number. Please sign in.', 'fr' => 'Un compte existe déjà avec ce numéro. Connectez-vous.'],
    'INVALID_CREDENTIALS' => ['status' => 401, 'en' => 'Incorrect phone number or PIN.', 'fr' => 'Numéro ou PIN incorrect.'],
    'BIOMETRIC_INVALID' => ['status' => 401, 'en' => 'Fingerprint sign-in is no longer valid on this phone. Use your PIN, then enable it again.', 'fr' => "La connexion par empreinte n'est plus valide sur ce téléphone. Utilisez votre code, puis réactivez-la."],
    'INVALID_PIN' => ['status' => 422, 'en' => 'Incorrect PIN.', 'fr' => 'PIN incorrect.'],
    'PIN_LOCKED' => ['status' => 423, 'en' => 'Too many attempts. Try again after :time or use "Forgot PIN".', 'fr' => 'Trop d\'essais. Réessayez après :time ou utilisez « PIN oublié ».'],
    'IDENTITY_MISMATCH' => ['status' => 422, 'en' => 'The identity details do not match our records.', 'fr' => 'Les informations d\'identité ne correspondent pas.'],
    'ACCOUNT_SUSPENDED' => ['status' => 403, 'en' => 'Your account is suspended. Please contact support.', 'fr' => 'Votre compte est suspendu. Contactez le support.'],
    'ACCOUNT_SECURITY_LOCK' => ['status' => 423, 'en' => 'Transfers and withdrawals are blocked for 24 hours after a PIN reset.', 'fr' => 'Transferts et retraits sont bloqués 24 h après une réinitialisation du PIN.'],

    // ---------- Savings ----------
    'SAVINGS_CLOSED' => ['status' => 422, 'en' => 'This savings account is closed.', 'fr' => 'Cette épargne est clôturée.'],
    'SAVINGS_LOCKED' => ['status' => 423, 'en' => 'This savings is locked until :date.', 'fr' => 'Épargne bloquée jusqu\'au :date.'],
    'SAVINGS_NOT_EMPTY' => ['status' => 422, 'en' => 'Withdraw the balance before closing this savings.', 'fr' => 'Retirez d\'abord le solde avant de clôturer.'],
    'UNLOCK_DATE_EARLIER' => ['status' => 422, 'en' => 'The unlock date can only be moved later.', 'fr' => 'La date de déblocage peut seulement être repoussée.'],
    'INSUFFICIENT_BALANCE' => ['status' => 422, 'en' => 'Insufficient savings balance.', 'fr' => 'Solde de l\'épargne insuffisant.'],
    'DEPOSIT_TOO_LOW' => ['status' => 422, 'en' => 'The minimum deposit is :min.', 'fr' => 'Le dépôt minimum est de :min.'],
    'WITHDRAWAL_TOO_HIGH' => ['status' => 422, 'en' => 'The maximum withdrawal is :max.', 'fr' => 'Le retrait maximum est de :max.'],

    // ---------- Transfers / refunds ----------
    'SELF_TRANSFER' => ['status' => 422, 'en' => 'You cannot send money to yourself.', 'fr' => 'Vous ne pouvez pas vous envoyer de l\'argent.'],
    'AMOUNT_OUT_OF_LIMITS' => ['status' => 422, 'en' => 'The amount must be between :min and :max.', 'fr' => 'Le montant doit être compris entre :min et :max.'],
    'DAILY_LIMIT_REACHED' => ['status' => 422, 'en' => 'Daily transfer limit reached.', 'fr' => 'Plafond journalier de transfert atteint.'],
    'TRANSFER_NOT_RETRYABLE' => ['status' => 422, 'en' => 'This transfer cannot be retried in its current state.', 'fr' => 'Ce transfert ne peut pas être relancé dans son état actuel.'],
    'TRANSFER_NOT_REFUNDABLE' => ['status' => 422, 'en' => 'This transfer cannot be refunded in its current state.', 'fr' => 'Ce transfert ne peut pas être remboursé dans son état actuel.'],
    'REFUND_EXISTS' => ['status' => 409, 'en' => 'A refund is already in progress for this transfer.', 'fr' => 'Un remboursement est déjà en cours pour ce transfert.'],
    'REFUND_NOT_RETRYABLE' => ['status' => 422, 'en' => 'Only a failed refund can be retried.', 'fr' => 'Seul un remboursement échoué peut être relancé.'],

    // ---------- Mobile Money ----------
    'MOMO_UNAVAILABLE' => ['status' => 503, 'en' => 'Mobile Money is temporarily unavailable. Please try again later.', 'fr' => 'Mobile Money est temporairement indisponible. Réessayez plus tard.'],

    // ---------- Back-office ----------
    'ADMIN_INVALID_CREDENTIALS' => ['status' => 401, 'en' => 'Incorrect email or password.', 'fr' => 'E-mail ou mot de passe incorrect.'],
    'ADMIN_DISABLED' => ['status' => 403, 'en' => 'This administrator account is inactive.', 'fr' => 'Compte administrateur inactif.'],
    'CHALLENGE_EXPIRED' => ['status' => 401, 'en' => 'Your session expired. Please sign in again.', 'fr' => 'Session expirée. Reconnectez-vous.'],
    'INVALID_2FA_CODE' => ['status' => 401, 'en' => 'Incorrect verification code.', 'fr' => 'Code de vérification incorrect.'],
    'INVITATION_INVALID' => ['status' => 422, 'en' => 'This invitation is invalid or has expired.', 'fr' => 'Invitation invalide ou expirée.'],
    'ADMIN_INVALID_PASSWORD' => ['status' => 422, 'en' => 'Incorrect password.', 'fr' => 'Mot de passe incorrect.'],
    'RESET_TOKEN_INVALID' => ['status' => 422, 'en' => 'This reset link is invalid or has expired. Ask for a new one.', 'fr' => 'Ce lien de réinitialisation est invalide ou a expiré. Demandez-en un nouveau.'],
    'SUPER_ADMIN_ONLY' => ['status' => 403, 'en' => 'Reserved for super administrators.', 'fr' => 'Réservé aux super administrateurs.'],
    'CANNOT_DISABLE_SELF' => ['status' => 422, 'en' => 'You cannot disable your own account.', 'fr' => 'Impossible de vous désactiver vous-même.'],
];
