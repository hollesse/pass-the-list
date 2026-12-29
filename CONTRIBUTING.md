# Contributing

Thanks for your interest! Bring Import is meant to stay small: plain PHP, no dependencies at runtime, no database.
Please open an issue before you start on a larger change.

## Development

You need PHP 8.1 or newer and [Composer](https://getcomposer.org). Composer only installs PHPUnit, the
application itself has no dependencies.

```sh
composer install
composer test
```

`composer test:unit` runs only the unit tests. The integration tests start the application with the built-in PHP
server and talk to it over HTTP.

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

## Pull requests

- Add a test for new behaviour and keep [openapi.yaml](openapi.yaml) in sync with the code.
- Update both readme files and both language versions of the website if they are affected.
- Components live in `website/ds.css` and are shown in `website/designsystem.html`. The application uses copies in
  `app/assets`, a test makes sure that they are identical.
- Add a line to `CHANGELOG.md`.

## Releases

Move the entries in `CHANGELOG.md` to the new version and publish a release on GitHub with a tag such as `v1.0.0`.
The pipeline runs the tests again and attaches the ZIP file to the release.
