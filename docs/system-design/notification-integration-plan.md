# Notification Integration Plan: Verified Admin Bots (Telegram, Discord, Viber)

> **System:** Intelligent AI Camera Hub
> **Status:** Planning only. Nothing in this document has been implemented yet.
> **Builds on:** Alert Channels module (`notification_channels`, `ExternalNotificationService`, `SendExternalNotificationJob`, `NotificationChannelsManager.vue`)
> **Target Stack:** Laravel 13 (PHP 8.3+), PostgreSQL 16, Redis + Horizon, Vue 3.5 / Pinia, Tailwind CSS v4

---

## 1. Goal

Add an interactive bot on **Telegram**, **Discord**, and **Viber**. A person who messages the bot must first prove they are a real, active admin of the Hub. Only after that do they receive the system's notifications as personal (1-to-1) messages.

How this differs from the existing Alert Channels module:

| | Alert Channels (already built) | Verified Admin Bots (this plan) |
| :--- | :--- | :--- |
| Destination | One shared webhook or group chat | A personal DM to each verified admin |
| Identity | None (anyone in the channel sees alerts) | Bound to a Hub `users.id` with an admin role |
| Revocation | Delete the webhook by hand | Stops automatically when a user is demoted or deactivated |
| Interaction | Send only | Two-way commands (`/verify`, `/status`, `/mute`, `/unlink`) |

The two modules run side by side. Alert Channels stays for team or group broadcasts.

---

## 2. Feasibility Summary

All three platforms support this. Everything runs inside Laravel over HTTPS webhooks, so **no extra Node or Python daemon is needed**.

| Platform | Inbound (user → bot) | Outbound (bot → admin DM) | Request Authenticity | Cost / Caveats |
| :--- | :--- | :--- | :--- | :--- |
| **Telegram** | Bot API webhook (`setWebhook`) | `sendMessage` to `chat_id` | `X-Telegram-Bot-Api-Secret-Token` header | Free. Supports deep links (`t.me/<bot>?start=<payload>`). |
| **Discord** | HTTPS Interactions endpoint (slash commands) | `POST /users/@me/channels` to open a DM, then `POST /channels/{id}/messages` | Ed25519 (`X-Signature-Ed25519` + `X-Signature-Timestamp`) | Free. The admin must share at least one server with the bot and allow DMs from server members. No Gateway WebSocket needed. |
| **Viber** | Bot webhook (`set_webhook`) | `send_message` to `receiver` (Viber user ID) | HMAC-SHA256 (`X-Viber-Content-Signature`) | A valid public SSL cert is required. Viber charges commercial fees for bot-initiated messages in some regions or tiers. Check the current Viber Partner terms before go-live. A user must message the bot once (subscribe) before the bot can message them. |

**Shared requirement:** the Hub needs a public HTTPS URL (domain + valid TLS) so each platform can reach the webhook endpoints.

---

## 3. End-to-End Verification Flow

```mermaid
sequenceDiagram
    actor Admin
    participant Hub as AI Camera Hub (Vue UI)
    participant API as Laravel API
    participant DB as PostgreSQL
    participant Bot as Telegram / Discord / Viber

    Admin->>Hub: Settings → Alert Channels → "Link My Account" (choose platform)
    Hub->>API: POST /api/bots/verification-code {platform}
    API->>API: Check role is admin/super-admin and user is active
    API->>DB: Store SHA-256(code), user_id, platform, expires_at (+10 min)
    API-->>Hub: Plain code shown once (e.g. HUB-8492-XK) + deep link / instructions
    Admin->>Bot: /verify HUB-8492-XK (or tap Telegram deep link)
    Bot->>API: Signed webhook (platform_user_id, chat_id, text)
    API->>API: Verify platform signature + rate limit
    API->>DB: Look up hashed code (unexpired, unused, platform matches)
    API->>API: Re-check user is active and still admin
    API->>DB: Mark code consumed; upsert user_bot_subscriptions
    API-->>Bot: Reply "✅ Verified as <Name>. You will now receive Hub alerts."
    Note over API,Bot: From now on, every admin notification → SendAdminBotNotificationJob → DM
```

