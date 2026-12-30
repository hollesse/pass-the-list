<?php
declare(strict_types=1);

// Delivers the styles, scripts and pictures that everybody needs. Their addresses do not reveal the version.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/assets.php';

sendAsset($_GET['file'] ?? null, PUBLIC_ASSETS);
