"""Exercise provider discovery without submitting prompts or changing user profiles."""
import json
import os
from pathlib import Path
import shutil
import signal
import subprocess
import tempfile

signal.alarm(40)
source = Path(__file__).resolve().parents[2] / "skills/laravel-starter"
with tempfile.TemporaryDirectory(prefix="starter-codex-") as home:
    workspace = Path(home) / "inventory"
    workspace.mkdir()
    installed = Path(home) / ".agents/skills/laravel-starter"
    shutil.copytree(source, installed)
    config = Path(home) / ".codex"
    config.mkdir()
    env = {"PATH": os.environ["PATH"], "HOME": home, "CODEX_HOME": str(config)}
    with subprocess.Popen(["codex", "app-server"], cwd=workspace, env=env, text=True,
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE) as app:
        def request(method, params, number=None):
            data = {"method": method, "params": params}
            if number is not None:
                data["id"] = number
            print(json.dumps(data), file=app.stdin, flush=True)
            if number is not None:
                for line in app.stdout:
                    reply = json.loads(line)
                    if reply.get("id") == number:
                        if "error" in reply:
                            raise RuntimeError(reply["error"])
                        return reply["result"]
                raise RuntimeError("Codex exited before responding")

        try:
            request("initialize", {"clientInfo": {"name": "starter-test", "version": "0.1.0"}}, 1)
            request("initialized", {})
            result = request("skills/list", {"cwds": [str(workspace)], "forceReload": True}, 2)
            matches = [s for item in result["data"] for s in item["skills"] if s["name"] == "laravel-starter"]
            if len(matches) != 1 or not matches[0].get("enabled", True):
                raise RuntimeError("Expected one enabled user skill")
            match = matches[0]
            location = match.get("path") or match.get("pathToSkillMd")
            if not location or not Path(location).samefile(installed / "SKILL.md"):
                raise RuntimeError("Unexpected discovery path. Fields " + ", ".join(match))
            if list(workspace.iterdir()):
                raise RuntimeError("Discovery wrote to the workspace")
            version = subprocess.check_output(["codex", "--version"], env=env, text=True).strip()
            print(f"PASS {version} discovered laravel-starter in an empty workspace at user scope")
        finally:
            app.terminate()

    claude = Path(home) / ".claude"
    shutil.copytree(source, claude / "skills/laravel-starter")
    env.update(CLAUDE_CONFIG_DIR=str(claude), CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC="1", DISABLE_AUTOUPDATER="1")
    request = {"type": "control_request", "request_id": "m1", "request": {"subtype": "initialize"}}
    result = subprocess.run(
        ["claude", "--print", "--input-format", "stream-json", "--output-format", "stream-json",
         "--verbose", "--no-session-persistence"],
        input=json.dumps(request) + "\n", cwd=workspace, env=env, text=True, capture_output=True, timeout=15, check=True,
    )
    commands = [c.get("name") for line in result.stdout.splitlines()
                if (msg := json.loads(line)).get("type") == "control_response"
                for c in msg["response"].get("response", {}).get("commands", [])]
    if commands.count("laravel-starter") != 1 or list(workspace.iterdir()):
        raise RuntimeError("Claude did not discover exactly one Laravel Starter skill in the empty workspace")
    version = subprocess.check_output(["claude", "--version"], env=env, cwd=workspace, text=True).strip()
    print(f"PASS {version} discovered laravel-starter in an empty workspace at user scope")

    if shutil.which("gemini"):
        gemini_out = subprocess.run(
            ["gemini", "skills", "list"],
            cwd=workspace, env={"PATH": os.environ["PATH"], "HOME": home},
            text=True, capture_output=True, timeout=20, check=True,
        )
        if "laravel-starter [Enabled]" not in gemini_out.stdout or list(workspace.iterdir()):
            raise RuntimeError("Gemini CLI did not discover enabled laravel-starter in the empty workspace")
        gver = subprocess.check_output(["gemini", "--version"], env=env, cwd=workspace, text=True).strip()
        print(f"PASS gemini-cli {gver} discovered laravel-starter in an empty workspace at user scope")
