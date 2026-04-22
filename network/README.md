# Aana Network

Global entrepreneur chat web app. PHP + MongoDB + Pusher + self-hosted Ollama + web push. Served at `network.aanasolutions.net`.

## Status — v1 complete (all 6 phases)

- **Phase A — Foundation**: signup, email verify, login, forgot/reset, long-lived JWT sessions (30d sliding refresh), Turnstile captcha, profile edit, password change, logout / logout-everywhere.
- **Phase B — Community chat**: real-time group feed with WhatsApp-style UX, async Ollama moderation via a local worker, rule-engine driven prompts (`moderation_rules` collection), rejection reasons + "Reviewing…" badge + reactions.
- **Phase C — DMs + directory**: 1:1 chat with typing indicators and read receipts, member directory with search/filter, public profiles, user block.
- **Phase D — Interest feed + reports**: "My Leads" with AI-matched posts scored against each user's declared interests; report button with auto-hide after 3 reports.
- **Phase E — Admin + push + PWA**: admin dashboard (stats, members, moderation, reports, rules), web push via VAPID, notification preferences, installable PWA manifest + service worker.
- **Phase F — Donations + legal**: direct QR donations (UPI, USDT across 5 networks, Gumroad), acknowledgement flow, admin donation verification, Terms of Service, updated Privacy Policy, Community Guidelines.

## Repo layout

```
/                              — public pages
  index.html                   landing
  donate.html                  donation page (public)
  privacy.html                 privacy policy
  terms.html                   terms of service
  guidelines.html              community guidelines
  manifest.json                PWA manifest
  service-worker.js            PWA service worker (push + focus/open)
  logo.png, justaah-200x200.png

/app/                          logged-in app pages (PHP)
  signup.php, login.php, verify.php, forgot.php, reset.php, logout.php
  index.php                    → redirects to feed or login
  feed.php                     community chat
  dm.php                       DM inbox
  dm.chat.php                  1:1 chat
  leads.php                    My Leads (interest feed)
  directory.php                member directory
  profile.php                  public profile
  settings.php                 profile + notifications + donate + session
  admin.php                    admin dashboard (admins only)
  partials/                    shared page includes (head, navs)
  api/                         JSON endpoints — one file per action

/lib/                          shared PHP libs (PSR-4 via composer)
  config.php  db.php  auth.php  http.php
  mail.php    turnstile.php    pusher.php
  ollama.php  push.php

/workers/                      CLI workers — NOT deployed to Hostinger
  moderate-worker.php          polls pending_reviews → Ollama → Pusher
  match-interests.php          batched interest scoring → user_matches
  seed-rules.php               one-time seed of 10 starter rules
  README.md                    how to run + supervise

/assets/                       shared JS + (future) CSS + icons
  app.js                       PWA install/push helpers + md5/relTime
```

## Deploy on Hostinger — step by step

1. **Pick a plan** that supports PHP 8.0+ + the `mongodb` extension + cron jobs. Hostinger Business+ confirmed to work.
2. **Upload** the entire `projects/network/` folder to `public_html/` for the `network.aanasolutions.net` subdomain.
3. **SSH in** and run:
   ```bash
   composer install
   ```
4. **Copy `.env.example` → `.env`** and fill everything in:
   - `APP_URL`, generate `APP_SECRET` + `JWT_SECRET` with `openssl rand -hex 32`
   - `MONGODB_URI` — MongoDB Atlas free tier is recommended (better durability + backups)
   - `MONGODB_DB` — e.g., `aana_network`
   - `SMTP_*` — sign up at https://resend.com (3K/mo free)
   - `TURNSTILE_SITE_KEY` + `TURNSTILE_SECRET_KEY` — https://dash.cloudflare.com → Turnstile
   - `PUSHER_*` — https://pusher.com/channels (free tier: 100 connections, 200K msgs/day)
   - `VAPID_PUBLIC_KEY` + `VAPID_PRIVATE_KEY` — generate once: `npx web-push generate-vapid-keys`
   - `UPI_ID`, `USDT_*_ADDR`, `GUMROAD_URL` + corresponding QR image paths (drop PNGs into `/assets/`)
5. **Bootstrap MongoDB indexes** — once, via SSH:
   ```bash
   php -r "require 'lib/db.php'; Db::ensureIndexes();"
   ```
