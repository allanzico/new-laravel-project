# M1 verification · Laravel Starter 0.1.0

**Status** — The local PHP path passed. The T3 Code conversation with Claude is pending authentication. Keep M1 open until that provider completes the conversation and startup test.

## Live clients

The same package was copied into the Codex and Claude user directories. Each check used a fresh workspace outside this repository on macOS with Docker Desktop. No project-specific installation was used.

| Client | Provider | Result |
| --- | --- | --- |
| Codex CLI 0.179.0 | Codex | Passed. The review showed five groups, a version, a destination and three actions. A hostname change retained the other choices. Cancel left the directory empty. A new approved request created and started the default app. |
| T3 Code 0.1.12 | Codex 0.179.0 | Passed. The personal skill appeared in the dollar picker. A plain-text edit changed the hostname. Cancel left the workspace empty. A new approved request launched the app with the custom hostname. |
| T3 Code 0.1.12 | Claude Code 2.1.168 | Personal skill appeared in the dollar picker. The live request failed at Claude authentication before the review. No project files were created. |

To finish the pending check, sign in to Claude Code in the provider environment and use a fresh T3 thread. Follow [the provider checks](../skills/laravel-starter/references/setup.md) including cancellation and an approved local start. A picker result alone cannot verify the chat workflow.

## Local checks

- The two chat-generated apps resolved Laravel 13.49.0, Octane 2.28.0 and the Flysystem S3 adapter 3.35.3. These are observed versions for this run. Each new review resolves Laravel again.
- Both apps served HTTP 200 on the homepage and health route through HTTPS, and HTTP 200 on the Mailpit interface. Both applied three migrations and passed both generated Laravel tests. HTTPS used Caddy's local CA. System trust stayed unchanged.
- The Docker-only review resolved the same release. A generated app ran `make dev` and `make reload` without host PHP or Composer on the path.
- `make acceptance MILESTONE=M1` passed eight checks. The four live checks are tracked separately. The skill validator and both provider discovery checks passed.
- `make live` started two independent apps behind one Caddy instance. It checked the configured local S3 disk, PostgreSQL, secure app links, Mailpit, a rejected hostname collision, protection from repeat creation and rejection of remote Docker contexts.
- The session check issued alternating requests from two cookie jars to a single Octane worker and checked database and worker identity. Reload changed only the selected app's worker. This verifies session separation. Authentication is scheduled for M2.

## Scope

All generator files are bundled in [the portable package](../skills/laravel-starter). The generator and runtime share a multi-stage Dockerfile. SeaweedFS provides S3-compatible local storage. Hosted R2, CI, deployment, full application defaults, additional runtimes and preset editing remain in later milestones.
