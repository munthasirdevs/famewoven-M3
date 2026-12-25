<?php

use App\Enums\Portal;
use App\Support\PublicSeo;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AnalyticsPreferenceController;
use App\Http\Controllers\AnalyticsRightsController;
use App\Http\Controllers\TrafficCollectorController;
use App\Http\Controllers\ClientWorkController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\PublicFormController;
use App\Http\Controllers\PublicVitalsController;
use App\Http\Controllers\InvoiceDraftController;
use App\Http\Controllers\InvoiceLifecycleController;
use App\Http\Controllers\InvoiceWorkspaceController;
use App\Http\Controllers\InvoiceTemplateController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardNotificationController;
use App\Http\Controllers\Admin\StrategyCallController;
use App\Http\Controllers\Admin\CreatorApplicationController;
use App\Http\Controllers\Admin\SubscriberController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\OnboardingReviewController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\TrafficController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SheetController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\WorkspaceOperationsController;
use App\Http\Controllers\Admin\GeneralSettingsController;
use App\Http\Controllers\Admin\GodSettingsController;
use App\Http\Controllers\Auth\AccountSecurityController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SecurityMethodController;
use App\Http\Controllers\Auth\OnboardingController;
use App\Http\Controllers\Auth\MultiFactorController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\Auth\PortalSessionController;
use App\Http\Middleware\TrackVisitorTraffic;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "web" middleware group. Enjoy building your app!
|--------------------------------------------------------------------------
*/

// Admin Authentication Routes (Guest accessible)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::get('/forgot-password', [PasswordRecoveryController::class, 'showRequest'])->name('password.request');
Route::post('/forgot-password', [PasswordRecoveryController::class, 'sendLink'])->name('password.email');
Route::get('/reset-password/{token}', [PasswordRecoveryController::class, 'showReset'])->name('password.reset');
Route::post('/reset-password', [PasswordRecoveryController::class, 'reset'])->name('password.update');
Route::get('/onboarding/{token}', [OnboardingController::class, 'showClaim'])->name('onboarding.show');
Route::post('/onboarding/{token}', [OnboardingController::class, 'claim'])->middleware('throttle:12,1')->name('onboarding.claim');

Route::get('/auth/session', PortalSessionController::class)->name('portal.session.status');
Route::post('/auth/session/activity', PortalSessionController::class)->name('portal.session.activity');

Route::get('/auth/google/{portal}/redirect', [GoogleController::class, 'start'])
    ->whereIn('portal', array_column(Portal::cases(), 'value'))
    ->middleware('throttle:12,1,google-start:')->block(30, 10)->name('google.start');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])
    ->middleware('throttle:20,1,google-return:')->block(30, 10)->name('google.callback');

Route::prefix('{portal}/security/methods')->whereIn('portal', array_column(Portal::cases(), 'value'))
    ->middleware(['role', 'throttle:10,1,security-methods:'])->name('security.')->controller(SecurityMethodController::class)
    ->group(function () {
        Route::post('/proof', 'proofOptions')->block(30, 10)->name('proof');
        Route::post('/', 'change')->block(30, 10)->name('change');
        Route::post('/authenticator', 'confirmApp')->block(30, 10)->name('confirm-app');
        Route::post('/passkey', 'registerKey')->block(30, 10)->name('register-key');
        Route::post('/passkey/confirm', 'confirmKey')->block(30, 10)->name('confirm-key');
    });

Route::prefix('auth/mfa')->name('mfa.')->group(function () {
    Route::get('/', [MultiFactorController::class, 'show'])->name('show');

    Route::middleware('throttle:24,1')->group(function () {
        Route::post('/passkey/assertion-options', [MultiFactorController::class, 'assertionOptions'])
            ->block(10, 10)->name('passkey.assertion');
        Route::post('/passkey/verify', [MultiFactorController::class, 'verify'])->block(10, 10)->name('passkey.verify');
        Route::post('/authenticator', [MultiFactorController::class, 'authenticateCode'])
            ->middleware('throttle:6,1,authenticator:')->block(10, 10)->name('authenticator');
        Route::post('/recovery', [MultiFactorController::class, 'recover'])->block(10, 10)->name('recovery');
    });

    Route::post('/cancel', [MultiFactorController::class, 'cancel'])->block(10, 10)->name('cancel');
});

