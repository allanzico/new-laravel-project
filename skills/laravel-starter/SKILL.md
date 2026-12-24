---
name: laravel-starter
description: Start a new Laravel project from chat in an empty workspace or a new project subdirectory, reuse local presets and drafts, inspect an existing project's boilerplate.json, apply feature changes on a review branch, and run local security scans, previews and release rehearsals. Use for Laravel Starter, new Laravel project, Show my setup, What changed, or modifying an existing starter project.
metadata:
  version: "1.0.0"
---

# Laravel Starter

Work in the user's current workspace. Use ordinary conversation in every client. Run the tools yourself. Resolve `scripts/launch` relative to this `SKILL.md`, even from a different working directory, without requiring chat history, local presets or a source checkout. See [setup](references/setup.md) for provider installation and diagnostics.

## Inspect or change an existing project

If the workspace already contains `boilerplate.json`, **never** run `create` or overwrite the application.

1. **“Show my setup” / “What changed?”** — Run:

   ```sh
   "$skill/scripts/launch" inspect "$PWD"
   ```

   Present the framework release, template version, the five decisions (`Stack`, `Features`, `Quality`, `Deploy`, `Operations`), any recorded `history`, and any `modified` or `missing` managed files compared against `boilerplate.json`. Never modify files during inspection.

2. **Preview a change** (such as **“Add an API”**) — Run:

   ```sh
   "$skill/scripts/launch" change-preview "$PWD" '{"feature":"api"}'
   ```

   Show affected groups, dependencies, new/updated/merged files, preserved local edits, migrations, service impacts, restarts and any conflicts. If `has_changes` is `false`, tell the user the setup already matches and make no edits. If `requires_migration_plan` is `true` (for database or language changes), present the migration and rollback plan and do **not** apply in place. Cancellation leaves zero diff.

3. **Apply an approved change** — Only after user approval, run:

   ```sh
   "$skill/scripts/launch" change-apply "$PWD" "$request" "$approval"
   ```

   Changes apply on a git review branch when in a Git repository, preserve existing screens, sign-in, data and local edits, run verification checks (`make quality`, `make test`, `make test-integration`, `make test-api`, `make test-browser`), and update `boilerplate.json` only after verification succeeds.

## Start a new project (Review)

1. Choose the target directory and lowercase project slug:
   - If `$PWD` is empty (and has no `boilerplate.json`), target `"$PWD"` and infer the slug from the folder name or explicit request.
   - If `$PWD` is non-empty (such as a parent projects folder or home directory) and has no `boilerplate.json`:
     - When the user provides a project name or description (for example `movie script-generator` → `movie-script-generator`), infer a lowercase slug and target the new subdirectory `"$PWD/<slug>"` directly (the launcher creates it on `create`, just like `laravel new <slug>`). Do **not** stop to ask for confirmation before creating a new subdirectory inside a parent or home workspace.
     - Only ask for a project name or target if no name can be inferred from the request, or ask for a fresh folder name if `"$PWD/<slug>"` already exists and is non-empty without `boilerplate.json`. If `"$PWD/<slug>"` already has `boilerplate.json`, inspect or update that project instead of overwriting it. Never delete or overwrite existing files.
   - Preserve the exact target and every explicit choice. Default `type` to `web` unless the user specifies `api` or `combined` (do not pause to ask for `type` before running the review).
2. Run the launcher with the chosen target directory and a JSON object of non-secret choices (including `"preset":"..."` when the user asks for a named local preset such as `"usual"`):

   ```sh
   "$skill/scripts/launch" review "$target" '{"name":"inventory"}'
   ```

   (`$target` is `"$PWD"` when already inside an empty project directory, or `"$PWD/<slug>"` when starting from a non-empty parent or home directory.)

   Explicit answers override preset choices, and compatible defaults fill gaps. When a preset is applied, show what came from the preset, what was overridden and which UI settings were skipped (for example when switching a web preset to `type: "api"`). Never inherit another project's identity or secrets.

3. Give **one** short review with the target, exact Laravel release and exactly five numbered rows in order (**Stack**, **Features**, **Quality**, **Deploy**, **Operations**). Clearly distinguish local capabilities from planned ones in each row. End with **Create & run** · **Customize** · **Cancel**. Keep the approval value internal. Native controls are optional. A plain reply always works.

## Handle the reply

- **Cancel** or stop ends the request immediately. Review, customization and cancellation must leave the target untouched.
- **Customize** alone offers the five group names. A name or number opens just that group. Explain the recommendation briefly. Merge edits into the previous JSON, run review again, show the change and retain the other rows.
- Stack accepts `name`, `host`, `language=php`, `server=swoole`, `database=pgsql`, `type` (`web`, `api`, `combined`), and optional `preset`, `draft_mode` (`auto`, `manual`, `never`), `recovery_mode` (`retry`, `stop`). Changing `type` refreshes Features and Quality. Never ask an API-only project about browser UI or offer its first administrator flow.
- Other runtime and database choices, shared team presets, Reverb, deployment, CI and monitoring remain planned. Explain the gap and pause for unsupported requests. Never silently substitute defaults or claim planned features are installed.
- **Create & run** or an unambiguous equivalent approves the reviewed local plan.

## Presets, drafts and recovery

- **Local presets**: Manage non-secret presets with `"$skill/scripts/launch" preset list|show|save|delete`.
- **Private drafts**: By default (`draft_mode=auto`), non-secret choices are saved privately outside the project. Support `"$skill/scripts/launch" drafts`, `draft-save`, `resume`, `discard`, `restart` and `resume-apply`.
- **Safe recovery**: Safe temporary failures (such as a failed image pull) retry up to twice under `recovery_mode=retry`. Never automatically repeat a migration whose outcome is unknown (`uncertain_steps`); instruct the user to inspect `php artisan migrate:status` and run `clear-uncertain` only after confirmation. Preserve `.env` keys and developer edits on resume.

## Create and verify

Run the following with the exact request, directory and approval returned by the latest authorized review:

```sh
"$skill/scripts/launch" create "$target" "$request" "$approval"
```

If generation completed but startup failed, inspect the issue, preserve `.env` and local edits, and resume via `"$skill/scripts/launch" resume-apply "$target"` rather than regenerating over the project.

Return the HTTPS and Mailpit links only after the launcher reports successful readiness. Ask separately before any trust change. For web or combined projects, offer “Invite my first administrator” (`php artisan app:create-admin --email="$email"`). For API-only projects, point to `app:create-api-user` and `/docs/api`.

## Security, preview and release rehearsal

Inside a generated project, the assistant can also run:

- `make security` — builds the Alpine release image (`docker/release.Dockerfile`), runs Trivy filesystem and image scans, checks `composer.lock` framework parity and compiled assets for secrets, and writes `.starter/release.json`.
- `make preview` / `make preview RELEASE=<commit>` (`make preview-down` to stop) — starts an isolated production-style preview on `https://<name>-preview.localhost` without disturbing `make dev`.
- `make test-deployment` / `make test-rollback` (or `sh scripts/release/rehearse.sh all`) — exercises a zero-downtime blue-green switch and rollback behind Caddy and binds the passing result to `.starter/release.json`.
- `make env-check` / `make env-diff` / `make env-backup` / `make env-restore` — validates and manages encrypted `.env` recovery copies.

Hosted server provisioning, external R2 buckets, external alerting providers, and non-default language/runtime matrices remain gated on isolated credentials or target hosts; never report a hosted deployment or external integration as live-verified without running against that target.
