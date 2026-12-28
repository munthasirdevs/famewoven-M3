<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Models\Workspace;
use App\Services\PortalSession;
use App\Support\InvoiceDocument;
use App\Support\InvoiceWorkspace;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceWorkspaceController extends Controller
{
    public function __construct(private readonly PortalSession $sessions) {}

    public function staffIndex(Request $request): Response|RedirectResponse
    {
        if ($request->has('draft')) {
            abort_unless($this->sessions->portal($request) === Portal::Admin && $request->user()->can('manage-invoice-drafts'), 403);
            $draft = $request->query('draft');
            abort_unless(is_string($draft) && Str::isUuid($draft), 404);

            return redirect()->route('admin.invoice-drafts.edit', ['draft' => strtolower($draft)]);
        }

        return $this->index($request, Portal::Admin);
    }

    public function staffShow(Request $request, string $invoice): Response
    {
        return $this->show($request, Portal::Admin, $invoice);
    }

    public function clientIndex(Request $request): Response
    {
        return $this->index($request, Portal::Client);
    }

    public function clientShow(Request $request, string $invoice): Response
    {
        return $this->show($request, Portal::Client, $invoice);
    }

    private function index(Request $request, Portal $portal): Response
    {
        return $this->render($portal, 'invoices.index', function () use ($request, $portal): array {
            $asOf = now()->toDateTimeString();
            $scope = $this->scope($request, $portal, $asOf);
            $invoiceFilters = $this->filters($request, $portal);
            $filtered = InvoiceWorkspace::filter($scope, $invoiceFilters, $asOf);
            $isStaff = $portal === Portal::Admin;
            $entryType = ($invoiceFilters['entry_type'] ?? null) === 'expense' ? 'expense' : 'income';
            $showInvoices = $entryType !== 'expense';
            if ($isStaff && ! $showInvoices) {
                abort_unless($request->user()->can('access-finance'), 403);
            }

            return [
                'invoices' => $showInvoices ? InvoiceWorkspace::page($filtered, $invoiceFilters, $asOf, paymentActions: $isStaff) : null,
                'expenses' => $isStaff && $entryType !== 'income' ? $this->expenses($invoiceFilters) : null,
                'entryType' => $entryType,
                'invoiceFilters' => $invoiceFilters,
                'currencyTotals' => $isStaff ? [] : InvoiceWorkspace::currencyTotals($filtered, $asOf),
            ];
        });
    }

    private function expenses(array $filters): LengthAwarePaginator
    {
        $query = DB::table('finance_expenses')->where('workspace_id', Workspace::defaultId());

        match ($filters['payment'] ?? null) {
            'paid' => $query->where('status', 'posted'),
            'pending' => $query->whereIn('status', ['draft', 'submitted', 'approved']),
            default => $query,
        };
        if (isset($filters['from'])) {
            $query->where('incurred_date', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('incurred_date', '<=', $filters['to']);
        }
        if (isset($filters['q'])) {
            $pattern = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $search) => $search
                ->whereRaw("expense_number LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("vendor_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$pattern]));
        }

        return $query->orderByDesc('incurred_date')->orderByDesc('id')
            ->paginate(15, pageName: 'expenses_page')->appends(['view' => 'register'] + $filters);
    }

    private function show(Request $request, Portal $portal, string $id): Response
    {
        return $this->render($portal, 'invoices.show', function () use ($request, $portal, $id): array {
            $asOf = now()->toDateTimeString();
            $invoice = InvoiceWorkspace::find($this->scope($request, $portal, $asOf), $id, $asOf);
            $isStaff = $portal === Portal::Admin;

            return [
                'invoice' => $invoice,
                'invoiceDocument' => InvoiceDocument::issued(DB::table('invoices')->where('id', $invoice->id)->firstOrFail()),
                'payments' => DB::table('invoice_payments')->where('invoice_id', $invoice->id)->orderByDesc('id')->get(),
                'credits' => DB::table('invoice_credits')->where('invoice_id', $invoice->id)->orderByDesc('id')->get(),
                'refunds' => $isStaff ? DB::table('invoice_refunds')->where('invoice_id', $invoice->id)->orderByDesc('id')->get() : collect(),
                'deliveries' => $isStaff ? DB::table('invoice_deliveries')->where('invoice_id', $invoice->id)->orderByDesc('id')->get() : collect(),
                'ledgerEvents' => $isStaff ? DB::table('finance_ledger_events')->where('invoice_id', $invoice->id)->orderByDesc('id')->get() : collect(),
            ];
        });
    }

    private function render(Portal $portal, string $view, Closure $read): Response
    {
        $status = 200;
        try {
            $data = $read();
        } catch (QueryException $error) {
            Log::warning('Invoice workspace data unavailable.', ['failure_type' => $error::class]);
            $view = 'invoices.unavailable';
            $status = 503;
            $data = [];
        }

        return response()->view($view, [
            'portal' => $portal,
            'invoiceAudience' => $portal === Portal::Admin ? 'staff' : 'client',
        ] + $data, $status)->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin']);
    }

    private function scope(Request $request, Portal $portal, string $asOf): Builder
    {
        abort_unless($this->sessions->portal($request) === $portal, 403, '', ['Cache-Control' => 'private, no-store']);

        return InvoiceWorkspace::scope($portal === Portal::Client ? (int) $request->user()->getKey() : null, $asOf);
    }

    private function filters(Request $request, Portal $portal): array
    {
        $values = $request->query();
        $rules = [
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...(isset($values['from']) ? ['after_or_equal:from'] : [])],
            'project' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', Rule::in(['draft', 'issued', 'voided', 'outstanding'])],
        ];
        if ($portal === Portal::Admin) {
            $rules['client'] = ['nullable', 'integer', 'min:1'];
            $rules['entry_type'] = ['nullable', Rule::in(['all', 'income', 'expense'])];
            $rules['payment'] = ['nullable', Rule::in(['all', 'paid', 'pending'])];
        }

        try {
            $filters = Validator::make($values, $rules)->validate();
        } catch (ValidationException $error) {
            throw $error->redirectTo(route($portal->routeName('invoices.index')));
        }

        return array_filter($filters, static fn ($value): bool => $value !== null && $value !== '');
    }
}
