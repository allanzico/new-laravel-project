# M4–M10 verification · Laravel Starter 1.0.0

This report documents verified fast acceptance and live Docker results for Milestones 4 through 10 alongside the remaining external-infrastructure and interactive-client checks.

## Live Docker results (M4 and M5)

- **M4 (`make live MILESTONE=M4`, [tests/acceptance/m4.sh](../tests/acceptance/m4.sh))**:
  - Generated a fresh disposable web project, committed twice, and ran `make security` at the default `HIGH`/`CRITICAL` Trivy threshold against `docker/release.Dockerfile` (`php:8.4-cli-alpine` + `node:22-alpine` + `apk upgrade --no-cache`).
  - Result: **0 HIGH/CRITICAL findings**, `framework_verified: true` (`13.49.0`), `scan_complete: true`, `secrets_clean: true` (confirmed `.env` excluded and `APP_KEY` absent from `public/build`), `rehearsal.status: pending`, and distinct immutable digests retained for commit 1 (`sha256:547e48a4cda798fa1922acb2361dc30c11dee3142f0b056ef59d2f4c2ba45a46`) and commit 2 (`sha256:4228be35e091d9107dddcc93daf63537fb543a1259a40457569d09a2f22033a3`).
- **M5 (`make live MILESTONE=M5`, [tests/acceptance/m5.sh](../tests/acceptance/m5.sh))**:
  - Built and scanned release image for a disposable web app, ran `make preview RELEASE=<commit>` concurrently with `make dev`, stopped preview (`make preview-down`) while `make dev` remained healthy, and ran `sh scripts/release/rehearse.sh all`.
  - Result: **0 failed ordinary HTTP requests** across both the blue -> green deployment rehearsal and the simulated failed public check -> rollback to blue (preserving writes, active uploads, scheduler handoff, and old asset URLs), bound to `.starter/release.json` (`rehearsal.status: passed`, digest `sha256:fa4b4e71e3623ec6e6c236f14237c3d758417e1d2e77233f3d8c0dbd51de2159`).

## Fast acceptance suite (`make acceptance MILESTONE=M10`)

35 automated acceptance checks passed (0 failed) across all milestones (`M1`–`M10`):

- **M4 (`ReleaseImageTest.php`)**: Clean stable release evaluation preserving lower-severity (`LOW`/`MEDIUM`) findings, plus blocking on `HIGH`/`CRITICAL` CVEs, synthetic Trivy/frontend secrets, expired exceptions, incomplete scans, and unverified/mismatched `composer.lock` framework versions; verifies `ci.yml`, `dependabot.yml` (omitting `npm` for API-only), `.dockerignore`, and `release.Dockerfile`.
- **M5 (`ReleaseRehearsalTest.php`)**: Distinguishes `make preview` from `make preview RELEASE=<commit>`, checks platform parity and local S3 substitution notice, enforces rehearsal binding and digest/config matching under `balanced` vs `on-demand` policies.
- **M6 (`SharedHostTest.php`)**: Verifies `SetupPlan` (`inspect`, `guided`, `unattended`), shared Caddy reuse, blue-green peak sizing, domain/port conflicts, populated-host idempotency, `DeployGate` capacity and beta blocking, and `DeployQueue` concurrency/superseding rules protecting manual, rollback, and migration-bearing releases.
- **M7 (`OperationsTest.php`)**: Verifies `OperationsConfig` (HetrixTools, Netdata host-agent reuse, Nightwatch, local/Loki/Grafana/existing logs, unsupported rejections, overdue rescan checks) and `AlertRouter` (severity routing, deduplication, recovery notifications, release digest correlation).
- **M8 (`RecoveryTest.php`)**: Verifies `BackupRetention` (`minimal`/`balanced`/`extended`/`custom`, object-lock protection, preserving verified snapshots on failed backup) and `RestoreVerifier` (missing upload detection & alerting, host contention retry/skip/alternate-host policies).
- **M9 (`PhpMatrixTest.php`, `FeatureChangesTest.php`)**: Exercises all 12 compatibility combinations (`pgsql`/`mysql`/`mongodb` × `swoole`/`frankenphp` × `redis` off/on), FrankenPHP private Caddy enforcement, incompatible-option rejections, Horizon+Redis coupling, Reverb+live-inbox coupling, and alternative frontend/quality/domain/reload combinations.
- **M10 (`DistributionTest.php`)**: Verifies Go and Rust single-flag CLI generation and exclusion of PHP/Octane/Horizon, draft revalidation when switching languages, beta opt-in/decline and tampered metadata rejection, `composer.json` CLI bin + `.github/workflows/compatibility.yml`, and on-demand boilerplate template updates with clean vs conflicting edits and empty repeat previews.

## Open external & interactive checks

- **External infrastructure (pending test VPS / R2 / alert endpoints)**: Live M6 multi-project VPS deployment & rollback on a remote host, live M7 external outage monitoring/alert delivery to real Slack/Telegram/Discord/webhook endpoints, and live M8 off-server R2 encrypted backup/restore runs require isolated test credentials and a test VPS.
- **Non-default M9/M10 live containers**: The 12-cell PHP runtime/database matrix (`frankenphp`, `mysql`, `mongodb`, `horizon`, `reverb`) and live Go/Rust container builds were verified through compatibility rules, templates, and fast acceptance checks; live Docker matrix runs for each non-default variant remain open.
- **Interactive client conversations**: Live cross-assistant chats in Codex, T3 Code with Codex, and T3 Code with Claude still await interactive execution after syncing `~/.agents/skills/laravel-starter` and `~/.claude/skills/laravel-starter`.
