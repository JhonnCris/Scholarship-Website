<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Negative control on a non-deploying branch only. Simulate an unsafe configuration in memory.
config(['app.debug' => true]);
// Check effective values, including cached config. Never print credentials.
$expected = [
    'app.env' => 'production', 'app.debug' => false, 'app.erasure_enabled' => false,
    'database.default' => 'pgsql', 'session.driver' => 'database',
    'session.secure' => true, 'session.encrypt' => true, 'session.http_only' => true,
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
    || ! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
    fwrite(STDERR, 'Check the application key, HTTPS origin and cookie policy.'.PHP_EOL);
    exit(1);
}
echo "Offline release configuration checks passed.\n";