foreach ([Portal::Influencer, Portal::Partner, Portal::Client] as $portal) {
    Route::prefix($portal->value)->name($portal->routeName(''))->group(function () use ($portal) {
        Route::get('/login', [AuthController::class, 'showLogin'])->defaults('portal', $portal->value)->name('login');
        Route::post('/login', [AuthController::class, 'login'])->defaults('portal', $portal->value)->name('login.submit');
        Route::get('/signup', [OnboardingController::class, 'showSignup'])->defaults('portal', $portal->value)->name('signup');
        Route::post('/signup', [OnboardingController::class, 'signup'])->defaults('portal', $portal->value)
            ->middleware('throttle:6,1')->name('signup.submit');
        Route::post('/logout', [AuthController::class, 'logout'])->defaults('portal', $portal->value)->name('logout');
        Route::get('/', [AuthController::class, 'showPortal'])->defaults('portal', $portal->value)
            ->middleware('role')->name('home');
        if ($portal === Portal::Client) {
            Route::middleware('role')->prefix('invoices')->name('invoices.')->group(function () use ($portal) {
                Route::get('/', [InvoiceWorkspaceController::class, 'clientIndex'])
                    ->defaults('portal', $portal->value)->name('index');
                Route::get('/{invoice}', [InvoiceWorkspaceController::class, 'clientShow'])
                    ->whereNumber('invoice')->defaults('portal', $portal->value)->name('show');
                Route::get('/{invoice}/pdf', [InvoiceLifecycleController::class, 'clientDownloadPdf'])
                    ->whereNumber('invoice')->defaults('portal', $portal->value)->name('pdf');
            });
            Route::middleware('role')->prefix('work')->name('work.')->controller(ClientWorkController::class)->group(function () use ($portal) {
                Route::get('/', 'index')->defaults('portal', $portal->value)->name('index');
                Route::get('/tasks/{task}', 'show')->whereUuid('task')->defaults('portal', $portal->value)->name('tasks.show');
                Route::post('/tasks/{task}/comments', 'storeComment')->whereUuid('task')->defaults('portal', $portal->value)->name('tasks.comments.store');
            });
        }
        Route::prefix('security')->name('security')->middleware('role')->group(function () use ($portal) {
            Route::get('/', [AccountSecurityController::class, 'show'])->defaults('portal', $portal->value)->name('');
            Route::post('/sessions/end-all', [AccountSecurityController::class, 'revokeAll'])
                ->defaults('portal', $portal->value)->name('.revoke-all');
            Route::post('/sessions/{sessionRecord}', [AccountSecurityController::class, 'revoke'])
                ->whereUuid('sessionRecord')->defaults('portal', $portal->value)->name('.revoke');
        });
    });
}

