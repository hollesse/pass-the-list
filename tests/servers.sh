#!/usr/bin/env bash
# Tests the application behind a real web server. Needs Docker: tests/servers.sh apache|nginx
# shellcheck disable=SC2015 # "a && b || stop"
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
dir=$(mktemp -d)
web=pass-the-list-web-$$
php=pass-the-list-php-$$
trap 'docker rm -f "$web" "$php" >/dev/null 2>&1 || true; docker network rm "$web" >/dev/null 2>&1 || true; rm -rf "$dir"' EXIT

"$root/tools/package.sh" "$dir/pass-the-list"
version=versions/$(sed -n 2p "$dir/pass-the-list/current.php")
chmod -R a+rX "$dir"
chmod a+rwx "$dir/pass-the-list/data"

case "${1:-}" in
  apache)
    docker run -d --name "$web" -p 127.0.0.1::80 -v "$dir/pass-the-list:/var/www/html/pass-the-list" php:8.4-apache >/dev/null
    ;;
  nginx)
    # The documented rules, with the address of the PHP container instead of the local socket.
    {
      echo 'server { listen 80; root /var/www/html;'
      sed "s#unix:/run/php/php-fpm.sock#$php:9000#" "$root/examples/nginx.conf"
      echo '}'
    } > "$dir/site.conf"
    docker network create "$web" >/dev/null
    docker run -d --name "$php" --network "$web" -v "$dir/pass-the-list:/var/www/html/pass-the-list" php:8.4-fpm >/dev/null
    docker run -d --name "$web" --network "$web" -p 127.0.0.1::80 -v "$dir/pass-the-list:/var/www/html/pass-the-list:ro" \
      -v "$dir/site.conf:/etc/nginx/conf.d/default.conf:ro" nginx:stable >/dev/null
    ;;
  *)
    echo 'Usage: tests/servers.sh apache|nginx' >&2
    exit 2
    ;;
esac

base="http://$(docker port "$web" 80/tcp | head -n1)/pass-the-list"
json='{"title":"Groceries","items":[{"name":"Milk","amount":1,"unit":"l"}]}'

status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
create() { curl -s -H 'Content-Type: application/json' -d "$json" "$@"; }
browser() { curl -s -b "$dir/cookies" -c "$dir/cookies" "$@"; }
fail() { echo "FAILED $1"; docker logs "$web" 2>&1 | tail -n 20; exit 1; }
equal() { # description, expected, actual
  if [ "$2" = "$3" ]; then echo "ok   $1"; else fail "$1: expected $2, got $3"; fi
}
hidden() { # description, address, secret text
  if curl -s "$2" | grep -qF -- "$3"; then fail "$1"; else echo "ok   $1"; fi
}

for _ in $(seq 30); do [ "$(status "$base/api/lists.php")" = 401 ] && break; sleep 1; done

equal 'no credentials 401' 401 "$(status -H 'Content-Type: application/json' -d "$json" "$base/api/lists.php")"

equal 'setup is offered' 1 "$(browser "$base/admin/" | grep -cF 'name="code"')"
hidden 'setup code is not public' "$base/data/setup-code.php" Setup
code=$(sed -n 's/^Setup code: //p' "$dir/pass-the-list/data/setup-code.php")
equal 'create the account 303' 303 "$(browser -o /dev/null -w '%{http_code}' -d "code=$code&user=test&password=a-long-password" "$base/admin/")"
form=$(browser "$base/admin/" | sed -n 's/.*name="form" value="\([^"]*\)".*/\1/p' | head -n1)
token=$(browser -d "form=$form&action=create-token&name=Test&days=30" "$base/admin/" | grep -o 'ptl_[a-f0-9]*' | head -n1)
[ -n "$token" ] || fail 'create a token'
echo 'ok   token created'
auth="Authorization: Bearer $token"

