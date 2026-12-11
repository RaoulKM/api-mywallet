# MyWallet : variables d'environnement de production

Trois applications à déployer :

| App | Dossier | Rôle | Port par défaut |
|---|---|---|---|
| **API** (Laravel 13) | `mywallet-backend/` | API REST, MoMo, PDF, back-office | 443 derrière Nginx/Apache (PHP-FPM) |
| **Frontend** (Next.js) | `frontend/` | site / app web utilisateur | 3000 |
| **Admin** (Next.js) | `admin/` | back-office | 3001 |

Les deux apps Next.js appellent l'API **via leur propre serveur** (`/api/*` est relayé vers `BACKEND_URL`) : pas de CORS à configurer, et aucune clé n'est exposée au navigateur.

> Les valeurs ci-dessous sont des **exemples**. Ne commitez jamais un vrai `.env` ; renseignez les secrets dans le panneau de votre hébergeur (Forge, Coolify, Render, Vercel…) ou directement sur le serveur.

---

## 1. API Laravel (`mywallet-backend/.env`)

### Application

| Variable | Exemple production | Obligatoire | Rôle |
|---|---|---|---|
| `APP_NAME` | `MyWallet` | oui | Nom affiché (PDF, e-mails) |
| `APP_ENV` | `production` | oui | Active le mode production |
| `ADMIN_APP_URL` | `https://mywallet-admin.vercel.app` | oui | Adresse de l'app admin, utilisée dans les liens « mot de passe oublié » |
| `APP_KEY` | `base64:…` | **oui, secret** | Chiffrement des données sensibles. Générer une fois : `php artisan key:generate --show`. Ne pas le changer ensuite |
| `APP_DEBUG` | `false` | oui | **Toujours `false` en production** (sinon les erreurs 500 exposent des détails) |
| `APP_URL` | `https://api.mywallet.cm` | oui | URL publique de l'API (liens des avatars) |
| `APP_TIMEZONE` | `Africa/Douala` | non | Fuseau horaire (défaut : Africa/Douala) |
| `APP_LOCALE` | `en` | non | Langue par défaut (`en` ou `fr`) |
| `APP_FALLBACK_LOCALE` | `en` | non | Langue de secours |
| `LOG_CHANNEL` | `daily` | non | Logs journaliers dans `storage/logs` |
| `LOG_LEVEL` | `warning` | non | Moins verbeux qu'en dev |
| `BCRYPT_ROUNDS` | `12` | non | Coût du hachage des PIN / mots de passe |

### Base de données

| Variable | Exemple | Obligatoire | Rôle |
|---|---|---|---|
| `DB_CONNECTION` | `mysql` (ou `pgsql`) | oui | Moteur utilisé |
| `DB_HOST` | `127.0.0.1` | oui | Hôte |
| `DB_PORT` | `3306` (pgsql : `5432`) | oui | Port |
| `DB_DATABASE` | `mywallet` | oui | Nom de la base |
| `DB_USERNAME` | `mywallet` | oui | Utilisateur dédié (pas `root`) |
| `DB_PASSWORD` | `<mot de passe fort>` | **oui, secret** | |
| `DB_ENGINE` | `InnoDB` | non (MySQL) | Force InnoDB (transactions + clés étrangères) |

### Cache, files d'attente, sessions

| Variable | Exemple | Obligatoire | Rôle |
|---|---|---|---|
| `QUEUE_CONNECTION` | `database` (ou `redis`) | oui | File du polling MoMo. **Un worker doit tourner en permanence** (voir plus bas) |
| `CACHE_STORE` | `database` (ou `redis`) | oui | Jetons MoMo, codes de vérification admin, appareils de confiance, paramètres |
| `SESSION_DRIVER` | `database` | non | L'API utilise des jetons Bearer, les sessions servent peu |
| `REDIS_HOST` / `REDIS_PASSWORD` / `REDIS_PORT` | `127.0.0.1` / `<secret>` / `6379` | si Redis | |

### OTP / SMS