// Protected Admin Panel Routes
Route::middleware(['role'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('admin.dashboard');
    });

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/metrics', [DashboardController::class, 'metrics'])->name('dashboard.metrics');
    Route::post('/dashboard/preferences', [DashboardController::class, 'preferences'])->name('dashboard.preferences');
    Route::post('/dashboard/search', [DashboardController::class, 'search'])
        ->middleware('throttle:30,1,dashboard-search:')->name('dashboard.search');

    Route::middleware('can:view-work')->prefix('work')->name('work.')
        ->controller(\App\Http\Controllers\Admin\WorkController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/tasks', 'browse')->name('tasks.index');
            Route::get('/notifications', 'notifications')->name('notifications.index');
            Route::patch('/notifications/preferences', 'saveNoticePreferences')->name('notifications.preferences');
            Route::post('/task-filters', 'saveFilters')->name('tasks.filters');
            Route::patch('/tasks/{task}/transition', 'transitionTask')->whereUuid('task')->name('tasks.transition');
            Route::post('/tasks/{task}/comments', 'storeComment')->whereUuid('task')->name('tasks.comments.store');
            Route::post('/tasks/{task}/checklist', 'storeChecklistItem')->whereUuid('task')->name('tasks.checklist.store');
            Route::patch('/tasks/{task}/checklist/{item}', 'updateChecklistItem')->whereUuid(['task', 'item'])->name('tasks.checklist.update');
            Route::middleware('can:create-work')->group(function () {
                Route::get('/projects/create', 'createProject')->name('projects.create');
                Route::post('/projects', 'storeProject')->name('projects.store');
                Route::patch('/projects/{project}/lifecycle', [\App\Http\Controllers\Admin\WorkProjectLifecycleController::class, 'update'])
                    ->whereUuid('project')->name('projects.lifecycle');
                Route::delete('/projects/{project}/purge', [\App\Http\Controllers\Admin\WorkProjectLifecycleController::class, 'purge'])
                    ->whereUuid('project')->name('projects.purge');
                Route::get('/projects/{project}/tasks/create', 'createTask')->whereUuid('project')->name('tasks.create');
                Route::post('/projects/{project}/tasks', 'storeTask')->whereUuid('project')->name('tasks.store');
                Route::get('/tasks/{task}/subtasks/create', 'createSubtask')->whereUuid('task')->name('tasks.subtasks.create');
                Route::post('/tasks/{task}/subtasks', 'storeSubtask')->whereUuid('task')->name('tasks.subtasks.store');
                Route::post('/tasks/{task}/dependencies', 'storeDependency')->whereUuid('task')->name('tasks.dependencies.store');
                Route::delete('/tasks/{task}/dependencies/{prerequisite}', 'destroyDependency')->whereUuid(['task', 'prerequisite'])->name('tasks.dependencies.destroy');
                Route::patch('/tasks/{task}/status', 'moveTask')->whereUuid('task')->name('tasks.status');
                Route::patch('/tasks/{task}/assignment', 'updateAssignment')->whereUuid('task')->name('tasks.assignment');
                Route::get('/tasks/{task}/schedule', 'editSchedule')->whereUuid('task')->name('tasks.schedule.edit');
                Route::patch('/tasks/{task}/schedule', 'updateSchedule')->whereUuid('task')->name('tasks.schedule.update');
                Route::post('/tasks/{task}/recurrence', [\App\Http\Controllers\Admin\WorkTaskRecurrenceController::class, 'store'])
                    ->whereUuid('task')->name('tasks.recurrence.store');
                Route::delete('/tasks/{task}/recurrence', [\App\Http\Controllers\Admin\WorkTaskRecurrenceController::class, 'stop'])
                    ->whereUuid('task')->name('tasks.recurrence.stop');
                Route::post('/tasks/{task}/shares', 'storeShare')->whereUuid('task')->name('tasks.shares.store');
                Route::delete('/tasks/{task}/shares/{share}', 'destroyShare')->whereUuid(['task', 'share'])->name('tasks.shares.destroy');
            });
            Route::get('/projects/{project}', 'showProject')->whereUuid('project')->name('projects.show');
            Route::get('/tasks/{task}', 'showTask')->whereUuid('task')->name('tasks.show');
        });

    Route::middleware('can:view-work')->prefix('work')->name('work.presence.')
        ->controller(\App\Http\Controllers\Admin\WorkPresenceController::class)->group(function () {
            Route::post('/presence/heartbeat', 'heartbeat')->name('heartbeat');
            Route::get('/presence/settings', 'settings')->name('settings');
            Route::patch('/presence/settings', 'saveSettings')->name('save');
            Route::get('/projects/{project}/presence', 'project')->whereUuid('project')->name('project');
        });

    Route::middleware('can:view-staff-invoices')->prefix('invoices')->name('invoices.')->group(function () {
        Route::get('/', [InvoiceWorkspaceController::class, 'staffIndex'])->name('index');
        Route::get('/create', [InvoiceDraftController::class, 'create'])->name('create');
        Route::get('/{invoice}', [InvoiceWorkspaceController::class, 'staffShow'])->whereNumber('invoice')->name('show');
        Route::get('/{invoice}/pdf', [InvoiceLifecycleController::class, 'downloadPdf'])->whereNumber('invoice')->name('pdf');
        Route::post('/{invoice}/pdf/retry', [InvoiceLifecycleController::class, 'retryPdf'])->whereNumber('invoice')->name('pdf.retry');
        Route::post('/{invoice}/complete-payment', [InvoiceLifecycleController::class, 'completePayment'])->whereNumber('invoice')->name('complete-payment');
        Route::post('/{invoice}/payments', [InvoiceLifecycleController::class, 'recordPayment'])->whereNumber('invoice')->name('payments.store');
        Route::post('/{invoice}/payments/{payment}/confirm', [InvoiceLifecycleController::class, 'confirmPayment'])->whereNumber(['invoice', 'payment'])->name('payments.confirm');
        Route::post('/{invoice}/payments/{payment}/reverse', [InvoiceLifecycleController::class, 'reversePayment'])->whereNumber(['invoice', 'payment'])->name('payments.reverse');
        Route::post('/{invoice}/credits', [InvoiceLifecycleController::class, 'issueCredit'])->whereNumber('invoice')->name('credits.store');
        Route::post('/{invoice}/refunds', [InvoiceLifecycleController::class, 'recordRefund'])->whereNumber('invoice')->name('refunds.store');
        Route::post('/{invoice}/write-off', [InvoiceLifecycleController::class, 'writeOff'])->whereNumber('invoice')->name('write-off');
        Route::post('/{invoice}/void', [InvoiceLifecycleController::class, 'voidInvoice'])->whereNumber('invoice')->name('void');
        Route::post('/{invoice}/deliver', [InvoiceLifecycleController::class, 'deliver'])->whereNumber('invoice')->name('deliver');
    });

    // Feature 10: Finance System (strictly restricted to authorized finance/super_admin gate)
    Route::middleware('can:view-staff-invoices')->prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/reports/pdf', [FinanceController::class, 'downloadReportPdf'])->name('reports.pdf');
        Route::get('/{section}', [FinanceController::class, 'section'])
            ->whereIn('section', ['income', 'expenses', 'pending', 'reports', 'journals', 'periods', 'bank'])->name('section');
        Route::post('/sync-invoices', [FinanceController::class, 'syncInvoices'])->name('sync-invoices');
        Route::post('/journals', [FinanceController::class, 'postJournal'])->name('journals.store');
        Route::post('/expenses', [FinanceController::class, 'storeExpense'])->name('expenses.store');
        Route::post('/expenses/{expense}/approve', [FinanceController::class, 'approveExpense'])->whereUuid('expense')->name('expenses.approve');
        Route::post('/periods/{period}/close', [FinanceController::class, 'closePeriod'])->name('periods.close');
        Route::post('/periods/{period}/reopen', [FinanceController::class, 'reopenPeriod'])->name('periods.reopen');
        Route::post('/bank-imports', [FinanceController::class, 'importBank'])->name('bank-imports.store');
        Route::post('/exports', [FinanceController::class, 'createExport'])->name('exports.create');
        Route::get('/exports/{export}', [FinanceController::class, 'downloadExport'])->whereUuid('export')->name('exports.download');
    });

    Route::middleware('can:manage-invoice-templates')->prefix('invoice-templates')->name('invoice-templates.')->group(function () {
        Route::get('/', [InvoiceTemplateController::class, 'index'])->name('index');
        Route::prefix('{layout}')->where(['layout' => 'standard|detailed|compact'])->group(function () {
            Route::get('/edit', [InvoiceTemplateController::class, 'edit'])->name('edit');
            Route::post('/preview', [InvoiceTemplateController::class, 'storePreview'])->block(10, 10)->name('preview.store');
            Route::get('/preview/{preview}', [InvoiceTemplateController::class, 'showPreview'])
                ->whereUuid('preview')->block(10, 10)->name('preview.show');
            Route::post('/preview/{preview}/publish', [InvoiceTemplateController::class, 'publish'])
                ->whereUuid('preview')->block(10, 10)->name('publish');
            Route::get('/revisions/{revision}', [InvoiceTemplateController::class, 'showRevision'])
                ->whereNumber('revision')->name('revisions.show');
        });
    });

    Route::middleware('can:manage-invoice-drafts')->prefix('invoice-drafts')->name('invoice-drafts.')->group(function () {
        Route::get('/', [InvoiceDraftController::class, 'index'])->name('index');
        Route::post('/', [InvoiceDraftController::class, 'store'])->name('store');
        Route::get('/{draft}/edit', [InvoiceDraftController::class, 'edit'])->whereUuid('draft')->name('edit');
        Route::get('/{draft}/preview', [InvoiceDraftController::class, 'preview'])->whereUuid('draft')->name('preview');
        Route::post('/{draft}/issue', [InvoiceLifecycleController::class, 'issueDraft'])->whereUuid('draft')->name('issue');
        Route::patch('/{draft}/autosave', [InvoiceDraftController::class, 'autosave'])->whereUuid('draft')->name('autosave');
        Route::get('/{draft}/conflicts/{save}', [InvoiceDraftController::class, 'showConflict'])
            ->whereUuid(['draft', 'save'])->name('conflicts.show');
        Route::post('/{draft}/conflicts/{save}/reopen', [InvoiceDraftController::class, 'reopenConflict'])
            ->whereUuid(['draft', 'save'])->name('conflicts.reopen');
    });

    // Feature 7: Sheets & Workbooks
    Route::middleware('can:view-work')->prefix('sheets')->name('sheets.')->group(function () {
        Route::get('/', [SheetController::class, 'index'])->name('index');
        Route::post('/', [SheetController::class, 'store'])->name('store');
        Route::get('/{workbook}', [SheetController::class, 'show'])->whereUuid('workbook')->name('show');
        Route::post('/{workbook}/lease', [SheetController::class, 'acquireLease'])->whereUuid('workbook')->name('lease');
        Route::post('/{workbook}/cells', [SheetController::class, 'updateCells'])->whereUuid('workbook')->name('cells.update');
        Route::post('/{workbook}/tabs', [SheetController::class, 'addTab'])->whereUuid('workbook')->name('tabs.store');
        Route::post('/{workbook}/duplicate', [SheetController::class, 'duplicate'])->whereUuid('workbook')->name('duplicate');
        Route::patch('/{workbook}/rename', [SheetController::class, 'rename'])->whereUuid('workbook')->name('rename');
        Route::post('/{workbook}/archive', [SheetController::class, 'archive'])->whereUuid('workbook')->name('archive');
        Route::post('/{workbook}/restore', [SheetController::class, 'restore'])->whereUuid('workbook')->name('restore');
        Route::delete('/{workbook}', [SheetController::class, 'destroy'])->whereUuid('workbook')->name('destroy');
        Route::post('/{workbook}/protected-ranges', [SheetController::class, 'protectRange'])->whereUuid('workbook')->name('protected-ranges.store');
        Route::post('/{workbook}/shares', [SheetController::class, 'share'])->whereUuid('workbook')->name('shares.store');
        Route::post('/{workbook}/shares/{user}/revoke', [SheetController::class, 'revokeShare'])->whereUuid('workbook')->name('shares.revoke');
        Route::post('/{workbook}/personal-filter', [SheetController::class, 'personalFilter'])->whereUuid('workbook')->name('personal-filter');
        Route::post('/{workbook}/import', [SheetController::class, 'importCsv'])->whereUuid('workbook')->name('import');
        Route::get('/{workbook}/tabs/{tab}/export', [SheetController::class, 'exportCsv'])->whereUuid('workbook')->name('export');
        Route::post('/{workbook}/versions/{version}/restore', [SheetController::class, 'restoreVersion'])->whereUuid('workbook')->name('versions.restore');
    });

    // Feature 6: Form Builder
    Route::middleware('can:view-work')->prefix('forms')->name('forms.')->group(function () {
        Route::get('/', [FormController::class, 'index'])->name('index');
        Route::post('/', [FormController::class, 'store'])->name('store');
        Route::get('/{form}/edit', [FormController::class, 'edit'])->whereUuid('form')->name('edit');
        Route::post('/{form}/publish', [FormController::class, 'publish'])->whereUuid('form')->name('publish');
        Route::post('/{form}/clone', [FormController::class, 'clone'])->whereUuid('form')->name('clone');
        Route::get('/{form}/responses', [FormController::class, 'responses'])->whereUuid('form')->name('responses');
        Route::get('/{form}/export', [FormController::class, 'exportCsv'])->whereUuid('form')->name('export');
        Route::post('/{form}/responses/{response}/retry-sync', [FormController::class, 'retrySync'])->whereUuid(['form', 'response'])->name('responses.retry-sync');
        Route::delete('/{form}/responses/{response}', [FormController::class, 'deleteResponse'])->whereUuid(['form', 'response'])->name('responses.destroy');
        Route::post('/{form}/shares', [FormController::class, 'share'])->whereUuid('form')->name('shares.store');
        Route::post('/{form}/shares/{user}/revoke', [FormController::class, 'revokeShare'])->whereUuid('form')->name('shares.revoke');
    });

    // Feature 8: Documents
    Route::middleware('can:view-work')->prefix('documents')->name('documents.')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->name('index');
        Route::post('/', [DocumentController::class, 'store'])->name('store');
        Route::post('/folders', [DocumentController::class, 'createFolder'])->name('folders.store');
        Route::get('/{document}', [DocumentController::class, 'show'])->whereUuid('document')->name('show');
        Route::post('/{document}/lease', [DocumentController::class, 'acquireLease'])->whereUuid('document')->name('lease');
        Route::post('/{document}/save', [DocumentController::class, 'save'])->whereUuid('document')->name('save');
        Route::post('/{document}/review-status', [DocumentController::class, 'reviewStatus'])->whereUuid('document')->name('review-status');
        Route::post('/{document}/duplicate', [DocumentController::class, 'duplicate'])->whereUuid('document')->name('duplicate');
        Route::post('/{document}/comments', [DocumentController::class, 'comment'])->whereUuid('document')->name('comments.store');
        Route::post('/{document}/comments/{comment}/resolve', [DocumentController::class, 'resolveComment'])->whereUuid(['document', 'comment'])->name('comments.resolve');
        Route::post('/{document}/versions/{version}/restore', [DocumentController::class, 'restoreVersion'])->whereUuid('document')->name('versions.restore');
        Route::post('/{document}/shares', [DocumentController::class, 'share'])->whereUuid('document')->name('shares.store');
        Route::post('/{document}/shares/{share}/revoke', [DocumentController::class, 'revokeShare'])->whereUuid('document')->name('shares.revoke');
        Route::get('/{document}/export-pdf', [DocumentController::class, 'exportPdf'])->whereUuid('document')->name('export-pdf');
    });

    Route::get('/security', [AccountSecurityController::class, 'show'])->name('security');
    Route::post('/security/sessions/end-all', [AccountSecurityController::class, 'revokeAll'])->name('security.revoke-all');
    Route::post('/security/sessions/{sessionRecord}', [AccountSecurityController::class, 'revoke'])
        ->whereUuid('sessionRecord')->name('security.revoke');

    // Client intake
    Route::get('/clients', [StrategyCallController::class, 'index'])->name('strategy-calls.index');
    Route::post('/clients', [StrategyCallController::class, 'store'])->name('strategy-calls.store')->middleware('role:super_admin,admin,editor');
    Route::get('/clients/access', [OnboardingReviewController::class, 'portalRequests'])->defaults('intakePortal', Portal::Client->value)
        ->name('strategy-calls.access')->middleware('role:super_admin,admin');
    Route::get('/clients/partner-access', [OnboardingReviewController::class, 'portalRequests'])->defaults('intakePortal', Portal::Partner->value)
        ->name('strategy-calls.partner-access')->middleware('role:super_admin,admin');
    Route::get('/strategy-calls', [StrategyCallController::class, 'index'])->name('strategy-calls.legacy-index');
    Route::get('/strategy-calls/export', [StrategyCallController::class, 'export'])->name('strategy-calls.export')->middleware('role:super_admin,admin');
    Route::get('/strategy-calls/{strategyCall}', [StrategyCallController::class, 'show'])->name('strategy-calls.show');
    Route::patch('/strategy-calls/{strategyCall}', [StrategyCallController::class, 'update'])->name('strategy-calls.update')->middleware('role:super_admin,admin,editor');

    // Creator Applications
    Route::get('/creators', [CreatorApplicationController::class, 'index'])->name('creators.index');
    Route::post('/creators', [CreatorApplicationController::class, 'store'])->name('creators.store')->middleware('role:super_admin,admin,editor');
    Route::get('/creators/access', [OnboardingReviewController::class, 'portalRequests'])->defaults('intakePortal', Portal::Influencer->value)
        ->name('creators.access')->middleware('role:super_admin,admin');
    Route::get('/creators/export', [CreatorApplicationController::class, 'export'])->name('creators.export')->middleware('role:super_admin,admin');
    Route::get('/creators/{creator}', [CreatorApplicationController::class, 'show'])->name('creators.show');
    Route::patch('/creators/{creator}', [CreatorApplicationController::class, 'update'])->name('creators.update')->middleware('role:super_admin,admin,editor');

    // Newsletter Subscribers
    Route::get('/subscribers', [SubscriberController::class, 'index'])->name('subscribers.index');
    Route::post('/subscribers', [SubscriberController::class, 'store'])->name('subscribers.store')->middleware('role:super_admin,admin,editor');
    Route::get('/subscribers/export', [SubscriberController::class, 'export'])->name('subscribers.export')->middleware('role:super_admin,admin');
    Route::patch('/subscribers/{subscriber}/toggle', [SubscriberController::class, 'toggle'])->name('subscribers.toggle')->middleware('role:super_admin,admin,editor');
    Route::delete('/subscribers/{subscriber}', [SubscriberController::class, 'destroy'])->name('subscribers.destroy')->middleware('role:super_admin,admin');

    // Traffic & Visitor Intelligence
    Route::get('/traffic', [TrafficController::class, 'index'])->name('traffic.index');
    Route::get('/traffic/snapshot', [TrafficController::class, 'snapshot'])->middleware('throttle:30,1,traffic-snapshot:')->name('traffic.snapshot');
    Route::get('/traffic/visitors', [TrafficController::class, 'visitors'])->name('traffic.visitors');
    Route::get('/traffic/export', [TrafficController::class, 'export'])->name('traffic.export')->middleware('role:super_admin,admin');
    Route::post('/traffic/purge', [TrafficController::class, 'purge'])->name('traffic.purge')->middleware('role:super_admin,admin');
    Route::post('/traffic/rights/access', [TrafficController::class, 'rightsAccess'])->name('traffic.rights.access')->middleware('role:super_admin,admin');
    Route::post('/traffic/rights/delete', [TrafficController::class, 'rightsErase'])->name('traffic.rights.delete')->middleware('role:super_admin,admin');

    // Activity Logs & Audit Trail
    Route::get('/logs/activity', [LogController::class, 'activityLogs'])->name('logs.activity');
    Route::get('/logs/activity/export', [LogController::class, 'exportActivityLogs'])->name('logs.activity.export')->middleware('role:super_admin,admin');

    // System Logs (Laravel Log Viewer) & IP Security
    Route::middleware(['role:super_admin,admin'])->group(function () {
        Route::get('/logs/login-history', [\App\Http\Controllers\Admin\IpSecurityController::class, 'index'])->name('logs.login-history');
        Route::post('/security/ip-rules', [\App\Http\Controllers\Admin\IpSecurityController::class, 'storeRule'])->name('security.ip-rules.store');
        Route::delete('/security/ip-rules/{ipRule}', [\App\Http\Controllers\Admin\IpSecurityController::class, 'destroyRule'])->name('security.ip-rules.destroy');
        Route::get('/logs/system', [LogController::class, 'systemLogs'])->name('logs.system');
        Route::get('/logs/system/download', [LogController::class, 'downloadSystemLogs'])->name('logs.system.download');
        Route::post('/logs/system/clear', [LogController::class, 'clearSystemLogs'])->name('logs.system.clear');
    });

    // User Governance & RBAC (Admin / Super Admin only)
    Route::middleware(['role:super_admin,admin'])->group(function () {
        Route::get('/governance/runbook', [WorkspaceOperationsController::class, 'runbook'])->name('governance.runbook');
        Route::post('/governance/backups/verify', [WorkspaceOperationsController::class, 'verifyBackup'])->name('governance.backups.verify');
        Route::post('/files', [WorkspaceOperationsController::class, 'uploadFile'])->name('files.upload');
        Route::get('/files/{file}/download', [WorkspaceOperationsController::class, 'downloadFile'])->whereUuid('file')->name('files.download');
        Route::get('/notifications', [DashboardNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read', [DashboardNotificationController::class, 'read'])->name('notifications.read');
        Route::get('/onboarding', [OnboardingReviewController::class, 'index'])->name('onboarding.index');
        Route::post('/onboarding/{onboarding}/approve', [OnboardingReviewController::class, 'approve'])->name('onboarding.approve');
        Route::post('/onboarding/{onboarding}/deny', [OnboardingReviewController::class, 'deny'])->name('onboarding.deny');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->middleware('throttle:staff-invite')->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });

    // General Settings (Feature 11)
    Route::middleware('can:manage-general-settings')->prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [GeneralSettingsController::class, 'index'])->name('index');
        Route::patch('/', [GeneralSettingsController::class, 'update'])->name('update');
        Route::post('/preview-formatting', [GeneralSettingsController::class, 'previewFormatting'])->name('preview-formatting');
        Route::post('/revisions/{revisionId}/rollback', [GeneralSettingsController::class, 'rollback'])->name('rollback');
        Route::post('/privacy/propose', [GeneralSettingsController::class, 'proposePrivacyRetention'])->name('privacy.propose');
        Route::post('/connections/{connection}/disconnect', [GeneralSettingsController::class, 'disconnectConnection'])
            ->whereNumber('connection')
            ->name('connections.disconnect');
    });

    // God Settings (Feature 12 — Designated Owners Only)
    Route::middleware('can:manage-god-settings')->prefix('god-settings')->name('god-settings.')->group(function () {
        Route::get('/reauth', [GodSettingsController::class, 'reauthForm'])->name('reauth');
        Route::post('/reauth', [GodSettingsController::class, 'reauthVerify'])->middleware('throttle:admin-reauth')->name('reauth.verify');
        Route::get('/', [GodSettingsController::class, 'index'])->name('index');
        Route::post('/propose', [GodSettingsController::class, 'propose'])->name('propose');
        Route::post('/proposals/{proposalId}/approve', [GodSettingsController::class, 'approve'])->name('proposals.approve');
        Route::post('/proposals/{proposalId}/apply', [GodSettingsController::class, 'apply'])->name('proposals.apply');
        Route::post('/snapshots', [GodSettingsController::class, 'createSnapshot'])->name('snapshots.store');
        Route::post('/snapshots/{snapshotId}/dry-run', [GodSettingsController::class, 'restoreDryRun'])->name('snapshots.dry-run');
        Route::get('/audit/export', [GodSettingsController::class, 'exportAudit'])->name('audit.export');
    });

    // Staff Profile & Password
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::patch('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:password-update')->name('profile.password');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::get('/profile/avatar/{user}', [ProfileController::class, 'showAvatar'])->whereNumber('user')->name('profile.avatar.show');
    Route::patch('/profile/one-ip', [ProfileController::class, 'updateOneIpLock'])->name('profile.one-ip');

    // Staff and Role Management
    Route::middleware('role:super_admin,admin')->prefix('staff')->name('staff.')->group(function () {
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::get('/invite', [StaffController::class, 'invite'])->name('invite');
        Route::post('/invite', [StaffController::class, 'storeInvite'])->middleware('throttle:staff-invite')->name('store-invite');
        Route::get('/{user}/access-review', [StaffController::class, 'accessReview'])->name('access-review');
        Route::post('/{user}/revoke', [StaffController::class, 'revoke'])->name('revoke');
        Route::post('/{user}/suspend', [StaffController::class, 'suspend'])->name('suspend');
        Route::post('/{user}/restore', [StaffController::class, 'restore'])->name('restore');
        Route::post('/{user}/temporary-access', [StaffController::class, 'grantTemporaryAccess'])->name('temporary-access');
        Route::post('/{user}/apply-role-changes', [StaffController::class, 'applyRoleChanges'])->name('apply-role-changes');
        Route::post('/{user}/sessions/terminate-all', [StaffController::class, 'terminateAllSessions'])->name('sessions.terminate-all');
        Route::post('/{user}/sessions/{sessionRecord}/terminate', [StaffController::class, 'terminateSession'])->whereUuid('sessionRecord')->name('sessions.terminate');
    });
});

