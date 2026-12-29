<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
    throw new RuntimeException('This fixture requires an isolated in-memory SQLite database.');
}
Artisan::call('migrate', ['--force' => true]);
$pages = [];
$paths = array_map(fn ($url) => parse_url($url, PHP_URL_PATH), \App\Support\PublicSeo::sitemapUrls());
foreach ([...$paths, '/collaboration?for=brands', '/cookie-preferences'] as $path) {
    $request = Request::create('http://localhost'.$path);
    $response = $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
    if (! $response->isSuccessful()) {
        throw new RuntimeException("Could not render {$path}.");
    }
    $pages[$path] = $response->getContent();
}
echo json_encode($pages, JSON_THROW_ON_ERROR);
