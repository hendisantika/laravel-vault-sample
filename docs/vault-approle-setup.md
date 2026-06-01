# Creating an AppRole in HashiCorp Vault

This guide walks through setting up HashiCorp Vault so this application can
authenticate with the **AppRole** auth method and store product secrets in the
**KV v2** secrets engine.

The result is a `role_id` and `secret_id` pair that you put in `.env`:

```dotenv
VAULT_AUTH_METHOD=approle
VAULT_ROLE_ID=...
VAULT_SECRET_ID=...
```

> **Why AppRole?** Instead of shipping a long-lived root/admin token with the
> app, the app logs in with a `role_id` + `secret_id` and receives a
> short-lived token scoped to a narrow policy. The token is cached for its
> lease and renewed automatically by the app.

---

## Prerequisites

- The [`vault` CLI](https://developer.hashicorp.com/vault/install) installed.
- A running Vault server (a dev server is fine for local testing — see below).
- An admin/root token for the setup steps only (the app never uses it).

---

## Step 0 — (Local only) start a Vault dev server

For local development you can run Vault in dev mode. **Dev mode is in-memory and
unsealed — never use it in production.**

```bash
vault server -dev -dev-root-token-id="root"
```

In a second terminal, point the CLI at it and log in as root for setup:

```bash
export VAULT_ADDR="http://127.0.0.1:8200"
export VAULT_TOKEN="root"
```

These match the defaults in `.env` (`VAULT_ADDR=http://127.0.0.1:8200`).

> In dev mode the KV v2 engine is already mounted at `secret/`, so you can skip
> Step 1.

---

## Step 1 — Enable the KV v2 secrets engine

The app stores secrets under the mount configured by `VAULT_KV_MOUNT` (default
`secret`) and namespaced by `VAULT_PATH_PREFIX` (default
`laravel-vault-sample`).

```bash
vault secrets enable -path=secret kv-v2
```

If `secret/` is already enabled (as in dev mode) you'll see an
"already in use" error — that's fine, move on.

---

## Step 2 — Write a policy scoped to this app's secrets

Create a policy that only allows access to this app's secret path, nothing
else. The path includes the `data/` and `metadata/` segments that KV v2 uses.

```bash
vault policy write laravel-vault-sample - <<'EOF'
# Read/write/delete secret versions
path "secret/data/laravel-vault-sample/*" {
  capabilities = ["create", "read", "update", "delete"]
}

# Allow permanent deletion of a secret and listing
path "secret/metadata/laravel-vault-sample/*" {
  capabilities = ["read", "list", "delete"]
}
EOF
```

> Adjust `secret` and `laravel-vault-sample` if you changed `VAULT_KV_MOUNT`
> or `VAULT_PATH_PREFIX`.

---

## Step 3 — Enable the AppRole auth method

```bash
vault auth enable approle
```

This mounts AppRole at `auth/approle/` — matching the app's default
`VAULT_APPROLE_MOUNT=approle`. If it's already enabled, ignore the error.

---

## Step 4 — Create the role

Bind the role to the policy from Step 2 and give its tokens a sensible TTL. The
app caches the token for its lease and re-authenticates automatically when it
expires, so a short TTL is fine.

```bash
vault write auth/approle/role/laravel-app \
    token_policies="laravel-vault-sample" \
    token_ttl=1h \
    token_max_ttl=4h \
    secret_id_ttl=0 \
    secret_id_num_uses=0
```

| Field                | Meaning                                                        |
| -------------------- | -------------------------------------------------------------- |
| `token_policies`     | Policy attached to issued tokens (from Step 2).                |
| `token_ttl`          | Lifetime of each login token; the app renews on expiry.        |
| `token_max_ttl`      | Hard cap on token lifetime.                                    |
| `secret_id_ttl=0`    | Secret IDs do not expire (set a duration to rotate them).      |
| `secret_id_num_uses=0` | Secret IDs can be used unlimited times.                      |

---

## Step 5 — Fetch the Role ID

The `role_id` is the non-secret, stable identifier of the role.

```bash
vault read auth/approle/role/laravel-app/role-id
```

```text
Key        Value
---        -----
role_id    f1c3...-....-....-....-...........
```

Copy the value into `.env` as `VAULT_ROLE_ID`.

---

## Step 6 — Generate a Secret ID

The `secret_id` is the credential (like a password). Generate one:

```bash
vault write -f auth/approle/role/laravel-app/secret-id
```

```text
Key                   Value
---                   -----
secret_id             a9b8...-....-....-....-...........
secret_id_accessor    ...
secret_id_ttl         0s
```

Copy `secret_id` into `.env` as `VAULT_SECRET_ID`.

> **Treat the secret_id like a password.** It is shown only once. To rotate it,
> generate a new one and update `.env`; old secret IDs can be revoked with
> `vault write auth/approle/role/laravel-app/secret-id-accessor/destroy ...`.

---

## Step 7 — Configure the application

In your `.env` (these are gitignored — never commit real values):

```dotenv
VAULT_ADDR=http://127.0.0.1:8200
VAULT_KV_MOUNT=secret
VAULT_PATH_PREFIX=laravel-vault-sample

VAULT_AUTH_METHOD=approle
VAULT_APPROLE_MOUNT=approle
VAULT_ROLE_ID=<role_id from Step 5>
VAULT_SECRET_ID=<secret_id from Step 6>
```

Clear the config cache so the new values are picked up:

```bash
php artisan config:clear
```

---

## Step 8 — Verify

Confirm the credentials work by logging in manually (optional):

```bash
vault write auth/approle/login \
    role_id="$VAULT_ROLE_ID" \
    secret_id="$VAULT_SECRET_ID"
```

A successful response includes an `auth.client_token` — exactly what the app
exchanges these credentials for on each login.

Then exercise the app end to end:

```bash
php artisan serve
# Visit http://localhost:8000/products, create a product with a secret,
# and confirm it round-trips. Inspect it directly in Vault with:
vault kv get secret/laravel-vault-sample/products/1
```

If a product's secret is written by the app, you'll see it stored under that
path — and never in the application database.

---

## Troubleshooting

| Symptom                                              | Likely cause / fix                                                                 |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------- |
| `requires a role_id and secret_id`                   | `VAULT_ROLE_ID` / `VAULT_SECRET_ID` empty; run `php artisan config:clear`.         |
| `AppRole login failed: HTTP 400 invalid role or secret id` | Wrong/rotated/expired `secret_id`; generate a new one (Step 6).             |
| `403 permission denied` on read/write                | Policy path doesn't match `VAULT_KV_MOUNT`/`VAULT_PATH_PREFIX` (Step 2).            |
| `Could not reach Vault`                              | `VAULT_ADDR` wrong or Vault not running.                                            |
| TLS certificate errors with self-signed certs        | For local dev only, set `VAULT_VERIFY_TLS=false`.                                   |

---

## How the app uses these credentials

1. On the first secret operation, `AppRoleAuthenticator` POSTs `role_id` +
   `secret_id` to `auth/approle/login` and receives a `client_token`.
2. The token is cached for its `lease_duration` (minus a small leeway).
3. `VaultClient` sends KV v2 requests with that token in the `X-Vault-Token`
   header.
4. If Vault returns `403` (token expired/revoked), the app re-authenticates
   once and retries automatically.

See `app/Services/Vault/` for the implementation.
