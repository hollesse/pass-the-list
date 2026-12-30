#!/usr/bin/env bash
# Puts the application together as people upload it, in a new folder: tools/package.sh FOLDER
# The folder versions/dev gets the name of the version.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
target=${1:?Usage: tools/package.sh FOLDER}
[ ! -e "$target" ] || { echo "$target already exists" >&2; exit 1; }

version=$(sed -n "s/^const VERSION = '\([0-9A-Za-z.-]*\)';$/\1/p" "$root/app/versions/dev/src/app.php")
[ -n "$version" ] || { echo 'No version found in app.php' >&2; exit 1; }

cp -r "$root/app" "$target"
rm -f "$target/config.php" "$target"/data/*.php # from trying it out locally
mv "$target/versions/dev" "$target/versions/$version"
printf '<?php exit; ?>\n%s\n' "$version" > "$target/current.php"