| Variable | Exemple | Obligatoire | Rôle |
|---|---|---|---|
| `OTP_EXPOSE_IN_RESPONSE` | `false` | oui | **Toujours `false` en production** (sinon le code OTP est renvoyé dans la réponse) |
| `SMS_ENABLED` | `true` | oui | `false` : aucun SMS, tous les codes valent `SMS_DEFAULT_CODE` (tests, démo). `true` : code aléatoire envoyé par SMS. **`true` en production réelle.** |
| `SMS_DEFAULT_CODE` | `123456` | si `SMS_ENABLED=false` | Code unique accepté quand le service SMS est coupé (6 chiffres) |
| `MTN_ONLY` | `true` | non | `true` : seuls les numéros MTN Mobile Money sont acceptés (erreur `OPERATOR_NOT_SUPPORTED`). `false` : contrôle coupé (numéros de test du sandbox). |
| `MTN_PREFIXES` | `67,650,651,652,653,654,680,681,682,683,684` | non | Débuts de numéro (après 237) reconnus comme MTN Cameroun. |
| `SMS_API_URL` | `https://…/send` | si `SMS_ENABLED=true` | Adresse de la passerelle SMS (POST JSON `to`, `from`, `message`) |
| `SMS_API_TOKEN` | *(secret)* | si `SMS_ENABLED=true` | Jeton envoyé en `Authorization: Bearer` |
| `SMS_SENDER_ID` | `MyWallet` | non | Nom d'expéditeur affiché sur le téléphone |

Si la passerelle de votre fournisseur attend un autre format, seule la classe `App\Services\Sms\HttpSmsSender` est à adapter. En cas d'échec d'envoi, l'API répond `SMS_SEND_FAILED` (503) et le code n'est pas enregistré.

### MTN Mobile Money

| Variable | Sandbox | Production (MTN Cameroun) | Obligatoire | Rôle |
|---|---|---|---|---|
| `MOMO_TARGET_ENVIRONMENT` | `sandbox` | `mtncameroon` | oui | En-tête `X-Target-Environment` |
| `MOMO_BASE_URL` | `https://sandbox.momodeveloper.mtn.com` | `https://proxy.momoapi.mtn.com` | oui | URL de l'API MoMo (à confirmer avec MTN lors du passage en production) |
| `MOMO_CURRENCY` | `EUR` | `XAF` | oui | Devise envoyée à l'API MoMo uniquement (le sandbox n'accepte que EUR) |
| `APP_CURRENCY` | `XAF` | `XAF` | non | Devise affichée et enregistrée partout (app, PDF, admin). Défaut XAF |
| `MOMO_CALLBACK_BASE_URL` | `https://<sous-domaine>.ngrok-free.dev` | `https://api.mywallet.cm` | recommandé | URL publique HTTPS de l'API. Les callbacks arrivent sur `/api/v1/momo/callback/{referenceId}`. Vide = polling seul. Le domaine doit être celui déclaré comme `providerCallbackHost` de l'API user |
| `MOMO_POLL_INTERVAL` | `15` | `15` | non | Secondes entre deux vérifications de statut |
| `MOMO_HTTP_TIMEOUT` | `20` | `20` | non | Délai max d'un appel MoMo (s) |
| `MOMO_COLLECTION_SUBSCRIPTION_KEY` | `<clé>` | `<clé>` | **oui, secret** | Clé d'abonnement Collection (dépôts, collecte des transferts) |
| `MOMO_COLLECTION_API_USER` | `<uuid>` | `<uuid fourni par MTN>` | **oui, secret** | |
| `MOMO_COLLECTION_API_KEY` | `<clé>` | `<clé fournie par MTN>` | **oui, secret** | |
| `MOMO_DISBURSEMENT_SUBSCRIPTION_KEY` | `<clé>` | `<clé>` | **oui, secret** | Clé d'abonnement Disbursement (retraits, versements, remboursements) |
| `MOMO_DISBURSEMENT_API_USER` | `<uuid>` | `<uuid fourni par MTN>` | **oui, secret** | |
| `MOMO_DISBURSEMENT_API_KEY` | `<clé>` | `<clé fournie par MTN>` | **oui, secret** | |

En sandbox, les API user / key se génèrent avec `php artisan momo:provision-sandbox collection|disbursement --callback-host=<domaine>`. En production, c'est MTN qui les fournit (portail partenaire).

### E-mail (facultatif)

