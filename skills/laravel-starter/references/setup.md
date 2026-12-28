# Install Laravel Starter 1.0.0

Laravel Starter is a model-agnostic [Agent Skills](https://agentskills.io/specification) package. Install one complete copy of the `laravel-starter` directory in each assistant or provider environment. Preserve executable permissions. No starter repository is needed in a new project.

## Global install from GitHub

Use `npx skills` and explicitly include `antigravity` alongside your other agents so `~/.gemini/config/skills/laravel-starter` is populated as well as `~/.agents/skills/` and `~/.claude/skills/`:

```sh
npx skills add allanzico/new-laravel-project -g -a antigravity codex claude-code gemini-cli
```

(`-a '*'` targets every supported agent.)

**Why Antigravity / T3 Code with Gemini needs `-a antigravity`:**
- Running `npx skills add ... -g` without `-a` reuses `lastSelectedAgents` in `~/.agents/.skill-lock.json`, which skips Antigravity if it was not selected previously.
- T3 Code's Antigravity (Gemini) provider isolates `GEMINI_HOME` (`~/.t3/userdata/providers/antigravity/<id>`) and configures `config/skills.json` to scan **`~/.gemini/config/skills/`**, not `~/.agents/skills/`.
- If you already installed to `~/.agents/skills/laravel-starter`, re-run with `-a antigravity` or symlink it:

```sh
mkdir -p ~/.gemini/config/skills && ln -sfn ~/.agents/skills/laravel-starter ~/.gemini/config/skills/laravel-starter
```

- On a **self-hosted** machine or remote T3 Code environment, run the install as the **same OS user** (`$HOME`) that runs the T3 Code / provider process, and open a fresh thread so the provider reloads skills.

## Provider discovery paths

| Client / Provider | User scope | Check from a new empty workspace |
| --- | --- | --- |
| T3 Code with Gemini (Antigravity) | `~/.gemini/config/skills/laravel-starter` (global) or `.agents/skills/laravel-starter` (workspace) | Select a Gemini model in a fresh thread and invoke `laravel-starter`. |
| Gemini CLI | `~/.agents/skills/laravel-starter` or `~/.gemini/skills/laravel-starter` | Run `gemini skills list` or invoke `$laravel-starter` in a fresh conversation. |
| Codex | `~/.agents/skills/laravel-starter` | Select `$laravel-starter` in a fresh conversation. |
| T3 Code with Codex | Same path for the selected Codex provider | Open a fresh thread and use the dollar picker. |
| T3 Code with Claude | `~/.claude/skills/laravel-starter` or the active Claude configuration directory's `skills/laravel-starter` | Select Claude in a fresh thread and use the dollar picker. |

Install on the machine that runs the provider. Refresh the client or start a new thread after installation. Keep one copy per provider and avoid overwriting locally modified skills. The package uses POSIX shell, curl and local Docker with Compose on macOS or Linux. PHP 8.1+ on the host is optional. Generation downloads the official Laravel installer, packages and images. Use a writable empty directory and allow the assistant to access Docker. TCP ports 80 and 443 bind to loopback only.

For each provider, record the client, version, provider, skill version and workspace. Check the five groups, ask for a different local hostname, then cancel. Confirm the directory remains empty. Repeat, approve and open the verified HTTPS and Mailpit links. Only a working conversation and local startup count as a full client pass.

The local Caddy root certificate is public. Readiness uses it explicitly. Ask before changing system trust. To stop a project while retaining data, the assistant can run `make down`. The shared proxy remains available for other projects.
