<?php

use App\Models\Workspace;
use App\Support\InvoiceDrafts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

// This file is loaded only by the guarded, disposable SQLite browser fixture.
if (PHP_SAPI !== 'cli' || ! isset($users['admin'], $users['client'])
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')) {
    throw new RuntimeException('Missing browser fixture.');
}

$workspace = Workspace::defaultId();
$admin = $users['admin']->id;
foreach ([[0, '1000', '4000', '300'], [1, '1000', '4000', '100'], [0, '5000', '1000', '50']] as [$months, $debit, $credit, $amount]) {
    app(\App\Services\FinanceService::class)->postBalancedJournal($users['admin'], [
        'entry_date' => now()->subMonthsNoOverflow($months)->toDateString(),
        'original_currency' => 'USD', 'reporting_currency' => 'USD',
        'lines' => [
            ['account_code' => $debit, 'debit' => $amount, 'credit' => '0'],
            ['account_code' => $credit, 'debit' => '0', 'credit' => $amount],
        ],
    ]);
}
$client = $users['client'];
$timestamps = ['created_at' => now(), 'updated_at' => now()];
$project = (string) Str::uuid();
$task = (string) Str::uuid();
$invitation = bin2hex(random_bytes(32));
$share = Str::random(48);

DB::table('onboarding_requests')->insert($timestamps + [
    'workspace_id' => $workspace, 'name' => 'New client', 'email' => 'new@example.test',
    'purpose' => 'client', 'role' => 'client', 'status' => 'pending_verification',
    'token_digest' => hash('sha256', $invitation), 'expires_at' => now()->addHour(),
]);
DB::table('work_projects')->insert($timestamps + [
    'id' => $project, 'workspace_id' => $workspace, 'owner_user_id' => $admin, 'created_by' => $admin,
    'title' => 'Product launch', 'submission_id' => Str::uuid(), 'request_hash' => hash('sha256', $project),
]);
DB::table('work_tasks')->insert($timestamps + [
    'id' => $task, 'project_id' => $project, 'created_by' => $admin, 'assignee_user_id' => $admin,
    'title' => 'Review the launch brief', 'status' => 'todo', 'deadline_kind' => 'none',
    'submission_id' => Str::uuid(), 'request_hash' => hash('sha256', $task),
]);
DB::table('work_task_client_shares')->insert([
    'id' => Str::uuid(), 'task_id' => $task, 'client_user_id' => $client->id, 'shared_by' => $admin,
    'client_title' => 'Review the launch brief', 'created_at' => now(),
]);
$invoice = DB::table('invoices')->insertGetId($timestamps + [
    'workspace_id' => $workspace, 'invoice_number' => 'INV-BROWSER-01', 'client_name' => $client->name,
    'client_id' => $client->id, 'client_email' => $client->email, 'shared_with_client_at' => now(),
    'issue_date' => today(), 'due_date' => today()->addMonth(), 'issued_at' => now(),
    'status' => 'issued', 'currency' => 'USD', 'total' => '5.00', 'balance_due' => '5.00',
]);
DB::table('invoice_deliveries')->insert($timestamps + [
    'delivery_id' => Str::uuid(), 'workspace_id' => $workspace, 'invoice_id' => $invoice,
    'recipient_email' => $client->email, 'status' => 'sent', 'access_token_hash' => hash('sha256', $share),
    'expires_at' => now()->addHour(), 'sent_by' => $admin, 'sent_at' => now(),
]);
$call = DB::table('strategy_calls')->insertGetId($timestamps + [
    'name' => 'Browser client', 'email' => $client->email, 'phone' => '5550100', 'company_name' => 'Sample team',
    'goal' => 'new-launch', 'budget' => 'Under $2K', 'details' => 'Help us launch our product.',
]);
$creator = DB::table('creator_applications')->insertGetId($timestamps + [
    'name' => 'Browser creator', 'email' => $users['influencer']->email, 'platform' => 'X',
    'handle' => 'sample', 'niche' => 'AI', 'audience_size' => '10000',
]);
$draft = InvoiceDrafts::create($workspace, $admin, (string) Str::uuid());
// Two editors start from the same revision. The second save opens the comparison view.
$conflict = (string) Str::uuid();
foreach ([(string) Str::uuid() => 'Launch brief', $conflict => 'Updated launch brief'] as $saveId => $notes) {
    InvoiceDrafts::save($workspace, $admin, $draft, $saveId, 1, ['notes' => $notes], hash('sha256', $notes));
}
$reset = Password::createToken($client);

return compact('project', 'task', 'invoice', 'draft', 'conflict', 'call', 'creator', 'invitation', 'share', 'reset');
