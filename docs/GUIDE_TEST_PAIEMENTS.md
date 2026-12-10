# Guide de test des paiements MyWallet (sandbox MTN MoMo)

## 1. Avant chaque session de test

Dans `D:\IMP\MyWallet\mywallet-backend` :

```powershell
php artisan migrate          # applique les nouvelles migrations (passage en XAF)
php artisan config:clear     # à refaire après CHAQUE modification du .env
php artisan queue:restart    # le worker relit la config
```

Puis ouvre **4 terminaux** et laisse-les tourner :

| Terminal | Commande | Rôle |
|---|---|---|
| 1 | `php artisan serve` | API sur http://127.0.0.1:8000 |
| 2 | `php artisan queue:work --tries=3` | exécute les appels MoMo et le suivi des statuts |
| 3 | `php artisan schedule:work` | relance toutes les minutes les opérations encore en attente |
| 4 | `ngrok http 8000` | URL publique pour le callback MoMo |

Si l'URL ngrok change, mets-la dans `MOMO_CALLBACK_BASE_URL` (et `BACKEND_URL` sur Vercel), puis `config:clear` + `queue:restart`.

Front : `npm run dev` dans `frontend` (port 3000) et dans `admin` (port 3001).

## 2. Vérifier que MoMo répond

```powershell
php artisan momo:diagnose
```

Tu dois voir : environnement `sandbox`, devise MoMo `EUR` (obligatoire en sandbox, l'app affiche XAF), jetons Collection et Disbursement **OK**, worker actif, aucune opération bloquée.

Test complet d'un aller-retour (affiche chaque réponse MoMo) :

```powershell
php artisan momo:diagnose --pay=56733123453 --payout=56733123453 --amount=100
```

Débloquer d'anciennes opérations restées en attente : `php artisan momo:diagnose --fix-stuck`.

## 3. Numéros de test sandbox

À saisir dans l'app sans indicatif (ou avec, l'app normalise). Le résultat dépend du numéro :

| Numéro | Résultat MoMo | Ce que tu dois voir dans l'app |
|---|---|---|
| 46733123450 | FAILED | Échec avec motif affiché |
| 46733123451 | REJECTED | Refusé par le payeur |
| 46733123452 | TIMEOUT | Expiré |
| 46733123453 | ONGOING | En attente puis expiré après 5 min |
| 46733123454 | PENDING | En attente puis expiré après 5 min |
| tout autre numéro (ex. 56733123453) | SUCCESSFUL | Réussi en quelques secondes |

En sandbox il n'y a **pas** de vrai téléphone à valider : le statut est simulé par MoMo.

## 4. Scénarios à dérouler

1. **Inscription / connexion** : crée un compte, le code SMS apparaît dans la réponse (`dev_code`) et dans `storage/logs/laravel.log`.
2. **Dépôt épargne réussi** : crée une épargne libre, dépose 1 000 XAF depuis 56733123453 → statut Réussi, solde mis à jour, reçu PDF téléchargeable.
3. **Dépôt refusé** : même chose avec 46733123451 → Refusé, solde inchangé, motif en français.
4. **Dépôt en attente** : 46733123454 → reste En attente, passe en Expiré après 5 min (réglage « délai d'approbation » dans l'admin).
5. **Retrait** : retire 500 XAF d'une épargne libre → le solde est réservé, puis Réussi. Une épargne bloquée refuse le retrait avant la date.
6. **Transfert réussi** : payeur 56733123453 → destinataire 56733123460 → collecte puis versement automatique, reçu avec la flèche expéditeur → destinataire.
7. **Transfert avec versement en échec** : destinataire 46733123450 → 3 tentatives, puis remboursement automatique du payeur (visible dans Admin → Remboursements).
8. **Solde masqué** : sur l'accueil, touche l'œil, saisis ton PIN → solde visible 5 min. 5 erreurs = blocage 30 min.
9. **Admin** : connexion e-mail + mot de passe → page Vérification, code à 6 chiffres. En local (`MAIL_MAILER=log`) le code s'affiche à l'écran et dans le log. Coche « Faire confiance à cet appareil » pour ne plus le saisir pendant 30 jours. Teste aussi « Mot de passe oublié ».
10. **Journal MoMo** : Admin → Journal MoMo, chaque appel et chaque réponse sont listés, bouton « Rafraîchir » pour relire un statut.

## 5. Si un paiement reste en attente

1. Regarde le terminal du worker : une ligne `FAIL` = erreur de config. Lis `storage/logs/laravel.log`.
2. `php artisan config:clear` puis `php artisan queue:restart`.
3. `php artisan queue:failed` pour voir les jobs morts, `php artisan queue:retry all` pour les relancer.
4. `php artisan momo:diagnose --fix-stuck`.
5. Ouvrir le détail de l'opération dans l'app relit aussi le statut chez MoMo.

## 6. Passage en production (rappel)

- `MOMO_TARGET_ENVIRONMENT` = valeur fournie par MTN (ex. `mtncameroon`), `MOMO_CURRENCY=XAF`, nouvelles clés de production.
- Un vrai SMTP (`MAIL_MAILER=smtp`) : sans lui, les admins ne reçoivent pas leur code.
- `OTP_EXPOSE_IN_RESPONSE=false`, `APP_DEBUG=false`.
- Worker et scheduler lancés en continu par l'hébergeur (Supervisor/cron).
