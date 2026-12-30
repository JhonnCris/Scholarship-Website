<?php

use App\Identity\StudentErasure;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Check effective values, including cached config. Never print credentials.
$expected = [
    'app.env' => 'production', 'app.debug' => false, 'app.erasure_enabled' => false,
    'database.default' => 'pgsql', 'session.driver' => 'database',
    'session.secure' => true, 'session.encrypt' => true, 'session.http_only' => true,
    'session.domain' => null, 'cache.default' => 'database', 'mail.default' => 'array',
    'discovery.official' => true, 'discovery.automatic_publication' => false,
    'discovery.collection_enabled' => false,
];
foreach ($expected as $name => $value) {
    if (config($name) !== $value) {
        fwrite(STDERR, 'Release configuration rejected for '.$name.PHP_EOL);
        exit(1);
    }
}
$url = config('app.url');
if (! filled(config('app.key')) || ! filter_var($url, FILTER_VALIDATE_URL)
    || parse_url($url, PHP_URL_SCHEME) !== 'https'
    || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null
    || parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null
    || parse_url($url, PHP_URL_PATH) !== null
    || StudentErasure::holdCount() === null
    || ! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
    fwrite(STDERR, 'Check the application key, HTTPS origin, cookie policy and retention holds.'.PHP_EOL);
    exit(1);
}
echo "Offline release configuration checks passed.\n";
