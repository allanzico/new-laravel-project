# Install Laravel Starter 1.0.0

Laravel Starter is a model-agnostic [Agent Skills](https://agentskills.io/specification) package. Install one complete copy of the `laravel-starter` directory in each assistant or provider environment. Preserve executable permissions. No starter repository is needed in a new project.

| Client / Provider | User scope | Check from a new empty workspace |
| --- | --- | --- |
| Gemini CLI | `~/.agents/skills/laravel-starter` or `~/.gemini/skills/laravel-starter` | Run `gemini skills list` or invoke `$laravel-starter` in a fresh conversation. |
| T3 Code with Gemini (Antigravity) | `~/.gemini/config/skills/laravel-starter` or `~/.agents/skills/laravel-starter` | Select a Gemini model in a fresh thread and invoke `laravel-starter`. |
| Codex | `~/.agents/skills/laravel-starter` | Select `$laravel-starter` in a fresh conversation. |
| T3 Code with Codex | Same path for the selected Codex provider | Open a fresh thread and use the dollar picker. |
| T3 Code with Claude | `~/.claude/skills/laravel-starter` or the active Claude configuration directory's `skills/laravel-starter` | Select Claude in a fresh thread and use the dollar picker. |

Install on the machine that runs the provider. Refresh the client after installation. Keep one copy per provider and avoid overwriting locally modified skills. The package uses POSIX shell, curl and local Docker with Compose on macOS or Linux. PHP 8.1+ on the host is optional. Generation downloads the official Laravel installer, packages and images. Use a writable empty directory and allow the assistant to access Docker. TCP ports 80 and 443 bind to loopback only.

For each provider, record the client, version, provider, skill version and workspace. Check the five groups, ask for a different local hostname, then cancel. Confirm the directory remains empty. Repeat, approve and open the verified HTTPS and Mailpit links. Only a working conversation and local startup count as a full client pass.

The local Caddy root certificate is public. Readiness uses it explicitly. Ask before changing system trust. To stop a project while retaining data, the assistant can run `make down`. The shared proxy remains available for other projects.
