#!/usr/bin/env bash
#
# Non-interactive deployment of Pika to the server this script runs on.
# CI/CD equivalent of settings/bash/code_deploy.sh. It runs on each Pika server
# through that server's self-hosted GitHub Actions runner (see deploy.yml and
# documentation/ci-cd.md).
#
# Usage: deploy.sh <PikaServer> <ref>
#   eg:  deploy.sh marmot.test 2026.05.0
#   eg:  deploy.sh marmot.production v2026.05.0
#
# Steps:
#    1. Preflight: nothing is changed if any check fails
#    2. Record the current commit for rollback
#    3. Check out the ref (branches fast-forward only; tags detached)
#    4. Update the PikaSettings repository (fast-forward only)
#    5. Composer packages
#    6. Database updates (production: after a backup)
#    7. Clear Smarty, reload Apache, flush memcache
#    8. Report: changed Java jars, crontab drift
#    9. Smoke test; on failure, roll the code back to the recorded commit
#
# Optional environment:
#   SMOKE_EXTRA_PATHS   space-separated extra paths to smoke test, e.g. an Archive2 object
#   MIN_FREE_MB         minimum free disk space, default 2048
#   DEPLOY_STATE_DIR    default /var/lib/pika-deploy
#   SETTINGS_BRANCH     PikaSettings branch, default ubuntu
#
set -euo pipefail

PIKA_SERVER="${1:?Usage: deploy.sh <PikaServer> <ref>   eg: deploy.sh marmot.test 2026.05.0}"
REF="${2:?Usage: deploy.sh <PikaServer> <ref>   eg: deploy.sh marmot.test 2026.05.0}"

PIKA_ROOT=/usr/local/pika
WEB_ROOT="$PIKA_ROOT/vufind/web"
SETTINGS_DIR=/usr/share/php/pika/settings
SETTINGS_BRANCH="${SETTINGS_BRANCH:-ubuntu}"
COMPOSER_VENDOR=/usr/share/composer/vendor
DEPLOY_STATE_DIR="${DEPLOY_STATE_DIR:-/var/lib/pika-deploy}/$PIKA_SERVER"
MIN_FREE_MB="${MIN_FREE_MB:-2048}"
APACHE_ERROR_LOG=/var/log/apache2/error.log
# Per-server MariaDB credentials for the pre-update backup (production only);
# see documentation/ci-cd.md. Keeps passwords out of this script and its logs.
BACKUP_MY_CNF="/etc/pika-deploy/$PIKA_SERVER.my.cnf"

ENVIRONMENT="${PIKA_SERVER##*.}"
SITE_CONF="$PIKA_ROOT/sites/$PIKA_SERVER/conf/config.ini"

step(){ echo ""; echo "==> $*"; }
fail(){ echo "::error::$*"; exit 1; }
summary(){ if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then echo "$*" >> "$GITHUB_STEP_SUMMARY"; fi; }

# Read one key from one section of an ini file (first match wins)
ini_value(){
	local file="$1" section="$2" key="$3"
	awk -F= -v section="[$section]" -v key="$key" '
		/^\[/ { in_section = ($0 == section) }
		in_section && $1 ~ "^[[:space:]]*" key "[[:space:]]*$" {
			value = substr($0, index($0, "=") + 1)
			gsub(/^[[:space:]"]+|[[:space:]"]+$/, "", value)
			sub(/[[:space:]]*;.*$/, "", value)
			print value; exit
		}' "$file" 2>/dev/null
}
site_setting(){
	# Same precedence as readConfig(): config.pwd.ini, then the site's config.ini, then sites/default
	local value file
	for file in "${SITE_CONF%.ini}.pwd.ini" "$SITE_CONF" "$PIKA_ROOT/sites/default/conf/config.ini"; do
		value=$(ini_value "$file" "$1" "$2")
		[ -n "$value" ] && break
	done
	echo "$value"
}

#--------------------------------------------------------------------------
step "Preflight checks for $REF on $PIKA_SERVER"
#--------------------------------------------------------------------------
case "$ENVIRONMENT" in
	test|production) ;;
	*) fail "Unknown environment '$ENVIRONMENT' in $PIKA_SERVER (expected <site>.test or <site>.production)";;
esac
[ -d "$PIKA_ROOT/.git" ]   || fail "Pika checkout not found: $PIKA_ROOT"
[ -d "$SETTINGS_DIR/.git" ] || fail "PikaSettings checkout not found: $SETTINGS_DIR"
[ -e "$PIKA_ROOT/sites/$PIKA_SERVER" ] || fail "Unknown Pika server: $PIKA_SERVER (no sites/$PIKA_SERVER)"

