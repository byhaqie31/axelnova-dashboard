# Security — repository & CI

How this repo keeps secrets and client data out of git, and what guards the
pipeline from a PR to production. Scope today: the **repository, CI and GitHub
settings** (hardening step 1, 2026-12). The application and VPS review is a
later step and is not covered here yet.

---

## What is public

The repository is **public** (as of 2026-12-09), and so are its GHCR images.

| Public | Notes |
|---|---|
| Source code + full git history | Everything ever pushed — treat it as copied. Removing a file later does not un-publish it |
| Docs | Including [DEPLOY.md](./DEPLOY.md)'s server layout. No IPs, hostnames of the VPS or credentials are written down — they live in Actions secrets |
| GHCR images (`axelnova-dashboard-backend` / `-frontend`) | Pullable without login. They contain **no secrets**: both `.dockerignore`s exclude every `.env*`, and the only build args are `APP_VERSION` / `APP_RELEASE` / `APP_COMMIT`. While the repo is public they reveal nothing the code doesn't |

**Rules that follow from that:**

- **Never commit a secret** — not in code, tests, docs, examples or commit messages. Real values live only in the places listed below.
- **Never commit real client data.** Test fixtures and docs use invented people and reserved domains (`*.example`, `*.test`, `*.demo`). A real client's name, email or phone in a fixture is a leak, even in a test.
- PR titles and bodies are public too — describe production rows without naming the client.

## Where secrets live

| Secret | Where |
|---|---|
| App runtime config (`APP_KEY`, DB, Resend, purge token, Google credentials …) | `backend/.env.production`, `frontend/.env.production` — **on the VPS only**, never in git ([DEPLOY.md](./DEPLOY.md)) |
| Deploy credentials | GitHub Actions secrets: `VPS_HOST`, `VPS_USER`, `VPS_SSH_KEY`, `GHCR_TOKEN`, `CLOUDFLARE_API_TOKEN` |
| MCP connector runtime | Cloudflare Worker secrets ([MCP-CONNECTOR.md](./MCP-CONNECTOR.md)) |

`*.example` files hold placeholders only. The dev-only values in
`docker-compose.dev.yml` (e.g. `NUXT_OG_IMAGE_SECRET`) are not production values.

**History audit, 2026-12-09:** a full-history gitleaks scan plus a pattern scan
(Resend / GitHub / AWS / Stripe keys, Laravel app keys, private keys, Sanctum
tokens, `.env` assignments) found **no real secret** in any commit. Every hit
was a placeholder, a shell variable or a test-only value (allowlisted below).

## The PR gates

Every PR to `main` runs these; all must pass before merge (required checks):

| Check (exact name) | Workflow | Guards against |
|---|---|---|
| `Backend (pint + phpunit + audit)` | [ci.yml](../../.github/workflows/ci.yml) | Broken behaviour, style drift, known-CVE PHP packages (`composer audit`) |
| `Frontend (eslint + typecheck + audit)` | ci.yml | Broken UI code, type errors, known-CVE production npm packages (`audit-ci`) |
| `Connector (typecheck + bundle + audit)` | ci.yml | A broken MCP connector (Worker) — type errors, a bundle that won't build, known-CVE production npm packages |
| `Secret scan (gitleaks)` | ci.yml | A secret in any of the PR's new commits |
| `Build backend image` / `Build frontend image` | [build-check.yml](../../.github/workflows/build-check.yml) | A merge that would fail to build and deploy |

