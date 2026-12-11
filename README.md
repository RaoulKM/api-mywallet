# MyWallet : backend (Laravel 13 + PostgreSQL)

API REST de l'application MyWallet : épargne (libre / bloquée) et transferts automatiques entre utilisateurs via **MTN MoMo** (Collection + Disbursement), plus l'API du back-office.

- Schéma de la base : [`docs/database-schema.md`](docs/database-schema.md) (diagramme + cycle de vie d'un transfert)
- Collection Postman : [`docs/postman/`](docs/postman) (importer `MyWallet.postman_collection.json` + l'environnement `MyWallet-local`)
- Toutes les routes : `php artisan route:list --path=api`

## Organisation du code

```
app/Http/Controllers/Api/V1/
  Auth/  Profile/  Savings/  Transfers/  History/  Documents/  MoMo/
  Admin/ Auth/ Dashboard/ Users/ Savings/ Transfers/ Refunds/ MoMo/ Audit/ Settings/ Admins/ Reports/
app/Http/Resources/  Auth/  Savings/  Transfers/
routes/api.php                 charge un fichier de routes par module
routes/api/v1/*.php            app mobile (auth, profile, savings, transfers, history, documents, momo)
routes/api/v1/admin/*.php      back-office
config/errors.php              catalogue des erreurs (code, statut HTTP, message en + fr)
lang/en, lang/fr               messages, statuts, documents PDF, validation
```

## Langues (anglais par défaut)

La langue de chaque réponse est choisie dans cet ordre : `?lang=fr`, en-tête `X-Locale: fr`, langue enregistrée de l'utilisateur (`locale` à l'inscription ou via `PATCH me`), en-tête `Accept-Language`, sinon `en`. La réponse renvoie `Content-Language`. Les reçus, relevés et rapports PDF suivent la même langue.

## Format des erreurs

Toutes les erreurs (métier, validation, 401, 403, 404, 429, 500) ont la même forme :

```json
{ "success": false, "error": { "code": "SAVINGS_LOCKED", "message": "This savings is locked until 2027-09-01.", "status": 423 } }
```

Validation : `error.code = "VALIDATION_ERROR"` et le détail par champ dans `error.details.fields`. Pour ajouter une erreur : une entrée dans `config/errors.php` (status, en, fr), puis `throw new ApiException('MON_CODE', ['param' => …]);`.

## Démarrage

Prérequis : PHP 8.3+ (extensions pdo_pgsql, mbstring, gd, intl, zip), Composer, PostgreSQL 14+.

```bash
composer install
cp .env.example .env && php artisan key:generate
# renseigner DB_* puis :
php artisan migrate --seed          # --seed = 2 utilisateurs de démo (PIN 1234), jamais en production
php artisan admin:create vous@exemple.com   # super admin ; à chaque connexion un code est envoyé par e-mail
php artisan storage:link

php artisan serve                   # API sur http://127.0.0.1:8000/api/v1
php artisan queue:work              # traite le polling MoMo
php artisan schedule:work           # filet de sécurité MoMo (chaque minute) + dépôts automatiques (8 h)
```

### Windows (PowerShell)

Le dossier `vendor/` n'est pas livré : lancez toujours `composer install` en premier, sinon toute commande `php artisan` échoue avec `Class "Illuminate\Foundation\Application" not found`.

```powershell
cd D:\IMP\MyWallet\mywallet-backend
composer install
copy .env.example .env
php artisan key:generate
# éditer .env : DB_DATABASE, DB_USERNAME, DB_PASSWORD (base PostgreSQL créée au préalable)
php artisan migrate --seed
php artisan serve
```

Si `composer install` signale une extension manquante, activez-la dans `php.ini` (retirez le `;` devant) : `extension=pdo_pgsql`, `extension=pgsql`, `extension=gd`, `extension=intl`, `extension=zip`, `extension=fileinfo`, `extension=mbstring`, `extension=openssl`, `extension=curl`. Vérifiez avec `php -m`.

Tests : `php artisan test` (25 tests, MoMo simulé, base `mywallet_test`).

## MTN MoMo (sandbox)

1. Créez un compte sur https://momodeveloper.mtn.com et abonnez-vous aux produits **Collection** et **Disbursement** : copiez les deux *Primary keys* dans `MOMO_COLLECTION_SUBSCRIPTION_KEY` et `MOMO_DISBURSEMENT_SUBSCRIPTION_KEY`.
2. Générez les identifiants API :
   ```bash
   php artisan momo:provision-sandbox collection
   php artisan momo:provision-sandbox disbursement
   ```
   et collez les lignes affichées dans `.env`.
3. Sandbox : devise **EUR** obligatoire (`MOMO_CURRENCY=EUR`). Production MTN Cameroun : `MOMO_TARGET_ENVIRONMENT=mtncameroon`, `MOMO_CURRENCY=XAF`, URL de production.
4. Callbacks : mettez l'URL publique HTTPS de l'API dans `MOMO_CALLBACK_BASE_URL`. Sans cela, le polling suffit.

Les clés restent côté serveur. Chaque appel MoMo a son propre `X-Reference-Id` (UUID) enregistré dans `momo_operations` ; le callback n'est jamais cru sur parole : il déclenche une relecture du statut auprès de MoMo.

## OTP / SMS en développement

Aucun SMS réel n'est envoyé : `LogSmsSender` écrit le code dans `storage/logs/laravel.log`, et avec `OTP_EXPOSE_IN_RESPONSE=true` le code est aussi renvoyé dans la réponse (`dev_code`). Pour la production, implémentez `App\Services\Sms\SmsSender` (fournisseur SMS ou Firebase) et liez-le dans `AppServiceProvider`.

## Flux principaux

| Flux | Endpoints |
|---|---|
| Inscription | `POST auth/otp/request` (purpose=signup) → `POST auth/otp/verify` → `POST auth/register` |
| Connexion | `POST auth/login` (numéro + PIN, blocage 30 min après 5 erreurs) |
| PIN oublié | `POST auth/otp/request` (purpose=pin_reset) → `auth/otp/verify` → `POST auth/pin/reset` (date de naissance + n° de pièce) : transferts et retraits bloqués 24 h |
| Profil | `GET/PATCH me`, `POST me/avatar`, `PUT me/pin`, `GET me/sessions` |
| Accueil | `GET home` |
| Épargne | `GET/POST savings`, `GET/PATCH/DELETE savings/{id}`, `POST savings/{id}/deposits`, `POST savings/{id}/withdrawals` (PIN) |
| Transfert | `POST transfers/preview`, `POST transfers` (PIN), `GET transfers/{ref}` |
| Historique | `GET history?type=&status=&from=&to=` |
| Documents | `GET receipts/{ref}?format=pdf|html`, `GET statements?from=&to=&format=pdf|csv` |
| Callback MoMo | `PUT/POST momo/callback/{referenceId}` |
| Notifications | `GET notifications?filter=all|unread|operations|savings|security`, `GET notifications/unread-count`, `POST notifications/{id}/read`, `POST notifications/read-all`, `DELETE notifications/{id}` |
| Empreinte digitale | `POST me/biometric` (PIN → secret de l'appareil), `GET me/biometric`, `DELETE me/biometric/{device_id}`, `POST auth/biometric/login` (numéro + device_id + secret, secret renouvelé à chaque connexion). Transferts et retraits acceptent `device_id` + `biometric_secret` à la place du `pin`. |

**Notifications** : créées automatiquement (transfert réussi / reçu / non abouti / remboursé, versement et versement automatique, retrait, objectif 50 %, 75 % et atteint, nouvelle connexion, code modifié, empreinte activée). Rappels de déblocage des épargnes bloquées (J-3 et jour J) par la commande planifiée `savings:unlock-reminders` (08:05, Douala) : le `schedule:run` doit tourner (cron).

**Transfert automatique** : requesttopay au payeur (montant + frais) → si SUCCESSFUL, versement automatique au destinataire → en cas d'échec, nouvelle tentative (3 max, réglable) → sinon remboursement automatique de l'expéditeur (3 tentatives) → sinon `refund_failed`, relance depuis le back-office.

**Back-office** (`/api/v1/admin`) : connexion e-mail + mot de passe puis code à 6 chiffres reçu par e-mail (`auth/login` → `auth/verify`, `trust_device` = plus de code pendant 30 jours sur cet appareil), mot de passe oublié (`auth/password/forgot` → `auth/password/reset`), `momo/operations/{id}/refresh`, `overview`, `users` (+ suspend / reactivate), `savings`, `deposits`, `withdrawals`, `transfers` (+ retry / refund), `refunds` (+ retry), `momo/logs`, `audit`, `settings` (plafonds, frais, tentatives), `admins` (+ invite / disable), `reports/monthly?month=YYYY-MM&format=json|pdf|csv`, `exports/{users|transfers|savings|withdrawals|refunds}`.

## Réglementaire

Conserver l'épargne des clients exige un agrément COBAC ou un partenaire agréé (banque / EMF). À régler avant toute mise en production.

## Paiements MoMo : diagnostic

```powershell
php artisan momo:diagnose                                   # config, file d'attente, jetons, soldes, opérations bloquées
php artisan momo:diagnose --pay=46733123454 --amount=100    # vrai requesttopay sandbox + suivi du statut
php artisan momo:diagnose --payout=46733123450              # vrai transfer (Disbursement)
php artisan momo:diagnose --fix-stuck                       # revérifie tout de suite les opérations en attente
```

Une opération en attente est revérifiée auprès de MoMo à chaque fois que l'app la consulte (au plus toutes les 3 s), par le worker (`php artisan queue:work`) et par le planificateur (`php artisan schedule:work`). Une demande de paiement non validée sur le téléphone expire après `momo.poll_timeout_minutes` (5 min par défaut, réglable dans Paramètres).

Les PDF affichent les logos MyWallet et Finitrans centrés : déposez le logo Finitrans en `public/brand/finitrans.png` (sinon un logotype texte est utilisé).