# The servers must not carry local edits: deploys are fast-forward only, so
# drift gets fixed in git, not silently overwritten (the old -X theirs pull).
if [ -n "$(git -C "$PIKA_ROOT" status --porcelain --untracked-files=no)" ]; then
	git -C "$PIKA_ROOT" status --short --untracked-files=no
	fail "$PIKA_ROOT has uncommitted changes. Commit them to a branch or discard them, then redeploy."
fi
if [ -n "$(git -C "$SETTINGS_DIR" status --porcelain --untracked-files=no)" ]; then
	git -C "$SETTINGS_DIR" status --short --untracked-files=no
	fail "$SETTINGS_DIR has uncommitted changes. Commit and push them to PikaSettings first."
fi

for dir in "$PIKA_ROOT" "/data/pika/$PIKA_SERVER"; do
	[ -d "$dir" ] || continue
	free_mb=$(df -Pm "$dir" | awk 'NR==2 {print $4}')
	[ "$free_mb" -ge "$MIN_FREE_MB" ] || fail "Only ${free_mb} MB free on the disk holding $dir (need $MIN_FREE_MB)"
done

SOLR_URL=$(site_setting Index url)
SOLR_URL="${SOLR_URL:-http://localhost:8080/solr}"
curl -sf -o /dev/null --max-time 15 "$SOLR_URL/admin/info/system?wt=json" \
	|| fail "Solr searcher is not responding at $SOLR_URL"

# Also proves the database is reachable and the credentials work
pending_list=$(php "$WEB_ROOT/runDatabaseUpdates.php" "$PIKA_SERVER" --list) \
	|| fail "Could not read database update status (is MariaDB up?)"
echo "$pending_list"

git -C "$PIKA_ROOT" fetch --tags --prune --force origin
if [ "$ENVIRONMENT" = "production" ]; then
	# Production only takes release tags that are on main. deploy.yml checks
	# this too; checking here as well means the server enforces it itself.
	[[ "$REF" =~ ^v20[0-9]{2}\.[0-9]{2}\.[0-9]+$ ]] \
		|| fail "Production deploys need a release tag like v2026.05.0, not '$REF'"
	git -C "$PIKA_ROOT" rev-parse --verify --quiet "refs/tags/$REF" > /dev/null \
		|| fail "Tag $REF does not exist"
	git -C "$PIKA_ROOT" merge-base --is-ancestor "$REF^{commit}" origin/main \
		|| fail "Tag $REF is not on main. Merge the release into main before tagging."
fi
echo "Preflight passed."

#--------------------------------------------------------------------------
step "Recording the current deployment for rollback"
#--------------------------------------------------------------------------
mkdir -p "$DEPLOY_STATE_DIR"
PREVIOUS_COMMIT=$(git -C "$PIKA_ROOT" rev-parse HEAD)
echo "$PREVIOUS_COMMIT" > "$DEPLOY_STATE_DIR/previous"
echo "Previous commit: $PREVIOUS_COMMIT"
# Apache error log position, to find errors this deploy causes
log_offset=0
if [ -r "$APACHE_ERROR_LOG" ]; then
	log_offset=$(stat -c %s "$APACHE_ERROR_LOG")
fi

CODE_CHANGED=false
rollback(){
	echo ""
	echo "==> ROLLING BACK code to $PREVIOUS_COMMIT"
	cd "$PIKA_ROOT"
	git checkout --detach "$PREVIOUS_COMMIT" || return 1
	(cd "$PIKA_ROOT/install" && composer install --no-dev --no-interaction --no-progress) || true
	cp -rf "$PIKA_ROOT/install/PEAR/DB/"* "$COMPOSER_VENDOR/pear/db/DB" || true
	clear_smarty
	sudo -n /usr/bin/systemctl reload apache2 || true
	flush_memcache
	write_version_file "$PREVIOUS_COMMIT (rolled back from $REF)"
	echo "Rolled back. Database updates were NOT reverted."
	summary "**Rolled back** $PIKA_SERVER to \`${PREVIOUS_COMMIT:0:10}\` after a failed deploy of \`$REF\`. Database updates were not reverted."
}
on_exit(){
	local status=$?
	if [ "$status" -ne 0 ] && [ "$CODE_CHANGED" = true ]; then
		rollback || echo "::error::Rollback failed. Fix $PIKA_SERVER by hand: git -C $PIKA_ROOT checkout $PREVIOUS_COMMIT"
	fi
	exit "$status"
}
trap on_exit EXIT

