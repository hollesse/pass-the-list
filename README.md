<p align="center"><img src="website/logo.svg" width="112" alt="Pass the List logo"></p>
<h1 align="center">Pass the List</h1>
<p align="center">Share shopping lists that others can add to <a href="https://www.getbring.com">Bring!</a> with one tap.</p>
<p align="center">
  <a href="https://github.com/hollesse/pass-the-list/actions/workflows/ci.yml"><img src="https://github.com/hollesse/pass-the-list/actions/workflows/ci.yml/badge.svg" alt="CI status"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-175c3c" alt="MIT license"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-175c3c" alt="PHP 8.1 or newer">
</p>
<p align="center"><a href="https://hollesse.github.io/pass-the-list/">Website</a> · <a href="openapi.yaml">API description</a> · <a href="README.de.md">Deutsch</a></p>

In Bring! you share a whole list with fixed people. Pass the List is for everything else: put a list together, send
the link to anybody, and they add it to their own Bring! list. People without Bring! can simply read the page.

It also keeps your recipes: with picture, servings and steps, as private or shared as you like.

Apps and scripts can create lists and recipes too, through a small API.

- Type or paste a list, edit it later and share the link
- Collect recipes and find them again, share each one with a link that you turn on and off
- Change the servings of a recipe, or turn several recipes into one shopping list
- Runs on simple web hosting with PHP, with Apache or Nginx and without a database server
- No Bring! account or password required
- Every app gets its own API token, with or without an expiry date
- Lists expire on their own after at most 30 days, unless you extend them
- Duplicate items sent to the API are merged
- Every list has a readable page, and an admin page shows them all. You can switch it off

## Installation

You need public web hosting with HTTPS and PHP 8.1 or newer.