The audit allowlists and their re-check policy are in
[CI-AND-TESTING.md](./CI-AND-TESTING.md#dependency-audits).

## Secret scanning

Two layers:

1. **GitHub secret scanning + push protection** — on (free for public repos).
   Push protection blocks a push containing a recognised provider key;
   scanning raises alerts for anything that slipped through. Close a false
   positive with its real reason (e.g. *used in tests*), never "won't fix".
2. **gitleaks in CI** — `Secret scan (gitleaks)` scans the PR's commits
   (`base..head`) with gitleaks' full default rule set. The binary is the
   official release, pinned by version **and SHA-256** in ci.yml. This layer
   keeps working if the repo ever goes private (GitHub's scanning would not).

Run it locally (download the release for your OS, verify it against the
release's `checksums.txt`):

```bash
gitleaks git . --config .gitleaks.toml --redact          # whole history
gitleaks git . --config .gitleaks.toml --redact \
  --log-opts="origin/main..HEAD"                          # just your branch
```

**Allowlisting a false positive** — rare, and only after checking the value is
genuinely not a secret:

- [`.gitleaks.toml`](../../.gitleaks.toml) — allowlists attach to the **one rule
  that misfires** (`[[rules]] id = "generic-api-key"` → `[[rules.allowlists]]`)
  and pin **both** the file and the exact line shape (`condition = "AND"`).
  Never use a top-level `[[allowlists]]` with `paths`: gitleaks then skips the
  whole file for every rule, so a real key in it would pass.
- [`.gitleaksignore`](../../.gitleaksignore) — one fingerprint per historical
  finding (`commit:file:rule:line`), for full-history scans only.

## Workflow hardening

- **Least-privilege tokens.** Every workflow declares `permissions:`. The
  repo-wide default for the `GITHUB_TOKEN` is **read-only**, so a workflow that
  forgets the block still can't write.

  | Workflow / job | Token permissions |
  |---|---|
  | ci.yml (all four jobs), build-check.yml, deploy-connector.yml | `contents: read` |
  | deploy-ghcr.yml → `build-backend`, `build-frontend` | `contents: read`, `packages: write` (push images) |
  | deploy-ghcr.yml → `release` | `contents: write` (tag + GitHub Release) |
  | deploy-ghcr.yml → `deploy`, deploy.yml | none — they only SSH to the VPS |

- **Actions pinned to commit SHAs**, with the version in a comment
  (`uses: actions/checkout@11d5960… # v4.4.0`). A tag can be moved to malicious
  code; a SHA can't. It matters most for the actions that hold secrets —
  `appleboy/ssh-action` (the VPS SSH key) and `cloudflare/wrangler-action`
  (the Cloudflare token). Updates are manual (no Dependabot PRs, by choice):

  ```bash
  gh api repos/appleboy/ssh-action/commits/v1.2.1 --jq .sha   # → new SHA
  # then replace SHA + comment everywhere the action is used
  ```

- **Never add** a `pull_request_target` or `workflow_run` trigger, or a
  self-hosted runner. On a public repo they let a stranger's PR reach secrets
  or the machine.

## GitHub settings

| Setting | State |
|---|---|
| Branch protection on `main` | PR-only, force-push and deletion blocked, enforced for admins |
| Required status checks on `main` | The six checks in [The PR gates](#the-pr-gates) |
| Secret scanning + push protection | On |
| Dependabot **alerts** | On — notifications only. Dependabot update PRs stay off (owner's choice); fix a flagged package by a targeted bump |
| Default `GITHUB_TOKEN` permissions | Read-only — switched **after** the first deploy with explicit `permissions:` blocks (switching first would have broken the deploy) |

### Going private (not done — owner's decision)

If the repo goes private, do these together:

- **GitHub Pro** (or a paid org plan) — on GitHub Free a private repo loses
  branch protection and required checks.
- GitHub secret scanning stops on Free → the gitleaks gate becomes the only
  scanner (it already runs on every PR).
- Make both **GHCR packages private**. Deploys keep working: the VPS logs in
  with `GHCR_TOKEN` before pulling.
- Actions minutes become metered (2,000 / month on Free, 3,000 on Pro).
- Going private does not un-publish anything already pushed.

## If a secret leaks

1. **Rotate first** — revoke the value at its provider and issue a new one.
   Deleting it from git does not help: the repo is public, assume it was copied.
2. Put the new value where it lives (VPS `.env.production` or the Actions
   secret) and redeploy / recreate the containers.
3. Then clean up: remove it from the code, close the alert with the reason.

Rotation notes for the values with side effects:

| Secret | Note |
|---|---|
| `APP_KEY` | Rotating invalidates sessions and anything encrypted with it — plan a window |
| `SITE_CACHE_PURGE_TOKEN` / `NUXT_CACHE_PURGE_TOKEN` | Re-run the block in [DEPLOY.md § Page caching](./DEPLOY.md#page-caching) — it sets both sides |
| MCP connector token | Mint a new one with `connector:token` ([MCP-CONNECTOR.md](./MCP-CONNECTOR.md)) |
| `VPS_SSH_KEY` | New key pair: add the public key on the VPS, update the secret, then remove the old key |
