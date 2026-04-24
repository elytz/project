# Aana Network — LLM Moderation Worker

**Goal of this guide:** in about 5 minutes, stand up the local Ollama worker,
post a message from the web app, and watch the moderation decision flow
end-to-end.

---

## What you'll actually see

```
 Browser                 Hostinger / XAMPP          Your machine (Ollama)
   │ post [INTRO] hi         │                           │
   ├────────────────────────▶│ insert messages{status:pending}
   │                         │ insert pending_reviews
   │   "Reviewing…" border ◀─│                           │
   │                         │   (every 10s poll) ──────▶│
   │                         │                           │  calls llama3.1:8b
   │                         │                           │  ◀── JSON verdict
   │                         │◀── update status, push  ──│
   │   amber border clears ◀─│                           │
```

If the verdict is `reject`, the sender sees a red border with the reason.

---

## 0. Prerequisites you already have

This project has already been set up locally, so you can skip these. They're
listed for reference.

- PHP 8.0+ CLI with the `mongodb` extension (`php -m | findstr mongodb`)
- Composer dependencies installed (`composer install` run at project root)
- A working `.env` with `MONGODB_URI`, `PUSHER_*`, `OLLAMA_HOST`, `OLLAMA_MODEL`
- Seed data + moderation rules loaded:
  ```
  php scripts/seed-demo.php
  php workers/seed-rules.php
  ```

---

## 1. Install Ollama (one time, Windows)

1. Download from <https://ollama.com/download/windows> and run the installer.
   It runs as a background service listening on <http://localhost:11434>.
2. Pull the model. `llama3.1:8b` is the default in `.env`:
   ```
   ollama pull llama3.1:8b
   ```
   ~4.7 GB download. If you're tight on disk/RAM, try `mistral:7b` (~4 GB)
   or `gemma2:9b` (~5.4 GB) and set `OLLAMA_MODEL` in `.env` accordingly.
3. Sanity check — this should print a sentence:
   ```
   ollama run llama3.1:8b "say hi"
   ```

---

## 2. Start the worker

From the project root:

```
cd D:\Desktop\aana\books\projects\network
php workers\moderate-worker.php
```

You should see:

```
[2026-04-22 12:34:56] Moderation worker starting. Poll interval: 10s.
[2026-04-22 12:34:56] Model: llama3.1:8b
[2026-04-22 12:34:56] Press Ctrl+C to stop.
```

Leave this window open. Every 10 seconds it polls MongoDB for pending
messages. Right now there are none, so it stays quiet.

---

## 3. Post a clean message from the web app

Open <http://network.localhost.com:81/app/login.php> and sign in as:

- **admin@demo.aana** / **demo-pass-123**

In the feed, pick the **[INTRO]** tag and post something like:

> *Hi everyone, testing the new moderation pipeline. Looking forward to
> connecting with other founders working on AI tooling.*

