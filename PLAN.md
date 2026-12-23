# Laravel Starter · A reusable skill for coding assistants

**Design specification · Laravel Starter 0.2.0.** [M2 application defaults](docs/m2-verification.md) passed for web, API and combined projects. [M1 client verification](docs/m1-verification.md) still has one pending T3 Code check with Claude. The examples below describe the full planned experience.

The product is **Laravel Starter**, a portable skill called `laravel-starter`. Open a fresh workspace, describe the project in chat, review five bundled decisions and let the assistant create and verify a working app. The same skill can change that app later, even from a different assistant. The first supported experiences are Codex and T3 Code with both Codex and Claude as providers.

[Start a project](#starting-a-project) · [Change settings](#customize-now-or-revisit-later) · [Architecture](#what-runs-where) · [Implementation milestones](#implementation-milestones) · [Detailed task list](docs/superpowers/plans/2026-12-22-laravel-starter.md)

## Starting a project

### The first conversation

> **You** — `$laravel-starter new Laravel project`

In an empty folder named `inventory`, the assistant proposes **Inventory** in the current folder. If the name or destination is unclear, collect it with the first decision. Accept a project description, preset and overrides in the opening request. Keep the default interaction to the request and a single reply.

> **Assistant** — I can set up Inventory here. Would you like these five choices or would you like to customize one?

| Decision | Recommended answer for Inventory |
| --- | --- |
| **1. Stack** · What are we building? | PHP web app, latest stable Laravel, React + Inertia, Octane with Swoole and PostgreSQL. |
| **2. Features** · What does the app need? | Invitation-only sign-in, admin area, background jobs and uploads. Live updates off. |
| **3. Quality** · How should we check it? | Pest, Playwright, static analysis and Trivy in GitHub Actions. |
| **4. Deploy** · How will it go live? | Docker and Caddy, manual blue-green releases to a shared server. Connect later. |
| **5. Operations** · How will we look after it? | Daily encrypted R2 backups, monthly restore tests, monitoring and email alerts. Connect later. |

> **Create & run** · **Customize** · **Cancel**

Present these five questions together with recommended answers by default. Display the resolved framework version and target folder. Use native choices where available and accept ordinary text everywhere. The user can say “Create it”, “Customize 2”, “Use FrankenPHP and add live updates” or “Walk me through them”. A guided review covers the same five bundles one at a time, skipping answered ones. Offer **Customize** for each. Never turn a bundle into a checklist of every underlying option.

**Customize** opens just the requested group. If the user simply says “Customize”, offer the five group names. Show a recommendation, a brief reason and relevant alternatives. A direct edit can span groups. Recompute affected settings, show what changed and return to the same review. Preserve unrelated answers. Cancel leaves the target untouched.

**Example** — “Make this a mobile API and use MySQL” changes Stack, replaces web sign-in with the proposed API authentication in Features and switches Quality to HTTPS endpoint tests. Skip frontend, admin UI and browser questions. Keep Deploy and Operations intact. A request to change one option never restarts setup.

**Create & run** approves local creation. A clear request such as “Create Inventory here using my usual defaults and start it” can combine the request and approval. A bare invocation, a preset name or a project description alone never authorizes file creation. Resolve the latest stable version before writing. Never infer beta consent, system trust changes, overwrites, remote provisioning or deployment from local creation.

### Where the skill lives

Install the skill once per provider environment so it can start a project in an empty workspace. The starter repository maintains one [Agent Skills package](https://agentskills.io/specification) with a portable `SKILL.md`, supporting references and a versioned generator entry point. The package must work away from its source checkout. Generated applications do not need a local copy of this repository, a particular IDE or the original chat.

| Initial target | Discovery and invocation to verify |
| --- | --- |
| [Codex](https://learn.chatgpt.com/docs/build-skills) | Install at user scope under `$HOME/.agents/skills/laravel-starter/`. Select the skill in a new project. |
| [T3 Code with Codex](https://t3.codes/docs/composer) | Use the skill available to the selected Codex provider in the active environment. Find it with the `$` picker in a fresh thread. |
| [T3 Code with Claude](https://t3.codes/docs/providers-claude) | Install the same package under the Claude configuration directory's `skills/laravel-starter/`. Select it with `$` in T3 Code. |

Use the provider's own discovery path and permissions. A different machine or remote environment must also have access to the package and its runtime. Keep host-specific instructions in installation notes. Avoid dependencies on any one client's menus, chat history or question APIs. Record verified client, provider and environment combinations separately. Other compatible assistants can use the same package once their discovery and execution paths have been tested.

### What ships together

| Starting point | Included by default for PHP |
| --- | --- |
| Web app | React + Inertia, Tailwind, shadcn/ui, Fortify, database sessions, invitation-only accounts, the custom admin area and Playwright |
| API only | Sanctum tokens, `/api/v1`, Laravel API Resources, Scramble and HTTPS tests. Skip UI scaffolding, browser sessions and Playwright. |
| Web and API | Both route sets, one user model and shared business logic. Exercise both interfaces in the release rehearsal. |

All three use the latest stable Laravel for the selected language. For PHP, start with Octane and Swoole. Offer FrankenPHP in the same runtime setting. Swoole keeps the PHP worker and the public Caddy roles separate. Go and Rust use their own verified runtimes and tools. Keep their language-specific release checks.

The shared foundation includes Docker Compose, Caddy, PostgreSQL, database-backed jobs and cache, one worker, one scheduler, automatic local reload, Mailpit and the S3-compatible file service. Include tests, CI, Trivy and blue-green release definitions. Leave Redis, Horizon, Reverb, social login and organizations off unless requested. Include only services and packages that apply to the selected stack.

### What happens after Create & run

The assistant checks workspace access and Docker availability, generates the project, creates local secrets, starts Compose, runs initial migrations against the new local database and checks the application over HTTPS. Return the verified app or API link, the Mailpit link when enabled and a short result. Offer plain-language follow-ups such as “Invite my first administrator”, “Add live updates” or “Preview production locally”. The assistant runs the underlying tools. No terminal input is part of the normal workflow.

If the active provider cannot write files or run Docker, report the exact missing capability and preserve the reviewed choices. Offer to resume in a capable environment. Never report a running app without a successful health check. If the folder already contains a generated project, offer to inspect or change it. For unrelated files, suggest a new directory and confirm the target. Never scaffold over existing work.

Default local development needs no cloud credentials. Use the same S3 adapter with an isolated local endpoint until the developer supplies a non-production R2 bucket. Keep the provider difference visible. A matching R2 release preview still requires its own test bucket. Capture mail locally and keep production services disconnected.

Keep hosting, deployment, monitoring, alerts and backups available as planned defaults. Request actual targets and credentials only when connecting those services. Before the first hosted deployment, review the target, secrets source, storage, backup and recovery settings, monitoring and release policy together. The existing pre-launch checks still apply.

See [Customize now or revisit later](#customize-now-or-revisit-later) for the contents of the five bundles and the change workflow.

## Decisions

Resolve the Laravel application language first, defaulting to PHP. Then resolve the project type. The PHP packages, Artisan commands and Octane diagrams in this plan describe Laravel PHP. Apply shared product and infrastructure decisions to all three languages. Use the language-specific rules below to decide which settings, packages, tests and services apply.

- **Confirmed.** Offer Laravel PHP, Laravel Go and Laravel Rust. Filter subsequent choices by the selected language, release and project type.
- **Confirmed.** Default every new project to the latest stable Laravel framework release for the chosen language. Allow a beta only with explicit opt-in for that project's local development and CI. Hosted staging and production require a stable framework.
- **Confirmed.** Show PostgreSQL as the editable database default and Octane with Swoole only for PHP. Use the same choices locally, in release rehearsals and in production, with separate data and credentials in each environment.
- **Confirmed.** Redis is optional and off by default. Without Redis, use the chosen database for shared caching, rate limits and locks. When Redis is enabled, offer it for those roles. Session storage and queue choices remain independent.
- **Confirmed.** For browser sessions, recommend the selected database as the shared session store. Offer Redis when enabled. A token-only API can skip browser sessions.
- **Confirmed.** Recommend a database queue and a standard Laravel worker. Offer Redis with Horizon for PHP projects that need advanced queue management, Redis with a standard worker, or no worker for projects without background jobs.
- **Confirmed.** Default live updates to off. Offer Reverb in Features when its deployment configuration is verified for the selected language.
- **Confirmed.** Support several projects per production server by default and a dedicated server for a single project when needed.
- **Confirmed.** Automate tests, scans and image builds. Default to manual production deployment (B). Also support automatic deployment after a successful merge (A) or a release tag (C).
- **Confirmed.** Recommend HetrixTools for uptime, Netdata for server and container metrics, and Laravel Nightwatch for application monitoring. Offer each independently in Operations. Any combination, including none, is valid.
- **Confirmed.** Default to local persistent logging (A). Also support local logs with Grafana Cloud (B), self-hosted Loki (C) or an existing provider (D).
- **Confirmed.** Include S3-compatible application storage from the first project setup. Default to Cloudflare R2. Configure it through environment variables and manage file operations centrally in Laravel.
- **Confirmed.** Default to daily backups. Also support hourly backups and database point-in-time recovery. At deployment setup, check how much recent data the project can afford to lose.
- **Confirmed.** Default to Cloudflare R2 for encrypted off-server backups. Choose the backup destination independently of application storage and backup frequency.
- **Confirmed.** Support Minimal, Balanced, Extended and Custom retention. Default to Balanced with 7 daily, 4 weekly and 3 monthly recovery points, automatic cleanup and protection against early deletion.
- **Confirmed.** Support local rehearsal only, on-demand staging (default) and always-on staging. All three include a local production preview.
- **Confirmed.** Choose the application stack once per project and keep it consistent across local, staging and production. Preview the actual release locally with production rendering, assets and runtime settings. Keep debug tooling and external side effects appropriate to each environment.
- **Confirmed.** Support private server-side `.env` files (A, default), Laravel encrypted environment files (B) and an external secrets manager (C). Keep recovery copies separately secured.
- **Confirmed.** Default to a dedicated Laravel scheduler container per project and environment (A). Also support a host scheduler (B) or no Laravel scheduler (C). Backup scheduling stays independent.
- **Confirmed.** Support on-demand rehearsals (A), Balanced (B, default) and Comprehensive (C). Balanced runs fast checks on pull requests and requires a successful blue-green rehearsal for every release image before deployment.
- **Confirmed.** Default to Pest for Laravel PHP unit, feature and integration tests. Offer PHPUnit as the alternative. Use native test runners for Go and Rust. Keep release rehearsals independent of this choice.
- **Confirmed.** Default to standalone Playwright Test for web projects. Offer Pest Browser when Pest is selected. API-only projects exercise their endpoints over HTTPS without a browser.
- **Confirmed.** Resolve the application type from the request or selected preset. Default to a web app (A). Offer an API only (B) or a web app and API (C) in the same review.
- **Confirmed.** For projects with a web UI, default to React with Inertia (C). Also offer Livewire, plain Blade, Vue with Inertia and Svelte with Inertia. Skip this question for API-only projects.
- **Confirmed.** Default to Laravel Fortify (A) for user sign-in. Also offer WorkOS AuthKit (B) or no user sign-in (C).
- **Confirmed.** Disable social sign-in by default (A). Alternatively, let the user enable one or more providers (B). Skip this question when user sign-in is disabled.
- **Confirmed.** For projects with an API, default to Laravel Sanctum (A). Also support Laravel Passport for OAuth 2.0 (B) and an explicitly public API (C). Skip this question for web-only projects.
- **Confirmed.** Use Laravel policies and gates for authorization. Default to no named roles (A). Also support fixed roles in code (B) and database-managed roles and permissions with Spatie (C).
- **Confirmed.** Default to individual accounts without organizations (A). Also support one organization per user (B) and multiple organizations per user (C).
- **Confirmed.** For projects with organizations, default to shared tables or collections with an organization ID (A). Enable row-level security for this option on PostgreSQL. Also support one PostgreSQL schema per organization (B) or one database per organization (C).
- **Confirmed.** For web projects with organizations, default to the organization slug in the URL path (A). Also support organization subdomains (B) and verified customer domains with a fallback path (C).
- **Confirmed.** Default to Resend (A) for production email. Also support Postmark (B), Amazon SES (C), Mailgun (D) and SMTP (E). Use Mailpit to capture email in every non-production environment.
- **Confirmed.** Default to email and a stored notification inbox (B). Also support email only (A) and email plus a live inbox through Reverb (C).
- **Confirmed.** Default to a security and administration audit trail (B). Also support operational logs alone (A) or an audit trail that includes selected business changes (C).
- **Confirmed.** Default to a custom admin area built with the selected web frontend (A). Also support Filament (B), Laravel Nova (C) and no admin panel (D).
- **Confirmed.** Default to Tailwind CSS and the selected frontend's starter components (A), including shadcn/ui for React. Also support custom Tailwind components (B) and an existing design system (C).
- **Confirmed.** For Inertia projects, default to browser rendering (A). Also support server-side rendering for selected public pages (B) or all Inertia pages (C).
- **Confirmed.** For projects with an API, default to Scramble (A). Also support Scribe (B), a hand-authored OpenAPI specification (C) and a short README (D).
- **Confirmed.** Default to a major version in the API URL starting at `/api/v1` (A). Also support a request header (B) and an unversioned API (C).
- **Confirmed.** Default to standard Laravel API Resources (A). Also support JSON:API (B) and a custom response format (C).
- **Confirmed.** Default to rate limits by action (B). Also support a general API limit (A) or additional quotas by organization or plan (C). Keep dedicated sign-in and password reset protections wherever applicable.
- **Confirmed.** Default to mandatory multi-factor authentication for privileged users and optional enrollment for everyone else (B). Also support optional enrollment for everyone (A) or mandatory verification for everyone (C).
- **Confirmed.** Default to invitation-only registration (B). Also support public signup with email verification (A), administrator approval (C) and administrator-created accounts (D).
- **Confirmed.** Use Laravel Pint and frontend checks suited to the project. Support Larastan with PHPStan level 5 (A), level 8 (B, default) or level 10 (C).
- **Confirmed.** Default to GitHub Dependabot for dependency updates (B). Also support manual updates (A) and Renovate (C).
- **Confirmed.** Default to on-demand boilerplate updates through the skill (B). Also support manual adoption (A) and scheduled pull requests (C). Keep these updates separate from dependency upgrades.
- **Confirmed.** The portable skill handles the conversation in each coding assistant. It delegates generation and validation to one PHP tool backed by versioned templates. Automation and CI can use the same tool directly.
- **Confirmed.** Support both generator installation methods (C). Default to a Docker image with a small launcher and offer a global Composer installation.
- **Confirmed.** Check compatibility whenever a project is created and run weekly PHP, Go and Rust compatibility checks in the generator repository (B).
- **Confirmed.** Support named local and shared team presets (C). Default to local presets. Show the selected preset and review its resolved choices together.
- **Confirmed.** When a team shares presets, default to a separate private GitHub repository (B). Also support the boilerplate repository (A) and a folder in an existing team repository (C). Local presets remain the default for individual use.
- **Confirmed.** Save a private local draft after each confirmed answer by default (B). Also support no saved draft (A) or manual saving on request (C).
- **Confirmed.** When project generation fails, default to retrying safe, temporary failures before pausing for recovery (B). Also support stopping immediately (A).
- **Confirmed.** Use shared Caddy for local HTTPS. Default to separate `.localhost` names for each project and preview (A). Also support `.test` names through local DNS or hosts entries (B).
- **Confirmed.** Default to automatic frontend and backend updates in local development (A). Also support automatic frontend updates only (B) and manual updates (C). Keep local production previews independent of source edits.
- **Confirmed.** Default to blocking High and Critical Trivy findings (B). Also support Critical only (A) or Medium and above (C). Block detected secrets and failed or incomplete scans in every mode.
- **Confirmed.** Default to daily Trivy rescans of the deployed application image (B). Also support on-demand scans only (A) or rescans every six hours (C). Keep manual scans available in all modes.
- **Confirmed.** Offer email, Telegram, Slack, Discord and a custom webhook independently for operational alerts. Select only email by default and let each project combine channels.
- **Confirmed.** Default to guided production server setup (B). Also support inspection only (A) and unattended setup from a reviewed configuration (C).
- **Deferred.** The server setup tool was deliberately left open. Define its interface and tests in M6. All three setup modes remain required.
- **Confirmed.** Default to monthly automated backup restore tests (B). Also support quarterly (A) and weekly (C) tests. Keep manual tests available at any time and choose backup frequency separately.
- **Confirmed.** Default to isolated containers on the production VPS for restore tests (A). Also support a temporary VPS (B) or a separate existing recovery server (C).
- **Confirmed.** When the production VPS lacks capacity for a scheduled restore test, default to retrying hourly for up to 24 hours (B). Also support skipping the run and alerting immediately (A) or using a preapproved separate recovery server (C).
- **Confirmed.** Default to guided CPU and memory limits for each project (B). Also support fixed size presets (A) and manual limits per service (C).
- **Confirmed.** Default to deploying one project at a time on each shared production server (A). Also support overlapping image downloads only (B) or a limited number of simultaneous deployments across projects (C).
- **Confirmed.** For multiple pending releases of the same project and environment, default to keeping the latest compatible automatic release while preserving explicit requests (B). Also support deploying every request in order (A) or pausing for an operator to choose (C).

These decisions define the completed starter. The [milestones](#implementation-milestones) identify when each capability becomes available. Throughout the reference, “ask” means to offer a setting when someone opens that section or needs to resolve a conflict. The quick start never walks through the full list.

## What we’ll reuse

Keep the working setup in a versioned **GitHub template**. Each new project gets its own Laravel code, Docker setup, tests, release scripts and GitHub Actions workflows. Keep the commands in the repository so a developer, GitHub Actions or a future CI provider can run the same checks and deployment steps. Record the template version so later fixes are easy to find and apply.

Deliver the **portable skill** with the smallest working generator in M1. The assistant owns the five decisions, targeted edits, approval and verified handoff. The generator owns dependency checks, template rendering, local hostnames, ports and keys. The generated repository owns the application's runtime and release workflows. Production setup and deployment stay separate from project creation.

## Language selection

Offer PHP, Go and Rust with current framework release status in Stack. Default to PHP for the existing Octane setup. The PHP generator will coordinate all three language paths. The [official Laravel CLI](https://github.com/laravel/cli) skips its prompts in agent mode. Resolve the choice once, then pass exactly one language flag to `laravel new`. Check the installed CLI's capabilities before generation. Some PHP-specific flags automatically select PHP, so only pass flags valid for the chosen language.

| Application | Production server behind Caddy | Backend tests | Questions to ask |
| --- | --- | --- | --- |
| [Laravel PHP](https://laravel.com/php/docs/installation) · `--php` | [Octane](https://laravel.com/php/docs/octane) with Swoole or FrankenPHP | Pest or PHPUnit | Ask about Octane, PHP packages and PHP quality tools. |
| [Laravel Go](https://laravel.com/go/docs/installation) · `--go` | [Go application binary](https://laravel.com/go/docs/deployment) built with `go build` | [`go test ./...`](https://laravel.com/go/docs/testing) | Use Go drivers, modules, workers and build settings. Skip Octane and PHP package choices. |
| [Laravel Rust](https://laravel.com/rust/docs/installation) · `--rust` | [Rust application binary](https://laravel.com/rust/docs/deployment) built with `cargo build --release` | [`cargo test`](https://laravel.com/rust/docs/testing) | Use Cargo dependencies, features, workers and release settings. Skip Octane and PHP package choices. |

Keep the Docker, Caddy, blue-green deployment, Trivy, GitHub Actions, environment parity and backup design common. Keep PostgreSQL as the database recommendation. Use the selected framework's supported database drivers and integration tests. The [Go](https://laravel.com/go/docs/database) and [Rust](https://laravel.com/rust/docs/database) guides list PostgreSQL, MySQL, MariaDB and SQLite. The PHP MongoDB integration does not establish support for other languages.

Keep authentication, queues, scheduling and live updates available in Features. Present only implementations verified for that language and framework release. For example, both Go and Rust starters include React with Inertia, and both support workers and schedulers through their own application binary. Check the [Go broadcasting guide](https://laravel.com/go/docs/broadcasting) and [Rust broadcasting guide](https://laravel.com/rust/docs/broadcasting) before proposing a Reverb deployment. Both describe a local Reverb command and recommend managed Reverb for production. Validate a self-hosted production configuration separately.

Keep PHP implementation choices such as Fortify, Sanctum, Horizon, PHPStan and Pest on the PHP path. Reject incompatible options from saved settings as well as interactive answers. If the language changes, preserve compatible choices and ask again only about affected settings. Record the application language, framework release and selected toolchain with the non-secret choices in `boilerplate.json`.

### Laravel version for each new project

Check the selected framework's release status at generation time using its official release information, including the [Laravel Go](https://laravel.com/go/docs/installation) and [Laravel Rust](https://laravel.com/rust/docs/installation) guides. A stable compiler, starter repository tag or CLI release does not establish framework stability. Check each language independently so a later stable release becomes the default for new projects.

If a language only has a beta release or the user requests one, explain the limits and ask for explicit consent before creating files. Offer to go back to the language choice. Never silently change languages or use a beta as a fallback. Record the resolved framework version, release channel and preview status in `boilerplate.json`. Keep the opt-in specific to the project. Exclude alpha, development and release candidate builds.

Beta projects can use local development, local production-style rehearsals and isolated CI tests. Skip hosted staging and production setup questions. Keep deployment credentials and release publishing out of preview jobs. To enable hosted deployments, upgrade to a verified stable version, rebuild the image and pass the normal checks. A stable release becoming available does not change an existing beta build's eligibility.

For [Go](https://go.dev/ref/mod), record the framework module version in `go.mod` and retain `go.sum`. For [Rust](https://doc.rust-lang.org/cargo/guide/cargo-toml-vs-cargo-lock.html), record the dependency requirements in `Cargo.toml` and retain `Cargo.lock`. Verify the resolved framework release for the selected language, use reproducible builds in CI and handle upgrades separately.

For PHP, resolve the newest [stable](https://getcomposer.org/doc/04-schema.md#minimum-stability) release of `laravel/framework` from current package metadata by default. Limit any explicit beta exception to the selected framework version. Use a matching application skeleton or starter kit. Treat versioned documentation links in this plan as references only. Never let a cached template or an old lock file determine the starting framework version.

Check PHP, Octane, the chosen runtime and selected packages against that release. If a dependency conflicts, identify it and offer compatible alternatives. Never silently downgrade Laravel. Verify the installed framework version matches the resolved release, show it in the project summary and commit the new project's `composer.lock` with its source. Use the locked versions for subsequent builds and deployments. Handle future upgrades separately.

### Compatibility checks for the starter

Maintain versioned compatibility rules for each language. At project creation, check the selected framework release, CLI flags, toolchain and dependencies before generating files. Test generator changes in pull requests.

Run a weekly GitHub Actions workflow in the generator repository. Generate one representative application per language in isolated CI. For each, validate the question flow and generated files, build its Docker image, run native tests and check an HTTPS response through Caddy. Report failures with the affected language and versions.

Restrict beta runs to explicitly enabled CI fixtures. Review compatibility rule changes through pull requests. Leave existing projects untouched and keep the live version check at creation time.

## Project type

Use the project type to select the frontend, sessions and tests together. Keep the same deployment architecture for every choice.

| Choice | Example | How it changes setup |
| --- | --- | --- |
| A. Web app (default) | A dashboard used in a browser | Include the web defaults with editable frontend, sessions and browser tests. |
| B. API only | A backend for a mobile app or a separately deployed frontend | Skip web UI scaffolding and browser tooling. Test the API over HTTPS. Enable sessions only if the client needs cookie authentication. |
| C. Web app and API | A web dashboard and mobile app sharing one backend | Generate both route sets, share business logic and exercise both interfaces during release rehearsals. |

Use the [Laravel frontend choices](https://laravel.com/docs/13.x/starter-kits) and [API routes](https://laravel.com/docs/13.x/routing#api-routes) that fit the project. The frontend framework and authentication method are separate decisions. Allow adding an API later without regenerating the project.

## Frontend choice for web projects

Ask only when Laravel serves a web UI. For a combined project, this choice applies to the web UI and leaves the API available to other clients.

| Choice | When to recommend it |
| --- | --- |
| A. Livewire | Interactive forms, dashboards and searchable tables built mainly in PHP and Blade. |
| B. Plain Blade | Content pages and simple forms where a full page reload is fine. |
| C. React with Inertia (default) | Start here for web projects. Use React components with Laravel routes and controllers. |
| D. Vue with Inertia | A team that prefers Vue templates or already has Vue components. |
| E. Svelte with Inertia | A team that prefers Svelte or already has Svelte components. |

With [Inertia](https://laravel.com/docs/13.x/frontend#inertia), Laravel routes and controllers can serve the web UI directly. Choosing a JavaScript framework alone does not require adding an API.

## User sign-in

| Who handles user sign-in? | When to recommend it |
| --- | --- |
| A. Laravel Fortify (default) | Keep accounts in the application database. Use [Fortify](https://laravel.com/docs/13.x/fortify) for web account flows and Laravel sessions for the browser. Local sign-in works without an external identity provider. |
| B. WorkOS AuthKit | Use a hosted sign-in service when the project needs managed identity or enterprise single sign-on. Configure a separate test environment for local rehearsals. |
| C. No user sign-in | Skip account screens and routes for public projects. Use a public user flow for release checks. |

Ask about API client access separately when applicable. For example, a Laravel-managed project can use session cookies for React with Inertia and [Sanctum](https://laravel.com/docs/13.x/sanctum) tokens for a mobile client. Keep operational dashboards protected independently of user sign-in.

## Social sign-in

Ask which social sign-in providers to enable. Recommend none (A) so a new Fortify project can run locally without third-party credentials. Alternatively, let the user select one or more providers (B), such as Google or GitHub. Skip the question for projects without user sign-in.

For Fortify projects, add [Laravel Socialite](https://laravel.com/docs/13.x/socialite) only when a provider is selected. Read provider credentials from the environment and show the callback URL to register for each environment. For WorkOS projects, configure the selected providers in [AuthKit](https://workos.com/docs/authkit/social-login) and leave Socialite out.

Show sign-in buttons only for enabled providers. Include the redirect and callback routes needed for the selected integration. Require proof of account ownership before linking identities, keep a working sign-in method when unlinking and test these flows with simulated provider responses.

## API authentication

Ask only for API-only and combined projects. A web-only React and Inertia app can use ordinary Laravel sessions. Decide API access independently of browser sign-in.

| How should clients access the API? | When to recommend it |
| --- | --- |
| A. [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum) (default) | Use session cookies for a first-party browser app sharing the API's parent domain. Issue revocable tokens for mobile clients and simple integrations. |
| B. [Laravel Passport](https://laravel.com/docs/13.x/passport) | Choose this when Laravel must act as an OAuth 2.0 server, for example so users can authorize a third-party app to access their data. |
| C. Public API | Require an explicit choice when every endpoint is intended for anonymous access. Keep rate limits in place. |

For a mix of public and private endpoints, protect routes by default with the selected authentication method and explicitly mark public routes. Skipping user sign-in does not automatically make the API public.

For Sanctum, include token issuance, expiration, revocation and token-specific abilities for clients that need tokens. Support device and session management where applicable. Rate-limit API requests and test authenticated, unauthenticated, expired and revoked access as applicable.

## Roles and permissions

Ask projects with protected user actions how to manage access. Use [Laravel policies and gates](https://laravel.com/docs/13.x/authorization) on the server for every option. Apply the same rules to web and API requests. A [Sanctum token's abilities](https://laravel.com/docs/13.x/sanctum#token-abilities) can further restrict a user's access.

| How should the project manage roles? | When to recommend it |
| --- | --- |
| A. No named roles (default) | Access depends on ownership or another relationship. For example, users may edit their own drafts. |
| B. Fixed roles in code | A small set of stable roles such as author and editor determines access. Change the rules through a code release. |
| C. Database-managed roles and permissions | Use [Spatie Laravel Permission](https://spatie.be/docs/laravel-permission/v8/introduction) when users can have multiple roles or the project needs to change permission assignments without a release. |

Test allowed and denied actions, including attempts to access another user's records. Pass permitted actions to React through Inertia when selected. Show permitted actions in the UI and enforce the decision on the server.

## Organization membership

Ask projects with user accounts whether users share work through organizations. Decide membership separately from how the project stores each organization's data.

| How many organizations can a user belong to? | When to recommend it |
| --- | --- |
| A. None (default) | A personal app where people manage their own records. Skip organization setup, invitations and switching. |
| B. One | A staff portal where each account belongs to a single employer. Enforce one membership per user and omit the switcher. |
| C. Several | A consultant or agency works with several clients using one login. Include invitations and an organization switcher. |

For B and C, check membership and access to the requested organization's records on the server. Scope any organization roles to each membership. Test that users cannot access another organization's records or carry permissions across a switch. Verify that consecutive requests on the same [Octane worker](https://laravel.com/docs/13.x/octane#dependency-injection-and-octane) do not share organization state.

For C, use [Laravel's starter kit teams feature](https://laravel.com/docs/13.x/starter-kits#teams) where available. It includes invitations and team switching. The one-membership rule in B requires customization.

## Organization data isolation

Ask only after the user selects organizations and a database engine. Keep user accounts and memberships centrally accessible to the application. This choice concerns the records each organization owns within one project.

| How should organizations store their data? | Trade-offs |
| --- | --- |
| A. Shared tables or collections (default) | Store an `organization_id` on each organization-owned record. Apply each migration once. Recovering a single organization from a shared backup requires extracting and verifying its records separately. |
| B. One schema per organization (PostgreSQL only) | Keep separate sets of tables in one database. Manage privileges and run migrations for every schema. |
| C. One database per organization | Use separate credentials and plan independent logical backups for each organization. This simplifies targeted restores but adds provisioning, migrations and backup monitoring per database. |

For A, scope queries and writes in Laravel. On PostgreSQL, add [row-level security](https://www.postgresql.org/docs/current/ddl-rowsecurity.html) for organization-owned tables. Use an application role that neither owns the tables nor bypasses the policies. Set the verified organization for the [current transaction](https://www.postgresql.org/docs/current/sql-set.html) and deny organization access if it is missing. For MySQL and [MongoDB](https://www.mongodb.com/docs/atlas/build-multi-tenant-arch/), explain the application-level enforcement before selection.

For every option, follow [OWASP's tenant isolation guidance](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html). Verify membership before using an organization, scope jobs, caches, R2 access and Reverb channels to the organization, and test that reused workers cannot read or change another organization's data. Rehearse a migration and a single-organization restore with two organizations, checking that the other organization's data is unchanged.

## Organization URLs

Ask only when the project has both organizations and a web UI. The web address identifies the requested organization. Laravel must still check membership and permissions on every protected request.

| How should users reach their organization? | Example | Trade-offs |
| --- | --- | --- |
| A. URL path (default) | `app.example.com/acme/dashboard` | Matches [Laravel's team routes](https://laravel.com/docs/13.x/starter-kits#teams). One hostname covers every organization. Adding an organization requires no DNS or certificate changes. |
| B. Subdomain | `acme.example.com/dashboard` | Give each organization a distinct hostname under the project's domain. Plan DNS and HTTPS coverage for each [subdomain](https://laravel.com/docs/13.x/routing#subdomain-routing). |
| C. Customer domain | `portal.acme.com/dashboard` | Let customers use their own domain. Keep a working path on the project domain while they configure DNS. Verify control before activating a domain. |

Preserve the URL structure in local previews with test hostnames and local HTTPS. For C, map each verified hostname to a single project and organization on the shared server. Restrict [Caddy's on-demand TLS](https://caddyserver.com/docs/automatic-https#on-demand-tls) to approved domains. Test switching organizations, unknown hosts and unauthorized access.

## Transactional email

Ask which provider should deliver the application's email in production. Skip provider setup if the project sends no mail. Flag features that depend on delivery, such as password resets, email verification and invitations.

| Provider | When to recommend it |
| --- | --- |
| A. Resend (default) | Start with the [Laravel integration](https://resend.com/docs/send-with-laravel), a verified sending domain and an API key. |
| B. Postmark | Separate transactional messages into streams, for example account emails and order updates. |
| C. Amazon SES | Use [volume-based pricing](https://aws.amazon.com/ses/pricing/) for a high-volume project or an existing AWS setup. |
| D. Mailgun | Reuse an existing Mailgun domain and delivery setup. |
| E. SMTP | Connect a company mail relay or another provider with SMTP credentials. |

Keep the same [Laravel mail](https://laravel.com/docs/13.x/mail) templates, queue behavior and release image across environments. Generate links for the current environment and configure the transport and sender through environment variables. In local development, release previews, CI and staging, capture mail with a private [Mailpit](https://mailpit.axllent.org/) instance per environment. Disable forwarding and omit production mail credentials. Test a captured link against the correct environment. This checks message content and the user flow. Production provider acceptance and inbox delivery require separate verification.

Centralize sender settings and reusable branded email templates. When a queue worker is enabled, queue delivery with bounded retries and monitor failed jobs. Otherwise send synchronously and report failures.

## User notifications

Ask projects with user accounts whether users need an in-app inbox. Choose delivery channels per event. For example, a password reset link belongs in email and a completed report can appear in the inbox alone.

| How should users receive updates? | What the project includes |
| --- | --- |
| A. Email only | Skip inbox storage and UI for projects that only send occasional messages. |
| B. Email and a stored inbox (default) | Use [Laravel database notifications](https://laravel.com/docs/13.x/notifications#database-notifications) for history and read status. Refresh the unread count on navigation and fetch the latest messages when the user opens the inbox. |
| C. Email and a live inbox | Add [broadcast notifications](https://laravel.com/docs/13.x/notifications#broadcast-notifications) through Reverb to B. Confirm Reverb if it was previously disabled. Refresh from the database after reconnecting. |

For B and C, include an unread count and actions to mark one or all messages as read. Provide an inbox in the selected web frontend or authenticated endpoints for API clients, as applicable. Restrict access to the recipient and, for organization messages, the relevant membership. Test these boundaries and verify that read status survives a deployment.

Use reusable inbox components and a central place to define which channels each notification uses. Test delivery, unread counts and read actions for the selected channels.

## Audit trails

Keep the project's operational logs and monitoring in every option. Ask which actions also need a dedicated, searchable history.

| What should the project audit? | When to recommend it |
| --- | --- |
| A. No separate audit trail | A public site with no accounts or administrative actions. |
| B. Security and administration (default) | Record sign-ins, password resets, membership changes, permission changes and API token creation or revocation where applicable. |
| C. Security, administration and selected business changes | Add events such as invoice approvals, refund decisions or edits to published content. Ask which actions and fields matter for this project. |

For B and C, record the time, actor when known, action, affected record, organization when applicable and outcome. Restrict access by permission and organization. Follow [OWASP logging guidance](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html) and allow only necessary fields. Exclude passwords, tokens, cookies and raw request bodies.

Use [Laravel authentication events](https://laravel.com/docs/13.x/authentication#events) where available. Record selected business actions explicitly, including bulk changes, because [Eloquent mass updates and deletes can skip model events](https://laravel.com/docs/13.x/eloquent#events). Verify that rolled-back changes never appear as successful actions.

Centralize audit recording for actions performed by people and background jobs. Allow authorized operators to filter history by time, actor, action and organization where applicable. Keep audit retention configurable separately from operational logs and schedule cleanup according to that setting.

## Admin panel

Ask web projects how administrators should manage the application. For API-only projects, keep the existing choice to skip web scaffolding. Audit recording is independent of the admin panel.

| Which admin interface should the project use? | When to recommend it |
| --- | --- |
| A. Built into the selected frontend (default) | Reuse the project's components, sign-in flow and navigation. Start with a small set of screens for enabled features, such as user management and a read-only audit history. |
| B. [Filament](https://filamentphp.com/) | Choose an open-source toolkit when staff need many forms, searchable tables and bulk actions. |
| C. [Laravel Nova](https://nova.laravel.com/) | Choose Laravel's licensed admin panel for managing Eloquent resources when the project has a license. |
| D. No admin panel | Skip admin routes and screens when the project has no administrative UI needs. |

Use [Laravel gates and policies](https://laravel.com/docs/13.x/authorization) for panel access and individual actions. Keep organization administration separate from access across the whole application. Test that regular users cannot reach protected actions directly and that organization administrators cannot access another organization's records.

For the custom panel, provide an overview and settings. Include screens for users, roles and permissions, organizations, audit history, notifications, API tokens and storage only when the corresponding features are enabled. Reuse forms, tables and layouts across the application and panel.

## UI components and design system

Ask only for web projects. Use the same component choices for the application and its custom admin area. Filament and Nova keep their own panel components.

| Which UI components should the project start with? | When to recommend it |
| --- | --- |
| A. Tailwind CSS and starter components (default) | Start with the selected frontend's standard controls and customize them once for the project. |
| B. Tailwind CSS and custom components | Build the controls in the project when a bespoke interface justifies additional implementation and accessibility testing. |
| C. Existing design system | Ask which library or shared package to use and check compatibility with the chosen frontend. |

For A, follow [Laravel's starter kits](https://laravel.com/docs/13.x/starter-kits) for React with shadcn/ui, Vue with shadcn-vue, Svelte with shadcn-svelte and Livewire with Flux UI. For plain Blade, provide reusable [Blade components](https://laravel.com/docs/13.x/blade#components) styled with Tailwind. Centralize colors, typography and spacing so a project can change its branding across screens.

Share responsive layouts, navigation, controls, form validation, filterable tables, pagination, dialogs, drawers and notifications between the app and custom panel. Include light and dark themes, loading, empty and error states, and keyboard accessibility checks.

## Inertia rendering

Ask only for React, Vue and Svelte projects using Inertia. This choice concerns the initial page load. Skip it for plain Blade, Livewire and API-only projects.

| Where should Inertia render the initial page? | When to recommend it |
| --- | --- |
| A. Browser (default) | Dashboards and signed-in apps. Build assets with Node.js and serve them without a running Node.js renderer. |
| B. Server for selected public pages | Sites with a public catalog, articles or landing pages and a private dashboard. Return rendered HTML for the selected routes and render the dashboard in the browser. |
| C. Server for all Inertia pages | Sites where most pages are public and the project wants initial HTML across the site. Check that components work outside the browser. |

For B and C, build both bundles in the release pipeline. Run a private [Inertia server-side rendering service](https://laravel.com/inertia/docs/server-side-rendering) for each active release so blue and green use their own matching bundles. Reproduce the setup in local production previews and staging. Check renderer health and verify page content in the initial HTML before switching traffic. Test browser interactivity and rollback as well.

## API documentation

Ask only for API-only and combined projects. Document the API routes intended for clients. Keep administration, monitoring and internal web routes out of the documentation.

| How should the project document its API? | When to recommend it |
| --- | --- |
| A. [Scramble](https://scramble.dedoc.co/) (default) | Generate OpenAPI from Laravel routes, validation rules and response code. Review custom responses and add details the generator cannot infer. |
| B. [Scribe](https://scribe.knuckles.wtf/laravel/) | Provide client developers with code samples, interactive documentation and a Postman collection. Generate examples using isolated test data. |
| C. Hand-authored [OpenAPI](https://spec.openapis.org/oas/latest.html) | Agree on an API with client teams before implementing it. Check the Laravel responses against that specification. |
| D. Short README | Document a small internal API manually without installing a generator. |

For A, keep [Scramble's viewer and JSON routes](https://scramble.dedoc.co/installation) at `/docs/api` and `/docs/api.json` local by default. For A and B, regenerate the specification in CI. For A through C, validate it, report potential breaking changes in pull requests and store the specification with the release. Keep generated files private unless publishing is explicitly enabled.

## API versioning

Ask only when the project exposes an API. Choose how clients request a version of the API independently of deployment versions.

| How should clients select an API version? | When to recommend it |
| --- | --- |
| A. URL prefix (default) | Start at `/api/v1/orders`. [Laravel route prefixes](https://laravel.com/docs/13.x/routing#route-prefixes) make the version visible in requests, tests and logs. |
| B. Request header | Keep `/api/orders` and send `API-Version: 1` when clients already follow this convention. Document how to select a version and ensure caches distinguish versions. |
| C. Unversioned | Use `/api/orders` when the team controls every client and can coordinate updates. Preserve compatibility during deployment and rollback. |

For versioned APIs, introduce a new major version only for incompatible changes. Share business logic across versions and keep the differences in request handling and response formatting. Test every supported version against the candidate release. With Scramble, [generate a separate specification for each version](https://scramble.dedoc.co/usage/multiple-docs). Keep older versions available while clients migrate.

Start URL-versioned projects with `routes/api/v1.php` and version-specific controllers, requests and resources. Add V2 only when needed. When multiple versions exist, give each its own documentation URL, such as `/docs/api/v1` and `/docs/api/v2`.

## API response format

Ask only when the project exposes an API. Keep the chosen format consistent across endpoints within a version.

| How should the API format JSON responses? | When to recommend it |
| --- | --- |
| A. [Laravel API Resources](https://laravel.com/docs/13.x/eloquent-resources) (default) | Use `data` for resources, with `links` and `meta` for pagination. Return [validation errors](https://laravel.com/docs/13.x/validation#validation-error-response-format) with HTTP 422, a message and field-specific errors. |
| B. [JSON:API](https://jsonapi.org/format/) | Choose a standard for clients that need structured relationships, included resources and field selection. Use Laravel's `JsonApiResource` for resource responses and the JSON:API error format for failures. |
| C. Custom response format | Match an existing client's contract. Ask for the specification or representative success, pagination and error examples before generating code. |

Centralize API exception handling. Use meaningful HTTP status codes, consistent validation errors, request IDs and predictable pagination for every option. Exclude sensitive fields. Document and test a single resource, a paginated list, a validation failure and an access denial when applicable. Check the actual responses against the documented format.

## Rate limiting

Keep separate protections for sign-in and password resets wherever those features exist. Ask projects with an API or expensive actions how to limit requests.

| How should requests be limited? | When to recommend it |
| --- | --- |
| A. Basic | Apply one general API limit per authenticated user or per client IP for anonymous requests. |
| B. By action (default) | Keep the general limit and add tighter limits for costly operations such as starting exports or sending invitations. A user who reaches the export limit can still browse within the general allowance. |
| C. By organization or plan | Add shared quotas to B when several users draw on the same allowance or subscription plans have different limits. |

Use [Laravel's rate limiter](https://laravel.com/docs/13.x/rate-limiting) with the shared database cache by default or Redis when selected. Keep counters stable through blue-green switches. Configure [trusted proxies](https://laravel.com/docs/13.x/requests#configuring-trusted-proxies) for the actual Caddy deployment. Return [HTTP 429 with Retry-After](https://www.rfc-editor.org/rfc/rfc6585#section-4) for throttled API requests. Test limit enforcement, recovery after the wait and isolation between users and organizations.

Keep thresholds and time windows in one project configuration. Tune them to the action and expected traffic. Use separate counters for unrelated actions.

## Multi-factor authentication

Ask only for projects with interactive sign-in. Use the same policy in local previews, staging and production with separate test accounts and credentials.

| Who must use multi-factor authentication? | When to recommend it |
| --- | --- |
| A. Optional for everyone | Low-risk applications without privileged accounts. Users can choose to enroll. |
| B. Required for privileged users (default) | Protect platform and organization administrators and anyone with equivalent permissions. Leave enrollment optional for everyone else. |
| C. Required for everyone | Every account can access sensitive records or perform high-impact actions. |

For B, determine privilege from effective permissions, including when a project has no named roles. Follow [OWASP guidance](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html) and require verification before privileged access, including when privileges change during a session.

With [Fortify](https://laravel.com/docs/13.x/fortify#two-factor-authentication), use authenticator app codes and recovery codes. Add server-side enforcement of the selected policy. For [WorkOS AuthKit](https://workos.com/docs/authkit/mfa), verify provider coverage for each sign-in method, including SSO. Require a separate challenge when the provider cannot establish the required verification. Test enrollment, sign-in, recovery and attempts to bypass verification through alternative sign-in routes.

With Fortify, include QR code enrollment and require password confirmation before changes to two-factor settings. Rate-limit verification attempts and record security events when auditing is enabled. Keep codes and enrollment secrets out of logs.

## Account registration

Ask only for projects with user accounts. Decide who can create an application account separately from who can join an existing organization.

| How should new users get access? | When to recommend it |
| --- | --- |
| A. Public signup with [email verification](https://laravel.com/docs/13.x/verification) | A self-service product where anyone can register and verify their address. |
| B. Invitation only (default) | A private launch, team app or customer portal. An authorized person invites a specific email address and the recipient completes signup. |
| C. Administrator approval | Anyone may request access, but an administrator reviews each request before granting access. |
| D. Administrator-created accounts | Staff provision accounts directly. Users can activate their assigned accounts without a public registration flow. |

For restricted signup, disable [Fortify public registration](https://laravel.com/docs/13.x/starter-kits#enabling-and-disabling-features) or configure [WorkOS invite-only signup](https://workos.com/docs/authkit/invite-only-signup) as appropriate. Apply the same rules to API registration and social sign-in. Test that an uninvited or unapproved user cannot gain access by choosing another sign-in method.

For B, make invitations single-use, expiring and revocable. Support resending an invitation and invalidate the previous link. Test the invitation flow in Mailpit locally. For restricted projects with administrators, provide an interactive `php artisan app:create-admin` command to create or invite the first administrator without a default password. Require the selected multi-factor policy before granting privileged access.

Centralize the registration policy so a project can move from a private beta to public signup. Rate-limit registration attempts and support account activation and suspension. Test that suspended accounts cannot regain access through a different sign-in method.

## Code quality

Run the same checks locally in Docker and on pull requests in GitHub Actions. For PHP, use [Laravel Pint](https://laravel.com/docs/13.x/pint) in check-only mode for PHP formatting, [Larastan](https://github.com/larastan/larastan) for Laravel-aware PHP analysis, and formatting, linting and type checks appropriate to the selected frontend. Keep tests and Trivy scans in every option.

| How strict should [PHPStan](https://phpstan.org/user-guide/rule-levels) be? | What a failing check catches |
| --- | --- |
| A. Level 5 | Incorrect argument or return types, unknown methods and unreachable code. |
| B. Level 8 (default) | Adds missing type declarations, unsafe use of union types and calls on values that could be null. |
| C. Level 10 | Also requires narrowing explicit and implicit `mixed` values before most operations. |

Fail the quality check on violations. Start generated projects with passing checks and no blanket suppression of errors. Keep analysis tools in development dependencies and use the same locked versions locally and in CI. For React with TypeScript, include ESLint, Prettier and TypeScript checks.

Provide `make quality` for read-only checks, `make fix` for formatting fixes and `make test` for automated tests. Run the same Docker-based checks locally and in CI. Configure [required status checks](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches#require-status-checks-before-merging) on the protected branch so failed checks block merging.

## Dependency updates

New projects default to the latest stable Laravel release. Keep beta previews isolated. Ask separately how existing projects should receive dependency updates.

| How should dependency changes be proposed? | When to recommend it |
| --- | --- |
| A. Manual | Developers choose when to open update pull requests. Retain the usual security scans. |
| B. [GitHub Dependabot](https://docs.github.com/en/code-security/reference/supply-chain-security/supported-ecosystems-and-repositories) (default) | Use GitHub's built-in support for Composer, npm, Docker, Docker Compose and GitHub Actions where applicable. Select Go modules or Cargo for the corresponding applications. |
| C. [Renovate](https://docs.renovatebot.com/config-presets/) | Share centrally maintained update rules across repositories when the team wants finer control over grouping and schedules. |

For automated updates, propose routine changes weekly. Group related minor and patch updates where compatible and review major upgrades separately. With Dependabot, enable [security updates](https://docs.github.com/en/code-security/concepts/supply-chain-security/dependabot-security-updates) separately so supported fixes can be proposed as alerts arise. Require normal CI checks and human review before merging. Leave automatic merging off. Continue to use the project's selected deployment policy.

## Boilerplate updates

Projects created from a [GitHub template](https://docs.github.com/en/repositories/creating-and-managing-repositories/creating-a-repository-from-a-template) have independent Git histories. Decide how an existing project should receive later fixes to shared files such as Docker definitions, deployment scripts, backup jobs and CI workflows.

| How should projects receive boilerplate updates? | When to recommend it |
| --- | --- |
| A. Manual | Review the release notes and copy selected changes into a heavily customized project. |
| B. On demand through the skill (default) | Ask the skill to preview changes since the recorded template release. Prepare a local branch for review when requested. |
| C. Scheduled pull requests | Have each repository check for new template releases and open an update pull request when relevant changes are available. Useful across many projects. |

Record the template release, non-secret project choices and the list of files the template manages in `boilerplate.json`. For B and C, compare the previous generated files, the project's current files and the new generated files using the same project choices. Apply compatible changes on a separate branch and flag overlapping edits for review. Keep application-specific code, custom designs, live environment files and secrets outside the update. Handle framework and dependency upgrades separately.

For example, a fix to a backup script should preserve the project's chosen backup provider and schedule. Test the change with the project's usual checks and rehearse a restore against isolated test data. Review changes before merging, follow the existing release policy and record the applied template version with the reviewed change.

## Internal project generator

The portable skill sends the request to a noninteractive PHP generator. It receives a structured preview containing the target, five groups, resolved options, conflicts, planned changes and required permissions. Before applying, recheck the target and approved choices. If the result would differ, show the change and wait for approval. Report checked URLs and failures as structured results so each assistant can explain them in chat.

The commands below are internal interfaces for the skill, automation and troubleshooting. The user can complete the entire workflow in chat. Keep the generator outside the production runtime.

| Proposed command | Purpose |
| --- | --- |
| `starter new my-project` | Show the editable summary, then generate and start the local project. |
| `starter new my-project --defaults` | Create and start a compatible stable project with the resolved defaults in one command. |
| `starter update --dry-run` | Preview template changes and flag conflicts without changing project files. |
| `starter update` | Apply compatible updates on a separate branch without reinstalling Laravel. |
| `starter doctor` | Diagnose environment and configuration issues. |
| `starter validate` | Check compatibility of the selected features. |
| `starter config` | Inspect current choices, their sources and any services still awaiting connection. Hide secrets. |
| `starter configure` | Open the settings menu for the current project. Show current values and available changes. |
| `starter configure features` | Go directly to one section. Preview changes before applying them. |

Use `starter` as the internal executable name and `laravel-starter` as the public skill name. Test that an unchanged project has an empty update preview and a conflicting local edit is preserved for review.

## Generator distribution

The installed skill resolves a matching generator version without asking the user to install a separate CLI. Package a launcher with the skill and default to the versioned Docker image. Keep the Composer path available for automation and environments that already provide the generator. This installation choice is independent of the language of the generated application. Every generated application still runs in Docker.

| Installation method | Requirements |
| --- | --- |
| Docker image with a launcher (default) | Package PHP, Composer, the generator and the current Laravel CLI together. Provide the selected language's build tools in containers so developers and CI can generate projects without installing those tools on the host. |
| [Global Composer installation](https://getcomposer.org/doc/03-cli.md#global) | Run the PHP tool directly with compatible PHP, extensions and Composer. Check the Laravel CLI and selected language toolchain before creating the project. Offer the Docker path if a tool is unavailable. |

For Docker, publish a versioned [multi-platform image](https://docs.docker.com/build/building/multi-platform/) for Linux ARM64 and AMD64. Use a short-lived container with write access limited to the target project directory. Keep [Docker daemon access](https://docs.docker.com/engine/security/) on the host. The launcher runs Docker Compose after generation succeeds. Verify on a clean machine that generated files belong to the developer and the local stack starts without host PHP or Composer.

## Setup presets

Save and look up named presets locally by default. Allow an explicit team selection for shared, versioned presets. Resolve each value in priority order from the explicit request, the named preset, then the compatible project defaults. Show the source and overrides in one review. Never silently reuse an unrelated project's choices. A selected preset can supply the language and project type.

| Proposed command | Purpose |
| --- | --- |
| `starter preset save my-saas` | Save reusable preferences from the project locally. |
| `starter preset list` | List available presets with their sources. |
| `starter preset show my-saas` | Inspect a local preset. |
| `starter preset delete my-saas` | Remove the local preset without changing projects created from it. |
| `starter new acme --preset my-saas` | Suggest answers from the local preset. |
| `starter new acme --preset team/my-saas` | Explicitly select a shared preset, even if a local preset has the same name. |

Save only reusable, non-secret preferences. Exclude project identities, domains, credentials, deployment targets, exact framework versions and beta consent. Validate preferences against current compatibility rules. If the user selects Go with a PHP preset, retain compatible suggestions such as PostgreSQL, discard PHP-specific ones such as Octane and explain the change. Record the final choices in each project so later preset edits cannot change it.

## Storage for team presets

Configure the shared source once for a team. Local presets work without a team repository. Use a single Git reader that accepts a repository and folder for all three layouts. The proposed `starter preset team connect` command selects the source and `starter preset team sync` refreshes available presets.

| Where should shared presets live? | Trade-off |
| --- | --- |
| A. In the boilerplate repository | Keep everything together when the starter and team presets have the same maintainers and audience. |
| B. In a separate private GitHub repository (default) | Review team preferences independently of generator releases and give each team control over who can read or change its presets. |
| C. In an existing team repository | Reuse a team configuration repository and its existing review process. People using the presets need access to that repository. |

Load shared presets as data. Validate the allowed fields, show the selected source and record the preset name and resolved Git commit alongside the final choices in `boilerplate.json`. If a selected team preset is missing or inaccessible, explain the issue and offer another selection. Never silently substitute a local preset.

## Setup drafts

A draft preserves progress on one unfinished project. A preset suggests answers for future projects. Both the skill and CLI use the same local draft settings.

| When should setup progress be saved? | Trade-off |
| --- | --- |
| A. Never | Keep answers in the current session only. A new session starts from the beginning. |
| B. Automatically after each confirmed answer (default) | Resume after an interruption without repeating confirmed choices. |
| C. On request | Save a local draft when the user asks to pause. Answers since the last save may be lost after an unexpected interruption. |

For B and C, store only non-secret choices in a private local draft outside the project directory and shared preset repository. Exclude credentials, environment files and consent to beta releases. Use the same draft format for both CLI installation methods.

Use `starter drafts` to list incomplete setups. On `starter resume acme`, recheck the selected language, release status and dependencies. Return to the editable summary with valid choices intact and highlight any conflicts. Remove the draft after successful generation or explicit discard.

Use `starter restart acme` to begin the questions again or `starter discard acme` to remove the draft. Neither command deletes application files or Docker data.

## Recovery during project generation

Apply the selected recovery policy when generation starts after summary approval or an explicit defaults request. Keep recovery separate from saving setup preferences.

| How should the generator respond to a failed step? | Trade-off |
| --- | --- |
| A. Stop immediately | Report the first failure and leave the project available for inspection. Useful when debugging the generator. |
| B. Retry temporary failures, then pause (default) | Retry a safe operation such as a timed-out image pull up to twice with increasing delays. Stop immediately for a configuration conflict, an unsafe operation or an unknown outcome. |

For both options, validate the target directory before writing files. Preserve existing work. Report the failed step, a suggested fix and the option to say “Resume setup”. On resume, verify completed work before skipping it. Preserve generated keys, respect local edits and avoid repeating a migration whose outcome is uncertain. Keep recovery progress separate from the saved review and exclude credentials from diagnostics.

Use `starter doctor` to check Docker availability, ports, dependencies and configuration. Suggest an available port for a conflict, compatible alternatives for a dependency mismatch or the setting to correct for invalid credentials. Use `starter resume acme` to verify progress and continue from the failed step.

## Local HTTPS addresses

Use one Caddy service per development machine. Give each project and its production preview a distinct hostname. Route by hostname as in production and bind the local entry point to loopback. Keep the project's internal ports private.

| Which local naming scheme should the starter use? | Development and preview | Trade-off |
| --- | --- | --- |
| A. `.localhost` (default) | `https://acme.localhost` and `https://acme-preview.localhost` | [Localhost names](https://www.rfc-editor.org/rfc/rfc6761#section-6.3) should resolve to loopback. Verify that the browser and development tools resolve them on this machine. |
| B. `.test` | `https://acme.test` and `https://acme-preview.test` | Configure local DNS or explicit hosts entries for these [reserved test names](https://www.rfc-editor.org/rfc/rfc6761#section-6.2). Prefer a local wildcard resolver for dynamic organization subdomains. |

Use [Caddy's local certificate authority](https://caddyserver.com/docs/running#local-https-with-docker) in both modes. Keep its private key in persistent local Caddy storage. Explain the trust change before installing its public root certificate on the host. Check HTTPS from the browser and test runners. Verify that sign-in and preview cookies stay separate and that removing one project's routes leaves all others running.

Check for port and hostname conflicts before registering routes. Configure local certificate issuance and renewal. When a project is removed, unregister only its development and preview routes.

## Local development updates

Choose how `make dev` handles code edits. Always keep file watchers and development servers out of local production previews, staging and production. Saving a file must never change a running release preview.

| What happens when a developer saves a file? | When to recommend it |
| --- | --- |
| A. Automatic frontend and backend updates (default) | Show frontend edits through Vite. Reload the affected PHP workers or rebuild and restart the Go or Rust application after backend edits. |
| B. Automatic frontend updates only | Use Vite for UI changes and apply backend changes on demand. Useful when frequent recompilation interrupts development. |
| C. Manual updates | Apply changes on demand without background file watchers. Useful when debugging a restart or conserving resources. |

Use [Octane file watching](https://laravel.com/php/docs/octane#watching-for-file-changes) for PHP and the native development workflows for [Go](https://laravel.com/go/docs/installation) and [Rust](https://laravel.com/rust/docs/installation). Refresh affected queue workers separately when needed. Avoid running two workers for the same role when a development command already starts one. Keep databases, storage and unrelated projects running. Skip frontend-only options for API-only projects.

Use `make dev` to start the selected mode and `make reload` to refresh development services on demand. With FrankenPHP, reload only the development instance. Verify that an edit reaches the development hostname while the preview keeps serving its original release.

## Customize now or revisit later

The skill presents the same five decisions during creation and later edits. After creation, a request such as “Enable real-time notifications” opens only the relevant settings. Show current values, the recommended change and its consequences. Let the user jump to another section or leave at any time. No bundle requires separate confirmation on the default path.

| Section | Settings grouped together | When to open |
| --- | --- | --- |
| [Stack](#stack) | Language, project type, frontend, runtime, database, local HTTPS and reload | Change the proposed foundation before generation or inspect it later. |
| [Features](#features) | Accounts, admin, organizations, API, Redis, sessions, jobs, scheduler, Reverb, notifications, mail and files | Add or adjust an application capability. |
| [Quality](#quality) | Test runners, static analysis, GitHub Actions checks, Trivy gates, dependency and template updates | Adjust the generated engineering defaults. |
| [Deploy](#deploy) | Hosting, staging, server setup, secrets source, limits, promotion and deployment queues | Prepare a target or change how releases reach it. |
| [Operations](#operations) | Monitoring, logs, alerts, live image rescans, backups and recovery | Connect or adjust operational services. |

Within Features, show capabilities such as “Add an API”, “Enable organizations” or “Manage background jobs”. Open only the selected capability. For example, “Add an API” suggests Sanctum, URL versioning, Resources, rate limits and Scramble as one editable group. Users can accept the group or change a single value without answering separate questions about the rest.

### Editing an existing project

1. In any supported assistant, read the project's saved non-secret choices, pinned versions and managed files from `boilerplate.json`. Reconcile them with the current files. The project record travels with the repository, so the user can create a project in T3 Code and revisit it in Codex without repeating any decisions. New defaults and edits to a preset apply only to new projects.
2. Resolve a requested change and its dependencies together. Show a short preview of affected packages, files, services, environment variable names, migrations and restarts. Allow cancellation without changing files. Ask only about an unresolved conflict or consequential choice.
3. Apply approved changes on a review branch using the same comparison against the original generated files as template updates. Preserve local edits, environment values, keys, volumes and unrelated settings. Flag conflicts for review. Run the relevant tests and local health checks. Record the new choices only when validation succeeds. Repeating the same request should yield an empty preview.
4. Treat language rewrites, database engine changes with existing data, frontend replacements and changes to data isolation as migrations. Show a separate migration and rollback plan. Never regenerate over application code, discard data or deploy from the settings menu.

### Example changes

- **“Use Horizon.”** On PHP, preview enabling Redis and moving the queue worker to Horizon together. Keep existing sessions and cache settings. Account for pending database jobs before switching.
- **“Add an API.”** Change a web project to web and API. Add the compatible authentication, routes, documentation and tests. Preserve the existing screens and sign-in flow.
- **“Enable live notifications.”** Preview Reverb, the browser client and the live inbox together. Keep the existing queue where compatible.

## Settings reference

The questions throughout this document are prompts available inside a selected section. Never iterate through these tables during project creation or customization. For Go and Rust, filter the choices by supported features, substitute native tooling and hide inapplicable settings. Use the same validation rules in the skill, Docker launcher and Composer installation.

### Stack

“Change the database to MySQL and use FrankenPHP.”

| Setting | Choices | Recommendation |
| --- | --- | --- |
| Which Laravel language should this project use? | PHP, Go, Rust | Resolve first. Show current release status and default to PHP for the Octane stack. |
| Create a beta preview for local development and CI only? | Explicitly opt in, return to language selection or cancel | Ask only when considering a beta. Never preselect consent. Skip hosted deployment questions for previews. |
| What should Laravel serve? | A. Web app, B. API only, C. Web app and API | Default to a web app. Use the requested clients to select compatible settings. |
| Which frontend should Laravel serve? | A. Livewire, B. Plain Blade, C. React with Inertia, D. Vue with Inertia, E. Svelte with Inertia | Default to React with Inertia. Skip for API-only projects. |
| Where should Inertia render the initial page? | A. Browser, B. Server for selected public pages, C. Server for all Inertia pages | Default to browser rendering. Ask only for Inertia projects. |
| Which UI components should the project start with? | A. Tailwind and starter components, B. Custom Tailwind components, C. Existing design system | Default to A, using shadcn/ui for React. Skip for API-only projects. |
| Which Octane server should run Laravel PHP? | Swoole, FrankenPHP | Default to Swoole for PHP. Go and Rust serve HTTP directly behind Caddy. |
| Which database should this project use? | PostgreSQL, MySQL, MongoDB where supported | Recommend PostgreSQL. Offer only drivers verified with the selected language and features. |
| Which local HTTPS addresses should this project use? | A. `.localhost`, B. `.test` | Default to `.localhost` and verify name resolution. Use a separate hostname for the production preview. |
| How should local development apply code changes? | A. Automatic frontend and backend, B. Automatic frontend only, C. Manual | Default to A. Skip B for API-only projects. Keep watchers out of release images. |

### Features

“Add an API to this web app.”

| Setting | Choices | Recommendation |
| --- | --- | --- |
| Who handles user sign-in? | A. Laravel Fortify, B. WorkOS AuthKit, C. No user sign-in | Default to Fortify so the application manages its own accounts. |
| How should new users get access? | A. Public signup with email verification, B. Invitation only, C. Administrator approval, D. Administrator-created accounts | Default to B. Skip for projects without user accounts. |
| Who must use multi-factor authentication? | A. Optional for all, B. Required for privileged users, C. Required for all | Default to B and allow everyone else to opt in. Skip for projects without interactive sign-in. |
| Which social sign-in providers should we enable? | A. None, B. Select one or more supported providers | Default to none. Skip when user sign-in is disabled. |
| How should clients access the API? | A. Laravel Sanctum, B. Laravel Passport, C. Public API | Default to Sanctum. Ask only when the project includes an API. |
| How should clients select an API version? | A. URL prefix, B. Request header, C. Unversioned | Start at `/api/v1` by default. Skip for web-only projects. |
| How should the API format JSON responses? | A. Laravel API Resources, B. JSON:API, C. Custom | Default to Laravel API Resources. Ask for the existing contract if C is selected. Skip for web-only projects. |
| How should requests be limited? | A. Basic, B. By action, C. By organization or plan | Default to B. Keep dedicated protections for sign-in and password resets independent of this choice. |
| How should the project document its API? | A. Scramble, B. Scribe, C. Hand-authored OpenAPI, D. Short README | Default to Scramble. Skip for web-only projects. |
| How should the project manage roles? | A. No named roles, B. Fixed roles in code, C. Database-managed roles with Spatie | Default to Laravel policies and gates without named roles. Ask when the project has protected user actions. |
| What should the project audit? | A. Operational logs only, B. Security and administration, C. Security, administration and selected business changes | Default to B. For C, ask which business changes and fields to record. |
| Which admin interface should the project use? | A. Custom panel, B. Filament, C. Laravel Nova, D. No panel | Default to a custom panel built with the selected frontend. Skip for API-only projects. |
| How many organizations can each user belong to? | A. None, B. One, C. Several | Default to individual accounts without organizations. Skip for projects without user accounts. |
| How should users reach their organization? | A. URL path, B. Subdomain, C. Verified customer domain | Default to the URL path. Ask only for web projects with organizations. |
| How should organizations store their data? | A. Shared tables or collections, B. PostgreSQL schema per organization, C. Database per organization | Ask only for projects with organizations. Default to A with row-level security on PostgreSQL. Offer B only on PostgreSQL. |
| Where should application files live? | Cloudflare R2, Amazon S3, another S3-compatible service | Default to R2. Keep the same Laravel file operations across providers. |
| Should this project run Redis? | Off, on | Start with the database to keep the stack small. Enable Redis for heavy cache traffic or a feature that needs it. |
| Where should browser sessions live? | Selected database, Redis if enabled, no browser sessions for a token-only API | Share the selected database across app versions so users stay signed in during releases. |
| How should background jobs run? | Database worker, Redis worker, Redis with Horizon, no worker | A database worker handles routine jobs. For PHP, offer Redis with Horizon for monitoring and worker balancing. |
| How should recurring application tasks run? | A. Dedicated scheduler container, B. Host cron or timer, C. Disabled | Default to one dedicated scheduler per active project environment so blue and green never each start their own scheduler. |
| Does this project need live updates? | Off, Laravel Reverb | Leave it off unless the project needs chat, live notifications, progress updates or similar features. |
| Which provider should deliver transactional email? | A. Resend, B. Postmark, C. Amazon SES, D. Mailgun, E. SMTP | Default to Resend in production. Capture email in Mailpit everywhere else. Skip provider setup if the project sends no mail. |
| How should users receive updates? | A. Email only, B. Email and stored inbox, C. Email and live inbox | Default to B for projects with user accounts. Confirm Reverb for C. |

### Quality

“Show me what runs on a pull request.”

| Setting | Choices | Recommendation |
| --- | --- | --- |
| Which Laravel PHP testing framework should we use? | A. Pest, B. PHPUnit | PHP only. Default to Pest. Go and Rust use their native test runners. |
| How strict should PHPStan be? | A. Level 5, B. Level 8, C. Level 10 | PHP only. Default to level 8 with Larastan. Check formatting, linting and frontend types where applicable. |
| How should we test the running application? | A. Playwright Test, B. Pest Browser for Pest projects, C. API-only HTTPS tests | Default to Playwright for web projects. For API-only projects, confirm HTTPS tests and skip the browser setup. |
| When should CI rehearse the full deployment? | A. On demand, B. Balanced, C. Comprehensive | Default to Balanced. Test every release image before deployment and keep pull request checks fast. |
| Which Trivy findings should block a merge or release? | A. Critical only, B. High and Critical, C. Medium and above | Default to B. In every mode, block detected secrets and failed or incomplete scans. Report lower severities. |
| How should dependency changes be proposed? | A. Manual, B. GitHub Dependabot, C. Renovate | Default to Dependabot. Group routine updates weekly, propose security fixes as alerts arise and review major versions separately. Keep automatic merging off. |
| How should this project receive boilerplate updates? | A. Manual, B. On demand through the skill, C. Scheduled pull requests | Default to B. Preview changes and flag conflicts before applying updates on a separate branch. |

### Deploy

“Prepare a deployment plan for my existing server.”

| Setting | Choices | Recommendation |
| --- | --- | --- |
| How should production be hosted? | Shared server, dedicated server | Start with a shared server. Choose a dedicated server when an app needs stronger isolation or its own capacity. |
| How should different projects deploy on this shared server? | A. One at a time, B. Overlap image downloads only, C. Limited parallel deployments | Ask once per shared server and reuse the answer for later projects. Default to A. Ask for the concurrency limit only for C. |
| How should the starter prepare this server? | A. Inspect only, B. Guided setup, C. Unattended setup | Ask when setting up a production host. Default to B and show the proposed changes before asking for approval. Require a reviewed configuration for C. |
| How should we set CPU and memory limits for this project? | A. Fixed size presets, B. Guided sizing, C. Manual limits per service | Default to B. At production setup, suggest editable limits for each enabled service and show the capacity needed while both app versions run. |
| When should hosted staging run? | A. No hosted staging, B. On demand, C. Always on | Default to on demand. Every choice includes local production preview and release rehearsal. |
| Where should staging and production secrets live? | A. Private server-side `.env`, B. Laravel encrypted environment files, C. External secrets manager | Default to an access-restricted file per project and environment, outside the release directories. |
| What triggers a production deployment? | A. Successful merge build, B. Manual release, C. Release tag | Default to B so the operator chooses when to deploy a tested image. |
| How should pending releases for this project and environment be handled? | A. Deploy in order, B. Keep the latest compatible automatic release, C. Ask the operator | Default to B. Preserve manual requests, tags, rollbacks and required intermediate releases. A new build never replaces a manual selection. |

### Operations

“Show me our backup schedule and alert channels.”

| Setting | Choices | Recommendation |
| --- | --- | --- |
| How should we monitor public availability? | HetrixTools, another external monitor, off | Recommend HetrixTools so outages are detected even when the VPS is down. |
| How should we monitor the server and containers? | Netdata, existing monitoring, off | Recommend one Netdata agent per host. Reuse an existing installation. |
| How should we monitor Laravel? | Nightwatch, existing monitoring, off | Recommend Nightwatch to trace exceptions, slow requests and jobs for this project. |
| Which channels should receive operational alerts? | Email, Telegram, Slack, Discord, custom webhook | Preselect email only. Let the operator enable or disable each channel independently and choose which severities it receives. |
| Where should logs go? | A. Local only, B. Local + Grafana Cloud, C. Local + self-hosted Loki, D. Local + existing provider | Keep persistent local logs with a disk limit by default. Forward them when the project needs off-host retention or search across servers. |
| How often should the deployed image be rescanned? | A. On demand only, B. Daily, C. Every six hours | Default to daily. Ask for deployed projects. Keep build and release checks in every mode. |
| How much recent data could the project afford to lose? | Daily backups, hourly backups, point-in-time recovery | Default to daily backups. Recommend a shorter interval for changes that would be costly to recreate. |
| Where should encrypted backups live? | Cloudflare R2, Backblaze B2, Amazon S3, another S3-compatible service, off-server SFTP | Default to R2 in a separate private bucket with its own credentials. |
| How long should backups be kept? | A. Minimal, B. Balanced, C. Extended, D. Custom | Default to Balanced for recent daily restores and a longer history of weekly and monthly copies. |
| How often should we test restoring backups? | A. Quarterly, B. Monthly, C. Weekly | Default to monthly after the pre-launch test. Allow a manual test at any time. |
| Where should restore tests run? | A. Isolated containers on the production VPS, B. Temporary VPS, C. Existing recovery server | Default to A. Ask for cloud provisioning details only for a temporary VPS. Ask which host to use for C. |
| What if the production VPS is too busy for a scheduled restore test? | A. Skip and alert, B. Retry hourly for up to 24 hours, C. Use a preapproved recovery server | Ask only for tests on the production VPS. Default to B and alert if capacity is still insufficient after 24 hours. Confirm the recovery server for C. |

Offer Redis sessions only if Redis is enabled. If a choice requires Redis, show both changes in one preview. If the user explicitly disabled Redis, surface the conflict and offer a compatible alternative. Never silently override an explicit choice.

Apply the choices consistently to dependencies, compilers, runtime extensions, Docker services, Laravel configuration, CI, deployment checks and documentation. Record the non-secret choices in the generated project. For PHP, use [Laravel's database drivers](https://laravel.com/docs/13.x/database) for PostgreSQL and MySQL. MongoDB needs its own integration for [cache and locks](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/integrations/cache/), [sessions](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/integrations/sessions/) and [queues](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/integrations/queues/).

## Secrets management

Keep the same configuration names in every environment. The skill generates an `.env.example` with placeholders. Ask which source should supply staging and production values.

| Choice | How it works | Trade-off |
| --- | --- | --- |
| A. Private server-side `.env` (default) | Store one access-restricted file per project and environment outside the code and release directories. Keep an encrypted recovery copy off the server. | Simple to operate, but the operator must keep the recovery copy current. |
| B. [Laravel encrypted environment files](https://laravel.com/docs/13.x/configuration#encrypting-environment-files) | Version only encrypted files and decrypt on the target host during deployment. | Provides change history. The decryption key needs separate storage and recovery. |
| C. External secrets manager | Fetch the selected project's environment at deployment using a restricted identity. | Central access and rotation for larger teams, with an additional service to operate or subscribe to. |

Use independent credentials for development, preview, staging and production. Keep the same `APP_KEY` across blue and green within one environment, including rollback. Generate it once at initialization. Keep a recoverable copy outside the VPS.

Give GitHub Actions the access required to publish an image and request a deployment. The target host supplies runtime secrets. Keep them out of [image builds](https://docs.docker.com/build/building/secrets/), logs, preview reports and frontend assets. Use [Compose secrets](https://docs.docker.com/compose/how-tos/use-secrets/) for per-service file delivery where supported. For example, only the backup process receives backup storage credentials. Validate required names before switching traffic and report missing names without printing values.

Plan four commands. `make env-check` validates required settings, `make env-diff` compares key names without values, `make env-backup` saves an encrypted recovery copy, and `make env-restore` stages a recovered configuration for validation before replacing the active one.

## Application object storage

Ship [Laravel's S3 filesystem adapter](https://laravel.com/docs/13.x/filesystem#amazon-s3-compatible-filesystems) with every starter. Both app versions and their workers use the same persistent application bucket within an environment. A release or rollback leaves the files in place.

### One configuration per environment

The starter generates an `.env.example` with provider defaults and suggested bucket names based on project and environment. For R2, supply an account ID, confirm the existing bucket names and fill in the two [bucket-scoped key pairs](https://developers.cloudflare.com/r2/api/tokens/). These are proposed input names for the boilerplate.

~~~dotenv
R2_ACCOUNT_ID=
FILES_BUCKET=inventory-prod-files
FILES_ACCESS_KEY_ID=
FILES_SECRET_ACCESS_KEY=
BACKUP_BUCKET=inventory-prod-backups
BACKUP_ACCESS_KEY_ID=
BACKUP_SECRET_ACCESS_KEY=
~~~

Derive the standard R2 endpoint from the account ID and use [region `auto`](https://developers.cloudflare.com/r2/api/s3/api/). Allow separate endpoint, region and addressing overrides for jurisdiction-specific R2 buckets and other S3 providers. Switching providers changes configuration. Moving existing objects is a separate operation.

Create buckets and issue keys once during infrastructure setup. Keep bucket administration outside the application. Supply the selected environment's settings to Compose, [passing each container only the variables it needs](https://docs.docker.com/compose/how-tos/environment-variables/set-environment-variables/). Keep plaintext configuration files out of Git, build contexts and application mounts. The backup process needs read access to live files and separate credentials for the backup bucket. Web and queue containers receive no backup credentials.

### Central file management

- Define the named application disk in `config/filesystems.php`. Use a shared Laravel file service for upload validation, generated object keys, authorization, downloads, replacement and deletion. Controllers and jobs use that service without provider-specific logic.
- Store stable object keys and metadata in the database. Keep files private by default and issue [short-lived signed URLs](https://developers.cloudflare.com/r2/api/s3/presigned-urls/) after authorization. Reserve an optional separate public bucket and custom domain for deliberately public assets.
- Use the chosen storage provider in release previews, staging and production with isolated buckets and keys. For R2, give local preview its own non-production R2 bucket. Allow an isolated S3-compatible service for offline development and CI. Identify the substitution explicitly and verify provider-specific behavior before claiming a matching preview.
- Validate the selected storage settings at setup. Test upload, authorized retrieval, denied access, deletion and a blue-green switch with the same object. Check that the app cannot access backups. Never print keys or signed URLs in logs.

## Queue setup

Ask how the project should handle background jobs. For example, an order can be saved immediately while a separate worker generates its receipt. For Go and Rust, run the compiled application with `queue:work` and omit Horizon. For PHP, use the standard worker or Horizon.

| Choice | What runs | When to recommend it |
| --- | --- | --- |
| Selected database | One Laravel worker using the chosen database's queue driver | Default for emails, notifications and routine jobs. No extra storage service. |
| Redis | A Laravel worker consuming a Redis queue | Frequent jobs where queue activity would put pressure on the main database. |
| Redis with Horizon | Horizon manages the Redis workers | Multiple queues that need worker balancing, wait-time metrics or a dashboard. |
| No background worker | No worker container. Synchronous jobs run within the calling process. | Projects with no work that needs to run asynchronously. |

[Horizon](https://laravel.com/docs/13.x/horizon) requires a Redis queue. Enabling Redis for cache or sessions alone leaves the queue choice open. If selected, restrict dashboard access to authorized operators and schedule metric snapshots. Give queued jobs storage that cannot be evicted to free cache space.

Use the same app image in a separate worker container locally and in production. Run either [standard workers](https://laravel.com/docs/13.x/queues) or Horizon for a given queue. Dispatch jobs that depend on newly written records after commit. Set bounded retries with backoff, record failures and make retries safe for external side effects. Keep worker timeouts below the queue retry interval.

During deployment, finish in-flight jobs and replace workers with the new release image. Verify a test job completes on the expected version. Rehearse rollback with a job still waiting and another already running. A Caddy route change alone leaves existing workers running their original code.

## Task scheduling

[Laravel's scheduler](https://laravel.com/docs/13.x/scheduling) decides when recurring work is due. Queue workers process the jobs it dispatches. A project can also run scheduled commands directly without a queue.

| Choice | How it works | When to use it |
| --- | --- | --- |
| A. Dedicated scheduler container (default) | One service per active project environment runs `schedule:run` every minute through Artisan for PHP or through the application binary for Go and Rust using the release image. | Consistent behavior on a laptop, staging and production. |
| B. Existing host scheduler | A host cron job or timer invokes the same command against the active release. | A server already manages its own schedules. Disable the container to avoid a second trigger. |
| C. No Laravel scheduler | Omit both triggers. | Projects without scheduled application work. Flag dependencies such as Horizon metric snapshots before accepting this choice. |

Keep the scheduler separate from the blue and green web slots. On release or rollback, hand over to the selected image with only one active trigger. Guard long tasks against overlap. For critical work, record a unique job and scheduled time so retries can be handled safely and missed runs detected. Rehearse a switch at a scheduled minute and verify that a test reminder is sent once.

Keep backup timing independent in the restricted backup service so it can run when Laravel is unavailable. Check for overdue runs separately. The application scheduler never needs backup bucket credentials.

Plan four starter commands. `make schedule-list` shows tasks and next run times, `make schedule-run` runs due tasks once, `make schedule-status` reports the active trigger and last successful scheduler check, and `make schedule-logs` shows recent runs.

## Optional live updates

When disabled, omit Reverb, its client dependencies, routes, credentials and health checks. For PHP projects with Reverb enabled, run one [Laravel Reverb](https://laravel.com/docs/13.x/reverb) container per project and environment, shared by both app versions. Use the same layout locally and in production. One instance works without Redis. Multiple Reverb instances use Redis to share events.

~~~mermaid
flowchart LR
    Browser[Browser] <-->|Secure WebSocket| C[Caddy]
    C <-->|WebSocket| R[Reverb]
    App[Laravel Octane] -->|Queue after commit| Q[(Selected queue)]
    Q --> W[Worker or Horizon]
    W -->|Publish over private network| R
~~~

Use the project's existing queue for [broadcasting](https://laravel.com/docs/13.x/broadcasting). If the user selected no worker, explain the trade-off and offer the database worker or synchronous broadcasts. Synchronous broadcasts add publishing time to the request. Configure Laravel Echo for browser clients, restrict allowed origins, authorize private channels through Laravel and keep the Reverb secret server-side.

Keep Reverb running during ordinary blue-green switches. [Caddy reloads can close WebSocket connections](https://caddyserver.com/docs/caddyfile/directives/reverse_proxy#streaming). Clients should reconnect, rejoin authorized channels and fetch current state to recover missed updates. Rehearse a switch, a rollback and a Reverb restart with a connected client. Check that the right user receives the update, an unauthorized user cannot subscribe and the client recovers after a disconnect.

## Production server setup

When preparing a production server for a stable project, ask how much setup the starter should handle. Assume the operator already has a VPS. Keep server setup separate from routine releases.

| Mode | What the starter does |
| --- | --- |
| A. Inspect only | Check the host without changing it. List missing requirements and how to address them. |
| B. Guided setup (default) | Show what can be reused, what needs to change and which projects could be affected. Apply only the changes the operator approves. |
| C. Unattended setup | Apply a previously reviewed configuration without prompting. Stop if the host requires changes outside that configuration. |

Check Docker, Compose, shared Caddy, available capacity, domain and port conflicts, and deployment access before making changes. On a fresh host, propose installing missing components and preparing restricted deployment access. On an existing host, reuse compatible services and prepare the new project's directories, networks and routing configuration. Leave existing projects and their data intact. Keep the new public route inactive until the first release passes its readiness checks.

Verify that repeating setup on an unchanged server proposes no changes. If another project owns the requested domain, identify the conflict and stop before making changes.

## Production hosting

Use one Caddy service per server for public HTTPS and domain routing. Each project has its own Compose project name, app versions, database, volumes, secrets, optional services and resource limits. Give each project a [separate network for Caddy and its web services](https://docs.docker.com/compose/how-tos/networking/) and keep its database and Redis on a private project network. Use unique upstream names so Caddy can distinguish projects.

At deployment setup, ask whether the server is fresh or already hosts projects. On a fresh server, initialize Caddy once. On an existing server, check capacity and domain conflicts, then register only the new project's routes. Serialize changes to shared Caddy configuration, validate the full configuration before reloading and preserve other projects' routes on rollback. A dedicated server uses the same layout with a single project.

Rehearse a deploy and rollback of one app while a second receives traffic. Verify that the second app keeps serving its own domain and data. Include WebSocket recovery on both apps when Reverb is enabled. Shared projects remain exposed to the same host failure.

### CPU and memory limits

During production setup, ask how to set [Docker CPU and memory limits](https://docs.docker.com/engine/containers/resource_constraints/) for each project's services.

| Mode | How limits are selected |
| --- | --- |
| A. Fixed presets | Choose small, medium or large to apply predefined limits to the enabled services. |
| B. Guided sizing (default) | Review the host's capacity, existing commitments, enabled services and expected workload. Suggest limits per service and let the operator edit them before approval. |
| C. Manual | Enter limits for each service using known workload requirements or measurements. |

For every mode, show the expected resource use for normal operation and the peak budget when two app versions overlap. Count shared services such as the project's database only once. Leave capacity for the operating system, Caddy and existing projects. If the proposed allocation does not fit, identify the shortfall before deployment. Never silently reduce another project's limits.

### Deployment policy for shared servers

Ask once per shared production server how to handle releases from different projects that arrive together. Coordinate requests on the host across repositories. CI builds, tests and scans can run independently.

| Policy | When two projects are ready |
| --- | --- |
| A. One deployment at a time (default) | Queue the second release until the first completes verification or rollback. Recheck capacity before starting the next release. |
| B. Overlap image downloads only | Let the second project download its approved image while it waits. Run migrations, start new containers and switch traffic for one project at a time. |
| C. Limited parallel deployments | Allow different projects to deploy together up to a configured limit. Reserve capacity for both versions of every active deployment before admitting another. Queue requests that do not fit. |

In all modes, allow only one deployment per project and apply shared Caddy changes one at a time. Include any old containers still available for rollback in capacity checks. Rehearse simultaneous requests from two projects and verify that rolling back one leaves the other project's routes intact.

### Pending releases for one project

Apply this choice to pending deployment requests for the same project and environment. A new build alone cannot replace an approved release. Never interrupt a running deployment or rollback because a newer release arrives.

| Policy | What happens when another release joins the queue |
| --- | --- |
| A. Deploy in order | Keep every requested release and deploy each in turn. |
| B. Keep the latest compatible automatic release (default) | Replace an earlier pending automatic request only if the newer release passed checks, includes the earlier changes and can deploy directly from the live version. Preserve manual requests, tagged releases and rollbacks. |
| C. Ask the operator | Pause this project's pending releases and let an operator choose which to deploy. Other projects can proceed. |

For B, keep the original order when an intermediate migration, data conversion or rollout step is required or compatibility is uncertain. Record which releases were skipped and why. Recheck compatibility against the actual live version before deployment.

## What runs where

The diagram shows the PHP example. For a Go or Rust application, replace both Octane slots with the corresponding release binaries. Keep Caddy, the database, backups and the deployment switch in the same positions.

~~~mermaid
flowchart LR
    Visitor[Browser] --> C
    subgraph Server["Production server"]
        C[Caddy] -->|Other domains| O[Other projects if shared]
        subgraph Project["One project · Docker Compose"]
        B["Blue · Laravel Octane v1"]
        G["Green · Laravel Octane v2"]
        B --> D[("Chosen database and optional Redis")]
        G --> D
        J[Backup process] -->|Read| D
        end
        C -->|Live traffic| B
        C -.->|After checks pass| G
    end
    B --> F[("Application files · R2 by default")]
    G --> F
    J -->|Read uploads| F
    J -->|Encrypted recovery copies| K[("Separate backup bucket · R2 by default")]
    A["GitHub Actions"] --> T["Tests, Docker build and Trivy"]
    T -->|Passed| R["GitHub Container Registry"]
    R -->|Server pulls v2| G
~~~

**Blue and green are places to run the app.** Only one gets new requests at a time. They swap roles on the next release. Caddy, the selected database, uploaded files and any Redis service stay in place. Local and production each own their data, keys and credentials.

For PHP, the user chooses **Swoole** or **[FrankenPHP](https://frankenphp.dev/docs/laravel/)** to run Laravel through [Octane](https://laravel.com/docs/13.x/octane). For Go and Rust, each slot runs the compiled HTTP server. A separate Caddy service handles public HTTPS and chooses the live version for all three languages. When using FrankenPHP, its built-in Caddy listens privately.

### When the project uses FrankenPHP

Only the shared Caddy service publishes host ports 80 and 443. It handles certificates, redirects and domain routing. Each release container runs [FrankenPHP through Octane](https://frankenphp.dev/docs/laravel/#laravel-octane). Its embedded Caddy serves the application's public files and passes PHP requests to Octane workers. Use private HTTP on port 8000, omit `--https` and `--http-redirect`, and keep the admin listener on container loopback. Do not publish either container port to the host.

For example, Caddy routes `acme.localhost` to `acme-dev:8000`. In a release rehearsal, route `acme-preview.localhost` to `acme-blue:8000`, check `acme-green:8000` privately and switch only the preview route when green is ready. Both containers can use port 8000 because each has its own network namespace. The same layout applies in production with the production hostname.

Configure [Laravel's trusted proxies](https://laravel.com/php/docs/requests#configuring-trusted-proxies) for the shared Caddy proxy. Test the original hostname, HTTPS URL generation, secure session cookies and client IP through both layers. If automatic backend reload is selected, enable `--watch` only for the development instance. A PHP code edit should leave shared Caddy, the preview and other projects running.

## Environment parity and local preview

Use one versioned [Compose definition](https://docs.docker.com/compose/how-tos/production/), one release Dockerfile and one deployment procedure. Pin the language toolchain, application server, Caddy, database and all selected services. For PHP, also pin the extensions and Octane. Keep the same HTTPS routing, headers, session and cache drivers, queue behavior, scheduler, file handling, feature flags and Reverb setup wherever the project runs. Use [local HTTPS through Caddy](https://caddyserver.com/docs/automatic-https#local-https) so secure cookies, redirects and WebSockets behave as they do on the public domain.

| Mode | Code and frontend | Debug | External services |
| --- | --- | --- | --- |
| Local development | Same stack with editable source and optional hot reload | On | Test data, captured email and sandbox payments |
| Local production preview | Release image, compiled assets and optimized caches | Off | Isolated test accounts, data and buckets |
| Hosted staging, when enabled | Same release image, assets and cache settings | Off | Separate test accounts, data and buckets |
| Production | Same release image, assets and cache settings | Off | Live accounts, data and buckets |

### Preview workflow

These are planned commands for the starter.

1. **Edit.** `make dev` starts the chosen services with local debugging. Keep development tools out of the release image.
2. **Preview changes before pushing.** `make preview` builds the working tree with the release Dockerfile and runs it at a separate local HTTPS address. Label it a local build. Leave the development stack and its data intact.
3. **Review the exact release.** `make preview RELEASE=<commit>` resolves a successful CI build, pulls its [image by digest](https://docs.docker.com/dhi/explore/security-concepts/digests/) and shows the preview URL, commit and digest. Run without source mounts, dev servers or debug overlays. Record the production [platform and image variant](https://docs.docker.com/build/building/multi-platform/). If the laptop cannot run that variant, report the difference explicitly.
4. **Promote the reviewed release.** Pass the same digest and versioned deployment configuration to staging and production. The default manual workflow lets the operator select that release even after a new merge. Automatic deployment remains available and can run before a person reviews the build.

Build CSS, JavaScript and fonts once. Use relative URLs or provide environment-specific public settings such as the Reverb hostname at runtime because [Vite replaces environment variables during the build](https://vite.dev/guide/env-and-mode). Keep secrets out of client assets. Inject environment settings before starting workers. For PHP, do so before generating [Laravel's configuration cache](https://laravel.com/docs/13.x/configuration#configuration-caching). Keep generated configuration and view caches local to each release. Both app versions share sessions, locks and rate limits within the same environment.

### Verify the match

- Compare the resolved service definitions and release metadata against production using non-secret values. Allow only documented differences such as domains, certificate issuers, credentials, data, sandbox endpoints, diagnostic settings and resource limits. Report any unexpected difference before deployment.
- Use representative seeded records, images and user roles to check key screens at phone and desktop widths. Compare screenshots with the same browser, viewport, fonts and fixtures. Check for broken assets, layout changes, missing fonts, incorrect links and development error pages.
- Run the same blue-green switch and rollback locally. Exercise sign-in, uploads, background jobs and live updates when enabled. Confirm that preview never writes to production or sends real emails or payments. Production traffic, host capacity and live customer content still need separate checks.

## Hosted staging

For stable projects, ask whether the project also needs a private site for testing a release over HTTPS from another device or with a client. Beta previews stay local or in isolated CI.

| Choice | When to use it |
| --- | --- |
| A. Local rehearsal only | Solo development when nobody needs a hosted test URL. |
| B. On-demand staging (default) | Start a selected release on a private staging domain and stop its containers after review. Keep test data for the next session. |
| C. Always-on staging | Ongoing QA, team access or sandbox integrations that need a stable endpoint. |

Give staging a separate Compose project, domain, app key, database, storage buckets, queues and credentials. Use test data and sandbox integrations. Restrict access, prevent real emails and payments, and verify isolation. On a shared VPS, check capacity before starting staging and ensure stopping it leaves production and Caddy running.

## Laravel testing framework

For Go and Rust, run the native test commands listed under the language choice through `make test`. For PHP, ask which framework to use for unit, feature and integration tests. Recommend Pest for concise, descriptive scenarios. Offer PHPUnit for teams that prefer test classes and methods. Generate one set of examples in the chosen style. Both options use [Laravel's test command](https://laravel.com/docs/13.x/testing) behind `make test` locally and in CI.

## Browser and API testing

For web projects, ask which tool should run browser checks. Run them in a separate test process against the preview HTTPS address through Caddy and the selected application server. Keep browsers and test dependencies out of the release image.

| Choice | When to use it |
| --- | --- |
| A. [Playwright Test](https://playwright.dev/docs/test-use-options) in TypeScript (default) | Run the same suite independently of Pest or PHPUnit. Change the target URL to test the same release locally and in CI. |
| B. [Pest Browser](https://pestphp.com/docs/browser-testing) in PHP | Offer to Pest projects that prefer writing browser tests in PHP. Verify the browser reaches the intended release through Caddy. |
| C. API-only HTTPS tests | For projects without a web UI, check real responses through Caddy and the selected application server without installing browser tooling. |

Use the same fixtures, browser version and fonts locally and in CI. Exercise a critical user flow at desktop and mobile widths. For example, sign in, switch from blue to green and open a protected page in the same session. Check the release ID, verify the user stays signed in and capture screenshots on failure.

For API-only projects, skip browser tooling. Send real HTTPS requests to a representative endpoint before and after the switch, checking authentication where applicable, the response data and the release ID.

## Release rehearsal timing

Every project gets Laravel unit and feature tests, Trivy repository and image scans, a boot check of the built image and deployment health checks. Keep the same rehearsal available locally regardless of the CI choice. In PHP, [Laravel HTTP tests](https://laravel.com/docs/13.x/http-tests) simulate requests inside Laravel. A release rehearsal sends real HTTPS requests through Caddy and the selected application server.

| Choice | When the full rehearsal runs | Trade-off |
| --- | --- | --- |
| A. On demand | A developer runs it locally or starts a test workflow. | Lowest CI use. A release can ship without a rehearsal. |
| B. Balanced (default) | Run fast checks on pull requests. Require a passing rehearsal for each trusted release image before it can deploy. | Balances early feedback and release coverage. |
| C. Comprehensive | Also rehearse the candidate build on every pull request update. | Finds deployment issues before merge but consumes more CI time. |

Use an isolated stack with the project's selected services, test credentials and representative fixtures. Exercise a key browser flow or API request, apply compatible migrations, switch traffic under continuous requests, reject an unhealthy candidate and roll back. Verify sessions and uploads survive where applicable. When scheduling is enabled, verify a due task runs once across the switch.

Record results against the commit, image digest and deployment configuration. For the first release, test initial startup and use a disposable baseline for the switch. Later releases use the previous deployed image as the baseline. For B and C, the same release check applies to manual, automatic and tagged deployments. Keep production credentials out of rehearsal jobs.

Expose the checks locally through `make test`, `make test-integration`, `make test-browser`, `make test-deployment`, `make test-rollback` and `make test-all`.

## Trivy blocking policy

Apply the same severity threshold locally and in CI. On pull requests, scan the repository and explicitly enable [misconfiguration checks](https://trivy.dev/docs/latest/target/filesystem/) alongside vulnerability and secret scans. Before publishing, also scan the final image. Report all severities and configure [nonzero exit codes](https://trivy.dev/docs/latest/configuration/others/) for blocking results. Check for secrets separately from the severity threshold. A failed or incomplete scan must never count as a pass.

| Which vulnerabilities and misconfigurations should block a merge or release? | Trade-off |
| --- | --- |
| A. Critical only | Allows High findings through with a warning. |
| B. High and Critical (default) | Blocks serious findings while keeping Medium and Low findings visible for follow-up. |
| C. Medium, High and Critical | Requires earlier remediation of Medium findings and more review of dependency and base image updates. |

Keep findings visible even when a fix is unavailable. Require review, a reason and an [expiry date](https://trivy.dev/docs/latest/configuration/filtering/) for any exception to a specific vulnerability or misconfiguration. Verify the policy with test reports covering each severity, a secret finding, a failed scan and an expired exception.

Provide `make security` to run the full policy locally. Expose `make security-dependencies`, `make security-config`, `make security-image` and `make security-secrets` for individual checks.

## Security checks after deployment

Ask how often to check the deployed application image for newly disclosed vulnerabilities. Keep pull request and release checks in every option. Allow manual rescans at any time.

| When should Trivy rescan the deployed image? | Trade-off |
| --- | --- |
| A. On demand only | No scheduled CI usage. The team must remember to run the check when the project is idle. |
| B. Daily (default) | Check long-running releases even when there are no new commits, with one scheduled run per day. |
| C. Every six hours | Check more frequently for sensitive applications at four scheduled runs per day. |

Record the live [image digest](https://docs.docker.com/dhi/explore/security-concepts/digests/) and platform after each successful deployment or rollback. Use that record to rescan the exact image from the registry in GitHub Actions with [current Trivy vulnerability data](https://trivy.dev/docs/latest/configuration/db/). The scan job needs read access to the release record and image. Keep deployment credentials out of the job.

Report new blocking findings and failed scans. Leave the live service running. Recheck a previously built candidate before promoting it and apply the selected Trivy threshold. Confirm that a rollback changes the scan target and that a missing image or release record cannot produce a passing result.

Use scheduled GitHub Actions for B and C. Alert urgently on Critical findings, report High findings and include lower severities in the scan report. Respect the project's blocking threshold and flag failed or overdue scans. Keep the report tied to the deployed digest.

## Operational alert destinations

Ask where to send operational alerts separately from user-facing application notifications. Preselect email only. Let the operator enable or disable each channel independently, choose which severities it receives and test delivery to each selected destination.

| Destination | When to recommend it |
| --- | --- |
| A. Email (default) | A searchable record of failures, recovery notices and security reports. |
| B. Telegram | Urgent alerts on a phone or in a small operations group. |
| C. Slack | Teams coordinating incident response in Slack. |
| D. Discord | Teams already using Discord for project updates. |
| E. Custom webhook | An existing incident management service or automation workflow. |

Use the source's native integrations where available, including [HetrixTools contact lists](https://docs.hetrixtools.com/how-do-contact-lists-work/) and [Netdata notifications](https://learn.netdata.cloud/docs/alerts-%26-notifications/notifications). Check each source's supported destinations during setup. Report any gaps and offer a compatible destination or an external relay. Route uptime alerts independently of the monitored server. Send CI failures from GitHub Actions so they can be delivered even when Laravel is down.

Include the project, environment, severity, issue and a link to the relevant report. Keep credentials and sensitive payloads out of notifications. Group repeated alerts for the same incident and send one recovery notice when it clears.

## How a release works

Stable projects select one production trigger. All three use the same deployment and rollback process. Verify the framework version used in the actual build before publishing a deployable image and before any hosted deployment. Reject beta and unverified builds for all triggers, including manual promotion and rollback.

| Mode | When production changes |
| --- | --- |
| A. Automatic | A trusted merge to the default branch passes CI and publishes its image. |
| B. Manual (default) | CI publishes the image and stops. An operator selects the tested release and [starts the deployment in GitHub Actions](https://docs.github.com/en/actions/how-tos/manage-workflow-runs/manually-run-a-workflow). |
| C. Release tag | An authorized user pushes a [version tag](https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax#onpushbranchestagsbranches-ignoretags-ignore) such as `v1.2.0` for a tested commit. Deploy the image already built for that commit. |

Verify the image digest against the successful trusted build for the selected commit. Stop if no verified image exists. Never rebuild during deployment. A manual trigger lets the operator choose the timing. A separate person's sign-off requires a review policy such as [GitHub environment reviewers](https://docs.github.com/en/actions/reference/workflows-and-actions/deployments-and-environments#required-reviewers) where available.

1. **Check the change.** On pull requests, run `make quality`, `make test` and [Trivy repository scans](https://trivy.dev/docs/latest/target/filesystem/) for dependencies, secrets and configuration mistakes. Give these jobs no production credentials.
2. **Build once.** On a trusted merge, repeat checks, build the release image with its assets, boot it and [scan the final image](https://trivy.dev/docs/latest/target/container_image/). Apply the selected Trivy policy. Publish passing, stable images to [GitHub Container Registry](https://docs.github.com/en/actions/tutorials/publish-packages/publish-docker-images).
3. **Prepare the inactive slot.** Once triggered, GitHub Actions asks the server to deploy a specific release using a restricted SSH account. Allow one deployment per project at a time. Pull the approved [image by digest](https://docs.docker.com/dhi/explore/security-concepts/digests/), check capacity for both versions and run compatible migrations once. First install uses the same checks before opening the site.
4. **Test privately.** Start green while blue keeps serving. Check [Laravel boot](https://laravel.com/docs/13.x/deployment#the-health-route), the selected database, Redis if enabled, and a real endpoint with the expected release ID. If checks fail, keep blue live.
5. **Switch and verify.** Validate the new route, [reload Caddy gracefully](https://caddyserver.com/docs/getting-started#zero-downtime-config-reload) and check the public URL and release ID. On failure, switch back to healthy blue and verify recovery. On success, let old requests finish and retain blue for a short rollback window before stopping it.

**Rollback changes the app version.** Both releases must work with the same data, sessions, app key and queued jobs. For example, add a new column first and remove the old one in a later release after rollback is no longer needed. Keep both versions’ asset URLs working during the transition. Never automatically undo database writes.

## Independent monitoring choices

Keep [Laravel's `/up` route](https://laravel.com/docs/13.x/deployment#the-health-route) for a basic boot check. Add a lightweight `/ready` endpoint that checks the database and any other dependencies required to serve requests. Return only a generic success or failure response. Keep diagnostic details in private logs.

Keep deployment health checks enabled regardless of the three monitoring answers. Each integration is optional and may be configured independently.

- **Uptime per domain.** Recommend [HetrixTools](https://hetrixtools.com/uptime-monitor/) to check `https://<domain>/ready` externally. An existing monitor can check the same URL. Verify outage and recovery alerts against a test deployment.
- **Infrastructure per server.** Recommend [Netdata](https://learn.netdata.cloud/docs/collecting-metrics/collectors/containers-and-vms/docker-containers) for host and container metrics. An opt-out skips setup for this project. An existing host agent may still see its containers. Leave shared monitoring intact when removing a project.
- **Laravel per application.** Recommend [Nightwatch](https://nightwatch.laravel.com/docs/start-guide) with a dedicated agent per app and an environment-specific token. Verify that a test event reaches the correct dashboard. Omit the agent, credentials and related checks when disabled.

On shared hosting, simulate one unhealthy project and confirm that other projects stay healthy. Test each recommendation on its own and check that all three can be disabled without breaking a release.

## Logging

Write structured logs to standard output or standard error. Include project, service, environment, release and request or job ID. Exclude credentials, cookies and sensitive payloads before writing logs. Include Caddy, workers, Reverb when enabled, and deployment results alongside Laravel logs.

Use [Docker's rotating local driver](https://docs.docker.com/engine/logging/drivers/local/) for development. On production servers with systemd, use [Docker's journald driver](https://docs.docker.com/engine/logging/drivers/journald/) with [persistent storage and a disk budget](https://www.freedesktop.org/software/systemd/man/latest/journald.conf.html) so recent logs survive container replacement. Host-local logs can be lost with the server.

Offer optional forwarding to Grafana Cloud, self-hosted Loki or an existing provider for cross-server search and off-host retention. Keep [Nightwatch log levels](https://nightwatch.laravel.com/docs/logs) configurable independently. Verify that a failed release can be identified after its container is removed and that a noisy service cannot exhaust the disk.

## Backup frequency and recovery

Ask how much recent data the project can afford to lose. Recommend a schedule based on the answer. These are recovery targets that need testing.

| Choice | Intended use | Trade-off |
| --- | --- | --- |
| A. Daily off-server backup | Default for low-change sites that can lose a day of edits | Simplest to operate. Changes since the last successful backup are at risk. |
| B. Hourly off-server backup | Projects that can tolerate about an hour of lost changes | More frequent work on the shared server. Stagger schedules and measure the load. |
| C. Point-in-time recovery | Orders, bookings or other records that are hard to recreate | Requires engine-specific support, continuous history and more restore testing. |

Protect each project's database and user uploads independently of the VPS. Encrypt backups, isolate projects' storage and credentials, and keep recovery keys, including the [Laravel application key](https://laravel.com/docs/13.x/encryption#gracefully-rotating-encryption-keys), recoverable separately. If a provider already handles backups, verify coverage against the selected target, including uploads.

Use database-aware backups for [PostgreSQL](https://www.postgresql.org/docs/current/backup.html), [MySQL](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html) and [MongoDB](https://www.mongodb.com/docs/database-tools/mongodump/). For example, [PostgreSQL point-in-time recovery](https://www.postgresql.org/docs/current/continuous-archiving.html) needs a base backup and archived transaction logs. Keep matching upload versions so restoring a database also restores the files its records reference.

Alert on failed or overdue backups. Periodically restore a single project in isolation with outbound jobs disabled, check sample records, encrypted values and uploads, and record how long recovery took. Verify that other projects on the same host are unaffected.

### Restore test schedule

After the pre-launch restore test, ask how often to automatically test recovery for each project. Keep manual tests available at any time.

| Schedule | When to choose it |
| --- | --- |
| A. Quarterly | Large or rarely changed projects where a longer gap between tests is acceptable. |
| B. Monthly (default) | A regular check for most projects with moderate use of temporary storage and compute. |
| C. Weekly | Projects where discovering a recovery problem sooner justifies more frequent tests. |

Stagger tests across projects. Restore from the configured backup destination into an isolated temporary environment. Remove the test data afterward. Report the result and recovery duration through the project's operational alert channels. Flag overdue tests and cleanup failures.

### Location for restore tests

| Location | Trade-off |
| --- | --- |
| A. Isolated containers on the production VPS (default) | Uses existing capacity. Live projects share the host, so the test needs resource limits. A successful test on this host does not verify recovery after losing the VPS. |
| B. Temporary VPS | Restore onto a clean server without relying on the production VPS. Requires cloud provider access and incurs usage charges. |
| C. Existing recovery server | Reuse a separate trusted host with enough capacity for the restore. The operator maintains that host between tests. |

For A, run one restore test per host at a time in a separate Compose project with its own network, database and temporary volumes. Keep live volumes, production database credentials and public routes out of the test. Set [Docker CPU and memory limits](https://docs.docker.com/engine/containers/resource_constraints/), check free disk space against the estimated restore size and reserve capacity for live services and deployments. Stop the test and clean up its resources if the reserve is threatened.

For B, confirm the provider, region, machine size and spending limit during setup before enabling automated creation. Run the test using backups and recovery credentials available independently of the production host. Delete the temporary server and its disks after success or failure. Use a separate expiry check to catch interrupted cleanup. For B and C, alert the operator if the chosen host is unavailable without silently moving the test to production.

### When a scheduled restore test lacks capacity

Ask only for scheduled tests on the production VPS. If the host lacks spare CPU, memory or disk space, keep the backup schedule running and defer the restore test according to the selected policy.

| Policy | What happens |
| --- | --- |
| A. Skip and alert | Mark the test as missed and notify the operator immediately. Allow a manual retry. |
| B. Retry for up to 24 hours (default) | Recheck capacity hourly. Run once when capacity allows. If the last check fails, mark the test as missed and alert the operator with the reason. |
| C. Use a preapproved recovery server | Run the test on a separately configured host. If that host is unavailable, alert the operator. |

Never report a skipped test as successful. Report an actual restore or validation failure immediately.

## Backup storage

Ask where to store encrypted backups. Keep the recovery copy outside the production server and separate from live uploads. Local copies can speed up restores, but losing the VPS must leave a usable backup.

| Destination | When to choose it |
| --- | --- |
| [Cloudflare R2 Standard](https://developers.cloudflare.com/r2/pricing/) | Default. Use a separate private bucket with [bucket locks](https://developers.cloudflare.com/r2/buckets/bucket-locks/) for protected recovery points. |
| [Backblaze B2](https://www.backblaze.com/cloud-storage/pricing) | Alternative for storage at a different provider with [Object Lock](https://www.backblaze.com/docs/cloud-storage-object-lock). |
| [Amazon S3](https://aws.amazon.com/s3/pricing/) or another S3-compatible provider | Existing storage infrastructure. Verify retention and restore support for the selected provider. |
| [Hetzner Storage Box](https://www.hetzner.com/storage/storage-box/) or another off-server SFTP destination | Existing remote file storage or a preference for fixed capacity. Protect historical copies separately from the upload account. |

Use a private bucket or isolated destination per project and environment. Back up the database and recoverable versions of user files. Record which files belong to each recovery point so a live deletion does not erase the backup. Encrypt before transfer. Keep recovery keys and retention administration independent of the production VPS. Test that a compromised backup uploader cannot erase protected recovery points.

Two buckets in one Cloudflare account share the risk of losing access to that account. For projects that need recovery from an account-wide incident, keep a second copy in a separately controlled account or provider.

Before offering a destination for point-in-time recovery, test the database's native backup and log replay process with that destination. For a managed database, verify its recovery window and test restoring matching uploads separately.

## Backup retention

| Policy | Daily | Weekly | Monthly |
| --- | --- | --- | --- |
| A. Minimal | 7 | — | — |
| B. Balanced (default) | 7 | 4 | 3 |
| C. Extended | 30 | 12 | 12 |
| D. Custom | User-defined | User-defined | User-defined |

For Balanced, keep hourly points for 24 hours when hourly backups are enabled and pre-deployment checkpoints for 7 days. Keep one successful recovery point per applicable period. A single point can satisfy multiple periods. Retain it until the longest applicable period expires.

Run automatic cleanup only after verifying the latest backup. Preserve the last known good copy, protected objects and every file needed by retained recovery points. For point-in-time recovery, retain the base backup and [continuous transaction log history](https://www.postgresql.org/docs/current/continuous-archiving.html) required for the chosen recovery window. Test restoring the oldest retained point after cleanup.

Use [R2 bucket locks](https://developers.cloudflare.com/r2/buckets/bucket-locks/) or equivalent protection for backup objects. Align expiry with the retention policy and keep lock administration outside the production server. Test cleanup with overlapping daily, weekly and monthly periods and a failed backup.

## Implementation milestones

The [implementation plan](docs/superpowers/plans/2026-12-22-laravel-starter.md) contains the task checklists, expected results and dependencies. Each milestone ends in a demonstration on a freshly generated project. The local starter is useful before any hosting work begins.

| Milestone | What someone can do when it passes | Requires |
| --- | --- | --- |
| [M1 · Portable skill](docs/superpowers/plans/2026-12-22-laravel-starter.md#m1-portable-skill) | Start in a fresh Codex or T3 Code workspace, review five bundles, customize and launch a basic PHP web app entirely through chat. | None |
| [M2 · Application defaults](docs/superpowers/plans/2026-12-22-laravel-starter.md#m2-application-defaults) | Start a web, API or combined project with working authentication, files, jobs and tests. | M1 |
| [M3 · Presets and changes](docs/superpowers/plans/2026-12-22-laravel-starter.md#m3-presets-and-changes) | Save a preset, resume interrupted setup and change an existing project from another assistant. | M2 |
| [M4 · Verified images](docs/superpowers/plans/2026-12-22-laravel-starter.md#m4-verified-images) | Run GitHub Actions, block unsafe builds and identify a passing image by digest. | M2 |
| [M5 · Release rehearsal](docs/superpowers/plans/2026-12-22-laravel-starter.md#m5-release-rehearsal) | Preview that image locally and rehearse a switch, failed check and rollback under traffic. | M4 |
| [M6 · Hosted delivery](docs/superpowers/plans/2026-12-22-laravel-starter.md#m6-hosted-delivery) | Deploy two test projects to one VPS and roll either one back independently. | M3, M5 |
| [M7 · Operational visibility](docs/superpowers/plans/2026-12-22-laravel-starter.md#m7-operational-visibility) | Detect outages, trace a release, rescan its image and receive failure and recovery alerts. | M6 |
| [M8 · Recovery and launch](docs/superpowers/plans/2026-12-22-laravel-starter.md#m8-recovery-and-launch) | Restore an encrypted backup in isolation and qualify the default stack for its first production release. | M7 |
| [M9 · PHP alternatives](docs/superpowers/plans/2026-12-22-laravel-starter.md#m9-php-alternatives) | Switch supported PHP components, including FrankenPHP, Redis, Horizon and Reverb, with verified compatibility. | M3, M5 for local work, M8 for hosted acceptance |
| [M10 · Languages and distribution](docs/superpowers/plans/2026-12-22-laravel-starter.md#m10-languages-and-distribution) | Generate verified Go and Rust variants and reproduce the starter through both installation methods. | M3, M5 for local work, M8 and M9 for final qualification |

**Delivery checkpoints.** M1 delivers the first usable skill in Codex and T3 Code. M3 proves reuse across assistants. M5 proves release behavior locally. M8 qualifies the default PHP stack for production. M10 completes the compatibility and distribution checks. A successful rehearsal on a test host never starts a live deployment.

The default path comes first so the developer can build with it early. The alternative stacks remain part of the agreed scope. Expose a choice only when the corresponding tests pass. Show an unavailable choice and its reason if someone requests it explicitly. Keep the five-bundle review in one conversation as options grow.

## Acceptance checks

1. **Local stack.** Invoke the installed skill outside its source repository. A fresh project starts behind Caddy after approval in chat. Two projects can run side by side with separate networks, ports and data. Verify that successive requests to the same long-running application server cannot inherit another user's state.
2. **Local production preview and release rehearsal.** Verify the image digest, frontend asset manifest, rendered screens and effective stack against the release. Send continuous requests during a good release, a failed readiness check and a rollback. Require zero failed requests, intact sessions and uploads, and the expected version after each outcome. Repeat with a slow request in flight.
3. **CI and one production server.** Prove a blocked scan prevents deployment. Verify the approved image runs on the server. Keep secrets out of images, expose only required ports, verify logs and selected alerts, and restore an off-server backup into an isolated environment before launch.
4. **PHP reuse.** Verify all 12 combinations of three databases, two Octane servers and Redis on or off. For each, check startup, data access, cache, rate limits, locks, release and rollback. Verify that projects with Redis disabled start and deploy without it. Exercise the skill twice with different choices and check that each project receives only the selected services.
5. **Language selection.** Test the Docker and Composer launchers with the same answers. Verify that the skill resolves language first, passes exactly one matching CLI flag and never prompts Go or Rust users for PHP-specific settings. Test changing a draft from PHP to Go and Rust before generation. Confirm no PHP runtime, Octane process or PHP-only CI job appears in either generated application. Test unavailable releases before writing files. For each eligible language, exercise its build, native tests, shared Caddy routing and rollback checks.
6. **Beta previews.** Verify that declining a beta leaves the project directory untouched. An opted-in beta must pass local and CI checks without access to hosted deployments. Test that changing only the project metadata cannot promote a beta image. Verify that a new stable build can use the normal release process.
7. **Drafts.** Interrupt setup after a confirmed answer and resume through the other CLI installation method. Verify automatic, manual and disabled draft saving, including revalidation when compatibility changes. Confirm that drafts contain no secrets or beta consent and that clearing a draft leaves project files intact.
8. **Generation recovery.** Simulate a timed-out image pull and an interrupted migration. Verify the selected retry policy, stop when the migration outcome is uncertain and confirm that resuming preserves existing keys and user edits.
9. **Quick start.** Start in Codex, T3 Code with Codex and T3 Code with Claude. With Docker and local HTTPS trust ready, verify the default flow takes a request and one reply. Each shows the same five recommended bundles and accepts Customize, Create & run and Cancel through plain text. No terminal input or cloud credentials are required. Check all three project types, a preset override, a conflict and a missing runtime. Never silently accept a beta or initiate deployment.
10. **Revisit settings.** Open a project created through one assistant in another with no shared chat history. Recover the same five decisions. Preview adding an API, cancel and confirm no changes. Apply it, verify both interfaces and confirm a repeat preview is empty. Test a conflicting local edit, a queue change that requires Redis and a database switch with existing data. Verify credentials and working data remain intact.

**Scope.** The zero-downtime target covers ordinary HTTP app releases on a healthy server with room for both versions. Host failure, database outages and long-lived connections need separate plans. If queues or scheduled tasks are enabled, drain old workers, use compatible job formats and keep a single active scheduler through the switch.
