<p align="center"><img src="website/logo.svg" width="112" alt="Bring Import logo"></p>
<h1 align="center">Bring Import</h1>
<p align="center">Turn any ingredient list into a link for the <a href="https://www.getbring.com">Bring!</a> shopping app.</p>
<p align="center">
  <a href="https://github.com/hollesse/bring-import/actions/workflows/ci.yml"><img src="https://github.com/hollesse/bring-import/actions/workflows/ci.yml/badge.svg" alt="CI status"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-175c3c" alt="MIT license"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-175c3c" alt="PHP 8.1 or newer">
</p>
<p align="center"><a href="https://hollesse.github.io/bring-import/">Website</a> · <a href="openapi.yaml">API description</a> · <a href="README.de.md">Deutsch</a></p>

Bring! can import ingredients from public recipe pages. Bring Import creates such a page for lists that
do not have one: from apps, scripts or several recipes at once. You send a list to a small API and get
back a link that opens it in Bring!.

- Runs on simple web hosting with PHP, with Apache or Nginx and without a database server
- No Bring! account or password required
- Creating lists is protected by Basic Auth
- Lists expire on their own, after 24 hours by default
- Duplicate ingredients are merged
- Every list has a readable page, and an admin page shows them all

## Installation

You need public web hosting with HTTPS and PHP 8.1 or newer.

1. Download the [latest release](https://github.com/hollesse/bring-import/releases/latest) and unpack it.
2. Copy `config.sample.php` to `config.php` and set a user and a password with at least 12 characters.
3. Upload everything to your web hosting, including the `.htaccess` files.
4. Make sure PHP can write to the `data` folder.

5. Open `https://example.org/bring-import/admin/` and sign in. If you see an empty overview, everything works.

### Apache

Nothing else to do. If signing in fails although the password is correct, check that the hidden file `.htaccess`
has been uploaded.

### Nginx

Nothing else to do if your site already runs PHP. Otherwise add this to your server block and adjust the PHP socket:

```nginx
index index.php;

location ~ \.php$ {
    try_files $uri =404;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
```

Both variants are tested automatically. No URL rewriting is needed. With any other server, make sure that it runs
PHP files and never delivers them as text.

## Usage

```sh
curl -u bring-import:PASSWORD https://example.org/bring-import/api/lists/ \
  -H 'Content-Type: application/json' \
  -d '{
    "title": "Groceries",
    "items": [
      { "name": "Carrots", "amount": 500, "unit": "g" },
      { "name": "Eggs", "amount": 6 },
      { "name": "Parsley", "note": "fresh" }
    ]
  }'
```

The response contains `bringUrl`. Open that link on your phone.

| Field | Required | Meaning |
| --- | --- | --- |
| `title` | yes | Name of the list |
| `items[].name` | yes | The item, without an amount |
| `items[].amount` | no | Number |
| `items[].unit` | no | Free text such as `g` or `ml`, only together with `amount` |
| `items[].note` | no | Extra information |
| `expiresInHours` | no | 1 to 168, default 24 |

Limits, errors, listing and deleting are described in [openapi.yaml](openapi.yaml).

Mind the slash at the end of the address. Without it, many servers redirect the request and the list gets lost.

## The pages

- **`lists/?id=…`** is the public page of a list. Bring! reads it, and people get a readable list with a button
  for Bring!.
- **`admin/`** shows all current lists. You can view, open and delete them there. It uses the user and password
  of the API.

Both pages appear in English or German, depending on the browser.

## Where is the data stored?

Each list is one small file in the `data` folder on your web hosting. Requesting such a file directly shows
nothing. A list is no longer available once it has expired. Its file is deleted when someone opens
the list or the admin page, or when the next list is created.

Anyone who knows the address of a list can read it until it expires, so do not put private information
into a list. When a list is imported, the Bring! server reads its page.

## Contributing

Bug reports and pull requests are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security
issues as described in [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE). Bring Import is an independent project and is not affiliated with or endorsed by Bring!.
Bring! is a trademark of its owner.
