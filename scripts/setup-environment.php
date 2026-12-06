<?php

use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\ConsoleOutput;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

if (! is_file($root.'/.env') && ! copy($root.'/.env.example', $root.'/.env')) {
    exit(1);
}

$environment = Dotenv::createArrayBacked($root)->load();
if (filled($environment['APP_KEY'] ?? null)) {
    exit(0);
}

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (filled(config('app.key'))) {
    exit(0);
}

exit($kernel->call('key:generate', [], new ConsoleOutput));
