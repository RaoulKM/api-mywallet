# MyWallet : schéma de la base de données

Base : **PostgreSQL 16** (compatible MySQL 8 sans changement de migration).
Montants en `DECIMAL(15,2)`. Devise : `EUR` dans le sandbox MoMo, `XAF` en production.
Numéros au format international sans `+` (ex. `2376XXXXXXXX`).

## Diagramme

```mermaid
erDiagram
    users ||--o{ savings_accounts : possede
    users ||--o{ savings_transactions : effectue
    savings_accounts ||--o{ savings_transactions : contient
    users ||--o{ transfers : "envoie (sender_id)"
    users |o--o{ transfers : "recoit (recipient_id)"
    transfers ||--o{ refunds : "peut donner lieu a"
    users ||--o{ refunds : rembourse
    savings_transactions ||--o{ momo_operations : "operable"
    transfers ||--o{ momo_operations : "operable (collecte + versements)"
    refunds ||--o{ momo_operations : "operable"
    momo_operations ||--o{ momo_api_logs : journalise
    admins ||--o{ admin_audit_logs : trace
    admins |o--o{ refunds : "lance (manuel)"
    admins |o--o{ settings : modifie
    admins |o--o{ admins : invite
    users ||--o{ personal_access_tokens : "jetons API"

    users {
        bigint id PK
        uuid uuid UK
        string first_name
        string last_name
        string phone UK "2376XXXXXXXX"
        string email UK "nullable"
        date birth_date "verification identite"
        string id_document_type
        string id_document_number
        string pin "hash"
        string status "active|suspended|closed"
        tinyint pin_failed_attempts
        timestamp pin_locked_until
        timestamp sensitive_ops_locked_until "24h apres PIN oublie"
        timestamp phone_verified_at
        timestamp last_login_at
        timestamp deleted_at
    }
    otp_codes {
        bigint id PK
        string phone
        string purpose "signup|login|pin_reset|phone_change"
        string code_hash
        tinyint attempts
        timestamp expires_at
        timestamp verified_at
        string verification_token UK
    }
    savings_accounts {
        bigint id PK
        uuid uuid UK
        bigint user_id FK
        string name
        string type "libre|bloquee"
        decimal balance
        string currency
        decimal goal_amount "optionnel"
        date unlock_date "si bloquee"
        bool auto_deposit_enabled
        decimal auto_deposit_amount
        tinyint auto_deposit_day "1-28"
        date next_auto_deposit_on
        string status "active|closed"
    }
    savings_transactions {
        bigint id PK
        string reference UK "MW-DEP / MW-WDR"
        bigint user_id FK
        bigint savings_account_id FK
        string type "deposit|withdrawal"
        decimal amount
        decimal fee
        string msisdn
        string status "pending|successful|failed|expired"
        bool is_auto
        decimal balance_after
        string failure_reason
        timestamp completed_at
    }
    transfers {
        bigint id PK
        string reference UK "MW-TRF"
        bigint sender_id FK
        bigint recipient_id FK "nullable"
        string sender_msisdn
        string recipient_msisdn
        decimal amount
        decimal fee
        string note
        string status "pending|collected|disbursing|successful|failed|expired|refund_pending|refunded|refund_failed"
        tinyint disbursement_attempts "max 3"
        string failure_reason
        timestamp collected_at
        timestamp completed_at
    }
    refunds {
        bigint id PK
        string reference UK "MW-RFD"
        bigint transfer_id FK
        bigint user_id FK
        string msisdn
        decimal amount
        string status "pending|processing|successful|failed"
        tinyint attempts
        bigint initiated_by_admin_id FK "nullable"
    }
    momo_operations {
        bigint id PK
        uuid reference_id UK "X-Reference-Id"
        string product "collection|disbursement"
        string kind "requesttopay|transfer"
        string operable_type "morph"
        bigint operable_id "morph"
        string msisdn
        decimal amount
        string external_id
        string status "CREATED|PENDING|SUCCESSFUL|FAILED|EXPIRED|TIMEOUT"
        string financial_transaction_id
        string reason
        tinyint attempt "1 a 3"
        smallint poll_count
        timestamp callback_received_at
        timestamp completed_at
    }
    momo_api_logs {
        bigint id PK
        bigint momo_operation_id FK
        string product
        string method
        string endpoint
        json request_body "sans secrets"
        smallint response_status
        json response_body
        int duration_ms
        string direction "outbound|callback"
    }
    admins {
        bigint id PK
        string name
        string email UK
        string password
        string role "super_admin|admin|support"
        text two_factor_secret "chiffre"
        timestamp two_factor_confirmed_at
        string status "invited|active|disabled"
        bigint invited_by FK
    }
    admin_audit_logs {
        bigint id PK
        bigint admin_id FK
        string action
        string target_type
        bigint target_id
        json data
    }
    settings {
        string key PK
        json value
        bigint updated_by FK
    }
```