### 3.1 Verification Rules

1. **Only the Hub issues codes.** The bot never asks for a Hub password, and it ignores self-claimed identities such as Telegram usernames.
2. **Code format:** `HUB-XXXX-XX`, using a 32-character alphabet with no ambiguous characters (`0/O`, `1/I`). Generated with `random_int()`. About 30 bits of entropy plus rate limiting.
3. **Storage:** only `hash('sha256', code)` is stored. The plain code is shown once in the UI.
4. **TTL and single use:** expires after **10 minutes** and is consumed atomically (`UPDATE ... WHERE consumed_at IS NULL`). Generating a new code invalidates the user's previous unconsumed code for that platform.
5. **Platform binding:** a code issued for Telegram is rejected on Discord or Viber.
6. **Brute-force protection:** Redis rate limiter keyed by `platform:platform_user_id`. After **5 failed attempts in 15 minutes**, the bot sends a cooldown reply and the event is logged in `audit_logs`.
7. **Role gate:** default eligible roles are `super-admin` and `admin` (configurable; see §10).
8. **One account per platform identity:** a `platform_user_id` can be linked to only one Hub user. Re-verifying with another user's code moves the link and writes an audit entry.

### 3.2 Continuous Authorization (Revocation)

- **Before every outbound DM**, `SendAdminBotNotificationJob` re-checks `user.is_active`, that the user still holds an eligible role, and that `subscription.is_active`. If any check fails, the message is skipped and the subscription is set to `revoked` with reason `role_removed` or `user_inactive`.
- Hooks on user deactivation and role sync revoke subscriptions right away, and the bot sends a final "Access revoked" message.
- Admins can self-revoke with `/unlink` in chat or with the **Revoke** button in the Hub UI.

---

## 4. Bot Commands

| Command | Telegram | Discord (slash, ephemeral) | Viber (text / keyboard button) | Behavior |
| :--- | :--- | :--- | :--- | :--- |
| Start / Help | `/start`, `/help` | `/help` | Welcome message + `help` | Explains how to get a code in the Hub. |
| Verify | `/verify CODE` or deep link `/start CODE` | `/verify code:CODE` | `verify CODE` | Runs the §3 flow. |
| Status | `/status` | `/status` | `status` | Shows linked Hub user, role, categories, min severity, mute state. |
| Mute | `/mute [1h\|8h\|24h]` | `/mute duration:` | `mute 8h` | Pauses alerts until `muted_until`. Critical alerts can bypass this (configurable). |
| Unmute | `/unmute` | `/unmute` | `unmute` | Clears `muted_until`. |
| Unlink | `/unlink` | `/unlink` | `unlink` | Revokes the subscription. |

Unverified users can only use **Start/Help** and **Verify**. Any other message gets a reply that they need to verify first.

---

## 5. Database Schema (New Tables)

