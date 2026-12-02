<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$siteUrl = rtrim(config('app.url'), '/');
if (($argv[1] ?? null) === '--assets') {
    $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
    foreach (['resources/css/storefront.css', 'resources/js/storefront.js', 'resources/css/app.css', 'resources/css/print-studio.css', 'resources/js/print-studio.js'] as $entry) {
        echo $siteUrl.'/build/'.$manifest[$entry]['file'].PHP_EOL;
    }
} else {
    echo $siteUrl;
}
