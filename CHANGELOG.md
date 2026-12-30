# Changelog

This project follows [Semantic Versioning](https://semver.org).

## Unreleased

- New page “API” in the admin area: it shows the description of the API, sends requests and offers `openapi.yaml` as a download. Only visible after signing in
- Releases are sealed with a key that is not on GitHub. This prepares updates from the admin page
- The ZIP file only contains what belongs on the web hosting, without readme files, license, changelog and API description
- The rules for Nginx also protect the `.htaccess` files

## 0.1.0-alpha.2 (2026-12-30)

- Every version has its own folder in `versions`, and `current.txt` names the active one. Updates can be uploaded over the old version, and going back is possible. Addresses, lists, account and tokens stay the same. When updating from 0.1.0-alpha.1, delete the old folders `src` and `assets`
- More space between language and menu button on small screens

## 0.1.0-alpha.1 (2026-12-30)

First version to try out. Until 1.0.0, fields, addresses and stored files may still change.

- Create, edit, share and delete lists, admin page with API tokens, OpenAPI description, support for Apache and Nginx, website in English and German
