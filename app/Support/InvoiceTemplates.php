<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;

class InvoiceTemplates
{
    public const LAYOUT_VERSION = 1;

    public const SPACING = ['compact', 'standard', 'roomy'];

    public const OPTIONAL_FIELDS = ['project_reference', 'service_period', 'notes'];

    public const LAYOUTS = [
        'standard' => ['name' => 'Standard', 'spacing' => 'standard', 'optional_fields' => ['project_reference', 'notes']],
        'detailed' => ['name' => 'Detailed Services', 'spacing' => 'roomy', 'optional_fields' => self::OPTIONAL_FIELDS],
        'compact' => ['name' => 'Compact', 'spacing' => 'compact', 'optional_fields' => []],
    ];

    public const SAMPLE = [
        'number' => 'SAMPLE-001',
        'seller' => 'Example Studio',
        'seller_address' => '100 Example Avenue, Sample City',
        'customer' => 'Example Customer',
        'customer_address' => '200 Sample Road, Sample City',
        'issue_date' => '2026-03-02',
        'due_date' => '2026-03-16',
        'currency' => 'BDT',
        'line_items' => [
            ['description' => 'Creative planning', 'quantity' => '2', 'unit_price' => '10,000.00', 'amount' => '20,000.00'],
            ['description' => 'Production review', 'quantity' => '1', 'unit_price' => '5,000.00', 'amount' => '5,000.00'],
        ],
        'subtotal' => '25,000.00',
        'discount' => '2,500.00',
        'tax' => '1,125.00',
        'total' => '23,625.00',
        'project_reference' => 'Example project',
        'service_period' => '2026-02-01 to 2026-02-28',
        'notes' => 'Sample services for reviewing the layout.',
    ];

    public static function revisions(int $workspaceId, string $layout): Builder
    {
        return DB::table('invoice_template_revisions')->where('workspace_id', $workspaceId)->where('layout', $layout);
    }

    public static function version(int $workspaceId, string $layout): int
    {
        return (int) self::revisions($workspaceId, $layout)->max('revision');
    }

    public static function template(int $workspaceId, string $layout, bool $includeHistory = false): array
    {
        abort_unless(array_key_exists($layout, self::LAYOUTS), 404);
        $definition = self::LAYOUTS[$layout];
        $revisions = self::revisions($workspaceId, $layout)->orderByDesc('revision')
            ->limit($includeHistory ? 12 : 1)->get(['revision', 'layout_version', 'created_at', 'settings']);
        $published = $revisions->first();

        return [
            'layout' => $layout,
            'name' => $definition['name'],
            'revision' => (int) ($published->revision ?? 0),
            'settings' => $published ? self::settings($published) : [
                'labels' => ['title' => 'Invoice', 'lines' => 'Services', 'terms' => 'Payment terms'],
                'spacing' => $definition['spacing'],
                'terms' => 'Payment is due on the stated due date.',
                'optional_fields' => $definition['optional_fields'],
            ],
            'history' => $includeHistory ? $revisions->map(self::metadata(...)) : collect(),
        ];
    }

    public static function settings(stdClass $revision): array
    {
        $settings = json_decode($revision->settings, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($settings) || ! is_array($settings['labels'] ?? null)
            || ! in_array($settings['spacing'] ?? null, self::SPACING, true) || ! is_string($settings['terms'] ?? null)
            || ! is_array($settings['optional_fields'] ?? null) || ! array_is_list($settings['optional_fields'])
            || array_filter($settings['optional_fields'], static fn ($field): bool => ! in_array($field, self::OPTIONAL_FIELDS, true)) !== []) {
            throw new JsonException('Invalid template settings.');
        }
        foreach (['title', 'lines', 'terms'] as $label) {
            if (! is_string($settings['labels'][$label] ?? null)) {
                throw new JsonException('Invalid template settings.');
            }
        }

        return $settings;
    }

    public static function metadata(stdClass $revision): stdClass
    {
        return (object) [
            'revision' => (int) $revision->revision,
            'layout_version' => (int) $revision->layout_version,
            'created_at' => $revision->created_at,
        ];
    }
}