**Obligatoire** depuis que l’admin reçoit son code de connexion et ses liens « mot de passe oublié » par e-mail : `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` (secret), `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. Exemple Gmail : `smtp.gmail.com`, port 587, mot de passe d’application Google. Tant que `MAIL_MAILER=log`, le code est écrit dans `storage/logs/laravel.log` (et renvoyé en `dev_code` si `OTP_EXPOSE_IN_RESPONSE=true`).

### Modèle `.env` de production (API)

```dotenv
APP_NAME=MyWallet
APP_ENV=production
APP_KEY=base64:REMPLACER
APP_DEBUG=false
APP_URL=https://api.mywallet.cm
APP_TIMEZONE=Africa/Douala
APP_LOCALE=en
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mywallet
DB_USERNAME=mywallet
DB_PASSWORD=REMPLACER
DB_ENGINE=InnoDB

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

OTP_EXPOSE_IN_RESPONSE=false
SMS_ENABLED=true
SMS_API_URL=
SMS_API_TOKEN=
SMS_SENDER_ID=MyWallet

MOMO_TARGET_ENVIRONMENT=mtncameroon
MOMO_BASE_URL=https://proxy.momoapi.mtn.com
MOMO_CURRENCY=XAF
MOMO_CALLBACK_BASE_URL=https://api.mywallet.cm
MOMO_POLL_INTERVAL=15
MOMO_COLLECTION_SUBSCRIPTION_KEY=REMPLACER
MOMO_COLLECTION_API_USER=REMPLACER
MOMO_COLLECTION_API_KEY=REMPLACER
MOMO_DISBURSEMENT_SUBSCRIPTION_KEY=REMPLACER
MOMO_DISBURSEMENT_API_USER=REMPLACER
MOMO_DISBURSEMENT_API_KEY=REMPLACER
```

### À lancer sur le serveur de l'API

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan admin:create vous@exemple.com          # premier super admin
```

Deux processus permanents (Supervisor / systemd) :
- `php artisan queue:work --tries=3` : polling MoMo et suite automatique des transferts ;
- `php artisan schedule:work` (ou une tâche cron `* * * * * php artisan schedule:run`) : filet de sécurité MoMo chaque minute et dépôts automatiques à 8 h.

Après chaque modification du `.env` : `php artisan config:cache`, puis redémarrer le worker (`php artisan queue:restart`).

---

## 2. Frontend utilisateur (`frontend/.env.production`)

| Variable | Exemple production | Obligatoire | Rôle |
|---|---|---|---|
| `BACKEND_URL` | `https://api.mywallet.cm` | **oui** | URL de l'API Laravel, sans `/api` ni `/` final. Le serveur Next relaie `/api/*` et `/storage/*` vers elle. **Doit être définie au moment du `next build`** (les redirections sont figées dans le build), puis aussi au démarrage |
| `PORT` | `3000` | non | Port de `next start` |
| `NODE_ENV` | `production` | non | Défini automatiquement par `next build` / `next start` |

```dotenv
BACKEND_URL=https://api.mywallet.cm
```

Commandes : `npm ci && npm run build && npm run start`.

---

## 3. Back-office admin (`admin/.env.production`)

| Variable | Exemple production | Obligatoire | Rôle |
|---|---|---|---|
| `BACKEND_URL` | `https://api.mywallet.cm` | **oui** | Même rôle que pour le frontend (à définir au build et au démarrage) |
| `PORT` | `3001` | non | Le script `start` utilise déjà `-p 3001` |
| `NODE_ENV` | `production` | non | Automatique |

```dotenv
BACKEND_URL=https://api.mywallet.cm
```

Commandes : `npm ci && npm run build && npm run start`. Conseil : servez l'admin sur un sous-domaine séparé (ex. `admin.mywallet.cm`), si possible restreint par IP ou VPN, en plus du code par e-mail.

---

## Récapitulatif des secrets

| Secret | App | Où le trouver |
|---|---|---|
| `APP_KEY` | API | `php artisan key:generate --show` (une seule fois) |
| `DB_PASSWORD` | API | votre hébergeur de base de données |
| `MOMO_*_SUBSCRIPTION_KEY`, `MOMO_*_API_USER`, `MOMO_*_API_KEY` | API | portail MTN MoMo (sandbox) ou MTN (production) |
| (futur) clés du fournisseur SMS | API | fournisseur SMS choisi |

Les apps Next.js n'ont **aucun secret** : seule l'URL de l'API leur est nécessaire.