// Core Public Pages
Route::get('/', function () {
    return view('home');
})->name('home');

Route::get('/about', function () {
    return view('about');
})->name('about');

Route::get('/privacy', fn () => view('legal.privacy'))->name('legal.privacy');
Route::get('/terms', fn () => view('legal.terms'))->name('legal.terms');
Route::get('/cookie-preferences', fn () => view('legal.cookies'))->name('legal.cookies');

Route::get('/contact', [InquiryController::class, 'showContact'])->name('contact');
Route::post('/contact', [InquiryController::class, 'storeStrategyCall'])->middleware('throttle:public-forms')->name('contact.store');

Route::get('/creators', [InquiryController::class, 'showCreators'])->name('creators');
Route::post('/creators', [InquiryController::class, 'storeCreatorApplication'])->middleware('throttle:public-forms')->name('creators.store');

Route::post('/subscribe', [NewsletterController::class, 'store'])->middleware('throttle:public-forms')->name('newsletter.store');
Route::get('/invoices/shared/{token}', [InvoiceLifecycleController::class, 'showShared'])
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->name('invoices.shared');

Route::get('/forms/{slug}', [PublicFormController::class, 'show'])->name('forms.public.show');
Route::post('/forms/{slug}/submit', [PublicFormController::class, 'submit'])
    ->middleware('throttle:20,1,form-submit:')
    ->name('forms.public.submit');
