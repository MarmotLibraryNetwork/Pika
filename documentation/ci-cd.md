# Pika CI/CD and release process

How Pika code gets from a ticket to the production servers: branch names, the
release steps, what CI checks, how deploys reach the servers, and the one-time
setup on GitHub and on each server.

## At a glance

```text
 D-1234-fix-holds ──PR──▶ 2026.06.0 ──PR──▶ main ──tag v2026.06.0──▶ production
   (ticket branch)        (release branch)            (approval, canary first)
                               │
                               └─ every push ──▶ 4 test servers
```

| Server | Test | Production |
|---|---|---|
| marmot | marmot.test | marmot.production |
| flatirons | flatirons.test | flatirons.production |
| lion | lion.test | lion.production |
| wcpl | wcpl.test | wcpl.production |

## Branches

| Branch | What it is | Created from | Merges into |
|---|---|---|---|
| `main` | What is in production. It always matches the newest `v*` tag. Changed only by merging a release or hotfix branch through a pull request. | | |
| `YYYY.MM.P`, e.g. `2026.06.0` | A release in progress. `P` is the patch number: `0` for the monthly release, then `1`, `2`, … for patches. No leading zeros (`2026.06.1`, not `2026.06.01`). | `main` | `main`, by PR |
| `D-1234-short-description` | One YouTrack ticket. | The release branch it will ship in | That release branch, by PR |
| `feature/<name>` | Long-running work that spans releases (replaces names like `2026.02.0-Islandora2`). | A release branch | A release branch, by PR |

Commit messages start with the ticket ID when there is one
(`D-5498 add innreach message to checkouts page`), and stylesheet changes are
committed in pairs: `SASS - …` for the SCSS, then `CSS - …` for the compiled
CSS.

## Release process

1. **Open the release branch** from main and make it the test branch:

   ```bash
   git switch main && git pull
   git switch -c 2026.06.0 && git push -u origin 2026.06.0
   ```

   Then set the repository variable `ACTIVE_RELEASE_BRANCH` to `2026.06.0`
   (Settings → Secrets and variables → Actions → Variables).

2. **Work on ticket branches** cut from the release branch, and merge them back
   by pull request. CI must pass before a PR can merge.

3. **Every push to the release branch deploys to the four test servers.**
   Staff test there.

4. **Merge to main.** Open a PR from `2026.06.0` into `main`. It needs passing
   CI and one approving review.

5. **Tag the release** on the merge commit, from main:

   ```bash
   git switch main && git pull
   git tag -a v2026.06.0 -m "Pika 2026.06.0"
   git push origin v2026.06.0
   ```

   The tag starts the production deploy. It waits for a release approver,
   deploys the canary server and smoke-tests it, then deploys the other three
   in parallel.

6. **Merge main forward** into the next release branch so it carries
   everything that shipped.

7. **Publish release notes.** Create a GitHub Release from the tag; "Generate
   release notes" lists the merged pull requests.

### Hotfixes

A fix that can't wait for the next release:

1. Branch the next patch number from main: `git switch -c 2026.06.1 main`.
2. Fix it on a ticket branch and PR it into `2026.06.1`. To try it on the test
   servers, set `ACTIVE_RELEASE_BRANCH` to `2026.06.1` for the moment, or run
   the Deploy workflow by hand (below).
3. PR `2026.06.1` into main, tag `v2026.06.1`, and approve the deploy.
4. Merge main into the open release branch.

### Manual deploys and rollback

Actions → Deploy → Run workflow. Pick the branch or tag in "Use workflow
from", and the target environment.

- **Test:** any branch or tag.
- **Production:** only a release tag that is on main. The same approval
  applies.
- **Rollback:** run the workflow on production from the previous good tag.

A deploy that fails its smoke test rolls itself back (see below), so a manual
rollback is for problems found later.

## What CI checks

CI runs on every pull request and on every push to main and the release
branches, on GitHub-hosted runners. Pull request code never runs on a Pika
server.

