#!/usr/bin/env bash
#
# Compile each Java component's src/ against the classpath its committed jar
# declares, to catch Java source that no longer compiles. The jars themselves
# are committed and deployed as-is; this does not rebuild or replace them.
#
# Also warns when a component's src/ changed in the given commit range but its
# jar did not, since rebuilding the jar is a separate manual step.
#
# -XDignore.symbol.file lets javac see JDK-internal classes (the reindexer uses
# com.sun.istack.internal.NotNull), matching how the committed jars were built.
#
# Usage: java-compile-check.sh [<base-ref>]
#   With a base ref (e.g. origin/main), the stale-jar warning compares
#   <base-ref>...HEAD. Without one, the warning is skipped.
#
set -uo pipefail

cd "$(dirname "$0")/../../vufind" || exit 1
BASE_REF="${1:-}"
OUT_DIR=$(mktemp -d)
trap 'rm -rf "$OUT_DIR"' EXIT

failures=0
for component in */; do
	component=${component%/}
	[ -d "$component/src" ] || continue
	jar=$(find "$component" -maxdepth 1 -name '*.jar' | head -1)
	[ -n "$jar" ] || continue

	# Classpath: the jar manifest's Class-Path entries, resolved relative to the component
	classpath=$(unzip -p "$jar" META-INF/MANIFEST.MF 2>/dev/null \
		| tr -d '\r' | sed -e ':a' -e 'N' -e '$!ba' -e 's/\n //g' \
		| sed -n 's/^Class-Path: //p' | tr ' ' '\n' \
		| sed "s#^#$component/#" | paste -sd: -)

	mapfile -t sources < <(find "$component/src" -name '*.java')
	echo "==> $component (${#sources[@]} source files)"
	mkdir -p "$OUT_DIR/$component"
	if ! javac -nowarn -XDignore.symbol.file -encoding UTF-8 -proc:none -d "$OUT_DIR/$component" \
		-cp "${classpath:-.}" "${sources[@]}" > "$OUT_DIR/$component.log" 2>&1; then
		grep -E 'error' "$OUT_DIR/$component.log" | head -20 | while IFS= read -r line; do
			echo "::error::$line"
		done
		failures=$((failures + 1))
	fi

	if [ -n "$BASE_REF" ]; then
		src_changed=$(git diff --name-only "$BASE_REF"...HEAD -- "$component/src" | wc -l)
		jar_changed=$(git diff --name-only "$BASE_REF"...HEAD -- "$jar" | wc -l)
		if [ "$src_changed" -gt 0 ] && [ "$jar_changed" -eq 0 ]; then
			echo "::warning::$component/src changed but $jar was not rebuilt. Rebuild and commit the jar before release."
		fi
	fi
done

if [ "$failures" -gt 0 ]; then
	echo "$failures Java component(s) failed to compile."
	exit 1
fi
echo "All Java components compiled."
