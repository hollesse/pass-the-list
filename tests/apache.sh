#!/usr/bin/env bash
# Tests the application with Apache, including the .htaccess files. Needs Docker: tests/apache.sh [folder]
set -euo pipefail
app=$(cd "${1:-$(dirname "$0")/../app}" && pwd)
dir=$(mktemp -d)
name=bring-import-test-$$
trap 'docker rm -f "$name" >/dev/null 2>&1 || true; rm -rf "$dir"' EXIT

mkdir "$dir/shop"
cp -r "$app/." "$dir/shop/"
echo "<?php return ['user' => 'test', 'password' => 'a-long-password'];" > "$dir/shop/config.php"
chmod -R a+rX "$dir"
docker run -d --name "$name" -p 127.0.0.1::80 php:8.4-apache >/dev/null
docker cp "$dir/shop" "$name:/var/www/html/shop"
docker exec "$name" sh -c 'chown -R www-data /var/www/html/shop/data && a2enmod -q rewrite && apache2ctl graceful' 2>/dev/null
base="http://$(docker port "$name" 80/tcp | head -n1)/shop"
for _ in $(seq 30); do curl -s -o /dev/null "$base/" && break; sleep 1; done

check() { # description, expected, actual
  if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAILED $1: expected $2, got $3"; exit 1; fi
}
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
json='{"title":"Groceries","items":[{"name":"Milk","amount":1,"unit":"l"}]}'

check 'no credentials 401' 401 "$(status -H 'Content-Type: application/json' -d "$json" "$base/api/lists")"
url=$(curl -sf -u test:a-long-password -H 'Content-Type: application/json' -d "$json" "$base/api/lists" | sed 's/.*"url":"\([^"]*\)".*/\1/')
check 'list is public' 200 "$(status "$url")"
check 'page contains the ingredient' 1 "$(curl -s "$url" | grep -c '"recipeIngredient":\["1 l Milk"\]')"
file=$(docker exec "$name" sh -c 'basename /var/www/html/shop/data/*.php')
check 'data folder is blocked' 403 "$(status "$base/data/$file")"
check 'config.php shows nothing' 0 "$(curl -s "$base/config.php" | wc -c | tr -d ' ')"
echo 'All good'
