<?php

use App\Models\User;
use App\Services\FinanceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$port = filter_var($argv[1] ?? 8032, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
if ($port === false) {
    fwrite(STDERR, "Usage: php scripts/serve-finance-demo.php [port] [--seed-only]\n");
    exit(1);
}

$root = dirname(__DIR__);
$demoDir = $root.'/storage/app/finance-demo';
if (! is_dir($demoDir) && ! mkdir($demoDir, 0700, true)) {
    throw new RuntimeException('Unable to create the finance demo directory.');
}

$database = $demoDir.'/ledger.sqlite';
if (! is_file($database) && ! touch($database)) {
    throw new RuntimeException('Unable to create the finance demo database.');
}

$credentialsFile = $demoDir.'/credentials.json';
if (is_file($credentialsFile)) {
    $credentials = json_decode(file_get_contents($credentialsFile), true, flags: JSON_THROW_ON_ERROR);
} else {
    $credentials = [
        'key' => 'base64:'.base64_encode(random_bytes(32)),
        'email' => 'finance-demo@example.test',
        'password' => bin2hex(random_bytes(12)),
    ];
    if (file_put_contents($credentialsFile, json_encode($credentials, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        throw new RuntimeException('Unable to store the local demo credentials.');
    }
    chmod($credentialsFile, 0600);
}

$url = 'http://127.0.0.1:'.$port;
foreach ([
    'APP_ENV' => 'local',
    'APP_DEBUG' => 'false',
    'APP_URL' => $url,
    'APP_KEY' => $credentials['key'],
    'APP_CONFIG_CACHE' => $demoDir.'/cache-config.php',
    'APP_ROUTES_CACHE' => $demoDir.'/cache-routes.php',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $database,
    'DB_URL' => '',
    'DB_CACHE_CONNECTION' => 'sqlite',
    'DB_CACHE_LOCK_CONNECTION' => 'sqlite',
    'SESSION_CONNECTION' => 'sqlite',
    'SESSION_COOKIE' => 'finance_demo_session',
    'SESSION_DRIVER' => 'database',
    'SESSION_SECURE_COOKIE' => 'false',
    'CACHE_STORE' => 'database',
    'SESSION_BLOCK_STORE' => 'database',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $_SERVER[$name] = $value;
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('The finance demo requires its own SQLite database.');
}
if ($kernel->call('migrate') !== 0) {
    fwrite(STDERR, $kernel->output());
    exit(1);
}

$entryTypes = [
    ['Campaign deposit', '1000', '2100', 620_000, 290_000],
    ['Production supplier', '5000', '1000', 258_000, 230_000],
    ['Studio retainer', '1000', '4000', 510_000, 310_000],
    ['Software subscriptions', '5000', '1000', 32_000, 49_000],
    ['Unpaid service invoice', '1100', '4000', 177_000, 280_000],
    ['Equipment rental', '5000', '1000', 124_000, 153_000],
    ['Client settlement', '1000', '1100', 22_000, 58_000],
    ['Creative milestone', '1000', '4000', 345_000, 250_000],
    ['Contractor payout', '5000', '1000', 289_000, 255_000],
    ['Project balance paid', '1000', '4000', 255_000, 195_000],
];

DB::transaction(function () use ($credentials, $entryTypes, $app): void {
    $actor = User::firstOrCreate(['email' => $credentials['email']], [
        'name' => 'Finance Demo',
        'password' => Hash::make($credentials['password']),
        'role' => User::ROLE_SUPER_ADMIN,
        'status' => 'active',
    ]);
    $finance = $app->make(FinanceService::class);
    $today = now()->startOfDay();
    for ($index = 0; $index < 100; $index++) {
        [$description, $debit, $credit, $baseCents, $variationCents] = $entryTypes[$index % count($entryTypes)];
        $currency = $index % 7 === 1 ? 'BDT' : 'USD';
        $cents = $baseCents + ($index * 79243 % $variationCents);
        if ($currency === 'BDT') {
            $cents *= 109;
        }
        $amount = sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
        $reference = sprintf('%03d', $index + 1);
        $finance->postBalancedJournal($actor, [
            'entry_date' => $today->copy()->subDays(intdiv((99 - $index) ** 2, 30))->toDateString(),
            'source_type' => 'demo',
            'idempotency_key' => 'finance-demo-v1-'.$reference,
            'description' => 'Demo '.$reference.' · '.$description,
            'original_currency' => $currency,
            'reporting_currency' => $currency,
            'lines' => [
                ['account_code' => $debit, 'debit' => $amount, 'credit' => '0'],
                ['account_code' => $credit, 'debit' => '0', 'credit' => $amount],
            ],
        ]);
    }
});

$count = DB::table('finance_journals')->where('idempotency_key', 'like', 'finance-demo-v1-%')->count();
echo "Seeded {$count} labeled transactions in the local finance demo.\n";
if (in_array('--seed-only', $argv, true)) {
    exit(0);
}

echo 'Finance demo: '.$url."/admin/finance\n";
echo 'Email: '.$credentials['email']."\n";
echo 'Password: '.$credentials['password']."\n";
$argv[1] = (string) $port;
require __DIR__.'/serve-fast.php';
