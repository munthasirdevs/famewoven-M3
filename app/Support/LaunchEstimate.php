<?php

namespace App\Support;

final class LaunchEstimate
{
    public static function fromQuery(array $query): ?array
    {
        $config = config('launch');
        $format = $query['format'] ?? null;
        $timeline = $query['timeline'] ?? null;
        $plan = $query['plan'] ?? null;
        $count = $query['creators'] ?? null;
        if (! is_string($format) || ! is_string($timeline)
            || ! isset($config['formats'][$format], $config['timelines'][$timeline])
            || ! in_array($plan, ['once', 'monthly'], true)
            || ! is_string($count) || ! in_array($count, array_map('strval', $config['creators']), true)) {
            return null;
        }

        $creative = $config['formats'][$format];
        $delivery = $config['timelines'][$timeline];
        $monthly = $plan === 'monthly';
        $distribution = (int) $count * $config['per_creator'];
        $savings = $monthly ? round($distribution * $config['monthly_discount_percent'] / 100) : 0;
        $total = $creative['price'] + $distribution - $savings + $delivery['price'];
        $budget = match (true) {
            $total < 2000 => 'Under $2K',
            $total < 5000 => '$2K to $5K',
            $total < 10000 => '$5K to $10K',
            $total < 20000 => '$10K to $20K',
            default => '$20K+',
        };

        return [
            'service' => $creative['service'],
            'goal' => 'new-launch',
            'budget' => $budget,
            'details' => sprintf('Please quote %s with %s, %d %s and %s delivery. My estimated budget is $%s%s.',
                $monthly ? 'a monthly campaign' : 'a single launch', strtolower($creative['label']),
                $count, $count === '1' ? 'creator' : 'creators', strtolower($delivery['label']),
                number_format($total), $monthly ? ' per month' : ''),
        ];
    }
}