| Check | What it catches | Fix |
|---|---|---|
| PHP syntax lint | Parse errors in `vufind/web` | |
| PHPStan (level 1) | Undefined methods, classes, variables and signature mismatches. Existing findings are listed in `phpstan-baseline.neon`; only new ones fail. | Fix the code. If you fix a baselined finding, regenerate the baseline: `phpstan analyse --generate-baseline` |
| Template compile | Smarty templates that use an unregistered modifier, function or plugin. In production these show up only as blank or broken pages. | Register the plugin in `UInterface::registerPikaPlugins()` (`sys/Interface.php`). Run locally: `php vufind/web/compileTemplates.php [theme]` |
| `composer validate` and `composer audit` | Broken `composer.json`; PHP packages with known vulnerabilities | Update the package |
| CSS build is up to date | SCSS changed without the compiled CSS, or the reverse | `npm run build`, commit the CSS |
| `npm audit` | Vulnerable build tools (high and above) | `npm update` |
| Java sources compile | Java source in a component's `src/` that no longer compiles. Also warns when `src/` changed but the committed jar did not. | Fix the code; rebuild and commit the jar |
| ShellCheck | Bugs in `vufind/bash` and `.github/scripts` | |
| Secret scan (gitleaks) | Passwords, tokens and keys in the commits being added. `config.pwd.ini` contents must never be committed to this public repository. | Remove the secret from the branch history and **rotate it** |
| Dependency review (PRs) | A pull request that adds a dependency with a known high-severity vulnerability | |
| Workflow lint (zizmor) | Unsafe patterns in the GitHub Actions workflows | |

The separate **Security scan** workflow (`security.yml`) runs Semgrep's PHP
rules (SQL injection, XSS, unsafe `unserialize`) on pushes, PRs and weekly.
Results appear under Security → Code scanning. For now it reports without
failing; once the existing findings are triaged, set `SEMGREP_BLOCKING` to
`"true"` in the workflow and make it a required check.

## How deploys reach the servers

Each of the eight servers runs a GitHub Actions **self-hosted runner** as the
`pika-deploy` user. The runner connects out to GitHub and picks up the jobs
labelled for its server. There is no inbound SSH and no server keys stored in
GitHub.

`.github/workflows/deploy.yml` decides what to deploy where. Each server's job
runs `.github/scripts/deploy.sh <server> <ref>` on that server:

1. **Preflight.** Nothing changes if any check fails:
   - the Pika and PikaSettings checkouts have no local edits
   - enough free disk space (2 GB by default)
   - Solr and MariaDB respond
   - for production, the ref is a release tag on main
2. **Record** the current commit in `/var/lib/pika-deploy/<server>/previous`.
3. **Check out** the ref. Release branches fast-forward only; tags are checked
   out detached. Servers no longer merge with `-X theirs`: local edits stop
   the deploy instead of being overwritten silently.
4. **Update PikaSettings** from its `ubuntu` branch (fast-forward only).
5. **`composer install --no-dev`**, then copy the patched PEAR `DB` files into
   the vendor directory.
6. **Database updates** (`runDatabaseUpdates.php`). On production, when any
   update is pending, the database is backed up first to
   `/data/pika/<server>/backups/predeploy-<tag>-<time>.sql.gz`. The last three
   backups are kept.
7. **Clear Smarty**, gracefully reload Apache, flush memcache.
8. **Reports**: Java jars that changed (the processes that use them need a
   restart), and differences between the installed crontab and
   `crontab_settings.txt`.
9. **Smoke test**:
   - pages: home, search results, a record page, an autosuggest AJAX call, plus
     any paths in the `SMOKE_EXTRA_PATHS` variable
   - every page must return 200, and full pages must render to the footer
   - no new PHP fatal errors in the Apache error log
10. **Automatic rollback.** If any step after the checkout fails, the code goes
    back to the recorded commit: composer, Smarty and Apache are reset to
    match. **Database updates are not rolled back.**

The deployed ref and commit are written to `/usr/local/pika/DEPLOYED_VERSION`.
That file is outside the web root, so the version isn't public. Each deploy
also shows under the repository's Environments, with a link to the site.

### Rules this places on code changes

- **Database changes must work with the previous release's code** for one
  release, because a rollback restores the old code but keeps the new schema.
  Add columns and tables in one release; drop or rename them in a later one.
- An update marked "RUN THIS STEP BY ITSELF", or one that must not run
  unattended, should be run from Admin → DB Maintenance before tagging, so the
  automated run finds it already done.