Route::get('/documents/shared/{token}', [DocumentController::class, 'showShared'])
    ->where('token', '[A-Za-z0-9]{20,64}')
    ->name('documents.shared');
Route::post('/privacy/analytics-preference', AnalyticsPreferenceController::class)
    ->withoutMiddleware(TrackVisitorTraffic::class)
    ->name('privacy.analytics-preference');
Route::post('/telemetry/web-vitals', PublicVitalsController::class)
    ->withoutMiddleware(TrackVisitorTraffic::class)
    ->middleware('throttle:30,1,web-vitals:')->name('telemetry.web-vitals');
Route::get('/privacy/analytics-data', [AnalyticsRightsController::class, 'export'])
    ->withoutMiddleware(TrackVisitorTraffic::class)
    ->name('privacy.analytics-data');
Route::post('/privacy/analytics-delete', [AnalyticsRightsController::class, 'erase'])
    ->withoutMiddleware(TrackVisitorTraffic::class)
    ->name('privacy.analytics-delete');
Route::post('/telemetry/events', TrafficCollectorController::class)
    ->withoutMiddleware(TrackVisitorTraffic::class)
    ->middleware('throttle:telemetry-events')
    ->name('traffic.collect');

// Services Catalog & Subpages
Route::prefix('services')->name('services.')->group(function () {
    Route::get('/', function () {
        return view('services.index');
    })->name('index');

    Route::get('/index', fn () => redirect()->route('services.index', [], 301));

    Route::get('/{slug}', function (string $slug) {
        abort_unless(isset(config('service_catalog')[$slug]), 404);

        return view('services.'.$slug, ['serviceSlug' => $slug]);
    })->name('show');
});