```sql
-- 1. Bot credentials per platform (one row per platform per org)
CREATE TABLE bot_integrations (
    id BIGSERIAL PRIMARY KEY,
    organization_id BIGINT REFERENCES organizations(id) ON DELETE CASCADE,
    platform VARCHAR(16) NOT NULL CHECK (platform IN ('telegram', 'discord', 'viber')),
    is_active BOOLEAN NOT NULL DEFAULT FALSE,
    credentials TEXT NOT NULL,            -- Laravel encrypted JSON:
                                          --  telegram: bot_token, webhook_secret
                                          --  discord:  application_id, public_key, bot_token
                                          --  viber:    auth_token
    bot_username VARCHAR(128),            -- @HubAlertsBot / Discord app name / Viber bot name
    webhook_registered_at TIMESTAMPTZ,
    last_webhook_error TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (organization_id, platform)
);

-- 2. One-time pairing codes
CREATE TABLE bot_verification_tokens (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    platform VARCHAR(16) NOT NULL CHECK (platform IN ('telegram', 'discord', 'viber')),
    token_hash CHAR(64) NOT NULL UNIQUE,  -- sha256 hex
    expires_at TIMESTAMPTZ NOT NULL,
    consumed_at TIMESTAMPTZ,
    consumed_by_platform_user_id VARCHAR(128),
    created_ip VARCHAR(45),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_bot_tokens_user_platform ON bot_verification_tokens (user_id, platform) WHERE consumed_at IS NULL;

-- 3. Verified admin recipients
CREATE TABLE user_bot_subscriptions (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    platform VARCHAR(16) NOT NULL CHECK (platform IN ('telegram', 'discord', 'viber')),
    platform_user_id VARCHAR(128) NOT NULL,   -- Telegram from.id / Discord user.id / Viber sender.id
    platform_chat_id VARCHAR(128),            -- Telegram chat.id / Discord DM channel id (cached)
    platform_username VARCHAR(128),
    status VARCHAR(16) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'revoked')),
    revoked_reason VARCHAR(32),               -- user_unlinked, admin_revoked, role_removed, user_inactive, blocked_bot
    categories JSONB NOT NULL DEFAULT '["all"]',
    min_level VARCHAR(16) NOT NULL DEFAULT 'info' CHECK (min_level IN ('info', 'warning', 'error', 'critical')),
    muted_until TIMESTAMPTZ,
    verified_at TIMESTAMPTZ NOT NULL,
    last_notified_at TIMESTAMPTZ,
    last_delivery_status VARCHAR(16),
    last_delivery_error TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (platform, platform_user_id)
);
CREATE INDEX idx_bot_subs_user ON user_bot_subscriptions (user_id, status);
```

**Planned migrations:** `2026_12_2x_000001_create_bot_integrations_table.php`, `..._create_bot_verification_tokens_table.php`, `..._create_user_bot_subscriptions_table.php`. These must stay SQLite-compatible for the PHPUnit suite. PostgreSQL-only partial indexes go behind `DB::getDriverName() === 'pgsql'`, the same pattern as the payroll migration.

---

## 6. Backend Components

### 6.1 Models
- `App\Models\BotIntegration`: `credentials` uses the `encrypted:array` cast; `toSafeArray()` masks secrets.
- `App\Models\BotVerificationToken`
- `App\Models\UserBotSubscription`: `matchesNotification($category, $level)` and `isMuted()`.

### 6.2 Services (`app/Services/Bots/`)
| Class | Responsibility |
| :--- | :--- |
| `BotPlatformDriver` (interface) | `verifyRequest(Request): bool`, `parseInbound(Request): InboundMessage`, `reply(InboundMessage, string)`, `sendDirect(UserBotSubscription, AlertPayload): DeliveryResult`, `registerWebhook(BotIntegration): void` |
| `TelegramBotDriver` | Bot API: `setWebhook` (with `secret_token`), `sendMessage` (HTML parse mode), deep link `/start <code>` |
| `DiscordBotDriver` | Ed25519 verification (`sodium_crypto_sign_verify_detached`), PING→PONG, ephemeral interaction replies (`flags: 64`), DM channel open + embed send, global slash command registration |
| `ViberBotDriver` | HMAC-SHA256 verification, `set_webhook`, `conversation_started` welcome + keyboard, `send_message` |
| `BotVerificationService` | Code generation/hashing, TTL, atomic consume, role gate, rate limiting, subscription upsert, audit logging |
| `BotCommandRouter` | Maps inbound text or slash commands to handlers (`verify`, `status`, `mute`, `unmute`, `unlink`, `help`) |
| `AdminBotNotificationService` | Fan-out: finds active subscriptions matching category/severity/mute and queues `SendAdminBotNotificationJob` per subscription |

