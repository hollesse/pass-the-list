# Contributing

Thanks for your interest! Bring Import is meant to stay small: one PHP file, no dependencies, no database.
Please open an issue before you start on a larger change.

## Development

You need PHP 8.1 or newer.

```sh
php tests/run.php
```

This runs the application in a temporary folder and tests it over HTTP. The CI pipeline runs the same tests with
several PHP versions, checks [openapi.yaml](openapi.yaml) and tests the `.htaccess` files with Apache (`tests/apache.sh`, needs Docker).

To try it out, copy `app/config.sample.php` to `app/config.php`, set a password and run:

```sh
php -S localhost:8080 -t app app/index.php
```

Bring! can only import lists from a public address, not from localhost.

## Pull requests

- Add a test for new behaviour and keep [openapi.yaml](openapi.yaml) in sync with the code.
- Update both readme files and both language versions of the website if they are affected.
- Website components live in `website/ds.css` and are shown in `website/designsystem.html`.
- Add a line to `CHANGELOG.md`.

## Releases

Move the entries in `CHANGELOG.md` to the new version and publish a release on GitHub with a tag such as `v1.0.0`.
The pipeline runs the tests again and attaches the ZIP file to the release.
