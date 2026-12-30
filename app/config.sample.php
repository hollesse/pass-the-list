<?php
// Optional, mostly needed behind a proxy: copy this file to config.php and fill it in.
return [
    // Public address of this folder, for example https://example.org/pass-the-list
    // Leave empty to derive it from the request. With https:// the application relies on the proxy
    // to redirect all visitors to HTTPS.
    'baseUrl' => '',

    // Header in which your proxy sends the address of the visitor, for example X-Forwarded-For.
    // Without it, five failed attempts by anyone block signing in for everybody.
    // Only set it if all requests come through the proxy, otherwise the limit can be bypassed.
    'ipHeader' => '',

    // Whether the settings page can look for updates and install them. With false, only you can, for example with FTP.
    'updates' => true,
];
