# Security

Please do not report security issues in a public issue. Use
[private vulnerability reporting](https://github.com/hollesse/pass-the-list/security/advisories/new) instead.

Only the latest release receives fixes. This is a spare-time project, so an answer may take a few days.

Things to know:

- Lists are public by design: anyone who knows the address can read them until they expire.
- `data/setup-code.php` proves that someone may create the admin account. Create the account right after uploading the files.
- Updates from the admin page are only installed if they are sealed with a valid key of the project, newer than the running version and confirmed with the password.
- The admin page can be switched off. Only deleting `data/admin-off.php` brings it back.
- The application only accepts passwords and tokens over HTTPS, except on the local computer.