clear_smarty(){
	# Root-owned helper (pika-runner-install.sh): the folders belong to www-data
	sudo -n /usr/local/sbin/pika-clear-smarty
}
flush_memcache(){
	local reply
	reply=$(echo flush_all | nc -w 2 127.0.0.1 11211 || true)
	if [[ "$reply" == *OK* ]]; then
		echo "Memcache flushed"
	else
		echo "::warning::Could not flush memcache"
	fi
}
write_version_file(){
	# Outside the web root, so the running version is not public
	printf 'ref=%s\ncommit=%s\ndeployed=%s\nrun=%s\n' "$REF" "$1" "$(date -Is)" \
		"${GITHUB_SERVER_URL:-}/${GITHUB_REPOSITORY:-}/actions/runs/${GITHUB_RUN_ID:-}" \
		> "$PIKA_ROOT/DEPLOYED_VERSION"
}

#--------------------------------------------------------------------------
step "Checking out $REF"
#--------------------------------------------------------------------------
cd "$PIKA_ROOT"
CODE_CHANGED=true
if git show-ref --verify --quiet "refs/remotes/origin/$REF"; then
	# Release branch (test servers)
	if git show-ref --verify --quiet "refs/heads/$REF"; then
		git checkout "$REF"
	else
		git checkout -b "$REF" "origin/$REF"
	fi
	git merge --ff-only "origin/$REF" \
		|| fail "Local branch $REF has diverged from origin/$REF. Reset it on the server after checking what differs."
else
	# Release tag (production) or a specific commit
	git checkout --detach "$REF"
fi
NEW_COMMIT=$(git rev-parse HEAD)
echo "Deployed commit: ${NEW_COMMIT:0:10}"
write_version_file "$NEW_COMMIT"

#--------------------------------------------------------------------------
step "Updating PikaSettings ($SETTINGS_BRANCH)"
#--------------------------------------------------------------------------
git -C "$SETTINGS_DIR" fetch origin "$SETTINGS_BRANCH"
git -C "$SETTINGS_DIR" merge --ff-only "origin/$SETTINGS_BRANCH" \
	|| fail "PikaSettings has local commits not on origin/$SETTINGS_BRANCH. Push or reset them first."

#--------------------------------------------------------------------------
step "Installing Composer packages"
#--------------------------------------------------------------------------
cd "$PIKA_ROOT/install"
composer install --no-dev --no-interaction --no-progress
echo "Copying DataObject to vendor directory"
cp -rf "$PIKA_ROOT/install/PEAR/DB/"* "$COMPOSER_VENDOR/pear/db/DB"

#--------------------------------------------------------------------------
step "Database updates"
#--------------------------------------------------------------------------
# Recount: the new code may define updates the old code didn't
pending_count=$(php "$WEB_ROOT/runDatabaseUpdates.php" "$PIKA_SERVER" --list | grep -c '^  pending:' || true)
if [ "$pending_count" -eq 0 ]; then
	echo "No pending database updates."
else
	if [ "$ENVIRONMENT" = "production" ]; then
		[ -r "$BACKUP_MY_CNF" ] || fail "$pending_count database update(s) pending but no backup credentials at $BACKUP_MY_CNF. Refusing to update production without a backup."
		db_name=$(site_setting Database database_vufind_dbname)
		backup_dir="/data/pika/$PIKA_SERVER/backups"
		mkdir -p "$backup_dir"
		backup_file="$backup_dir/predeploy-$REF-$(date +%Y%m%d%H%M%S).sql.gz"
		echo "Backing up database ${db_name:-pika} to $backup_file"
		mysqldump --defaults-extra-file="$BACKUP_MY_CNF" --single-transaction --quick --routines \
			"${db_name:-pika}" | gzip > "$backup_file"
		# Keep the three newest pre-deploy backups
		find "$backup_dir" -maxdepth 1 -name 'predeploy-*.sql.gz' -printf '%T@ %p\n' \
			| sort -rn | tail -n +4 | cut -d' ' -f2- | xargs -r rm -f
	fi
	php "$WEB_ROOT/runDatabaseUpdates.php" "$PIKA_SERVER"
fi

#--------------------------------------------------------------------------
step "Clearing Smarty, reloading Apache, flushing memcache"
#--------------------------------------------------------------------------
clear_smarty
# Graceful reload; requires the sudoers entry in documentation/ci-cd.md
sudo -n /usr/bin/systemctl reload apache2
flush_memcache