### 6.3 Jobs
- `SendAdminBotNotificationJob` (queue `bot-notifications`; 3 tries; backoff `[10, 30, 90]`):
  - Re-validates authorization (§3.2), sends through the driver, and updates `last_notified_at` / `last_delivery_status`.
  - When a platform says the user blocked the bot (Telegram 403, Viber `receiverNotSubscribed`, Discord 50007 "Cannot send messages to this user"), sets status to `revoked` with reason `blocked_bot`.
  - Honors platform rate limits: Telegram about 30 msg/s globally and 1 msg/s per chat; Discord `429 retry_after`. Uses `RateLimited` job middleware keyed per platform.
- Add a `bot-notifications` supervisor to `config/horizon.php`.

### 6.4 Hook into the Existing Notification Pipeline
In `NotificationService::notifyRoles()`, next to the existing `ExternalNotificationService::dispatchForNotification(...)` call:

```php
if ($targetsAdmin) {
    ExternalNotificationService::dispatchForNotification(...);   // existing shared channels
    AdminBotNotificationService::dispatchForNotification(        // NEW: verified personal DMs
        $title, $message, $level, $category, $actionUrl, $meta
    );
}
```

Optional (decided in §10): target bot DMs per role, so `security` users get only `security`/`device` alerts and `hr-manager` users get only `leave`/`attendance` alerts.

### 6.5 Alert Message Format (consistent across platforms)
```
🚨 Stranger Detected at Gate 1
[SECURITY · WARNING] — 2026-12-20 22:41 (Asia/Manila)
Unregistered person detected on Gate 1 camera.
• Device: CAM-01
🔗 Open in Hub: https://<hub-domain>/#/stranger-snaps
```
- **Telegram:** HTML formatting, optional inline button "Open in Hub".
- **Discord:** embed with severity color (reuses `DISCORD_COLORS`) and a link button component.
- **Viber:** text message with an optional rich-media "Open in Hub" button.
- Snapshot images (stranger/verify `snap_pic_url`) as a later phase. They must use **signed temporary URLs** (`media.show` signed route) and never public paths.

---

## 7. API Endpoints

### 7.1 Hub Management API (`auth:sanctum`, `active`, `throttle:api`)
| Method & Path | Permission | Purpose |
| :--- | :--- | :--- |
| `GET /api/bots/integrations` | `settings.view` | List platform configs (secrets masked) |
| `PUT /api/bots/integrations/{platform}` | `settings.manage` | Save encrypted credentials, enable/disable |
| `POST /api/bots/integrations/{platform}/register-webhook` | `settings.manage` | Call `setWebhook` / `set_webhook` / register Discord slash commands |
| `POST /api/bots/verification-code` | Eligible admin role | Issue a 10-minute code for the current user + platform; returns plain code once, expiry, and Telegram deep link |
| `GET /api/bots/subscriptions` | `settings.view` (all) / self (own) | List verified subscribers |
| `PATCH /api/bots/subscriptions/{id}` | Owner or `settings.manage` | Update categories, min level, mute, active |
| `DELETE /api/bots/subscriptions/{id}` | Owner or `settings.manage` | Revoke |
| `POST /api/bots/subscriptions/{id}/test` | Owner or `settings.manage` | Send a test DM |

### 7.2 Public Platform Webhooks (no Sanctum; signature-verified; `throttle:bot-webhooks`)
| Method & Path | Verification |
| :--- | :--- |
| `POST /api/webhooks/bots/telegram` | Constant-time compare of `X-Telegram-Bot-Api-Secret-Token` |
| `POST /api/webhooks/bots/discord` | Ed25519 over `timestamp + raw_body` with the app public key; reject stale timestamps (> 5 min) |
| `POST /api/webhooks/bots/viber` | `hash_hmac('sha256', raw_body, auth_token)` compared to `X-Viber-Content-Signature` |

- Always return `200` quickly. Do heavy work in queued jobs (Discord requires a response within **3 seconds**).
- Exclude these routes from CSRF and check they pass `SecurityHeaders` middleware.
- Add the platform IPs or webhook paths to the reverse-proxy allow-list if one is in use.

