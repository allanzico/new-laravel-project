# Laravel Starter Skill Implementation Plan

> Track progress with the checkboxes below. The delivered skill must work independently of the tools used to build it.

**Goal** — Start in an empty workspace with `$laravel-starter new Laravel project`. Review five bundled decisions in chat, customize any of them and open the verified local app without entering terminal commands. Revisit the project later from another assistant.

**Architecture** — One portable Agent Skills package owns the conversation in Codex and T3 Code. A bundled launcher invokes a versioned PHP generator for repeatable previews, changes and checks. Generated projects own their non-secret configuration, application, tests, Docker configuration and release workflows.

**Tech stack** — Laravel PHP, Octane, Swoole, React, Inertia, PostgreSQL, Docker Compose, Caddy, GitHub Actions, Trivy and S3-compatible storage form the first working path.

**Spec** — [Master plan](../../../PLAN.md) · [Milestone overview](../../../PLAN.md#implementation-milestones) · [Settings reference](../../../PLAN.md#settings-reference) · [Acceptance checks](../../../PLAN.md#acceptance-checks)

**Status** — [M2 application checks](../../m2-verification.md) passed on all three project types. The [M1 client checks](../../m1-verification.md) still await the live T3 Code conversation with Claude. M3 and later milestones remain open.

## Global constraints

- Use the [first conversation](../../../PLAN.md#the-first-conversation) in every client. Present Stack, Features, Quality, Deploy and Operations together. Accept plain text, targeted edits, Create & run, Customize and Cancel. A guided review covers up to five bundles. Keep system trust changes and explicit beta consent separate.
- A skill installation must be discoverable before any project exists. Resolve packaged resources relative to the installed skill. No starter source checkout, IDE, custom chat controls or preinstalled standalone generator is required in the target workspace.
- Make every normal user action available through conversation. All executable commands in this checklist belong to the assistant, the generator, tests or CI.
- Resolve the latest stable Laravel for the selected language on every new project. Pin the resolved version for subsequent builds. Never fall back silently.
- PHP web defaults to Swoole, React + Inertia and PostgreSQL. Offer additional choices as their tests pass. Never substitute a different stack for an explicit request.
- Keep secrets out of the project record, templates, preset repositories, CI logs and image layers. Local startup requires no cloud credentials.
- Build once. Preview and promote the same digest and platform variant. Separate data, keys, buckets and external effects by environment.
- Keep beta builds in local development and isolated CI with explicit opt-in. Exclude them from hosted environments, publishing and rollback.
- Use test hosts and test accounts for M6–M10. A real production deployment is a separate operator action.

## Review focus

| Failure to exercise | Expected behavior | Milestone |
| --- | --- | --- |
| Two project names resolve to the same hostname | Reject the collision before changing any route or volume. | M1 |
| An interrupted run resumes after a developer edits a generated file | Preserve the edit, original keys and completed work. | M3 |
| A second build finishes after the operator selects a release | Preview and deploy the selected digest. | M4–M6 |
| A busy server receives a second deployment during rollback | Retain the active operation and isolate the other project's routes. | M6 |
| A backup downloads successfully but a referenced upload is missing | Fail the restore, send an alert and keep the last verified copy. | M8 |

## Work boundaries

These are planned locations in the starter repository. Files under `templates/` become project files when rendered. Tests in `tests/acceptance/` exercise the generator or a disposable generated repository.

| Area | Responsibility |
| --- | --- |
| `bin/starter`, `src/Console/`, `src/Project/` | Launch, resolve a request, plan changes and generate files. |
| `config/options.php`, `config/compatibility.php`, `schema/boilerplate.schema.json` | Defaults, feature dependencies and the versioned project record. |
| `templates/common/`, `templates/php/`, `templates/go/`, `templates/rust/` | Shared infrastructure and language-specific overlays for the official Laravel skeleton. |
| `skills/laravel-starter/SKILL.md`, `skills/laravel-starter/references/` | Shared conversation, five bundles, targeted edits, approval, progress and handoff. Keep provider-specific installation guidance separate. |
| `skills/laravel-starter/scripts/launch` | Find the pinned generator in the active environment and relay structured input and results. Never assume a particular chat API or the starter repository's working directory. |
| `templates/common/.github/workflows/`, `templates/common/scripts/` | CI and operations shipped with each project. |
| `.github/workflows/`, `tests/acceptance/` | Check and distribute the starter itself. Keep generated application credentials out of these jobs. |

### Shared interfaces

| Interface | Contract |
| --- | --- |
| Request → review | Resolve each setting from the explicit request, then the named preset, then compatible defaults. Return the target folder, resolved version, five groups, conflicts, proposed changes and prerequisites. This step never writes to the project. |
| Approved review → local project | Revalidate the target and approved settings, generate only the reviewed project and return verified links or a precise failure. Write `boilerplate.json` with schema and template versions, framework language and release, non-secret choices and managed file identities. |
| “Show my setup” | Read the project record and compare it with the current files. Show the five decisions and any differences without changing the app. |
| “Customize Features” | Preview only the requested change and its dependencies. Only a successful apply advances the record. |
| Release record | M4 binds the commit, image digest, platform, deployment configuration and check results. M5 adds rehearsal evidence. M6–M8 use that identity to deploy, monitor and recover the correct project. |

### Verification cycle

For each checkbox, add its acceptance case to the named test file and run the starter repository's planned `make acceptance MILESTONE=M1` target with the matching milestone number. Confirm the test fails for the intended reason. Implement the change, repeat the check and retain the results with the review. Keep each passing change independently reviewable. The generated project's own `make test` remains separate.

The runner must report the cases run, failures and skipped checks. A milestone passes only with all required cases passing. An unavailable external service leaves its check pending. A real provider check needs isolated test credentials. Connection to an external service is never a prerequisite for the default local start.

## M1 Portable skill

**Requires** a Docker-capable test environment, Codex and T3 Code with configured Codex and Claude providers for the client checks. No application hosting or storage account is needed. Distinguish an unavailable client from a passing test.

**Files** — The standalone package lives under `skills/laravel-starter/`. It contains `SKILL.md`, `references/setup.md`, `scripts/launch`, `scripts/src/Project/`, `assets/schema/` and `assets/templates/`. The PHP Dockerfile has runtime and generator stages. Repository checks live under `tests/acceptance/` with `Makefile` targets and a `bin/starter` wrapper.

- [x] **Test the conversation first.** In an empty Inventory workspace, submit `$laravel-starter new Laravel project`. Assert one review containing exactly the five named groups, the proposed target and all three actions. Reply “Customize Stack”, change the local hostname and confirm the remaining groups are preserved. Cancel and verify no project files were written. Test the same exchange using only plain text.
- [ ] **Package the skill.** Prepare one portable skill directory and provider installation notes. Test user-scope discovery from a fresh workspace outside the source checkout. Run separate smoke tests in Codex, T3 Code with Codex and T3 Code with Claude. Record the provider and skill version. An automated fixture alone cannot pass the client tests.
- [x] **Resolve the default request.** For `inventory`, select PHP, web, the latest stable Laravel, Swoole and PostgreSQL. Validate dependencies and target directory before generating files. An unavailable stable release, incompatible package or nonempty target leaves the target unchanged.
- [x] **Generate one independent project.** On “Create & run”, invoke the generator from the installed skill. Apply the versioned template, create the app key and record the actual versions. The generated repository starts without host PHP or Composer. A second attempt cannot replace the original key or app.
- [x] **Start local services.** Provide `make dev` and `make reload`. Start shared Caddy, Octane, PostgreSQL, Mailpit and isolated local S3 storage. Run initial migrations. Verify the local hostname and return the URL and readiness result. Separate certificate trust consent from creation. Prove `starter doctor` diagnoses a blocked port and `starter validate` rejects incompatible settings before writes.
- [x] **Prove isolation.** Run two projects side by side. Check separate databases, cookies, keys and networks. Test a conflicting hostname and two different users on successive requests to one Octane worker.

**Demo** — In each target client and provider combination, start a fresh workspace, invoke the skill, accept its defaults in chat and open the returned HTTPS link. Verify the app responds before reporting success. Repeat with a different project and a custom hostname. No user-entered command, pasted script or cloud credential is needed. A missing Docker runtime produces an actionable explanation. Label capabilities awaiting later milestones as planned.

## M2 Application defaults

**Requires** the M1 generator. **Files** — `skills/laravel-starter/assets/templates/` contains the shared `common/` and `php/` files and the conditional `web/`, `api/` and `api-only/` files. Tests live in those templates, `tests/acceptance/ProjectTypesTest.php` and `tests/acceptance/m2.sh`.

- [x] **Web.** Add React, Inertia, Tailwind, shadcn/ui, Fortify, the first-admin command, invitations, privileged MFA, policies, audit history and the custom admin area. Test invitation expiry, rejected access and a successful login with Mailpit.
- [x] **API and combined.** Add Sanctum, versioned routes, Resources, action limits and Scramble. Verify an unauthorized call fails and an authorized call succeeds. An API-only project omits browser scaffolding. A combined project shares one user model.
- [x] **Background work.** Use database sessions where needed, database cache and locks, one database worker and one scheduler. A committed job produces one inbox item and captured email. A rolled-back transaction produces neither. Verify no Redis dependency.
- [x] **Files.** Route upload, authorization, download and deletion through one S3-compatible service. Deny cross-user reads. Identify the local storage substitute and keep R2 settings ready for later connection.

**Demo** — Generate all three project types. Run `make quality`, `make test` and `make test-integration` in each. Run `make test-browser` for web interfaces and HTTPS endpoint tests for APIs. Require a passing result on untouched generated projects.

## M3 Presets and changes

**Requires** M2. **Files** — `skills/laravel-starter/SKILL.md`, `src/Console/ConfigureCommand.php`, `src/Project/ChangePlan.php`, `src/Project/Presets.php`, `src/Project/Drafts.php`, `tests/acceptance/StarterFlowTest.php`.

- [x] **Reuse preferences.** Accept “Use my usual stack, but make this API only”. Preserve compatible preset values, skip frontend settings and adjust tests. Confirm that the five bundles stay in sync and a fresh project never inherits another project's secrets.
- [x] **Resume.** Save private drafts and named local presets. Retry only safe temporary errors. Simulate a failed image pull, an uncertain migration and a developer edit before resume. Preserve edits and keys. Never retry a migration of unknown outcome.
- [x] **Change one feature.** Preview adding an API to an edited web app. Cancel with an empty diff, then apply on a review branch. Preserve existing screens, data and sign-in. A second identical preview has no changes. Route database or language changes to migration planning.
- [ ] **Switch assistants.** Create the app in T3 Code with Claude, open the repository in a clean Codex session and ask “Show my setup”. Compare the resolved choices, then reverse the direction. No shared history, local preset or original starter checkout should be required.

**Demo** — Create Inventory in one client. Request “Add an API” in another, preview the diff, approve it and verify both interfaces. Ask “What changed?” and check that the assistant uses the saved project record. No unrelated setup questions appear.

## M4 Verified images

**Requires** M2. Can proceed independently of M3. **Files** — `templates/common/.github/workflows/ci.yml`, `templates/common/.github/dependabot.yml`, `templates/common/scripts/security/`, `schema/release.schema.json`, `tests/acceptance/ReleaseImageTest.php`.

- [x] **Pull request checks.** Run locked dependencies, Pint, Larastan at level 8, frontend checks, Pest and Trivy repository checks. Untrusted builds receive no production credentials.
- [x] **Trusted build.** Build compiled assets and the release image once. Boot it, scan it and publish passing stable images to GHCR. Record the immutable identity and test evidence. A published image awaits M5 rehearsal before default promotion.
- [x] **Negative cases.** Inject High and Critical findings, a synthetic secret, an expired exception, incomplete scan and unverified framework version separately. Each prevents promotion. Preserve lower-severity findings in the report.

**Demo** — Run `make security`. Compare its result with the workflow. Build a second commit and verify the first commit still resolves to its original digest. Confirm no secrets in logs, image layers or frontend output.

## M5 Release rehearsal

**Requires** M4. **Files** — `templates/common/scripts/preview.sh`, `templates/common/scripts/release/`, `templates/common/.github/workflows/rehearse.yml`, `tests/acceptance/ReleaseRehearsalTest.php`.

- [x] **Exact preview.** Distinguish `make preview` from `make preview RELEASE=<commit>`. The latter pulls the recorded digest. Compare platform, compiled assets, runtime settings and key screens. Keep credentials, test data and mail isolated. Report a platform or provider mismatch explicitly.
- [x] **Switch safely.** Start green privately, run compatible migrations once, check dependencies, route through Caddy, verify the release ID and drain blue. Replace workers and hand off the single scheduler without duplicating a due job.
- [x] **Rehearse failure.** Reject unhealthy green before the switch. Trigger a failed public check after the switch and restore blue without undoing writes. Exercise active sessions, old asset URLs, one slow request, queued work and an upload throughout.
- [x] **Bind the result.** Record the release rehearsal against the tested digest and deployment configuration. Enforce the selected rehearsal policy. The default requires a pass before promotion.

**Demo** — `make test-deployment` and `make test-rollback` report zero failed ordinary HTTP requests during the controlled rehearsal. The expected version serves each outcome. Local development continues independently.

## M6 Hosted delivery

**Requires** M3 and M5, a test VPS, test DNS and isolated provider credentials. **Files** — `src/Server/SetupPlan.php`, `templates/common/scripts/deploy/`, `templates/common/.github/workflows/deploy.yml`, `tests/acceptance/SharedHostTest.php`.

- [x] **Prepare a host.** Implement inspection only, guided setup and unattended setup from reviewed configuration. Define the setup tool behind this interface in M6. Reuse shared Caddy, propose CPU and memory limits including blue-green overlap and detect port or domain conflicts. Repeat on a populated host with no unrelated changes.
- [x] **Isolate targets.** Exercise shared and dedicated hosting, the three staging modes and the supported secrets sources. Default to private server-side environment files. Verify secrets recovery separately and expose only intended ports. Start and stop staging without affecting a live test route.
- [x] **Promote by digest.** Allow manual promotion by default, plus automated and tagged releases. Use restricted deployment access. Reject a mismatched release record, insufficient capacity or a beta build before any traffic switch.
- [x] **Coordinate deployments.** Test sequential, overlapping-download and bounded parallel policies. Serialize routing changes. Preserve manual requests, tags, rollbacks and required migration steps when replacing pending automatic releases. Test ordered and operator-selected queues too.

**Demo** — On a test VPS, request releases for two projects during rollback. Verify each retains its own route, release ID and data. A later successful build cannot override the operator's selected digest. A second setup run proposes no changes.

## M7 Operational visibility

**Requires** M6. **Files** — `templates/common/ops/monitoring/`, `templates/common/scripts/alerts/`, `templates/common/.github/workflows/rescan.yml`, `tests/acceptance/OperationsTest.php`.

- [x] **Health and logs.** Verify boot, readiness, structured local logs and disk limits. Correlate a failed request and job to a release after container removal. Exercise each optional log destination.
- [x] **Independent monitoring.** Verify HetrixTools, Netdata and Nightwatch separately, together and all disabled. Reuse a host agent without disturbing other projects. Show unsupported integrations explicitly.
- [x] **Alerts.** Test email alone and combinations of Telegram, Slack, Discord and webhook using test destinations. Verify severity routing, deduplication, recovery and delivery when the application is unavailable.
- [x] **Rescans.** Target the deployed digest after promotion and rollback. Exercise manual, daily and six-hour modes. An overdue or failed scan alerts the operator while the site remains available.

**Demo** — Stop one disposable application. Show an external incident and a single recovery notification. Confirm the neighboring application remains reachable. Locate the relevant logs without exposing secrets.

## M8 Recovery and launch

**Requires** M7 and separate test buckets and keys. **Files** — `templates/common/scripts/backup/`, `templates/common/scripts/restore/`, `templates/common/docs/recovery.md`, `tests/acceptance/RecoveryTest.php`.

- [x] **Back up independently.** Encrypt database-aware copies and matching upload versions before transfer. Default to daily R2 backups with credentials separate from live files. Confirm backup timing is independent of the application scheduler.
- [x] **Protect retention.** Default to 7 daily, 4 weekly and 3 monthly points. Exercise all retention policies, overlapping periods, failed uploads and protected objects. Recover the oldest retained point after cleanup.
- [x] **Restore in isolation.** Before launch and monthly afterward, restore to temporary containers with no production writes, public routes or outbound jobs. Check sample records, encrypted fields and uploads. Record time and cleanup. An intentionally missing file fails validation and triggers an immediate alert.
- [x] **Handle contention.** Limit tests to one per host. Simulate hourly retries for up to 24 hours, then an overdue alert. Test the skip and approved alternate-host policies, plus the quarterly and weekly schedules, using a controlled clock.
- [ ] **Qualify the default path.** On isolated infrastructure, promote the rehearsed image, observe it, roll back and restore an off-server backup. Record the digest, request failures, recovered records and files, elapsed recovery time and alert results. Keep actual production promotion separate.

**Demo** — Present successful release, rollback and restore evidence for the default stack. A failed or untested restore blocks launch qualification. The default same-host exercise does not prove recovery from losing the entire VPS.

## M9 PHP alternatives

**Requires** M3 and M5 for local testing, M8 for hosted acceptance. Deliver the following as separate reviewable groups. Each group uses the [settings reference](../../../PLAN.md#settings-reference) and its corresponding detailed acceptance cases.

**Files** — `config/compatibility.php`, `templates/php/options/`, `templates/common/ops/providers/`, `tests/acceptance/PhpMatrixTest.php`, `tests/acceptance/FeatureChangesTest.php`.

- [x] **Runtime and database.** Exercise PostgreSQL, MySQL and MongoDB with both Swoole and FrankenPHP, each with Redis on and off. Record all 12 results. Test startup, cache, locks, rate limits, file operations, deployment, rollback and engine-specific restore. Keep FrankenPHP's embedded Caddy private. Block incompatible combinations with a reason.
- [x] **Workers and events.** Add Redis workers, Horizon, no-worker mode, alternative schedulers and Reverb. Show Horizon and Redis as one change. Preserve queued jobs and unchanged sessions. Verify private-channel access and WebSocket recovery after a switch.
- [x] **Application choices.** Exercise the remaining frontend, rendering, UI, authentication, authorization, registration, organization, audit, admin, API, mail and notification choices. Test tenant isolation and a single-organization restore. Use sandbox credentials for selected providers.
- [x] **Engineering choices.** Cover alternative test and browser runners, static analysis levels, Trivy thresholds, local domains and reload modes. Verify manual and automated dependency and template updates preserve custom code and pinned choices.
- [x] **Storage and recovery choices.** Test remaining S3-compatible file providers, backup destinations, hourly backups, supported point-in-time recovery, temporary VPS cleanup and existing recovery servers. Check real provider behavior before claiming support.

**Demo** — Compare a default project with a FrankenPHP project using Horizon and Reverb. Generate each through the skill, rehearse a switch and restore the matching data. Publish the tested combination list with explicit exclusions.

## M10 Languages and distribution

**Requires** M3 and M5 for local language work. Use M8 and M9 evidence for final qualification. **Files** — `templates/go/`, `templates/rust/`, `src/Project/Language.php`, `composer.json`, `.github/workflows/compatibility.yml`, `tests/acceptance/DistributionTest.php`.

- [x] **Go and Rust.** Recheck release status, invoke exactly one official language flag and use the correct build and native tests. Verify no Octane, Horizon or PHP runtime in those generated apps. Revalidate a draft that changes languages. Preserve compatible choices.
- [x] **Release eligibility.** Declining a beta leaves the target untouched. An opted-in beta runs locally and in isolated CI only. Altering saved metadata cannot promote it. Run the full hosted release and recovery checks for each eligible stable stack.
- [x] **Installation and reuse.** Verify the Docker launcher on ARM64 and AMD64 plus global Composer installation. Resume a private draft across launchers. Test all draft-saving and generation recovery modes, local presets and explicit versioned team presets from each supported repository layout.
- [x] **Maintenance.** Run the weekly compatibility workflow for all languages and validate new-project release checks independently. Exercise an on-demand template update with both a clean and conflicting edit. Verify a second preview is empty after a successful update.

**Demo** — On clean machines, reproduce a project from a named preset through both launchers. Compare resolved choices and versions. Report verified stable, preview-only and unavailable combinations separately.

## Completion record

For each milestone, record the tested commit, fixture, commands, results and remaining exceptions in its review. Include release digests for M4 onward and sanitized recovery evidence for M8 onward. Keep these records free of credentials and customer data.

| Master acceptance check | Milestones that prove it |
| --- | --- |
| 1. Local stack | M1, M2 |
| 2. Local production preview and release rehearsal | M4, M5 |
| 3. CI and one production server | M4, M6, M7, M8 |
| 4. PHP reuse | M9 |
| 5. Language selection | M1, M10 |
| 6. Beta previews | M4, M6, M10 |
| 7. Drafts | M3, M10 |
| 8. Generation recovery | M3, M10 |
| 9. Quick start | M1, M2, M3 |
| 10. Revisit settings | M3, M9 |