// Work Portfolio
Route::prefix('work')->name('work.')->group(function () {
    Route::get('/', function () {
        return view('work.index');
    })->name('index');

    Route::get('/case-study', function () {
        return view('work.case-study');
    })->name('case-study');

    Route::get('/{slug}', function (string $slug) {
        $studies = config('case_studies', []);
        abort_unless(isset($studies[$slug]), 404);

        return view('work.show', ['study' => $studies[$slug]]);
    })->name('show');
});

// Insights
Route::get('/insights', function () {
    return view('insights.index');
})->name('insights');

Route::get('/insights/{slug}', function (string $slug) {
    $articles = config('insights', []);
    abort_unless(isset($articles[$slug]), 404);

    return view('insights.show', ['article' => $articles[$slug]]);
})->name('insights.show');

// SEO Endpoints
Route::get('/sitemap.xml', function () {
    return response()->view('sitemap', ['urls' => PublicSeo::sitemapUrls()], 200, [
        'Content-Type' => 'application/xml; charset=UTF-8',
    ]);
})->name('sitemap');

Route::get('/robots.txt', function () {
    $path = public_path('robots.txt');
    abort_unless(is_file($path), 404);

    return response(file_get_contents($path) ?: '', 200, ['Content-Type' => 'text/plain']);
});

// Fallback Route (404 Page)
Route::fallback(function () {
    return response()->view('errors.404', [], 404);
});