---

## 8. Frontend Plan (Dark / Light / System Theme Compliant)

New sub-section in **Settings → 🔔 Alert Channels**, built as a new component `resources/js/components/settings/AdminBotsManager.vue` with a Pinia store `resources/js/stores/botStore.js`:

1. **Bot Platform Setup Cards** (Telegram ✈️, Discord 🎮, Viber 💜)
   - Masked credential inputs ("leave blank to keep existing"), enable switch (`role="switch"`), copyable webhook URL, **Register Webhook** button, and a status badge (`Connected` / `Not configured` / `Error`).
   - Short setup guide for each platform: BotFather steps; Discord Developer Portal (Application ID, Public Key, Bot Token, Interactions Endpoint URL); Viber Partners admin panel.
2. **Link My Admin Account** button → modal (`role="dialog"`, `aria-modal="true"`)
   - Platform picker, large monospace code, 10:00 countdown (`aria-live="polite"`), Telegram deep link + QR code, and per-platform instructions. **Regenerate** invalidates the old code.
3. **Verified Admin Subscribers table**
   - Columns: Hub user, role, platform badge, platform username, categories, min severity, mute state, last delivery status, actions (Test DM, Edit filters, Revoke via `notify.confirm()`, never `window.confirm()`).
   - Skeleton loaders with `motion-reduce:animate-none`.
4. Every surface uses the paired classes from `AGENTS.md` §1.2 (`bg-white dark:bg-slate-900`, `border-slate-200 dark:border-slate-800`, inputs `dark:bg-slate-800 dark:border-slate-700 dark:text-slate-100`, semantic badge pairs).

---

## 9. Security Checklist

- [ ] All bot credentials encrypted at rest (`encrypted:array`) and masked in API responses; never logged.
- [ ] Inbound webhook signatures verified with constant-time comparison on the **raw** request body.
- [ ] Verification codes hashed, single-use, platform-bound, 10-minute TTL, rate limited, and audited.
- [ ] Authorization re-checked on every outbound DM; immediate revocation on role removal or deactivation.
- [ ] No Hub passwords or session tokens are ever requested or accepted in chat.
- [ ] Alert payloads contain no biometric templates, raw Base64 photos, or personal ID numbers. Image links (later phase) are signed and expiring.
- [ ] Audit events: `bot.code_issued`, `bot.verified`, `bot.verify_failed`, `bot.rate_limited`, `bot.revoked`, `bot.integration_updated`.
- [ ] Throttling on public webhook routes (`RateLimiter::for('bot-webhooks', ...)`).

---

## 10. Open Decisions (resolve before implementation)

| # | Question | Proposed Default |
| :--- | :--- | :--- |
| D1 | Which roles may verify? | `super-admin`, `admin` only. Optionally `hr-manager` and `security` with category-scoped alerts. |
| D2 | Discord mode: HTTPS Interactions (slash commands) or a full Gateway bot? | **HTTPS Interactions.** No long-running daemon; fits the existing Laravel/Horizon stack. |
| D3 | Should critical alerts bypass `/mute`? | Yes. `critical` always delivers. |
| D4 | Should an admin be able to link multiple platforms at once? | Yes. One subscription per platform per user. |
| D5 | Single-org or multi-org bots? | One bot per platform per organization (`bot_integrations.organization_id`). Fall back to a global (`NULL`) bot. |
| D6 | Include camera snapshot images in DMs? | Phase 2, using signed expiring URLs only. |
| D7 | Viber commercial messaging cost | Confirm the account tier and regional pricing with Viber before enabling Viber in production. |

---

## 11. Implementation Phases

