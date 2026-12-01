# Pixelforge Studio

A Laravel 12 + Inertia + Vue 3 app where signed-in users generate images through the
[Pixelforge API](https://pixelforge.promptedit.dev/docs). Users see the price before submitting,
pay Pixelforge's cost plus 25%, pay nothing for failed generations, and watch their generations
move through `queued → processing → succeeded / failed` live.

Stretch goals are included: **credit balances** with a (fake) *Buy credits* button, generating
blocked when the user can't afford it, and an **admin report** with spend, provider cost and profit
per day and per user, checked against Pixelforge's `GET /v1/usage`.

## How the money works

**Unit.** Every amount is an integer number of **nanodollars** (1 USD = 10⁹) stored in `bigint`
columns. Pixelforge reports costs with 9 decimal places and never rounds, so nanodollars hold every
cost exactly. Decimal math uses `brick/math`, never floats. All of it lives in one class:
[`app/Pricing/CostCalculator.php`](app/Pricing/CostCalculator.php).

**Provider cost.** Pixelforge never returns a price. A finished generation carries its token `usage`
and the `rates` that were fixed when it was created, so

    provider cost = Σ tokens × rate / 1,000,000

computed from the generation's own `rates`, not today's price list. If a rate ever had more than 3
decimal places this would throw rather than round silently.

**User price.** `provider cost × 1.25`, rounded half-up to the nanodollar. With the current rates,
every token costs a multiple of 4 nanodollars, so × 1.25 is always exact and the rounding never
happens in practice.

**Estimate.** Output tokens and reference-image tokens (765 each) are known up front. Prompt text
tokens are only known to ±15% of `ceil(chars / 4)`, and reasoning tokens only to a range per quality.
So the form shows *≈ expected* (text at its estimate, reasoning at the midpoint) plus a *min–max*
range, with a token breakdown. The browser only sends the prompt **length** to the estimate endpoint;
the server recomputes from the real prompt on submit.

**Balance, hold, charge.** Every credit movement is a row in an append-only ledger
(`ledger_entries`) with a **unique `reference`**:

| When | Entry | Amount |
| --- | --- | --- |
| Buy credits | `purchase:{uuid}` | + pack |
| Submit | `generation:{id}:hold` | − max estimate |
| Succeeded | `generation:{id}:release` and `generation:{id}:charge` | + max estimate, − exact price |
| Failed | `generation:{id}:release` | + max estimate (net: free) |

We hold the **maximum** possible price, so a user can never go negative. Submitting is refused if
the available balance is below that maximum. `users.balance_nanos` is a cached sum, updated in the
same transaction as each entry while the user's row is locked
([`app/Services/Billing/Ledger.php`](app/Services/Billing/Ledger.php)). Because references are unique (enforced by a
database index), recording the same movement twice is impossible: a duplicate is a no-op.

## Webhooks and robustness

Webhook → [`VerifyPixelforgeSignature`](app/Http/Middleware/VerifyPixelforgeSignature.php)
→ [`PixelforgeWebhookController`](app/Http/Controllers/PixelforgeWebhookController.php)
→ [`GenerationSync`](app/Generations/GenerationSync.php).

- **Signatures.** HMAC-SHA256 of `"{t}.{raw body}"` with the per-key `whsec_` secret, compared in
  constant time against the raw body before any JSON decoding. Timestamps more than 5 minutes off
  are rejected (replay protection). A bad signature gets a `400`.
- **No session.** The route lives in `routes/webhooks.php`, outside the `web` middleware group, so a
  delivery doesn't start a session, set cookies or need a CSRF exception.
- **Duplicates.** The event id (`evt_…`) is inserted into `webhook_events` (primary key) **in the
  same transaction** as applying the event. A second delivery finds the id and does nothing. If
  applying throws, the id rolls back too, we answer `500`, and Pixelforge retries.
- **Out of order.** `GenerationSync` is the single code path for every state change, whether the news
  comes from a webhook, the POST response or polling. It locks the generation row, and statuses only
  move forward (`pending < queued < processing < succeeded|failed`). A late `processing` after
  `succeeded` is ignored, and terminal states never change. Money is settled only on the transition
  into a terminal state, and the ledger's unique references back that up. One exception: a generation
  we marked failed ourselves after giving up on submitting (no Pixelforge id yet) still accepts news
  from Pixelforge, because a timed-out POST may have created it after all. If it then succeeds,
  the user is charged (the hold was already released, so that release is a no-op).
- **Webhook before the POST response.** We send `metadata.generation_id` (our uuid) and look
  generations up by it, so an event that beats the POST response still finds its row. The row and
  its hold are committed before the job that calls Pixelforge is dispatched.
- **Overloads and limits.** [`SubmitGeneration`](app/Jobs/SubmitGeneration.php) is a queued job.
  - It uses our uuid as the `Idempotency-Key`, so every retry refers to the same remote generation
    and can never create or bill a second one.
  - `503 overloaded` and `429` rate/concurrency limits are retried after `Retry-After`. Before calling
    Pixelforge, the job also waits while 3 of our generations are already in flight (their
    concurrency limit).
  - Network errors and timeouts are retried with backoff. This is safe thanks to the idempotency key,
    even if the first request did reach Pixelforge.
  - Definitive rejections (content policy, validation, daily limit) mark the generation failed and
    release the hold.
  - After 30 minutes without acceptance, the job gives up, marks the generation failed and refunds
    the hold. The user sees the last Pixelforge error that kept it retrying (e.g. the overload
    message), which the job remembers on the generation while it waits.
- **Lost webhooks.** Delivery isn't guaranteed, so `generations:reconcile` runs every minute. It polls
  `GET /v1/generations/{id}` for anything queued or processing that hasn't changed for 2 minutes, and
  re-dispatches `pending` generations whose job vanished (the job is unique per generation, and its
  lock expires shortly after the retry window). A generation Pixelforge answers `404 not_found` for
  is marked failed and its hold released, since nothing would ever finish it.

## Admin report

`/admin/report` (for users with `is_admin`; grant it with `php artisan app:make-admin you@example.com`).
For each UTC day and user it shows the number of generations, what users were charged, the provider
cost and the profit. A per-day table shows our provider cost next to `cost_usd` from
`GET /v1/usage`, with a ✓/✗ when they match. Generations count on the UTC day they **completed**,
because that's when Pixelforge bills them. The API key is per environment, so the deployed app's
numbers match its own key's usage exactly.

## Product details

- History cards show the status badge, the estimate (hover for the range), the actual charge (or
  "$0.00 (free)" for failures), the image, and a readable error with a *Try again* button that
  pre-fills the form. The page polls every 2 s only while something is still running.
- Images are Pixelforge's signed URLs, which expire after 24 h. After that the card says so.
- The Credits page shows the balance, the buy buttons and every ledger movement, so the
  hold → release → charge sequence is visible to the user.
- Double-clicking *Buy* can't buy twice: each page view carries a purchase uuid.

## Code map

| Path | What |
| --- | --- |
| `app/Support/Money.php` | nanodollar ↔ decimal conversion and display formatting |
| `app/Pricing/` | `CostCalculator` (all money math), `PricingTable` / `PricingSource` (cached `GET /v1/pricing`) |
| `app/Pixelforge/` | HTTP client and typed API errors |
| `app/Pixelforge/DTO/` | readonly DTOs for API objects (`GenerationDTO`, `TokenUsageDTO`, `RatesDTO`, `WebhookEventDTO`, `UsageReportDTO`), parsed and type-checked at the boundary; `cost_usd` becomes nanodollars there |
| `app/Services/Billing/Ledger.php` | the only place balances change |
| `app/Generations/GenerationSync.php` | the only place generation states change |
| `app/Jobs/SubmitGeneration.php` | submitting with retries and idempotency |
| `app/Console/Commands/ReconcileGenerations.php` | polling fallback |
| `app/Http/Controllers/` | pages, the webhook endpoint and the admin report |
| `resources/js/pages/` | `Generate`, `Generations/Index`, `Credits`, `Admin/Report` |
| `tests/` | unit tests for the money math, feature tests for webhooks, the job, the flow, credits, the report and reconciliation |

## Running locally

Requirements: PHP 8.4+ with `pdo_sqlite` (or `pdo_pgsql`), Composer, and Node 22.

```bash
cp .env.example .env && php artisan key:generate
# set PIXELFORGE_API_KEY and PIXELFORGE_WEBHOOK_SECRET (use a separate "local" key)
touch database/database.sqlite && php artisan migrate
npm install && composer dev          # app, queue worker, logs and vite
php artisan schedule:work            # reconciler (separate terminal)
```

Pixelforge can only deliver webhooks to a public URL. Expose `/webhooks/pixelforge` with a tunnel
(e.g. `cloudflared tunnel --url http://localhost:8000`) and set that URL on your local API key in the
Pixelforge dashboard. Without it, the reconciler still settles generations by polling.

Prompt keywords for testing failure paths: `[fail]`, `[slow]`, `[duplicate]`, `[blocked]`,
`[overloaded]`, `[succeed]`.

**Tests:** `php artisan test` runs against in-memory SQLite. Without a local PHP database driver, run
them in Docker:

```bash
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD":/var/www/html -w /var/www/html serversideup/php:8.4-cli php vendor/bin/phpunit
```

## Deploying (Docker Compose)

The `Dockerfile` builds Composer dependencies, then Vite assets, then a `serversideup/php` FPM + nginx
runtime. `docker-compose.yml` runs `app` (migrates on start), `worker` (`queue:work`), `scheduler`
(`schedule:work`) and `postgres`. An optional `caddy` profile terminates HTTPS.

```bash
cp .env.production.example .env.production   # APP_KEY, DB password, Pixelforge key + webhook secret
docker compose --env-file .env.production up -d --build                  # behind an existing reverse proxy (127.0.0.1:$APP_PORT)
docker compose --env-file .env.production --profile caddy up -d --build  # or with Caddy on 80/443 for $APP_DOMAIN
docker compose --env-file .env.production exec app php artisan app:make-admin you@example.com
```

Point the production API key's webhook URL at `https://<domain>/webhooks/pixelforge`.