#--------------------------------------------------------------------------
step "Reports"
#--------------------------------------------------------------------------
changed_jars=$(git -C "$PIKA_ROOT" diff --name-only "$PREVIOUS_COMMIT" "$NEW_COMMIT" -- '*.jar' || true)
if [ -n "$changed_jars" ]; then
	echo "::warning::Java jars changed in this deploy. Restart the processes that use them (continuous reindex, extracts):"
	echo "$changed_jars"
	summary "**Java jars changed on $PIKA_SERVER**; restart the processes that use them:"
	while IFS= read -r jar; do summary "- $jar"; done <<< "$changed_jars"
fi
crontab_file="$SETTINGS_DIR/$PIKA_SERVER/conf/crontab_settings.txt"
if [ -r "$crontab_file" ]; then
	if installed=$(sudo -n /usr/bin/crontab -l -u root 2>/dev/null); then
		if ! diff_out=$(diff "$crontab_file" <(echo "$installed")); then
			echo "::warning::The installed crontab differs from crontab_settings.txt. Reconcile with check_crontab.sh $PIKA_SERVER."
			echo "$diff_out"
		else
			echo "Crontab matches crontab_settings.txt"
		fi
	else
		echo "Skipping crontab check (no sudo rule for crontab -l)"
	fi
fi

#--------------------------------------------------------------------------
step "Smoke test"
#--------------------------------------------------------------------------
SITE_URL=$(ini_value "$SITE_CONF" Site url)
SITE_URL="${SITE_URL%/}"
[ -n "$SITE_URL" ] || fail "No [Site] url in $SITE_CONF"
# deploy.yml shows this as the environment URL on the GitHub Deployment
if [ -n "${GITHUB_OUTPUT:-}" ]; then echo "url=$SITE_URL" >> "$GITHUB_OUTPUT"; fi

# fetch <path> <marker>: the page must return 200 and contain the marker.
# A PHP fatal cuts the page short, so full pages are checked for the footer.
smoke_failures=0
PAGE=$(mktemp)
fetch(){
	local path="$1" marker="$2" status=000 attempt
	for attempt in 1 2 3; do
		status=$(curl -sk -o "$PAGE" -w '%{http_code}' --max-time 60 "${SITE_URL}${path}") && [ "$status" = 200 ] && break
		echo "  attempt $attempt: HTTP $status for $path; retrying"
		sleep 5
	done
	if [ "$status" != 200 ]; then
		echo "::error::Smoke test: ${SITE_URL}${path} returned HTTP $status"
		smoke_failures=$((smoke_failures + 1))
	elif ! grep -q -- "$marker" "$PAGE"; then
		echo "::error::Smoke test: ${SITE_URL}${path} did not render fully (missing '$marker')"
		smoke_failures=$((smoke_failures + 1))
	else
		echo "  OK: $path"
	fi
}
FULL_PAGE='id="footer-container"'
fetch "/" "$FULL_PAGE"
fetch "/Search/Results?lookfor=test" "$FULL_PAGE"
record_path=$(grep -oE 'href="/GroupedWork/[a-f0-9-]+/Home' "$PAGE" | head -1 | sed 's/^href="//' || true)
if [ -n "$record_path" ]; then
	fetch "$record_path" "$FULL_PAGE"
else
	echo "::warning::No record link on the search results page; skipped the record page check"
fi
fetch "/Search/AJAX?method=GetAutoSuggestList&searchTerm=test&searchIndex=Keyword" "["
for path in ${SMOKE_EXTRA_PATHS:-}; do
	fetch "$path" "$FULL_PAGE"
done
rm -f "$PAGE"

if [ -r "$APACHE_ERROR_LOG" ]; then
	new_fatals=$(tail -c +"$((log_offset + 1))" "$APACHE_ERROR_LOG" | grep -E 'PHP (Fatal|Parse) error' || true)
	if [ -n "$new_fatals" ]; then
		echo "::error::New PHP fatal errors in $APACHE_ERROR_LOG since the deploy started:"
		echo "$new_fatals" | tail -20
		smoke_failures=$((smoke_failures + 1))
	fi
else
	echo "::warning::Cannot read $APACHE_ERROR_LOG (add the runner user to the adm group); skipped the PHP fatal check"
fi

[ "$smoke_failures" -eq 0 ] || fail "$smoke_failures smoke test check(s) failed"

CODE_CHANGED=false   # success: no rollback
echo ""
echo "Deployed $REF (${NEW_COMMIT:0:10}) to $PIKA_SERVER."
summary "Deployed \`$REF\` (\`${NEW_COMMIT:0:10}\`) to **$PIKA_SERVER**."