created=$(create -H "$auth" "$base/api/lists.php")
url=$(sed -n 's/.*"url":"\([^"]*\)".*/\1/p' <<< "$created")
recipe=$(create -H "$auth" "$base/api/recipes.php" | sed -n 's/.*"url":"\([^"]*\)".*/\1/p')
[ -n "$recipe" ] || fail 'create a recipe'
equal 'recipe is public' 200 "$(status "$recipe")"
[ -n "$url" ] || fail "create a list: $created"
equal 'list is public' 200 "$(status "$url")"
equal 'page contains the ingredient' 1 "$(curl -s "$url" | grep -cF '"recipeIngredient":["1 l Milk"]')"
file=$(cd "$dir/pass-the-list/data" && echo list-*.php)
hidden 'stored list reveals nothing' "$base/data/$file" Milk
hidden 'data folder is not listed' "$base/data/" "$file"
hidden 'account reveals nothing' "$base/data/account.php" test
hidden 'admin page needs the session' "$base/admin/" Groceries
equal 'admin page shows the list' 1 "$(browser "$base/admin/" | grep -cF '>Groceries</a></h3>')"
equal 'style sheet is delivered' 200 "$(status "$base/assets/?file=ds.css")"

# Every file of the release, as tests/files.txt says. A page that needs a list or a session gets one.
while read -r access file; do
  case "$access" in '' | '#'* | repo) continue ;; esac
  path=${file#app/}
  path=${path/versions\/dev/$version}
  [ -f "$dir/pass-the-list/$path" ] || fail "$file is missing"
  [ "$file" != app/lists/index.php ] || path="lists/index.php?id=${url##*=}"
  [ "$file" != app/recipes/index.php ] || path="recipes/index.php?id=${recipe##*=}"
  [ "$file" != app/assets/index.php ] || path='assets/index.php?file=ds.css'
  case "$file" in
    app/versions/*)
      code=$(curl -s -o "$dir/body" -w '%{http_code}' "$base/$path")
      case "$code" in 403 | 404) ;; *) [ ! -s "$dir/body" ] || fail "$file can be opened in its folder ($code)" ;; esac
      ;;
  esac
  case "$access $file" in
    'login app/versions/dev/assets/'*) path="admin/?file=${file##*/}" ;;
    'public app/versions/dev/assets/'*) path="assets/?file=${file##*/}" ;;
  esac
  code=$(curl -s -o "$dir/body" -w '%{http_code}' "$base/$path")
  case "$access" in
    none) case "$code" in 403 | 404) ;; *) [ ! -s "$dir/body" ] || fail "$file can be opened ($code)" ;; esac ;;
    public)
      case "$code" in 200 | 30?) ;; *) fail "$file cannot be opened ($code)" ;; esac
      if grep -qF 'name="password"' "$dir/body"; then fail "$file asks to sign in"; fi
      ;;
    login)
      grep -qF 'name="password"' "$dir/body" || fail "$file does not ask to sign in"
      [ "$(browser -o "$dir/body" -w '%{http_code}' "$base/$path")" = 200 ] && ! grep -qF 'name="password"' "$dir/body" ||
        fail "$file does not work after signing in"
      ;;
    token)
      [ "$code" = 401 ] && [ "$(status -b "$dir/cookies" "$base/$path")" = 401 ] || fail "$file does not need a token"
      equal "$file works with a token" 200 "$(status -H "$auth" "$base/$path")"
      ;;
    *) fail "unknown word $access in tests/files.txt" ;;
  esac
done < "$root/tests/files.txt"
echo 'ok   every file can be opened by whom it should'

equal 'delete 204' 204 "$(status -H "$auth" -X DELETE "$base/api/lists.php?id=${url##*=}")"
browser -o /dev/null -d "form=$form&action=switch-off" "$base/admin/"
equal 'admin page can be switched off' 404 "$(status "$base/admin/")"
equal 'API still works' 200 "$(status -H "$auth" "$base/api/lists.php")"
echo 'All good'
