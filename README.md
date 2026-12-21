# Rawtech Sales

AI sales agents for Rawtech's e-book and website brands, with a live agent workspace for the sales team.

- **E-book agent** (female): Emily (US), Charlotte (UK), Chloe (AU)
- **Website agent** (male): Jake (US), Oliver (UK), Liam (AU)
- Reps can take over any chat at any time; custom prices above the limit need a rep's approval.

## Repo layout

```
frontend/   React + Vite + TypeScript agent workspace (this step)
backend/    Laravel API, Reverb, Horizon, AI agents (next step)
widget/     Chat widget for brand sites (later)
```

## Frontend

Screens: Home, Visitors (with the floating chat window and chat dock), History, Monitor, Brands, Settings.
All data currently comes from `frontend/src/data/mock.ts`; each export there will be swapped for a Laravel API call.

```bash
cd frontend
npm install
npm run dev      # http://localhost:5173
npm run build    # type-check + production build into frontend/dist
```

## Test site: rt-sales.websitedemolink.xyz (StackCP)

Every push to `main` that touches `frontend/` builds the app and uploads it over SSH
(`.github/workflows/deploy-frontend.yml`). It needs four repository secrets
(GitHub → Settings → Secrets and variables → Actions → New repository secret):

| Secret | Value |
|---|---|
| `SSH_KEY` | Same private key as jaswal-corp; its public key is in StackCP → SSH Access for websitedemolink.xyz |

`frontend/public/.htaccess` sends every page URL to `index.html`, so links like `/visitors` work on refresh.
To redeploy without a code change: GitHub → Actions → "Deploy frontend to StackCP" → Run workflow.

## Alternative: Vercel

`vercel.json` at the repo root already tells Vercel to build `frontend/`, so no settings are needed:

1. vercel.com → **Add New → Project** → import `JackDeveloper1122/rawtech-sales`
2. Leave every setting as it is and click **Deploy**
3. Every push to `main` redeploys automatically

Optional custom test domain: Vercel project → **Settings → Domains** → add e.g. `chat-test.yourdomain.com`, then add the CNAME record Vercel shows in Namecheap DNS.

## Backend (Laravel 13) — `backend/`

API for the dashboard. Every push runs the tests on GitHub (**Backend tests** workflow).

| Area | Endpoints (all under `/api`, Bearer token) |
|---|---|
| Auth | `POST /login`, `GET /me`, `PUT /me/presence`, `POST /logout` |
| Dashboard | `GET /home`, `GET /monitor?range=today|7d|30d` |
| Visitors | `GET /visitors?q=`, `PATCH /visitors/{id}` |
| Chats | `GET /conversations/{id}`, `POST …/take-over`, `…/hand-back`, `…/reply`, `…/note`, `…/approve`, `…/decline`, `…/close` |
| History | `GET /history?q=&status=&brand_id=&served=` |
| Brands | `GET/POST /brands`, `GET/PUT /brands/{id}`, `POST /brands/{id}/quote` |
| Settings | `GET /settings`, `PUT /settings/pricing-rules/{id}`, `POST /settings/reps`, `POST /settings/shortcuts` |

Money is stored in minor units (pence/cents). Rep shifts are in Karachi time; overnight shifts work.

Local setup:

```bash
cd backend
composer install
cp .env.example .env && php artisan key:generate
# set DB_* and ADMIN_NAME / ADMIN_EMAIL / ADMIN_PASSWORD in .env
php artisan migrate --seed
php artisan serve
```

### Backend deploy (StackCP)

Push to `main` → **Deploy backend to StackCP** builds `vendor/` on GitHub, uploads Laravel to `~/app` on the API subdomain, copies `public/` into `public_html`, then runs migrations.

The database is SQLite at `~/data/database.sqlite` on the server (outside the app folder, so deploys never touch it). The first deploy writes the server `.env` itself.

Repo secrets: `SSH_KEY`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` (your dashboard login; the admin is created once and never overwritten).
