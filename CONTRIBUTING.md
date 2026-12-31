# Contributing

Thanks for your interest! Pass the List is meant to stay small: plain PHP, no dependencies at runtime, no database.
Please open an issue before you start on a larger change.

## Development

You need PHP 8.1 or newer and [Composer](https://getcomposer.org). Composer only installs tools for
development, the application itself has no dependencies.

```sh
composer install
composer test
```

`composer test:unit` runs only the unit tests. The integration tests start the application with the built-in PHP
server and talk to it over HTTP.

The editors, the page “API” and an update are tested in Chrome. This needs Node.js 20 or newer:

```sh
npm install --no-save --no-package-lock playwright-core@1.65.2
node --test tests/editor.test.mjs
```

Check the API description with `npx @redocly/cli@1 lint openapi.yaml`. After changing it, run `composer openapi`, which
updates the copy for the admin page.

The CI pipeline runs the same tests with several PHP versions and checks [openapi.yaml](openapi.yaml). It also
tests the application behind Apache and Nginx. With Docker you can do that locally:

```sh
tests/servers.sh apache
tests/servers.sh nginx
```

To try it out, run this and open <http://localhost:8080>. The setup code is in `app/data/setup-code.php`.

```sh
php -S localhost:8080 -t app
```

Bring! can only import lists from a public address, not from localhost.

## Where to find what

| Path | Content |
| --- | --- |
| `app/` | The application |
| `app/api/`, `app/lists/`, `app/recipes/`, `app/admin/`, `app/assets/` | Entry points with one line each. They load the active version through `app/start.php` |
| `app/versions/dev/` | The program: `api.php` and `recipes.php` for the API, `list.php` and `recipe.php` for public pages, `admin.php`, `asset.php` for styles and pictures |
| `app/versions/dev/src/functions.php` | Pure functions without side effects, covered by unit tests |
| `app/versions/dev/src/app.php`, `auth.php` | Storage and JSON, account and tokens |
| `app/versions/dev/src/assets.php` | Which styles, scripts and pictures are delivered to whom |
| `app/versions/dev/src/update.php` | Updates from the settings page: checks signatures, installs and tries out a new version |
| `app/versions/dev/src/entries.php` | Copies of the files outside of `versions`, created with `composer entries` |
| `app/versions/dev/src/api.php` | What the APIs for lists and recipes share |
| `app/versions/dev/src/page.php`, `recipe.php` | HTML frame and texts, how a recipe looks |
| `app/versions/dev/src/admin.php`, `admin-recipes.php`, `docs.php` | Pages of the admin area, its pages for recipes, its page “API” |
| `tools/package.sh` | Puts together what people upload |
| `tools/ptl-keys`, `keys/` | Seals releases, and the published list of valid keys |
| `website/` | Project website and design system |
| `tests/` | Unit tests, HTTP tests and the test behind real web servers |

The folder is always called `versions/dev` here. Only the package gives it the name of the version, and people can have
several versions next to each other. `app/current.php` names the active one. The entry points and `app/start.php` have to work with every version, so avoid changing them.

Stored files in `app/data` survive updates. If you add a field to them, the code has to cope with files without it. Set the
default in `readList()` or `readRecipe()`. The previous version must be able to read them too: people can go back to it, and it still runs
while the new one is being tried out. So never rename or remove a field that it needs.

An update runs in the old version until the browser has opened the new one with the address `?trial=…`. Keep `passTrial()`,
otherwise the versions before yours cannot install it.

After switching, the admin page of the new version puts the files outside of `versions` in place. They are stored in
`src/entries.php`: run `composer entries` after changing one of them. The first request still uses the old files, so they
have to be able to load the new version. Versions up to 0.1.0-alpha.6 refuse an update if one of the five files that
`tools/ptl-keys` lists as “entry” has changed. People with such a version would have to update by FTP then.

## Pull requests

- Add a test for new behaviour and keep [openapi.yaml](openapi.yaml) in sync with the code.
- Update both readme files and both language versions of the website if they are affected.
- Components live in `website/ds.css` and are shown in `website/designsystem.html`. The application uses copies in
  `app/versions/dev/assets`, a test makes sure that they are identical.
- List every new file in `tests/files.txt`: whether it is part of a release, and who can open it on the web hosting.
  Otherwise a test fails.
- Add a line to `CHANGELOG.md`.

## Releases

Every release is sealed with a key that is not on GitHub. Only the maintainer can do this:

1. Set the new version in `app/versions/dev/src/app.php` and `openapi.yaml`, change “Unreleased” in `CHANGELOG.md` to a
   heading such as `## 1.0.0 (2027-01-31)`, run `composer openapi` and `composer entries`, and push to `main`.
2. Start `ptl-keys` and choose “Seal a version”. It shows all changes since the last sealed version and prints a line.
3. Paste the line into the workflow “Release”, or let `ptl-keys` start it if the GitHub CLI `gh` is signed in. The workflow checks the seal, runs the tests, creates the tag and publishes the
   release with the ZIP file.

`ptl-keys` runs on macOS and Linux and needs Git and OpenSSL 3. It only starts from a copy outside the repository. This
installs it in `~/.local/bin`, and later shows all changes before it replaces the copy with a newer one:

```sh
tools/install-ptl-keys
```

It also creates, replaces and revokes keys. The result is a line for the workflow “Key list”, which stores the signed
list in the folder `keys` and the public reserve key in the application. `node --test tests/keys.test.mjs` plays through all of this with keys that are thrown away.