| Phase | Scope | Exit Criteria |
| :--- | :--- | :--- |
| **P1 — Foundation** | 3 migrations, models, `BotVerificationService`, management API (integrations + verification-code + subscriptions), audit events | Unit tests for code generation, hashing, TTL, single-use, platform binding, rate limit |
| **P2 — Telegram** | `TelegramBotDriver`, webhook route + secret check, commands, deep link, fan-out job | End-to-end verify + DM with `Http::fake()`; real bot smoke test on staging |
| **P3 — Discord** | `DiscordBotDriver`, Ed25519 verification, PING/PONG, slash command registration, ephemeral replies, DM delivery | Interactions endpoint accepted by the Discord Developer Portal; verify + DM smoke test |
| **P4 — Viber** | `ViberBotDriver`, HMAC verification, `conversation_started` welcome, text commands, DM delivery | Webhook registered; verify + DM smoke test; cost review signed off (D7) |
| **P5 — Fan-out & Revocation** | Hook into `NotificationService`, `bot-notifications` Horizon queue, role/deactivation revocation hooks, blocked-bot handling, mute logic | Demoted admin stops receiving DMs within 1 notification cycle |
| **P6 — UI** | `botStore.js`, `AdminBotsManager.vue`, Link Account modal, subscribers table | Passes `ThemeSystemContractTest`, `Milestone5LayoutAndA11yChallengeTest`, `npm run build` |
| **P7 — Hardening** | Throttles, signed-image phase (D6), docs, supervisor config, runbook | Full suite green; security checklist (§9) complete |

---

## 12. Test Plan (Planned `tests/Feature/AdminBotVerificationTest.php` + per-driver tests)

| ID | Scenario | Expected Result |
| :--- | :--- | :--- |
| BT-01 | Admin requests code for Telegram | `201`; plain code returned once; DB stores only the SHA-256 hash; expires in 10 min |
| BT-02 | `employee` role requests code | `403` |
| BT-03 | Valid `/verify CODE` via signed Telegram webhook | Subscription `active`; code consumed; bot replies with confirmation |
| BT-04 | Same code reused, expired code, or Telegram code used on Discord | Rejected; no subscription created; `bot.verify_failed` audited |
| BT-05 | 6 wrong codes from the same platform user in 15 min | 6th attempt rate-limited; `bot.rate_limited` audited |
| BT-06 | Webhook with an invalid signature (each platform) | `401`; no processing |
| BT-07 | Discord PING interaction | `{"type":1}` returned within the time limit |
| BT-08 | `notifyAdmins('...', 'warning', 'security')` with 2 subscribers (one `min_level=critical`) | Exactly 1 DM sent (`Http::assertSentCount(1)`) |
| BT-09 | Admin demoted to `employee`, then an alert fires | No DM sent; subscription `revoked` (`role_removed`) |
| BT-10 | Platform returns "bot blocked" | Subscription `revoked` (`blocked_bot`); no further retries |
| BT-11 | `/mute 8h` then a `warning` alert, then a `critical` alert | Warning suppressed; critical delivered (D3) |
| BT-12 | `GET /api/bots/integrations` response body | Contains no raw bot tokens or secrets |

---

## 13. Configuration & Deployment Notes

- `.env` additions (optional global fallback; per-org values live encrypted in `bot_integrations`):
  ```
  BOT_PUBLIC_BASE_URL=https://hub.example.com
  BOT_VERIFICATION_TTL_MINUTES=10
  BOT_VERIFY_MAX_ATTEMPTS=5
  ```
- Horizon: add a `bot-notifications` queue supervisor (2–3 processes).
- Reverse proxy / firewall: allow inbound HTTPS to `/api/webhooks/bots/*`.
- Platform setup steps:
  - **Telegram:** create the bot with `@BotFather` → paste the token → click **Register Webhook**.
  - **Discord:** create an application in the Developer Portal → copy Application ID, Public Key, and Bot Token → set the Interactions Endpoint URL to `/api/webhooks/bots/discord` → invite the bot to the org server → click **Register Slash Commands**.
  - **Viber:** create the bot in the Viber Partners panel → paste the auth token → click **Register Webhook**.
