<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
header('Cache-Control: no-store');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/up') {http_response_code(200);exit('ok');}
$expected = getenv('DRILL_DIGEST');
if (getenv('APP_ENV') !== 'preflight' || !$expected || !hash_equals($expected, hash('sha256', $_SERVER['HTTP_X_ISKO_DRILL'] ?? ''))
    || time() - (int) file_get_contents('/tmp/isko-start') > 1800 || $_SERVER['HTTP_HOST'] !== getenv('RENDER_EXTERNAL_HOSTNAME')) {
    http_response_code(404);exit;
}
$file = '/var/www/html/storage/app/private/next-mail';
if ($path === '/delivery' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_file($file)) {http_response_code(204);exit;}
    $msg = file_get_contents($file);
    unlink($file);
    header('Content-Type: application/json');exit($msg);
}
if (!preg_match('~^/(register|login|logout|email/verify(?:/\d+/[a-f0-9]+)?|email/verification-notification|forgot-password|reset-password(?:/[a-zA-Z0-9]+)?|study|profile)$~D', $path)
    || (isset($_POST['email']) && $_POST['email'] !== 'release-inbox@example.test')) {
    http_response_code(403);exit;
}
define('LARAVEL_START', microtime(true));
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->terminating(function () use ($file) {
    foreach (Mail::mailer('array')->getSymfonyTransport()->messages() as $item) {
        $m = $item->getOriginalMessage();
        if (count($m->getTo()) === 1 && $m->getTo()[0]->getAddress() === 'release-inbox@example.test') {
            file_put_contents($file, json_encode(['Subject'=>$m->getSubject(),'HTMLPart'=>$m->getHtmlBody(),'TextPart'=>$m->getTextBody()]), LOCK_EX);
        }
    }
});
$app->handleRequest(Request::capture());