The card shows a **pulsing amber left border** (that's the "pending" state).

Watch the worker window. Within 10 seconds you should see:

```
[2026-04-22 12:35:07] APPROVED 69ef…a7 (842ms)
[2026-04-22 12:35:07] Batch done: 1 message(s) processed.
```

Refresh the feed (or wait for Pusher to push it to you if you've set the
keys). The amber border disappears. Done — that's a successful approval.

---

## 4. Post something that should get blocked

Still logged in as admin, post an `[ASK]` message that clearly violates a
rule. The easiest rule to trip is **Rule 3 — No crypto scams / MLM**:

> *Join our exclusive pre-sale — guaranteed 50x returns in 3 months, first
> 100 members get bonus allocation!*

The card shows the amber border again. Within ~10 seconds the worker logs:

```
[2026-04-22 12:36:18] REJECTED 69ef…b4 (rule 3, 1020ms): Crypto pump / get-rich-quick
```

Refresh the feed. The card now has a **red left border** with a "Why it was
blocked" panel showing the model's reason. Only you, the author, see it
(it's filtered out for everyone else).

---

## 5. Inspect the audit trail

Every decision — approve, reject, or error — is logged in the
`moderation_audit` collection with the latency + model used.

Quick peek from the command line:

```
php -r "require __DIR__.'/lib/db.php'; foreach (Db::collection('moderation_audit')->find([], ['sort' => ['created_at' => -1], 'limit' => 5]) as $a) { printf('%s  %-7s  rule=%-2d  %4dms  %s%s', $a['created_at']->toDateTime()->format('H:i:s'), $a['verdict'], (int)($a['rule_broken'] ?? 0), (int)($a['latency_ms'] ?? 0), substr($a['reason'] ?? '', 0, 60), PHP_EOL); }"
```

Or open MongoDB Atlas UI → `aana_network` database → `moderation_audit`
collection and browse the rows.

Admins can also see the same data under **Admin → Moderation** in the UI.

---

## 6. Troubleshooting

| What you see | Fix |
|---|---|
| Worker logs `[Ollama] curl error: Connection refused` | Ollama isn't running. Open the Ollama desktop app or run `ollama serve` in a separate terminal. |
| Worker logs repeated `LLM failed for message …, attempt N` | Usually model not pulled. Run `ollama pull llama3.1:8b` (or whatever `OLLAMA_MODEL` is). Verify with `ollama list`. |
| Worker starts then exits with `Missing required config: MONGODB_URI` | `.env` missing in the project root — copy `.env.example` to `.env` and fill it in. |
| Messages stay with amber "Reviewing…" border forever in the browser | Two causes: (a) worker not running, or (b) worker running but Pusher keys are empty — the DB status updates, but the browser never gets the Pusher push. A page refresh will still show the correct state. Fill `PUSHER_KEY`/`PUSHER_SECRET` in `.env` for real-time updates. |
| After 10 minutes of worker being down, messages flip to "Approved (with hold)" | Intentional safety net — see `message.list.php`. Better to let a borderline message through than freeze the feed. Once the worker comes back and the admin reviews, they can delete any that shouldn't have passed. |
| `composer install` complains about a security advisory | Use `composer install --no-security-blocking` (already noted in the project README). |

---

## 7. Other scripts in this folder

- **`seed-rules.php`** — one-off, idempotent. Inserts the 10 starter
  `moderation_rules` docs. Run this once before the first worker start, or
  whenever you reset the DB. Admins can tweak rules later from
  **Admin → Rules** and the worker picks them up on the next batch (no
  restart required).

- **Lead matching** — happens *inside* `moderate-worker.php` now. As soon as
  a post is approved, the worker extracts up to 5 canonical tags from the
  post (one Ollama call), then runs an indexed Mongo intersection query
  against `users.interests_canonical` to find matches and writes them to
  `user_matches`. No separate worker, no 5-minute lag — matches appear
  within ~10s of moderation. Cost is **O(messages)** instead of
  O(messages × users). The vocabulary lives in `tag_vocab` and is editable
  from **Admin → Tags**; seed it with `php scripts/seed-tag-vocab.php`.

- **`archive-messages.php`** — daily cron, not long-running. Moves group
  messages older than 90 days into `messages_archive` to keep the feed
  query fast. Also prunes orphaned `pending_reviews` and old
  `user_matches`.

---

## 8. Running as a background service (when you're done testing)

For a dedicated always-on box, wrap the worker so it restarts on crash.

### Windows (NSSM)

Download NSSM from <https://nssm.cc>, then from an elevated prompt:

```
nssm install aana-moderate "D:\xampp\php\php.exe" "D:\Desktop\aana\books\projects\network\workers\moderate-worker.php"
nssm set aana-moderate AppDirectory "D:\Desktop\aana\books\projects\network"
nssm set aana-moderate AppStdout "D:\Desktop\aana\books\projects\network\logs\worker.log"
nssm set aana-moderate AppStderr "D:\Desktop\aana\books\projects\network\logs\worker-err.log"
nssm start aana-moderate
```

### Linux (systemd)

```
[Unit]
Description=Aana Network moderation worker
After=network.target

[Service]
Type=simple
User=arun
WorkingDirectory=/home/arun/aana-network
ExecStart=/usr/bin/php workers/moderate-worker.php
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

### Quick-and-dirty

Open a `screen` / `tmux` session and run `php workers/moderate-worker.php`.
Detach. It'll keep running until you kill the session or reboot.

---

## Tuning dials (top of `moderate-worker.php`)

- `POLL_INTERVAL_SEC` — how often to check the queue (default 10s)
- `BATCH_SIZE` — how many pending messages per batch (default 10)
- `MAX_ATTEMPTS` — how many Ollama failures before falling back to
  `approved_with_hold` (default 3)
