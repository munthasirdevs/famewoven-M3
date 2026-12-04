<?php

return [
    'queue_pdf_generation' => env('INVOICE_QUEUE_PDF_GENERATION', false),

    // Index owner-approved calculation policies by workspace ID and immutable policy version.
    'calculation_policies' => [],
];
