# Déployer l'API MyWallet sur Oracle Cloud (gratuit)

Ce guide met l'API Laravel en ligne sur une machine virtuelle **Oracle Cloud « Always Free »**, avec HTTPS, le worker MoMo et le cron. Comptez environ 45 minutes la première fois.

Fichiers de ce dossier :

| Fichier | Rôle |
|---|---|
| `install.sh` | Installe tout le serveur (à lancer une fois, puis à chaque changement de domaine ou de config). Peut être relancé sans risque. |
| `update.sh` | Met à jour le code après un `git push` (pull, composer, migrations, caches, worker). |

---

## Étape 0. Avant de commencer (sur ton PC)

1. Pousse la dernière version du backend **avec ce dossier `deploy/`** sur GitHub :
   ```powershell
   cd D:\IMP\MyWallet\mywallet-backend
   git add deploy
   git commit -m "Scripts de déploiement Oracle"
   git push
   ```
2. Garde sous la main tes clés MoMo (fichier `.env` local) et, si tu en as un, l'accès à ton nom de domaine.

---

## Étape 1. Créer le compte Oracle Cloud

1. Va sur <https://www.oracle.com/cloud/free/> et clique **Start for free**.
2. Renseigne ton e-mail, ton pays (Cameroun) et ton nom.
3. **Home Region** : ce choix est **définitif**, et les machines gratuites ne peuvent être créées que là. Prends une région proche, par exemple **France Central (Paris)**, **France South (Marseille)** ou **South Africa Central (Johannesburg)**.
4. Une carte bancaire est demandée pour vérifier ton identité. Une petite pré-autorisation peut apparaître puis être annulée ; tant que tu restes sur l'offre gratuite, rien n'est facturé.
5. Attends l'e-mail « Your account is ready » (de quelques minutes à quelques heures).

> Conseil : Oracle peut récupérer une machine gratuite restée **inactive** (CPU sous 20 % pendant 7 jours). Pour l'éviter, tu peux passer le compte en **Pay As You Go** (menu *Billing > Upgrade*). Tu restes gratuit tant que tu ne dépasses pas les limites Always Free, mais la carte peut alors être débitée si tu crées des ressources payantes : n'en crée pas.

---

## Étape 2. Créer la machine virtuelle

1. Console Oracle > menu ☰ > **Compute > Instances > Create instance**.
2. **Name** : `mywallet-api`.
3. **Image** : clique *Change image* > **Canonical Ubuntu 24.04** (pas « Minimal »).
4. **Shape** : clique *Change shape* :
   - Recommandé : **Ampere** > `VM.Standard.A1.Flex`, **2 OCPU** et **12 Go** de mémoire (le maximum gratuit actuel).
   - Si Oracle affiche *Out of capacity* : réessaie plus tard ou dans un autre *Availability Domain*, ou prends **AMD** > `VM.Standard.E2.1.Micro` (1 Go de RAM ; le script ajoute 2 Go de swap, ça suffit pour démarrer).
