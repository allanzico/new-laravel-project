# Laravel Starter

Start a Laravel project from chat in a fresh workspace. Install the [portable, model-agnostic skill](skills/laravel-starter/SKILL.md) once in the environment where your assistant runs:

```sh
# Vercel skills.sh / cross-agent CLI (Antigravity, Codex, Claude Code, Gemini CLI)
npx skills add allanzico/laravel-new-project -g -a antigravity codex claude-code gemini-cli

# Google Antigravity plugin CLI
agy plugin install https://github.com/allanzico/laravel-new-project

# Gemini CLI
gemini skills install https://github.com/allanzico/laravel-new-project.git --path skills/laravel-starter

# Laravel Boost (inside an existing Laravel project)
php artisan boost:add-skill allanzico/laravel-new-project
```

For **Claude Code Plugin Marketplace**, run `/plugin marketplace add allanzico/laravel-new-project` then `/plugin install laravel-starter@laravel-starter-marketplace`.

> **Antigravity / T3 Code with Gemini note:** T3 Code's Antigravity provider reads global skills from `~/.gemini/config/skills/`, not `~/.agents/skills/`. When using `npx skills`, always include `-a antigravity` (or `-a '*'`), or symlink `~/.agents/skills/laravel-starter` into `~/.gemini/config/skills/laravel-starter`, and open a fresh thread. See [Setup and provider locations](skills/laravel-starter/references/setup.md) for self-hosted and per-provider paths.

Open an empty folder called `inventory` (or open a parent workspace like `~/projects` or `~` and name the project, e.g. `$laravel-starter movie script-generator`, to create a new subdirectory) and say

> $laravel-starter new Laravel project

The assistant resolves the latest stable Laravel release and shows the destination with five decisions. Reply **Create & run**, **Customize Stack** or **Cancel**. For example, “Use shop.localhost instead” updates the hostname and keeps the remaining choices. “Create it here with the defaults and start it” can combine the request and approval.

| Decision | Available in M3 | Planned |
| --- | --- | --- |
| Stack | Web, API or both, PHP Octane with Swoole, PostgreSQL, named local presets and private drafts | Other runtimes, databases and team preset repositories |
| Features | Invitations, privileged MFA, admin, Sanctum, private files, notifications, worker, scheduler, and in-place “Add an API” on web apps | Reverb and additional authentication options |
| Quality | Pest, Pint, Larastan level 8, Playwright on web, HTTPS endpoint tests for APIs, review-branch verification | CI and Trivy in GitHub Actions |
| Deploy | Local Docker Compose and shared Caddy | Blue-green releases on a shared server |
| Operations | Separate local data, credentials and non-secret `boilerplate.json` inspection/history | R2, backup and recovery tests, monitoring and alerts |

The assistant runs the setup and reports the verified HTTPS and Mailpit links. Local certificate trust requires separate consent. The default flow uses no cloud accounts. Unsupported options stop the review so you can choose how to proceed.

## Choose the application

| Say in chat | Result |
| --- | --- |
| “Start an inventory dashboard” | Web by default. React, Inertia, Tailwind, shadcn/ui, Fortify and database sessions. |
| “Make this API only for a mobile client” | A headless app with Sanctum, scoped tokens, versioned resources and Scramble documentation at `/docs/api`. |
| “I need the dashboard and a mobile API” | Combined project with a single user model, file policy and inbox. |

After web startup, ask **Invite my first administrator**. The assistant can run `php artisan app:create-admin` inside the app container with the intended address. Open the message in local Mailpit, set a password, sign in and open Security to enroll an authenticator. Save recovery codes privately. Admin access requires a verified session. The admin area handles member access, invitations and audit history.

For API-only projects, `php artisan app:create-api-user` collects credentials privately in an interactive app container. For combined projects, invite the user through the web app. Verified, active accounts without elevated permissions or MFA can request a token at `POST /api/v1/tokens` using email, password, device and an array of abilities. Supported abilities are `profile`, `files:read`, `files:write` and `inbox`. Tokens expire after 30 days and can be revoked at `DELETE /api/v1/tokens/current`. Password exchange is disabled for administrators and MFA-enrolled users.

The local stack uses database queues, cache and locks, one worker and one scheduler. Email stays in Mailpit. The local S3 disk points to a per-project SeaweedFS instance. The separate `r2` disk reads `R2_ENDPOINT`, `R2_BUCKET`, `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`. Local startup and tests guard against hosted endpoints. Connecting an actual R2 bucket is a separate step.

## Local behavior

- Use macOS or Linux with Docker Compose, a local Docker engine, curl, a POSIX shell and internet access. PHP and Composer run inside Docker when needed. System ports 80 and 443 must be available to the shared proxy.
- Review leaves the destination empty. Creation stages the official Laravel application separately, verifies the package lock and writes a local `.env` and a non-secret `boilerplate.json`. Keep `.env` private.
- After generation the assistant can run `make dev`, `make reload` and `make down` inside the project. Stopping an app releases its hostname and retains its data. The shared local Caddy proxy can serve other projects.
- Project creation never deploys, installs a trusted certificate or connects hosted services. The generated app uses its own files and can start independently of the starter.

## Implementation and tests

The distributable directory contains the conversation, launcher, PHP resolver, generator, schema and templates. The repository's `bin/starter` delegates to that same launcher.

| Maintainer check | Coverage |
| --- | --- |
| `make acceptance MILESTONE=M10` | Full M1–M10 fast acceptance suite (35 checks covering skill conversation, isolation, project types, presets, recovery, security, rehearsal, server setup, monitoring/alerts, backup/restore, PHP matrix, Go/Rust & updates) |
| `make live MILESTONE=M5` | Temporary Docker exact `RELEASE=<commit>` preview alongside dev + zero-downtime blue-green deployment & rollback rehearsal |
| `make live MILESTONE=M4` | Temporary Docker release image build, Trivy repo/image scans, secret check & immutable commit digest retention |
| `make acceptance MILESTONE=M3` | M1/M2 checks plus local presets, private drafts, safe retries, uncertain migration guard, setup inspection, “Add an API”, v0.2.0 compatibility and assistant portability |
| `make live MILESTONE=M3` | Temporary Docker runs for a preset-driven API-only project and evolving an edited web project via “Add an API” on a review branch |
| `make acceptance MILESTONE=M2` | Review, app type, selected files, lock compatibility, per-project settings, port conflicts and migration guard |
| `make discovery` | Codex and Claude Code discovery in an isolated user profile using Python 3 |
| `make live` | Two temporary Docker projects, shared proxy, custom hostname, S3, sessions, reload and collision checks |
| `make live MILESTONE=M2` | Generate web, API and combined apps, run their checks and remove temporary projects. Set `TYPE=web`, `api` or `combined` for one variant. |

The live suite needs Docker, package downloads and permission to bind loopback ports. It removes its temporary project containers and volumes, retaining the shared proxy. Full client conversations require separate checks with each selected provider.

For a generated app, run `make quality`, `make test` and `make test-integration`. Web interfaces add `make test-browser`, which uses local Chrome with Node on macOS when available. Choose `STARTER_BROWSER=docker` for the pinned Playwright image. API projects add `make test-api`. Browser tests use a temporary invited account. The separate health and API checks verify the local CA.

[M1 verification](docs/m1-verification.md) · [M2 verification](docs/m2-verification.md) · [M3 verification](docs/m3-verification.md) · [M4–M10 verification](docs/m4-m10-verification.md) · [Master plan](PLAN.md) · [Implementation milestones](docs/superpowers/plans/2026-12-22-laravel-starter.md)
