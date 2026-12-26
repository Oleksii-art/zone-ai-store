# ZONE. — AI-powered storefront

A black-and-white portfolio e-commerce application demonstrating secure-by-design PHP development, bilingual customer support, fuzzy catalog search and human-in-the-loop AI. It is a **local educational demo**, not a production commerce service. No real payments, firearms, ammunition, shipping, or customer data are needed.

## Features

- Responsive storefront, category filters, product details, cart and simulated checkout.
- English/Ukrainian fuzzy search with suggestions, aliases and typo tolerance.
- Customer accounts, administrator catalog CRUD, inventory and order history.
- Persistent chat with three roles: customer, operator, admin.
- Human handoff with transcript, extractive summary and optional model-generated summary.
- AI Studio: fixed base policy, versioned style prompts and test console.
- Offline catalog assistant works without a model or paid API; optional OpenRouter model requests require explicit consent.
- PHP and JavaScript unit tests, HTTP integration/security tests, optional Playwright browser test and GitHub Actions.

## Quick start (macOS / Linux)

Requirements: patched PHP 8.4+ with Argon2id, OpenSSL, sessions and JSON; Node.js 22+ and Python 3.10+ for tests. No Composer packages, npm installs or database required for the app.

```bash
php -v
php -r 'print_r(password_algos());'
cp .env.example .env
php bin/seed.php
php -S 127.0.0.1:8000 -t public router.php
```

Open <http://127.0.0.1:8000>. Seed prints three unique generated passwords once; save them securely. Re-running the seed will not overwrite existing data.

| Role | Demo email | Permissions |
|---|---|---|
| Customer | customer@zone.test | Shop, simulated orders, own chat |
| Operator | operator@zone.test | Waiting/assigned conversations |
| Admin | admin@zone.test | Catalog, accounts list, all conversations, prompt editor and demo orders |

Use separate browser profiles or incognito windows to test multiple roles simultaneously. The admin and operator workspace appears after sign-in. To reset **only disposable local demo data**, stop the server and remove `storage/state.json` and `storage/state.lock`, then seed again. This deletes all local accounts, conversations, prompts and orders.

## Optional real language model

1. Create an OpenRouter API key at https://openrouter.ai/keys and select a model ID from https://openrouter.ai/models.
2. Edit the local `.env` file (not `.env.example`):

```dotenv
APP_ENV=local
OPENROUTER_API_KEY=YOUR_PRIVATE_KEY
OPENROUTER_MODEL=YOUR_SELECTED_MODEL_ID
```

3. Restart the server and reload the site. Check the consent box in a chat or AI Studio before making an external request. Recent chat messages and catalog data may be sent to OpenRouter and the selected provider; do not enter personal or confidential information. Provider usage may incur charges. Use a provider spending limit. Offline responses are labeled `offline`, successful model responses `model`. The model uses runtime catalog context, **not fine-tuning**. Its answers and summaries may be inaccurate. It has no write tools or access to private account records.

## Architecture

```text
Browser (HTML/CSS/JavaScript ES modules)
   | JSON HTTP requests + session cookie + CSRF token
public/api.php (routing and role checks)
   |-- src/Security.php (sessions, headers, limits)
   |-- src/Domain.php (validation, search, intent and summary)
   |-- src/Assistant.php (offline / optional OpenRouter)
   +-- src/Store.php (lock + atomic JSON replacement)
          +-- storage/state.json (private runtime data)
```

`state.json` has products, users (password hashes), conversations, orders, prompts and rate limits. One transactional file avoids cross-file inconsistencies for a small demo. The source tree and secrets sit outside `public/`. Never configure the project root as the document root.

## Testing

```bash
php tests/unit.php
npm run check
npm test
python3 tests/integration.py
# Optional browser smoke tests (requires internet to install dependencies)
python3 -m pip install -r tests/requirements.txt
python3 -m playwright install chromium
python3 tests/browser.py
```

Tests use temporary state and disable real model calls. The HTTP suite covers registration role escalation, authorization, CSRF, private paths, catalog CRUD, server-side pricing, inventory, conversation isolation and handoff. The browser suite covers key UI journeys and mobile width. Browser execution in the generation environment was blocked by the Chromium administrator policy; it is provided for local execution and CI, not claimed as passed. Real model inference was not tested because no API key was provided. See `docs/AI_EVALUATION.md` and `docs/SECURITY.md`.

## Publish on GitHub

Create an empty GitHub repository named `zone-ai-store` (no generated README). From the extracted project folder:

```bash
git init -b main
git add .
git status --short
git diff --cached --stat
git commit -m "Build ZONE AI storefront portfolio MVP"
git remote add origin https://github.com/YOUR_USERNAME/zone-ai-store.git
git push -u origin main
```

Use your actual username and GitHub credential manager or SSH. Before committing, ensure `.env`, `storage/state.json`, and `storage/state.lock` are not staged. They are ignored by design. If Git requests identity, configure `git config user.name` and `git config user.email` locally. GitHub Actions runs checks after the push. GitHub Pages cannot execute PHP; use a local demo, a recorded walkthrough, or separately deploy to a properly configured PHP host after hardening. Do not publish the seed credentials.

## Design and limitations

English-first UI, bilingual support/search, responsive monochrome layout derived from the ZONE design concept. Original category SVG illustrations are placeholders, not product photos. Checkout is simulated. Product images are category-level; uploads are intentionally not supported. Chat updates use polling, not WebSockets. File persistence suits a single small local instance; migrate to a database for real deployment. This project does not claim production-grade security, formal accessibility conformance, guaranteed model accuracy, or a completed penetration test.
