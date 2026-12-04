<?php

namespace App\Support;

use App\Services\GeneralSettingsService;
use Illuminate\Support\Facades\DB;
use stdClass;

final class InvoiceDocument
{
    public static function seller(int $workspaceId): array
    {
        return array_intersect_key(app(GeneralSettingsService::class)->values($workspaceId), array_flip([
            'org_legal_name', 'org_address', 'org_tax_id', 'support_email',
        ]));
    }

    public static function issued(stdClass $invoice): array
    {
        $seller = json_decode($invoice->org_snapshot_json ?? 'null', true) ?? [];
        $customer = json_decode($invoice->customer_snapshot_json ?? 'null', true) ?? [];
        $items = json_decode($invoice->line_items_snapshot_json ?? 'null', true)
            ?? DB::table('invoice_items')->where('invoice_id', $invoice->id)->orderBy('sort_order')
                ->get()->map(static fn (object $item): array => (array) $item)->all();

        return [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'org_legal_name' => $seller['org_legal_name'] ?? 'FameWoven Operations LLC',
            'org_address' => $seller['org_address'] ?? '',
            'org_tax_id' => $seller['org_tax_id'] ?? '',
            'support_email' => $seller['support_email'] ?? '',
            'invoice_theme' => $seller['invoice_theme'] ?? 'light',
            'payment_platform' => $seller['payment_platform'] ?? '',
            'payment_account_name' => $seller['payment_account_name'] ?? '',
            'payment_account_reference' => $seller['payment_account_reference'] ?? '',
            'prepared_by' => $seller['prepared_by'] ?? '',
            'authorized_by' => $seller['authorized_by'] ?? '',
            'customer_name' => $customer['client_name'] ?? $invoice->client_name,
            'customer_billing_address' => $customer['client_address'] ?? $invoice->client_address ?? '',
            'customer_billing_email' => $customer['client_email'] ?? $invoice->client_email ?? '',
            'customer_contact_name' => $customer['contact_name'] ?? '',
            'customer_tax_id' => $customer['tax_id'] ?? '',
            'customer_reference' => $customer['reference'] ?? $invoice->reference ?? '',
            'project_reference' => $invoice->project_reference ?? '',
            'service_start_date' => $customer['service_start_date'] ?? '',
            'service_end_date' => $customer['service_end_date'] ?? '',
            'issue_date' => $invoice->issue_date ?? '',
            'due_date' => $invoice->due_date ?? '',
            'currency' => $invoice->currency ?? 'USD',
            'items' => $items,
            'subtotal' => $invoice->subtotal ?? '0.00',
            'discount' => $invoice->discount_amount ?? '0.00',
            'net' => $invoice->net_amount ?? $invoice->subtotal ?? '0.00',
            'tax_mode' => $invoice->tax_mode ?? 'none',
            'tax_rate' => $invoice->tax_rate ?? '0',
            'tax' => $invoice->tax_amount ?? '0.00',
            'total' => $invoice->total ?? '0.00',
            'terms' => $invoice->payment_terms ?? '',
            'notes' => $invoice->notes ?? '',
        ];
    }
}
