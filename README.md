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
- Every app gets its own API token, with or without an expiry date
- Lists expire on their own, after 24 hours by default
- Duplicate ingredients are merged
- Every list has a readable page, and an admin page shows them all. You can switch it off

## Installation

You need public web hosting with HTTPS and PHP 8.1 or newer.

1. Download the [latest release](https://github.com/hollesse/bring-import/releases/latest) and unpack it.
2. Upload everything to your web hosting, including the `.htaccess` files.
3. Make sure PHP can write to the `data` folder.
4. Open `https://example.org/bring-import/admin/` and create your admin account. The setup code it asks for is in
   the file `data/setup-code.php` on your web hosting. It proves that the installation is yours.
5. Create an API token for your app and copy it. It is shown only once.

### Apache

Nothing else to do. If the API answers 401 although the token is correct, check that the hidden file `.htaccess`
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

### Behind a proxy

Copy `config.sample.php` to `config.php`. Set `ipHeader`, so that the limit for sign-in attempts counts every visitor
separately. If the admin page asks for HTTPS although the proxy handles it, also set `baseUrl`. In that case the proxy
has to redirect all visitors to HTTPS.

## Usage

```sh
curl https://example.org/bring-import/api/lists.php \
  -H 'Authorization: Bearer TOKEN' \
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

## The pages

- **`lists/?id=…`** is the public page of a list. Bring! reads it, and people get a readable list with a button
  for Bring!.
- **`admin/`** shows all current lists and API tokens. You can view and delete lists, create and revoke tokens.

Both pages appear in English or German, depending on the browser.

## Security

- Passwords and tokens are only stored as hashes. After five failed attempts, signing in is blocked for 15 minutes
  for that connection.
- Every valid token can create, list and delete all lists. Only give one to apps that you trust.
- **Switch the admin page off** when you do not need it. Nobody can sign in then, and your apps keep working. To
  switch it on again, delete `data/admin-off.php` on your web hosting. The web offers no way back.
- **Forgot your password?** Delete `data/account.php` on your web hosting and open the admin page. You can then create
  a new account. Your tokens and lists stay.

## Where is the data stored?

Each list and each token is one small file in the `data` folder on your web hosting. Requesting such a file directly shows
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
