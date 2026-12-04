<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\InvoiceLifecycleService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateIssuedInvoicePdf implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $invoiceId, public readonly int $actorId) {}

    public function uniqueId(): string
    {
        return (string) $this->invoiceId;
    }

    public function handle(InvoiceLifecycleService $lifecycle): void
    {
        $lifecycle->generateOrRetryPdf(User::find($this->actorId, ['id']), $this->invoiceId, onlyPending: true);
    }
}
