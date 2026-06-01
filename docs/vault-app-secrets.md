# Storing all application secrets in Vault

By default this app only stores **product secrets** in Vault. You can go
further and keep **all** of the application's secrets (APP_KEY, DB password,
mail password, third-party API keys, …) in Vault too, so your `.env` contains
nothing but the Vault connection details.

When enabled, the app reads a single secret bundle from Vault at boot and merges
the values into Laravel's `config()` before the database, mailer or encrypter
need them.

```
.env (everything)                 .env (with Vault config secrets)
─────────────────                 ────────────────────────────────
APP_KEY=base64:...                VAULT_ADDR=...
DB_PASSWORD=...           ──►      VAULT_ROLE_ID=...
MAIL_PASSWORD=...                  VAULT_SECRET_ID=...
AWS_SECRET_ACCESS_KEY=...          VAULT_CONFIG_ENABLED=true
...                                (DB_PASSWORD, APP_KEY, … now come from Vault)
```

> Prerequisite: set up AppRole first — see
> [vault-approle-setup.md](vault-approle-setup.md).

---

## How it works

1. `VaultConfigServiceProvider` runs during registration (before other
   providers consume config).
2. If `VAULT_CONFIG_ENABLED=true`, `VaultConfigLoader` reads the secret bundle
   from the Vault KV path `{VAULT_PATH_PREFIX}/{VAULT_CONFIG_PATH}` (default
   `laravel-vault-sample/config`).
3. The bundle is cached for `VAULT_CONFIG_CACHE_TTL` seconds so Vault is not
   contacted on every request.
4. Each Vault key is mapped to a Laravel config key (see `vault.config.map` in
   `config/vault.php`) and applied with `config()->set()`.

The encrypter, database connection and mailer all read their config lazily, so
the values are in place by the time they are used.

---

## ⚠️ Avoid the bootstrap chicken-and-egg

The cached bundle (and the AppRole token) are stored in the cache store named by
`VAULT_CACHE_STORE` (default **`file`**).

**Do not point `VAULT_CACHE_STORE` at a store that needs a secret you are
loading from Vault.** For example, if your DB password lives in Vault, you can't
cache Vault data in the `database` store — the cache would need the database,
which needs the password, which needs Vault, which needs the cache. The `file`
store has no such dependency.

---

## Step-by-step

### 1. Define which secrets live in Vault

Edit the `config.map` in `config/vault.php` — `'<vault key>' => '<config key>'`:

```php
'config' => [
    // ...
    'map' => [
        'app_key' => 'app.key',
        'db_password' => 'database.connections.mysql.password',
        'mail_password' => 'mail.mailers.smtp.password',

        // Redis — see the note below about shared passwords:
        'redis_password' => 'database.redis.default.password',
        'redis_cache_password' => 'database.redis.cache.password',

        // AWS S3 (filesystem):
        'aws_access_key_id' => 'filesystems.disks.s3.key',
        'aws_secret_access_key' => 'filesystems.disks.s3.secret',

        // AWS SES (mail), if used:
        'aws_ses_key' => 'services.ses.key',
        'aws_ses_secret' => 'services.ses.secret',
    ],
],
```

The corresponding bundle in Vault would look like:

```bash
vault kv put secret/laravel-vault-sample/config \
    app_key="base64:..." \
    db_password="..." \
    mail_password="..." \
    redis_password="..." \
    redis_cache_password="..." \
    aws_access_key_id="AKIA..." \
    aws_secret_access_key="..." \
    aws_ses_key="AKIA..." \
    aws_ses_secret="..."
```

> **One Vault key → one config key.** The map applies each Vault key to a single
> config key. Laravel's `default` and `cache` Redis connections each read their
> own `password`, and the S3 disk and SES mailer keep separate `key`/`secret`
> pairs — so map (and store in Vault) a value per config path. If several
> connections genuinely share one credential, store it under one key per path
> (e.g. `redis_password` and `redis_cache_password` holding the same value), or
> just map the connection(s) you actually use.

### 2. Make sure the AppRole policy can read this path

The policy from the AppRole guide already covers
`secret/data/laravel-vault-sample/*`, which includes the config bundle path. No
change needed unless you customised `VAULT_PATH_PREFIX` / `VAULT_CONFIG_PATH`.

### 3. Seed Vault from your current `.env`

With your secrets still in `.env`, push them into Vault in one go:

```bash
php artisan vault:config-push
```

This reads each mapped config value and writes the bundle to the Vault config
path. Use `--dry-run` to preview without writing:

```bash
php artisan vault:config-push --dry-run
```

You can verify it landed in Vault:

```bash
vault kv get secret/laravel-vault-sample/config
```

### 4. Enable loading and remove the secrets from `.env`

In `.env`:

```dotenv
VAULT_CONFIG_ENABLED=true
VAULT_CONFIG_PATH=config
VAULT_CONFIG_CACHE_TTL=300
VAULT_CONFIG_STRICT=false
```

Then delete the now-redundant secret lines (`APP_KEY`, `DB_PASSWORD`,
`MAIL_PASSWORD`, …). Keep the Vault connection block.

> Keep `APP_KEY` in `.env` until you've confirmed the Vault value works —
> without a valid key the app can't decrypt sessions/cookies.

### 5. Clear cached config and verify

```bash
php artisan config:clear
php artisan vault:config-refresh   # force a fresh fetch + show how many applied
php artisan about                  # sanity-check the app boots
```

---

## Operational notes

- **Cache TTL:** within the TTL the bundle is served from cache. After changing
  a secret in Vault, run `php artisan vault:config-refresh` (or wait out the
  TTL) to pick it up. Set `VAULT_CONFIG_CACHE_TTL=0` to fetch on every boot
  (simplest, but adds a Vault round-trip per boot).
- **`config:cache`:** if you run `php artisan config:cache`, the *non-secret*
  config is compiled, but Vault secrets are still merged at boot by the
  provider, so they stay out of the compiled cache file.
- **Strict mode:** `VAULT_CONFIG_STRICT=true` makes a Vault failure abort the
  boot (fail fast). With `false` (default) the app logs a critical error and
  falls back to whatever is still in `.env`/config defaults.
- **Rotation:** update the secret in Vault, then `vault:config-refresh`. No
  redeploy needed.

---

## Trade-offs

| Approach                         | Pros                                              | Cons                                                  |
| -------------------------------- | ------------------------------------------------- | ----------------------------------------------------- |
| Secrets in `.env`                | Simple, no runtime dependency                     | Secrets on disk in every environment                  |
| **Secrets in Vault (this doc)**  | Central rotation, audit, no secrets in `.env`     | Vault must be reachable at boot (cached after first)  |

For the implementation see `app/Services/Vault/VaultConfigLoader.php`,
`app/Providers/VaultConfigServiceProvider.php` and the `vault:config-*`
commands in `app/Console/Commands/`.