6. **Seed the 10 starter moderation rules** — once, via SSH:
   ```bash
   php workers/seed-rules.php
   ```
7. **DNS**: CNAME `network` → Hostinger subdomain target.
8. **First admin**: sign up through the website as Arun, then in MongoDB Atlas set `is_admin: true` on that user:
   ```js
   db.users.updateOne({email: "arun@..."}, {$set: {is_admin: true, token_version: 2}})
   ```
   (Bumping `token_version` forces a fresh login so the admin flag is picked up by the JWT.)

## Run the workers on your local machine

The Ollama workers run outside Hostinger to keep LLM inference at $0.

1. Install **Ollama** (https://ollama.com) and pull a model:
   ```bash
   ollama pull llama3.1:8b
   ollama serve
   ```
2. On the same machine, install PHP 8.0+ with the `mongodb` extension and run `composer install` in the project.
3. Copy the same `.env` (or adjust `OLLAMA_HOST=http://localhost:11434`) and start the loops:
   ```bash
   php workers/moderate-worker.php       # polls every 10s
   php workers/match-interests.php       # polls every 5min
   ```
4. For production, run them under a supervisor (systemd, pm2, nssm, screen/tmux). See [workers/README.md](workers/README.md).

## Local development (XAMPP + Apache vhost)

The project uses the same pattern as the sibling `elytz/jobs` site — XAMPP Apache on port 81, vhost per subdomain. Once-off setup:

1. **Hosts file** — add to `C:\Windows\System32\drivers\etc\hosts`:
   ```
   127.0.0.1   network.localhost.com
   ```
2. **Apache vhost** — paste [docs/apache-vhost.conf](docs/apache-vhost.conf) into `D:/xampp/apache/conf/extra/httpd-vhosts.conf`, then restart Apache from the XAMPP Control Panel.
3. **Composer deps** — one-off:
   ```bash
   cd d:/Desktop/aana/books/projects/network
   composer install --no-security-blocking
   ```
4. **`.env`** — already provisioned with the shared Atlas cluster + Hostinger SMTP from `elytz/jobs`. Review before first run.
5. **Bootstrap the DB** — one-off:
   ```bash
   php -r "require 'lib/db.php'; Db::ensureIndexes();"
   php workers/seed-rules.php
   ```
6. **Open** [http://network.localhost.com:81](http://network.localhost.com:81).

### Helper scripts (local dev)

- `php scripts/verify-user.php <email>` — force-verify a user if SMTP isn't delivering
- `php scripts/promote-admin.php <email>` — grant admin role (also re-issues JWT via `token_version` bump)
- `php smoke-check.php` — sanity-check extensions, composer, PHP syntax across the project
- `php -S localhost:8080` — CLI fallback if Apache isn't running

### Quick-start without Apache

If you just want to poke around without touching Apache, the built-in PHP server works:
```bash
php -S localhost:8080
# open http://localhost:8080
```

## Stack + cost reality

| Component | Free tier / entry price |
|---|---|
| Hostinger Business | ~₹299 / mo |
| MongoDB Atlas (M0) | Free (512 MB + backups) |
| Pusher Channels | Free (100 conns, 200K msgs/day) |
| Resend SMTP | Free (3K msgs/mo) |
| Cloudflare Turnstile | Free |
| Ollama local | $0 per message |
| Gumroad (donations) | 10% fee on that channel only |

**Starting cost ~$5–12/mo.** At 5K MAU, ~$35–50. At 20K, ~$120–180 (VPS + paid Pusher or self-hosted Soketi).

## Hand-off quick reference

- **Edit moderation rules** → Admin → Rules tab (changes go live on the next worker tick; no redeploy).
- **Revoke a bad actor** → Admin → Members → Ban (invalidates all their sessions).
- **Review flagged content** → Admin → Moderation (override the AI manually when needed).
- **Verify a donation** → Admin → Donations → Verify (appears on the thank-you wall).
- **Add a new moderation rule** → Admin → Rules → New rule.
- **Change the VAPID keys** → Revokes all existing push subscriptions; users will need to re-enable push from settings.
- **Change Pusher keys** → Both Hostinger `.env` AND the local worker `.env` must be updated.


Admin login credentials:

Email: admin@demo.aana
Password: demo-pass-123

----