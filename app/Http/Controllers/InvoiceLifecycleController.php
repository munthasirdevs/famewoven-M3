<?php

namespace App\Http\Controllers;

use App\Enums\Portal;
use App\Services\InvoiceLifecycleService;
use App\Services\PortalSession;
use App\Support\InvoiceWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class InvoiceLifecycleController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'strict-origin'];

    public function __construct(
        private readonly InvoiceLifecycleService $lifecycle,
        private readonly PortalSession $sessions
    ) {}

    public function issueDraft(Request $request, string $draft): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage-invoice-drafts');
        abort_unless($this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        $draft = strtolower($draft);
        $returnRoute = $request->input('entry_origin') === 'preview' ? 'admin.invoice-drafts.preview' : 'admin.invoice-drafts.edit';
        $markPaid = $request->input('payment_state') === 'paid';
        try {
            $validated = $request->validate([
                'issue_id' => ['required', 'uuid'],
                'draft_revision' => ['nullable', 'integer', 'min:1'],
                'client_id' => ['nullable', 'integer', 'exists:users,id'],
                'simulate_pdf_failure' => ['nullable', 'boolean'],
                'payment_state' => ['nullable', 'string', 'in:pending,paid'],
            ]);

            $invoice = $this->lifecycle->issueFromDraft(
                $request->user(),
                $draft,
                strtolower($validated['issue_id']),
                isset($validated['client_id']) ? (int) $validated['client_id'] : null,
                (bool) ($validated['simulate_pdf_failure'] ?? false),
                isset($validated['draft_revision']) ? (int) $validated['draft_revision'] : null,
                markPaid: $markPaid,
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route($returnRoute, $draft));
        } catch (HttpExceptionInterface $exception) {
            if (! $markPaid || $request->expectsJson() || $exception->getStatusCode() !== 409) {
                throw $exception;
            }

            return redirect()->route($returnRoute, $draft)->withInput()->withErrors(['payment_state' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['invoice' => $invoice], 201, self::HEADERS);
        }

        return redirect()
            ->route('admin.invoices.show', $invoice->id)
            ->with('success', "Issued invoice {$invoice->invoice_number} (PDF state: {$invoice->pdf_status}).");
    }

    public function retryPdf(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        abort_unless($this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        $updated = $this->lifecycle->generateOrRetryPdf(
            $request->user(),
            $invoice,
            $request->boolean('simulate_pdf_failure')
        );

        if ($request->expectsJson()) {
            return response()->json(['invoice' => $updated], $updated->pdf_status === 'ready' ? 200 : 500, self::HEADERS);
        }

        return redirect()
            ->route('admin.invoices.show', $invoice)
            ->with($updated->pdf_status === 'ready' ? 'success' : 'error', "PDF generation status: {$updated->pdf_status}.");
    }

    public function downloadPdf(Request $request, int $invoice): BinaryFileResponse|StreamedResponse
    {
        Gate::authorize('view-staff-invoices');
        abort_unless($this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);

        return $this->servePdf($request, $invoice, null);
    }

    public function clientDownloadPdf(Request $request, int $invoice): BinaryFileResponse|StreamedResponse
    {
        abort_unless($this->sessions->portal($request) === Portal::Client, 403, '', self::HEADERS);

        return $this->servePdf($request, $invoice, (int) $request->user()->getKey());
    }

    public function completePayment(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        abort_unless($this->sessions->portal($request) === Portal::Admin, 403, '', self::HEADERS);
        $register = InvoiceWorkspace::registerReturnUrl($request->input('register_entry_type'), $request->input('register_payment'));

        try {
            $validated = $request->validate([
                'expected_outstanding' => ['nullable', 'string', 'regex:/\A[0-9]{1,12}\.[0-9]{2}\z/'],
            ]);
            $payment = $this->lifecycle->completePayment($request->user(), $invoice, $validated['expected_outstanding'] ?? null);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($register);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 409 || $request->expectsJson()) {
                throw $exception;
            }

            return redirect()->to($register, 302, self::HEADERS)
                ->withErrors(['invoice' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['payment' => $payment], 200, self::HEADERS);
        }

        return redirect()->to($register, 302, self::HEADERS)
            ->with('success', $payment === null ? 'This invoice has no outstanding balance.' : 'Payment recorded and invoice marked complete.');
    }

    public function recordPayment(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'payment_method' => ['required', 'string', 'max:50'],
            'source' => ['nullable', 'string', 'in:manual,stripe,bank'],
            'provider_account_id' => ['nullable', 'string', 'max:100'],
            'source_transaction_id' => ['nullable', 'string', 'max:120'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'payment_date' => ['nullable', 'date'],
            'confirmed' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->lifecycle->recordPayment($request->user(), $invoice, $validated);

        if ($request->expectsJson()) {
            return response()->json(['payment' => $payment], 201, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Payment recorded.');
    }

    public function confirmPayment(Request $request, int $invoice, int $payment): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $confirmed = $this->lifecycle->confirmPayment($request->user(), $payment, $invoice);

        if ($request->expectsJson()) {
            return response()->json(['payment' => $confirmed], 200, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Pending payment confirmed.');
    }

    public function reversePayment(Request $request, int $invoice, int $payment): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $reversed = $this->lifecycle->reversePayment($request->user(), $payment, $validated['reason'], $invoice);

        if ($request->expectsJson()) {
            return response()->json(['payment' => $reversed], 200, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Payment allocation reversed cleanly.');
    }

    public function issueCredit(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $credit = $this->lifecycle->issueCreditNote($request->user(), $invoice, (string) $validated['amount'], $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json(['credit' => $credit], 201, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', "Issued credit note {$credit->credit_number}.");
    }

    public function recordRefund(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'string', 'max:50'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $refund = $this->lifecycle->recordRefund($request->user(), $invoice, $validated);

        if ($request->expectsJson()) {
            return response()->json(['refund' => $refund], 201, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Refund recorded with evidence.');
    }

    public function writeOff(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $updated = $this->lifecycle->writeOff($request->user(), $invoice, $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json(['invoice' => $updated], 200, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', 'Invoice marked as Written off (collection status preserved).');
    }

    public function voidInvoice(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $voided = $this->lifecycle->voidInvoice($request->user(), $invoice, $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json(['invoice' => $voided], 200, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('success', "Voided invoice {$voided->invoice_number}.");
    }

    public function deliver(Request $request, int $invoice): JsonResponse|RedirectResponse
    {
        Gate::authorize('view-staff-invoices');
        $validated = $request->validate([
            'recipient_email' => ['required', 'email', 'max:254'],
            'expires_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
        ]);

        $delivery = $this->lifecycle->deliver(
            $request->user(),
            $invoice,
            $validated['recipient_email'],
            (int) ($validated['expires_hours'] ?? 48)
        );

        if ($request->expectsJson()) {
            return response()->json([
                'delivery' => $delivery['delivery'],
                'share_url' => route('invoices.shared', ['token' => $delivery['token']]),
                'expires_at' => $delivery['expires_at'],
            ], 201, self::HEADERS);
        }

        return redirect()->route('admin.invoices.show', $invoice)
            ->with('success', 'Invoice delivery link generated (valid for '.($validated['expires_hours'] ?? 48).'h).');
    }

    public function showShared(string $token): Response
    {
        $invoice = $this->lifecycle->resolveSharedToken($token);

        return response(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Shared Invoice '.$invoice->invoice_number.'</title></head>'
            .'<body style="background:#080A07;color:#F2F5EC;font-family:system-ui,sans-serif;padding:32px;">'
            .'<main style="max-width:680px;margin:0 auto;background:#0E120C;border:1px solid rgba(255,255,255,.15);border-radius:18px;padding:28px;">'
            .'<h1 style="color:#D4F54F;margin-top:0;">'.e($invoice->invoice_number).'</h1>'
            .'<p>Customer: '.e($invoice->client_name).'</p>'
            .'<p>Total: '.e((string) $invoice->total).' '.e((string) $invoice->currency).'</p>'
            .'<p>Status: '.e(strtoupper((string) $invoice->status)).'</p>'
            .'</main></body></html>',
            200,
            self::HEADERS
        );
    }

    private function servePdf(Request $request, int $invoiceId, ?int $clientId): BinaryFileResponse
    {
        $asOf = now()->toDateTimeString();
        $scoped = InvoiceWorkspace::find(InvoiceWorkspace::scope($clientId, $asOf), (string) $invoiceId, $asOf);
        $raw = DB::table('invoices')->where('id', $scoped->id)->firstOrFail();

        if ($raw->pdf_status !== 'ready' || ! $raw->pdf_path || ! Storage::disk('local')->exists($raw->pdf_path)) {
            $raw = $this->lifecycle->generateOrRetryPdf($request->user(), (int) $raw->id);
        }

        abort_unless($raw->pdf_status === 'ready' && $raw->pdf_path && Storage::disk('local')->exists($raw->pdf_path), 503, 'PDF unavailable; retry generation.', self::HEADERS);

        return response()->file(
            Storage::disk('local')->path($raw->pdf_path),
            array_merge(self::HEADERS, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.Str::slug($raw->invoice_number).'.pdf"',
            ])
        );
    }
}