5. **Networking** : laisse *Create new virtual cloud network* et coche **Assign a public IPv4 address**.
6. **Add SSH keys** : choisis **Generate a key pair for me** et clique **Save private key**. Range le fichier (par exemple `C:\Users\<toi>\.ssh\oracle-mywallet.key`). Sans lui, tu ne pourras plus te connecter.
7. **Boot volume** : laisse la taille par défaut (environ 50 Go, gratuit jusqu'à 200 Go au total).
8. Clique **Create**. Quand l'état passe à **Running**, note l'**adresse IP publique** affichée.

---

## Étape 3. Ouvrir les ports 80 et 443 dans Oracle

Il y a **deux pare-feux**. Le script s'occupe de celui de la machine (iptables) ; celui-ci se règle dans la console :

1. Sur la page de l'instance, clique sur le **Subnet** (section *Primary VNIC*).
2. Onglet **Security** (ou *Security Lists*) > **Default Security List** > **Add Ingress Rules**.
3. Ajoute une règle :
   - Source CIDR : `0.0.0.0/0`
   - IP Protocol : `TCP`
   - Destination Port Range : `80,443`
4. **Add Ingress Rules**. (La règle SSH port 22 existe déjà.)

---

## Étape 4. (Facultatif) Ton nom de domaine

- **Tu as un domaine** (par ex. `mywallet.cm`) : chez ton registrar, crée un enregistrement **A** `api` → *IP publique de la VM*. Tu utiliseras `DOMAIN=api.mywallet.cm`.
- **Tu n'as pas de domaine** : rien à faire. Le script utilise automatiquement `<ip-avec-tirets>.sslip.io` (par ex. `141-145-12-34.sslip.io`), un service gratuit qui pointe déjà vers ton IP, avec un vrai certificat HTTPS.

---

## Étape 5. Se connecter en SSH (depuis Windows)

Dans **PowerShell** :

```powershell
# une seule fois : protéger la clé (sinon SSH la refuse)
icacls "$env:USERPROFILE\.ssh\oracle-mywallet.key" /inheritance:r /grant:r "$($env:USERNAME):R"

ssh -i "$env:USERPROFILE\.ssh\oracle-mywallet.key" ubuntu@<IP_PUBLIQUE>
```

Réponds `yes` à la première question. Tu es connecté quand l'invite devient `ubuntu@mywallet-api:~$`.

---

## Étape 6. Lancer l'installation

Toujours dans PowerShell (dans une **autre** fenêtre, pas dans la session SSH), copie le script sur le serveur :

```powershell
scp -i "$env:USERPROFILE\.ssh\oracle-mywallet.key" D:\IMP\MyWallet\mywallet-backend\deploy\oracle\install.sh ubuntu@<IP_PUBLIQUE>:~/
```

Puis, dans la session SSH :

```bash
# Sans domaine (sslip.io automatique) :
sudo CERTBOT_EMAIL=ton.email@exemple.com bash install.sh

# Avec ton domaine :
sudo DOMAIN=api.mywallet.cm CERTBOT_EMAIL=ton.email@exemple.com bash install.sh
```

Ce qui peut arriver :

- **Le dépôt `api-mywallet` est privé** : le script s'arrête et affiche une clé qui commence par `ssh-ed25519`. Sur GitHub : dépôt **api-mywallet > Settings > Deploy keys > Add deploy key**, colle la clé, laisse *Allow write access* décoché, valide. Puis relance la même commande.
- **Premier lancement** : le script crée le `.env` de production, la base `my_wallet_db` (avec un mot de passe aléatoire déjà écrit dans le `.env`) et la clé `APP_KEY`. À la fin, il liste ce qu'il te reste à remplir.

---

## Étape 7. Compléter le `.env` sur le serveur

```bash
sudo nano /var/www/mywallet/.env
```

À renseigner (ne mets jamais ces valeurs dans Git) :

| Variable | Valeur |
|---|---|
| `MOMO_COLLECTION_SUBSCRIPTION_KEY`, `MOMO_COLLECTION_API_USER`, `MOMO_COLLECTION_API_KEY` | tes clés Collection (comme en local) |
| `MOMO_DISBURSEMENT_SUBSCRIPTION_KEY`, `MOMO_DISBURSEMENT_API_USER`, `MOMO_DISBURSEMENT_API_KEY` | tes clés Disbursement |
| `MOMO_TARGET_ENVIRONMENT`, `MOMO_BASE_URL`, `MOMO_CURRENCY` | `sandbox` / `https://sandbox.momodeveloper.mtn.com` / `EUR` pour les tests |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | un vrai SMTP (par ex. Gmail avec mot de passe d'application, Brevo, Mailtrap). **Obligatoire** : sinon le code de connexion admin n'arrive jamais |
| `SMS_ENABLED`, `SMS_API_URL`, `SMS_API_TOKEN` | à ton choix. `false` = pas de SMS et tous les codes valent `SMS_DEFAULT_CODE` (bien pour une démo, pas pour de vrais utilisateurs) |
| `ADMIN_APP_URL` | déjà mis à `https://mywallet-admin.vercel.app` |

Déjà réglés par le script (et réimposés à chaque lancement) : `APP_ENV=production`, `APP_DEBUG=false`, `OTP_EXPOSE_IN_RESPONSE=false`, `APP_URL` et `MOMO_CALLBACK_BASE_URL` = `https://<ton domaine>`, et toute la partie `DB_*`.

Enregistre (`Ctrl+O`, `Entrée`, `Ctrl+X`), puis **relance le script** pour recharger la config et redémarrer le worker :

```bash
sudo bash install.sh
```

Crée ensuite ton premier super admin :

```bash
sudo -u www-data php /var/www/mywallet/artisan admin:create ton.email@exemple.com
```

Vérifie MoMo :

```bash
sudo -u www-data php /var/www/mywallet/artisan momo:diagnose
```

> **Callbacks MoMo (sandbox)** : MTN n'envoie les callbacks qu'au domaine déclaré comme `providerCallbackHost` lors de la création de l'API user. Si tes API users actuels ont été créés avec ton URL ngrok, recrée-les pour le nouveau domaine :
> ```bash
> sudo -u www-data php /var/www/mywallet/artisan momo:provision-sandbox collection --callback-host=<ton domaine>
> sudo -u www-data php /var/www/mywallet/artisan momo:provision-sandbox disbursement --callback-host=<ton domaine>
> ```
> puis remplace les `MOMO_*_API_USER` / `MOMO_*_API_KEY` dans le `.env` et relance `sudo bash install.sh`. Même sans callbacks, les paiements aboutissent grâce au polling (worker + cron).

Test final dans le navigateur : `https://<ton domaine>/up` doit afficher une page verte « Application up ».

---

## Étape 8. Brancher les applications sur la nouvelle API

### Frontends Vercel (site utilisateur et admin)

Pour **chacun** des deux projets Vercel (`mywallet-frontend` et `mywallet-admin`) :

1. Vercel > projet > **Settings > Environment Variables**.
2. Modifie `BACKEND_URL` = `https://<ton domaine>` (sans `/api` ni `/` final), pour l'environnement **Production**.
3. **Deployments** > dernier déploiement > menu `⋯` > **Redeploy**. C'est indispensable : l'URL est figée au moment du build.

Ensuite tu peux arrêter ngrok, `php artisan serve` et le worker sur ton PC.

### Application mobile Flutter

L'URL de l'API est fixée à la compilation (sans `/api/v1`) :

```powershell
cd D:\IMP\MyWallet\mywallet-mobile
flutter build apk --release --dart-define=API_BASE_URL=https://<ton domaine>
```

L'APK se trouve dans `build\app\outputs\flutter-apk\app-release.apk`. Comme l'API est maintenant en HTTPS, tu pourras retirer `usesCleartextTraffic` (Android) et `NSAllowsArbitraryLoads` (iOS) avant une publication sur les stores.

---

## Au quotidien

| Besoin | Commande (sur le serveur) |
|---|---|
| Déployer une nouvelle version après `git push` | `sudo bash /var/www/mywallet/deploy/oracle/update.sh` |
| Après une modification du `.env` | `sudo bash ~/install.sh` (ou `update.sh`) |
| Voir les erreurs Laravel | `sudo tail -f /var/www/mywallet/storage/logs/laravel-$(date +%F).log` |
| Voir le worker | `sudo supervisorctl status` et `sudo tail -f /var/www/mywallet/storage/logs/worker.log` |
| Sauvegarder la base | `sudo mysqldump my_wallet_db > ~/backup-$(date +%F).sql` |

Le certificat HTTPS se renouvelle tout seul. Pense à faire une sauvegarde régulière de la base et à la télécharger sur ton PC (`scp`).