1. Download `pass-the-list-v….zip` from the [latest release](https://github.com/hollesse/pass-the-list/releases),
   not “Source code”, and unpack it.
2. Upload the folder `pass-the-list` to your web hosting, including the hidden `.htaccess` files.
3. PHP must be able to write to the `data` folder. Usually it can. If not, the next step tells you.
4. Open `https://example.org/pass-the-list/admin/` and create your admin account. The setup code it asks for is in
   the file `data/setup-code.php` on your web hosting. It proves that the installation is yours.
5. Choose “New list”, or create an API token for your app. The token is shown only once.

### Apache

Nothing else to do.

### Nginx

Add this to your server block and adjust the PHP socket. If your site already runs PHP, you only need the last rule. It
keeps others from finding out which version is running. Adjust `pass-the-list` if your folder has a different name:

```nginx
index index.php;

location ~ \.php$ {
    try_files $uri =404;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}

location ~ /(\.ht|pass-the-list/versions/) {
    deny all;
}
```

No URL rewriting is needed. With any other server, make sure that it runs
PHP files and never delivers them as text.

### Behind a proxy

Copy `config.sample.php` to `config.php` and set:

- `ipHeader`, for example `X-Forwarded-For`, so that the limit for sign-in attempts counts every visitor separately.
  Only set it if all requests come through the proxy.
- `baseUrl`, if the links of your lists contain a wrong address or the admin page asks for HTTPS although the proxy
  handles it. The proxy has to redirect all visitors to HTTPS then.

### Updating

There are two ways: with a click on the settings page, or by FTP. Your lists, recipes, tokens and settings stay either way.

Pass the List never looks for updates on its own and never installs one without you. To hear about new versions, choose
“Watch”, “Custom” and “Releases” on [GitHub](https://github.com/hollesse/pass-the-list). The [changelog](CHANGELOG.md)
says what is new, and the settings page shows which version is running.

#### With a click

This works from version 0.1.0-alpha.4 on. Older versions have to be updated by FTP once.

1. Open “Settings” on the admin page and choose “Look for updates”.
2. If there is a new version, enter your password and choose “Install”.
3. Keep the page open until it says “The update is installed.”

Before installing, your server checks the seal of the project. Then your browser tries the new version out while
visitors still see the old one. If something fails, the old version keeps running. If you use a preview such as
`1.1.0-alpha.1`, you are offered previews too.

PHP needs the extensions `curl`, `openssl` and `zip` for this, and has to be able to write to the folder of the application. If
something is missing, the page tells you, and you can update by FTP. Updates never change `config.php`, `.htaccess` and your files in `data`.

To switch these updates off, copy `config.sample.php` to `config.php` and set `'updates' => false`.

#### By FTP

This always works. You need it if PHP may not write to the folders on your web hosting, the settings page tells you then.

1. Download `pass-the-list-v….zip` from the [release](https://github.com/hollesse/pass-the-list/releases) and unpack it.
2. Make a copy of the folder `data` on your web hosting and, if you have one, of `config.php`.
3. Upload the content of the folder `versions` into the folder `versions` on your web hosting. The version you have been
   using stays next to it.
4. Then upload everything else and overwrite the files that are already there. Folders have to be merged, not
   replaced: `data` holds your account, your tokens, your lists and your recipes.
5. Open the settings page and check that it shows the new version.

The order matters: `current.php` switches to the new version, so that version has to be complete by then.

#### Going back

Every version has its own folder in `versions`. Write the name of the previous one into the second line of the file
`current.php`.

An update with a click keeps the previous version and deletes older ones. After updating by FTP you can delete older
folders yourself, but never the one that `current.php` names.

### If something does not work

| What you see | What to do |
| --- | --- |
| “Please use HTTPS” or status 403 | Open the address with `https://` in front. |
| “The data folder is not writable” | Give PHP write access to `data` in the file manager of your hosting or with FTP. |
| “The second line of current.php has to be …” | Upload the folder `versions` completely and write the name of the folder in it into the second line of `current.php`. |
| “Too many attempts” | Wait 15 minutes, or delete the files `data/attempts-….php`. If it appears on the first attempt, PHP cannot write to `data`. |
| Status 401 although the token is correct | Check that the hidden file `.htaccess` has been uploaded (Apache). |
| Bring! shows no ingredients | The Bring! server must be able to open the page. It cannot reach localhost, home networks or folders with password protection. |

## Sharing a list

1. Choose “New list” on the admin page and enter the items, for example `500 g carrots (fresh)`. Each entry is
   split into amount, item and note, and you can correct every part. If you paste several lines, each one becomes an
   item. Common English and German units are recognised, such as `g`, `tbsp`, `cups`,
   `lb` or `cans`.
2. Choose how long the list is available (7 days unless you change it) and the language of its page. Everybody sees
   the page in that language.
3. Save the list and choose “Share”. A phone opens its share menu, a computer copies the link.

When you edit a list, its link stays the same, and you can extend it. Changes do not reach people who have already added the list to Bring!.

## Recipes

Recipes have their own page “Recipes” on the admin page. They stay until you delete them.

1. Choose “New recipe” and enter name, servings and ingredients. A picture, the time and the steps are optional. Drag
   a step by its handle to move it. Your browser makes the picture smaller and removes data such as the place where it
   was taken.
2. A new recipe is private. To share it, choose “Private” above it and then “With link”. Everybody with the link can
   see it until you choose “Private” again. If you share it once more, the link is the same as before.
3. With − and + you and your visitors change the servings, and the amounts follow. “Add to Bring!” uses the amounts on
   the page.

“Add to Bring!” works for private recipes too. Bring! then gets a link that works for 5 minutes. After that, the link
back to the recipe that Bring! keeps no longer works. Bring! takes over name, picture and ingredients, but not the steps.

“Create shopping list” puts the ingredients of several recipes into a new list and adds up equal ones. You can change
everything before you save it.

## API

Replace the address and `TOKEN` with your own. The example is for the command line of macOS and Linux.

```sh
curl https://example.org/pass-the-list/api/lists.php \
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

The response contains two links:

- `url` is the public page of the list, for sharing.
- `bringUrl` opens the list in Bring!. Use it on a phone.

| Field | Required | Meaning |
| --- | --- | --- |
| `title` | yes | Name of the list |
| `items[].name` | yes | The item, without an amount |
| `items[].amount` | no | Number |
| `items[].unit` | no | Free text such as `g` or `ml`, only together with `amount` |
| `items[].note` | no | Extra information |
| `expiresInHours` | no | 1 to 720 (30 days), default 24 |
| `language` | no | Language of the page and of plural units, `en` or `de`, default `en`. Best always send it |

Recipes have their own address `api/recipes.php`, with the same `title`, `items` and `language`. Instead of
`expiresInHours` they have these fields, all optional:

| Field | Meaning |
| --- | --- |
| `servings` | 1 to 100, default 4. Best always send it |
| `minutes` | How long it takes |
| `steps` | List of texts, up to 50 |
| `image` | JPEG picture in Base64, at most 2 MiB |
| `shared` | `false` keeps the recipe private, `url` and `bringUrl` are `null` then. Default `true` |

In a list, if an item appears more than once, equal units are added up, in singular and plural: 1 `can` and 1 `can` become
“2 cans”. Units are not converted: 1 `kg` and 500 `g` become “1 kg (+ 500 g)”.

Limits, errors, listing and deleting are described in [openapi.yaml](openapi.yaml). The page “API” of the admin area
shows the same description, and you can try out every request there.

**Compatibility:** from version 1.0.0 on, within a major version, existing fields and addresses keep working. New optional fields may be
added to requests and responses, so please ignore response fields that you do not know. Unknown request fields are
rejected, so that typing errors do not go unnoticed. New languages and units may be added, and the wording of merged
entries and error messages may change. To handle errors, use the status and `errors[].pointer`.

## Security

- Passwords and tokens are only stored as hashes. After five failed attempts, signing in is blocked for up to
  15 minutes for that connection.
- Every valid token can create, list and delete all lists and recipes. Only give one to apps that you trust.
- **Switch the admin page off** when you do not need it. Nobody can sign in then, and your apps keep working. To
  switch it on again, delete `data/admin-off.php` on your web hosting. The web offers no way back.
- **Forgot your password?** Delete `data/account.php` on your web hosting and open the admin page. You can then create
  a new account with a new code from `data/setup-code.php`. Your tokens, lists and recipes stay.

## Where is the data stored?

Each list, recipe, picture and token is one small file in the `data` folder on your web hosting. Requesting such a file directly shows
nothing. A list is no longer available once it has expired. Its file is deleted when someone opens
the list or the admin page, or when the next list is created.

Anyone who knows the address of a list can read it until it expires, so do not put private information
into a list. When a list is imported, the Bring! server reads its page. The same goes for a recipe while you share it.

## Privacy

If you run Pass the List, you are responsible for it. This is what it stores or logs:

- cookies for signing in to the admin page and for its language, visitors of lists and recipes get none
- after a failed sign-in, a hash of the IP address in `data/attempts-….php`, deleted at one of the next attempts, and
  the IP address in the error log of PHP
- your user name, sign-in sessions, and the names of the tokens and when they were last used
- the lists themselves, until they expire, and the recipes, until you delete them

Your web server may also log every request, including the addresses of the lists. The pages load nothing from other
servers.

## Contributing

Bug reports and pull requests are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security
issues as described in [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE). Pass the List is an independent project and is not affiliated with or endorsed by Bring!.
Bring! is a trademark of its owner.
