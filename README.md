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

Every push to `main` that touches `frontend/` builds the app and uploads it by FTP
(`.github/workflows/deploy-frontend.yml`). It needs four repository secrets
(GitHub → Settings → Secrets and variables → Actions → New repository secret):

| Secret | Value |
|---|---|
| `FTP_SERVER` | StackCP FTP host (StackCP → FTP Accounts) |
| `FTP_USERNAME` | FTP username |
| `FTP_PASSWORD` | FTP password |
| `FTP_TARGET_DIR` | Folder of the subdomain on the server, ending in `/` (e.g. `/public_html/rt-sales/`) |

`frontend/public/.htaccess` sends every page URL to `index.html`, so links like `/visitors` work on refresh.
To redeploy without a code change: GitHub → Actions → "Deploy frontend to StackCP" → Run workflow.

## Alternative: Vercel

`vercel.json` at the repo root already tells Vercel to build `frontend/`, so no settings are needed:

1. vercel.com → **Add New → Project** → import `JackDeveloper1122/rawtech-sales`
2. Leave every setting as it is and click **Deploy**
3. Every push to `main` redeploys automatically

Optional custom test domain: Vercel project → **Settings → Domains** → add e.g. `chat-test.yourdomain.com`, then add the CNAME record Vercel shows in Namecheap DNS.
