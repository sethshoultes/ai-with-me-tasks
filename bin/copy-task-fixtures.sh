#!/usr/bin/env bash
# Copies the cloud's shared task fixtures (ai-with-me-cloud test/fixtures/notefile/tasks) into
# tests/fixtures/tasks, then checks every copy's sha256 against the cloud's file. Exits 1 on any difference: a file that
# differs, one missing on either side, or a folder with no fixtures.
#
# Usage: bin/copy-task-fixtures.sh [<cloud fixtures dir>]
set -euo pipefail

src="${1:-$HOME/projects/ai-with-me-cloud/test/fixtures/notefile/tasks}"
dest="$(cd "$(dirname "$0")/.." && pwd)/tests/fixtures/tasks"

[ -d "$src" ] || { echo "FAIL no fixtures folder at $src" >&2; exit 1; }
shopt -s nullglob
files=("$src"/*.md "$src"/*.json)
[ "${#files[@]}" -gt 0 ] || { echo "FAIL no .md or .json files in $src" >&2; exit 1; }

mkdir -p "$dest"
for f in "${files[@]}"; do
	cp "$f" "$dest/"
done

failed=0
for f in "${files[@]}"; do
	name="$(basename "$f")"
	want="$(shasum -a 256 "$f" | cut -d' ' -f1)"
	got="$(shasum -a 256 "$dest/$name" | cut -d' ' -f1)"
	if [ "$want" = "$got" ]; then
		echo "ok   $name $got"
	else
		echo "FAIL $name: $got, the cloud's is $want" >&2
		failed=1
	fi
done
for f in "$dest"/*; do
	[ -e "$src/$(basename "$f")" ] || { echo "FAIL $(basename "$f") is here but not in the cloud's folder" >&2; failed=1; }
done
exit "$failed"
