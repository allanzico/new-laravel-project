# M3 verification · Laravel Starter 0.3.0

**Presets, private drafts, safe recovery, project inspection and “Add an API” passed in fast acceptance and live Docker checks.** Existing v0.2.0 `boilerplate.json` records remain supported alongside v0.3.0 projects carrying `.starter/baseline.json` and change history.

## Fast acceptance results

`make acceptance MILESTONE=M3` passed **18 checks** (0 failed, 4 separate live/client skips) using `tests/acceptance/StarterFlowTest.php` alongside all M1 and M2 checks:

- **Presets.** Saved a local `usual` preset (`type: web`) while stripping identities and secrets, resolved `"Use my usual stack, but make this API only"`, verified `Stack`, `Features` and `Quality` updated together without UI or Playwright settings, confirmed independent `.env` keys across projects, rejected `team/...` presets cleanly without local fallback, and verified `preset delete` leaves generated projects untouched.
- **Drafts and recovery.** Verified `auto`, `manual` and `never` draft-saving modes outside the project directory with secrets and beta consent stripped. Verified safe temporary `image_pull` retries (up to 2 retries under `retry` mode, 1 attempt under `stop` mode) and secret redaction in diagnostics. Verified an uncertain `migrate` failure stops immediately with zero automatic retries, blocks `resume` until explicit inspection and `clearUncertain`, and preserves `.env` keys and developer edits.
- **Inspect and “Add an API”.** Verified `"Show my setup"` (`ChangePlan::inspect`) reports the five decisions and detects modified/missing managed files without mutating `boilerplate.json`. On a Git-backed edited web app (`routes/web.php`, `dashboard.tsx`, and a custom method added to `app/Models/User.php`), previewed `"Add an API"`, confirmed cancellation leaves zero diff, verified failed verification does not update `boilerplate.json`, applied on review branch `starter/add-api` with 3-way structural merge preserving `User.php` edits, updated `boilerplate.json` only after verification, confirmed repeating `"Add an API"` returns `has_changes: false`, and routed `database` / `language` changes to `migration_plan`.
- **v0.2.0 compatibility & portability.** Verified a v0.2.0 project (without `.starter/baseline.json`) previews cleanly when `User.php` is unedited and surfaces an explicit conflict when `User.php` has local edits without a baseline. Verified an isolated copy of `skills/laravel-starter` outside the repo inspects and previews a project with an empty `STARTER_STATE_DIR`.

## Live Docker results

`make live MILESTONE=M3` ([tests/acceptance/m3.sh](../tests/acceptance/m3.sh)) copied `skills/laravel-starter` outside the repository and ran two disposable Docker projects:

1. **Preset-driven API-only project.** Saved `usual` (`type: web`), ran `review` with `{"preset":"usual","type":"api"}`, created and started the app, verified `package.json` and `resources/js` were omitted, and passed `make quality`, `make test` (6 Pest tests, 27 assertions) and `make test-api` over HTTPS.
2. **Edited web app -> “Add an API” in an isolated assistant state.** Created a web project, initialized Git, committed local edits to `routes/web.php` and `app/Models/User.php`, inspected and previewed with a clean `STARTER_STATE_DIR` (confirming clean `git status` before approval), and ran `change-apply`. The launcher checked out `starter/add-api`, installed `laravel/sanctum` and `dedoc/scramble`, formatted with Pint, migrated `2026_01_01_000003_create_api_tokens`, reloaded Octane/worker/scheduler, and passed `make quality`, `make test` (49 Pest tests, 199 assertions), `make test-integration`, `make test-api` and `make test-browser` (1 Playwright test) before updating `boilerplate.json`. Repeating `change-preview` returned `has_changes: false`, and `what-changed` reported the `add-api` history entry. All temporary containers, volumes and images were removed.

## Provider coverage and open checks

- `make discovery` passed for `codex-cli 0.180.0` and `2.1.168 (Claude Code)` in isolated user-scope profiles.
- **Pending interactive client checks.** Live cross-assistant conversations in **T3 Code with Claude** and **Codex** (creating Inventory in one client, opening in a clean session of the other for “Show my setup”, “Add an API” and “What changed?”) remain pending interactive execution in those clients. Note also that the user-scope copies in `~/.agents/skills/laravel-starter` and `~/.claude/skills/laravel-starter` still hold v0.2.0 until refreshed from `skills/laravel-starter/`.