## Cycle de vie d'un transfert

```mermaid
stateDiagram-v2
    [*] --> pending : requesttopay (Collection) envoyé au payeur
    pending --> failed : FAILED (refus / solde insuffisant)
    pending --> expired : EXPIRED ou délai dépassé
    pending --> collected : SUCCESSFUL
    collected --> disbursing : transfer (Disbursement) vers le destinataire
    disbursing --> successful : SUCCESSFUL
    disbursing --> disbursing : FAILED, nouvelle tentative (max 3)
    disbursing --> refund_pending : 3 échecs
    refund_pending --> refunded : remboursement SUCCESSFUL
    refund_pending --> refund_failed : remboursement FAILED (relance admin)
    refund_failed --> refund_pending : relance admin
```

## Règles métier portées par le schéma

- **Idempotence MoMo** : chaque appel a son `momo_operations.reference_id` (UUID v4) unique, réutilisé pour le polling ; une nouvelle tentative crée une nouvelle ligne avec `attempt + 1`.
- **Épargne bloquée** : retrait refusé tant que `unlock_date` n'est pas atteinte.
- **PIN oublié** : `sensitive_ops_locked_until = now + 24h` bloque transferts et retraits.
- **Solde épargne** : mis à jour uniquement quand l'opération MoMo passe à `SUCCESSFUL` (dépôt) ; pour un retrait, le montant est réservé (débité) à la demande et recrédité si MoMo échoue.
- **Paramètres** (`settings`) : `limits.transfer_max`, `limits.transfer_daily`, `limits.withdrawal_max`, `limits.deposit_min`, `fees.transfer_percent`, `momo.max_disbursement_attempts`, `momo.poll_timeout_minutes`.

## user_notifications (11 Dec 2026)
In-app notifications (bell + Notifications screen). `type` (transfer_success, transfer_received, transfer_failed, transfer_refunded, refund_failed, deposit_success, auto_deposit, auto_deposit_failed, withdrawal_success, withdrawal_failed, savings_unlock_soon, savings_unlocked, goal_progress, goal_reached, new_login, biometric_enabled, pin_changed, pin_reset), `category` (operations | savings | security), `data` JSON (placeholders), `reference` (operation), `read_at`. Texts rendered from lang/{en,fr}/notifications.php in the reader's locale. API: GET/POST /api/v1/notifications…

## biometric_devices (11 Dec 2026)
Fingerprint sign-in. `user_id`, `device_id` (unique per user), `device_name`, `secret_hash` (SHA-256 of a random 256-bit secret kept in the phone's secure storage behind the biometric check), `last_used_at`. Secret rotated on every fingerprint sign-in; all devices removed on PIN reset. API: POST /me/biometric (PIN), GET /me/biometric, DELETE /me/biometric/{device_id}, POST /auth/biometric/login. Transfers and withdrawals accept `device_id` + `biometric_secret` instead of `pin`.
