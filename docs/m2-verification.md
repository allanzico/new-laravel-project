# M2 verification · Laravel Starter 0.2.0

**All three application types passed on fresh, unedited projects.** The same skill offers Web, API or Combined under Stack and updates Features and Quality in the five-group review. Web is the default.

## Live Docker results

Each run copied the portable skill outside the repository, resolved the current stable Laravel release, created a project in an empty folder and started it through local Caddy over HTTPS. The tested release was Laravel 13.49.0. New reviews still resolve the latest stable version.

| Generated app | Pest | Quality | Integration and scheduler | Playwright | HTTPS API |
| --- | --- | --- | --- | --- | --- |
| Web | 46 passed, 182 assertions | Passed | Passed | Passed | — |
| API only | 6 passed, 27 assertions | Passed | Passed | — | Passed |
| Combined | 49 passed, 199 assertions | Passed | Passed | Passed | Passed |

- **Quality** included Pint and Larastan at level 8 for every app. Web and combined also passed TypeScript checks. The API-only project omitted the frontend manifest, JavaScript sources and Node dependencies.
- **Web** used Playwright with local Chrome on macOS. A guest accepted an invitation captured in Mailpit, chose a password, signed in at 1280 and 390 pixels and received HTTP 403 for the admin area. Pest covered expired, revoked and reused invitations, disabled registration and Fortify MFA for privileged access. In a separate disposable app, `app:create-admin` created one pending administrator invitation and Mailpit received one message linking to that app’s HTTPS address.
- **API** rejected anonymous access, issued a scoped Sanctum token, returned the correct profile, denied an out-of-scope file request, revoked the token and rejected its reuse. Scramble exposed the versioned profile route in its OpenAPI document. The combined app uses one account model for both interfaces.
- **Background work** used PostgreSQL for queues, cache and locks with one worker and one scheduler. A committed transaction delivered one inbox item and one captured email. A rolled-back transaction delivered neither. The scheduled heartbeat ran and the scheduler reported its status. The stack ran without Redis.
- **Storage** used the shared file service and a private SeaweedFS bucket per project. The owner uploaded, downloaded and deleted a file. A second account could not read it. Local startup and test checks guard against accidentally using a hosted bucket.

**Dependency warning** — npm reported deprecated `yuku-parser` and `yuku-core` packages at 0.19.0 through Vite. Both frontend builds passed. The starter keeps the dependency versions selected by the official React starter kit. Recheck these warnings when updating Vite.

## Reproduce the checks

From the starter repository, run `make acceptance MILESTONE=M2` for the fast suite and `make live MILESTONE=M2` for the three Docker projects. Append `TYPE=web`, `TYPE=api` or `TYPE=combined` to the live command for a single project. The fast suite passed 12 checks. It lists the three live checks separately. The table records the results of running each live check.

The [live test](../tests/acceptance/m2.sh) runs `make quality`, `make test`, `make test-integration`, `make schedule-run` and `make schedule-status` in each project. Browser apps add `make test-browser` and API apps add `make test-api`. The browser test accepts the local certificate for its own session. The HTTPS readiness and API checks verify the local Caddy CA independently. System trust was unchanged.

The [two-project regression test](../tests/acceptance/live.sh) also passed with `make live MILESTONE=M1` against 0.2.0. Two web apps shared Caddy. Session cookies, databases, credentials and worker reloads stayed isolated. A duplicate hostname was rejected without changing the existing route or creating volumes. The first generated project matched all 47 managed file digests before the test added its temporary route. The test contexts used disposable data.

## Provider coverage and limits

The skill validator passed. `make discovery` found the package in isolated Codex CLI 0.180.0 and Claude Code 2.1.168 profiles. Both user installations matched the repository package. Each installed launcher returned all three app reviews from an empty workspace, kept the five groups and left the workspace empty.

The [M1 client report](m1-verification.md) tracks live conversations separately. The T3 Code run with Claude still needs provider authentication. M2 used the installed launchers directly. Live R2, production deployment and the Docker fallback for Playwright were outside this verification run.
