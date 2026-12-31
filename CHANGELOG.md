# Changelog

This project follows [Semantic Versioning](https://semver.org).

## 0.1.0-alpha.7 (2026-12-31)

- Updates from the settings page now also replace the files outside of the folder `versions`, such as the ones for the recipes. You can install this version with a click from 0.1.0-alpha.4 on, and skip 0.1.0-alpha.6
- `.htaccess`, `config.php` and everything in `data` still stay as they are

## 0.1.0-alpha.6 (2026-12-31)

- Recipes, separate from lists: with servings, cooking time, ingredients, steps and a picture. They have their own page in the admin area, with a search, and their own API `api/recipes.php`. Recipes stay until you delete them
- You turn the link of a recipe on and off. A private recipe can be added to Bring! too, Bring! may read it for 5 minutes then
- Visitors can change the number of servings, and the amounts follow
- A shopping list from several recipes, with equal ingredients added up
- This version has to be installed by FTP, because it adds the folder `recipes`
- The admin page needs less space above and below the navigation

## 0.1.0-alpha.5 (2026-12-30)

- First version that can be installed from the settings page, starting from 0.1.0-alpha.4. The application itself has not changed
- The readme describes both ways of updating step by step

## 0.1.0-alpha.4 (2026-12-30)

- Updates from the settings page: it looks for a new version when you ask it to, checks its seal, tries it out and only then switches. `'updates' => false` in `config.php` turns this off. This version still has to be installed by FTP

## 0.1.0-alpha.3 (2026-12-30)

- New page “API” in the admin area: it shows the description of the API, sends requests and offers `openapi.yaml` as a download. Only visible after signing in
- Releases are sealed with a key that is not on GitHub. This prepares updates from the admin page
- The ZIP file only contains what belongs on the web hosting, without readme files, license, changelog and API description
- Visitors can no longer see which version is running: `current.php` replaces `current.txt`, and the addresses of styles and pictures do not contain the version. When updating from 0.1.0-alpha.2, delete `current.txt`
- Scripts of the admin page are only delivered after signing in
- New rule for Nginx that protects the folder `versions` and the `.htaccess` files

## 0.1.0-alpha.2 (2026-12-30)

- Every version has its own folder in `versions`, and `current.txt` names the active one. Updates can be uploaded over the old version, and going back is possible. Addresses, lists, account and tokens stay the same. When updating from 0.1.0-alpha.1, delete the old folders `src` and `assets`
- More space between language and menu button on small screens

## 0.1.0-alpha.1 (2026-12-30)

First version to try out. Until 1.0.0, fields, addresses and stored files may still change.

- Create, edit, share and delete lists, admin page with API tokens, OpenAPI description, support for Apache and Nginx, website in English and German
