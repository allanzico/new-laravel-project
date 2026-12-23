# Laravel Starter handoff · v1.0.0

## Paste into a new coding assistant

> Continue testing or extending Laravel Starter from this workspace. Read HANDOFF.md, README.md, docs/m3-verification.md and docs/m4-m10-verification.md. Milestones 1–10 are implemented and verified across 35 fast acceptance checks (`make acceptance MILESTONE=M10`), `make discovery`, and live Docker suites (`make live MILESTONE=M1` through `M5`). Interactive client conversations, remote VPS/R2 runs (M6–M8), and live Docker runs for non-default M9/M10 stacks remain open for live environment testing.

## Where work stopped

**M1–M10 implementation and fast acceptance (`35 passed, 0 failed`), `make discovery`, and live Docker suites through M5 (`make live MILESTONE=M1..M5`) passed. User-scope copies under `~/.agents/skills/laravel-starter` and `~/.claude/skills/laravel-starter` are synced at `1.0.0`.** Remote VPS/R2 tests (M6–M8), non-default live container matrix runs (M9/M10), and interactive client sessions in Codex / T3 Code with Claude & Codex remain pending live execution. The product is a reusable assistant skill for starting and revisiting Laravel projects in Codex and T3 Code with Codex or Claude. A user opens a fresh workspace and says `$laravel-starter new Laravel project`. The assistant runs the underlying tools. No custom IDE or chat controls are required.

The original checkout is on `codex/laravel-starter-m1` with **no commits**. Its source, documentation and tests are untracked. Use the existing working directory or the accompanying source ZIP. A clone alone cannot recover this work. The ZIP omits Git metadata, installed provider profiles, credentials and Docker data. Extract it into an empty folder. Keep the original until the copy is verified.

## What to preserve

- One review with the target, exact latest stable Laravel release and five groups in order — **Stack, Features, Quality, Deploy, Operations**. Offer **Create & run**, **Customize** and **Cancel**. Open only the requested group. Do not walk through the entire decision catalogue.
- Web is the default. API-only omits the browser stack. Combined shares one user model and adds both interfaces. A change to project type updates Features and Quality. Keep unsupported choices explicit and preserve unrelated answers.
- Every project uses PHP, Octane with Swoole, PostgreSQL, Docker Compose and shared local Caddy HTTPS. PostgreSQL handles cache, locks, queues and web sessions. One worker and one scheduler run per project. Mailpit captures mail. Private files use local SeaweedFS with separate R2 configuration ready.
- Web includes React, Inertia, Tailwind, shadcn/ui, Fortify, invitation-only sign-up, a first-admin command, privileged MFA and audit history. API includes scoped Sanctum tokens, URL versioning, Resources, throttling and Scramble.
- Review and cancellation leave the destination untouched. Local creation requires no cloud credentials. Resolve the latest stable release for each new project and preserve existing project versions. Never overwrite an existing application with the new-project generator.

## Where the code lives

| File or directory | Purpose |
| --- | --- |
| [README.md](README.md) | Supported behavior, examples and test commands |
| [Milestone checklist](docs/superpowers/plans/2026-12-22-laravel-starter.md#m3-presets-and-changes) | M3 scope and demo. [PLAN.md](PLAN.md) contains the broader decisions, including Setup presets, Setup drafts and Editing an existing project. |
| [SKILL.md](skills/laravel-starter/SKILL.md) and [setup](skills/laravel-starter/references/setup.md) | Portable conversation and provider installation |
| [scripts/launch](skills/laravel-starter/scripts/launch) and [plan.php](skills/laravel-starter/scripts/plan.php) | Entry points. The existing launcher checks for an empty target before planning creation. Add separate handling for existing-project inspection and changes. |
| [Project code](skills/laravel-starter/scripts/src/Project/) | ResolveProject handles review and approval. GenerateProject writes the local environment and seals managed file hashes. |
| [Schema](skills/laravel-starter/assets/schema/boilerplate.schema.json) and [templates](skills/laravel-starter/assets/templates/) | Versioned non-secret project record plus common, PHP, web, API and API-only layers |
| [Acceptance tests](tests/acceptance/) and [Makefile](Makefile) | Repository checks. The Makefile currently recognizes M1 and M2. Add M3 support and StarterFlowTest.php. |

Keep runtime code inside `skills/laravel-starter/` so an installed copy works away from this checkout. Some paths in the original plan are conceptual. `bin/starter` delegates to the packaged launcher. Edit the repository copy first.

## M3 completion criteria

1. **Presets.** Implement named local presets. Explicit answers override the selected preset, then compatible defaults fill gaps. Show overrides. Cover changing a web preset to API only, omitted UI questions and no inherited credentials.
2. **Drafts and resume.** Default to saving confirmed non-secret choices privately outside the project. Support manual and disabled saving. Revalidate compatibility and release status on resume. Preserve keys, completed steps and developer edits. Test a failed image pull and an uncertain migration. Never automatically repeat a migration whose outcome is unknown.
3. **Inspect and change.** “Show my setup” reads `boilerplate.json` and compares its managed hashes with current files. “Add an API” previews dependencies, files, migrations, service changes and restarts on an edited web app. Cancellation leaves no diff. Apply an approved change on a review branch in the generated app. Preserve screens, sign-in, data and local edits. Update the record only after verification. Repeating the request should produce an empty preview. Route database and language changes to migration planning.
4. **Switch assistants.** Create Inventory in T3 Code with Claude and open it in a clean Codex session, then reverse direction. Demonstrate “Show my setup”, “Add an API” and “What changed?” using the project record alone. An installed skill should work without old chat history, presets or the starter checkout.

**Implementation detail** — The v0.2.0 record contains file hashes. A hash can detect changed content but cannot reconstruct the original text for a merge. Plan for a trustworthy baseline or an explicit conflict before applying changes to edited files. Preserve support for existing v0.2.0 projects.

## Verification baseline

The [M2 report](docs/m2-verification.md) records 12 fast checks and 101 Pest tests across fresh web (46), API (6) and combined (49) projects on Laravel 13.49.0. Quality, queue rollback, private storage, scheduler, HTTPS API, Playwright and shared Caddy isolation checks passed. The temporary projects were removed.

Run these maintainer checks from the repository root as appropriate. Live tests require a local Docker engine with Compose, network access and available loopback ports 80 and 443 or the starter proxy.

```sh
make acceptance MILESTONE=M2
make discovery
make live MILESTONE=M2
make live MILESTONE=M1
```

**Open checks** — On the original machine, v0.2.0 was installed under both `~/.agents/skills/laravel-starter` and `~/.claude/skills/laravel-starter`. Both installed launchers passed all three reviews. The [M1 report](docs/m1-verification.md) records successful live conversations in Codex and T3 Code with Codex. T3 Code with Claude still needs authentication for a live test. Discovery alone does not establish a successful conversation. M2 used local Chrome for Playwright. The Docker browser fallback and live R2 were unverified. Vite pulled deprecated yuku-parser and yuku-core dependencies. Builds passed.

GitHub Actions, Trivy, blue-green releases, production infrastructure, backups, monitoring and alternative runtimes remain in later milestones. No production deployment has been requested.