- Rebuild and commit a Java component's jar when its `src/` changes; servers
  run the committed jar.

## One-time setup

### GitHub repository settings

**Variables** (Settings → Secrets and variables → Actions → Variables):

| Variable | Value |
|---|---|
| `ACTIVE_RELEASE_BRANCH` | The release branch that deploys to test, e.g. `2026.06.0` |
| `TEST_INSTANCES` | `["marmot","flatirons","lion","wcpl"]` |
| `PRODUCTION_INSTANCES` | `["marmot","flatirons","lion","wcpl"]` |
| `PRODUCTION_CANARY` | The production server deployed first, e.g. `marmot` |
| `SMOKE_EXTRA_PATHS` | Optional. Extra paths to smoke-test, space-separated (e.g. an Archive2 object page) |

**Environments** (Settings → Environments):

| Environment | Settings |
|---|---|
| `test` | Deployment branches: `20*.*.*` |
| `production-approval` | **Required reviewers**: the release approvers. Deployment tags: `v*` |
| `production` | No reviewers (the approval above gates it). Deployment tags: `v*` |

**Rulesets** (Settings → Rules → Rulesets):

| Ruleset | Targets | Rules |
|---|---|---|
| main | `main` | Require a pull request with 1 approval; require status checks: the CI jobs; block force pushes and deletion |
| Release branches | `20*.*.*` | Require status checks: the CI jobs; block force pushes |
| Release tags | tags `v*` | Restrict creation to release managers; block updates and deletion |

**Actions and security** (Settings → Actions → General, and Code security):

- Workflow permissions: **read repository contents** (the default token is
  read-only; workflows ask for more per job).
- Fork pull request workflows: **require approval for all outside
  collaborators**.
- Turn on secret scanning with **push protection**, Dependabot alerts and
  Dependabot security updates.
- Organization: require two-factor authentication.

### On each server

Run `bash/pika-server-setup/pika-runner-install.sh <test|production> <instance>`
from PikaSettings as root, with a runner registration token from Settings →
Actions → Runners → New self-hosted runner. It:

- creates the `pika-deploy` user (in the `adm` and `www-data` groups)
- gives it the Pika, PikaSettings and Composer vendor checkouts (it asks first)
- installs a sudoers file that allows only:
  - an Apache reload
  - the `pika-clear-smarty` helper
  - reading root's crontab
- on production, creates `/etc/pika-deploy/<server>.my.cnf` with a MariaDB
  account for the pre-update backup
- downloads the runner, verifies its checksum, and registers it with labels
  `pika,<environment>,<instance>`

The script registers the runner on the repository. With a GitHub Team or
Enterprise plan, register it on the organization instead, in a runner group
limited to this repository and to `deploy.yml`. That way no other workflow can
run on a server.

Install the four test runners first and try a test deploy. Then install the
production runners and run the first production deploy on the canary only.

### Keeping it secure

- **Self-hosted runners run only trusted code.** Deploy jobs start only on
  pushes to release branches and tags (which rulesets protect) or by a
  maintainer's manual run, never on pull requests.
- The `pika-deploy` user is not root; its sudo access is the short list above.
- Workflows pin each action to a commit SHA; Dependabot proposes updates.
- Keep the servers patched (unattended-upgrades) and the runner current. The
  runner updates itself unless that's turned off.

## Files

| File | Purpose |
|---|---|
| `.github/workflows/ci.yml` | Checks on PRs and pushes; also the gate inside deploy.yml |
| `.github/workflows/deploy.yml` | Chooses the target and runs test and production deploys |
| `.github/workflows/security.yml` | Semgrep PHP security scan to code scanning |
| `.github/scripts/deploy.sh` | The deploy procedure on each server |
| `.github/scripts/java-compile-check.sh` | Compiles each Java component's source |
| `.github/dependabot.yml` | Action updates; Composer and npm security updates |
| `phpstan.neon`, `phpstan-baseline.neon`, `phpstan-bootstrap.php` | PHPStan configuration and accepted legacy findings |
| `vufind/web/runDatabaseUpdates.php` | Runs pending DB Maintenance updates from the command line |
| `vufind/web/compileTemplates.php` | Compiles every Smarty template |
| PikaSettings `bash/pika-server-setup/pika-runner-install.sh` | Sets up the runner on a server |
