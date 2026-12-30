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
echo "$version" > "$target/current.txt"
cp "$root"/{LICENSE,CHANGELOG.md,openapi.yaml} "$target/"
# These files and pictures are not part of the package.
for readme in README.md README.de.md; do
  sed -e 's#](CONTRIBUTING\.md)#](https://github.com/hollesse/pass-the-list/blob/main/CONTRIBUTING.md)#g' \
    -e 's#](SECURITY\.md)#](https://github.com/hollesse/pass-the-list/blob/main/SECURITY.md)#g' \
    -e 's#src="website/#src="https://hollesse.github.io/pass-the-list/#g' "$root/$readme" > "$target/$readme"
done
