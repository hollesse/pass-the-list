#!/usr/bin/env bash
# Tests the application behind a real web server. Needs Docker: tests/servers.sh apache|nginx
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
dir=$(mktemp -d)
web=bring-import-web-$$
php=bring-import-php-$$
trap 'docker rm -f "$web" "$php" >/dev/null 2>&1 || true; docker network rm "$web" >/dev/null 2>&1 || true; rm -rf "$dir"' EXIT

cp -r "$root/app" "$dir/bring-import"
echo "<?php return ['user' => 'test', 'password' => 'a-long-password'];" > "$dir/bring-import/config.php"
chmod -R a+rX "$dir"
chmod a+rwx "$dir/bring-import/data"

case "${1:-}" in
  apache)
    docker run -d --name "$web" -p 127.0.0.1::80 -v "$dir/bring-import:/var/www/html/bring-import" php:8.4-apache >/dev/null
    ;;
  nginx)
    # The documented rules, with the address of the PHP container instead of the local socket.
    {
      echo 'server { listen 80; root /var/www/html;'
      sed "s#unix:/run/php/php-fpm.sock#$php:9000#" "$root/examples/nginx.conf"
      echo '}'
    } > "$dir/site.conf"
    docker network create "$web" >/dev/null
    docker run -d --name "$php" --network "$web" -v "$dir/bring-import:/var/www/html/bring-import" php:8.4-fpm >/dev/null
    docker run -d --name "$web" --network "$web" -p 127.0.0.1::80 -v "$dir/bring-import:/var/www/html/bring-import:ro" \
      -v "$dir/site.conf:/etc/nginx/conf.d/default.conf:ro" nginx:stable >/dev/null
    ;;
  *)
    echo 'Usage: tests/servers.sh apache|nginx' >&2
    exit 2
    ;;
esac

base="http://$(docker port "$web" 80/tcp | head -n1)/bring-import"
json='{"title":"Groceries","items":[{"name":"Milk","amount":1,"unit":"l"}]}'

status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
create() { curl -s -H 'Content-Type: application/json' -d "$json" "$@"; }
fail() { echo "FAILED $1"; docker logs "$web" 2>&1 | tail -n 20; exit 1; }
equal() { # description, expected, actual
  if [ "$2" = "$3" ]; then echo "ok   $1"; else fail "$1: expected $2, got $3"; fi
}
hidden() { # description, address, secret text
  if curl -s "$2" | grep -qF -- "$3"; then fail "$1"; else echo "ok   $1"; fi
}

for _ in $(seq 30); do [ "$(status "$base/api/lists.php")" = 401 ] && break; sleep 1; done

equal 'no credentials 401' 401 "$(status -H 'Content-Type: application/json' -d "$json" "$base/api/lists.php")"
created=$(create -u test:a-long-password "$base/api/lists.php")
url=$(sed -n 's/.*"url":"\([^"]*\)".*/\1/p' <<< "$created")
[ -n "$url" ] || fail "create a list: $created"
equal 'list is public' 200 "$(status "$url")"
equal 'page contains the ingredient' 1 "$(curl -s "$url" | grep -cF '"recipeIngredient":["1 l Milk"]')"
file=$(cd "$dir/bring-import/data" && echo *.php)
hidden 'stored list reveals nothing' "$base/data/$file" Milk
hidden 'data folder is not listed' "$base/data/" "$file"
hidden 'config.php reveals nothing' "$base/config.php" a-long-password
hidden 'program files reveal nothing' "$base/src/app.php" php
equal 'admin page needs credentials' 401 "$(status "$base/admin/")"
equal 'admin page shows the list' 1 "$(curl -s -u test:a-long-password "$base/admin/" | grep -cF '>Groceries</a></h3>')"
equal 'style sheet is delivered' 200 "$(status "$base/assets/ds.css")"
equal 'delete 204' 204 "$(status -u test:a-long-password -X DELETE "$base/api/lists.php?id=${url##*=}")"
echo 'All good'
