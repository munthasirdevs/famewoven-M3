<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use SplFileObject;

class SummarizeWebVitals extends Command
{
    protected $signature = 'performance:vitals {--days=7 : Calendar days, including today}';

    protected $description = 'Summarize p75 public Web Vitals from local performance logs';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 14]]);
        if ($days === false) {
            $this->error('Days must be an integer from 1 through 14.');

            return self::INVALID;
        }

        $histograms = [];
        for ($day = 0; $day < $days; $day++) {
            $date = now()->subDays($day)->toDateString();
            $file = storage_path("logs/performance-{$date}.log");
            if (! is_file($file)) {
                continue;
            }

            foreach (new SplFileObject($file) as $line) {
                $entry = json_decode($line, true);
                $metric = $entry['context'] ?? [];
                if (($entry['message'] ?? null) !== 'web-vital'
                    || ! isset($metric['page'], $metric['network'], $metric['metric'], $metric['value'])) {
                    continue;
                }

                $key = implode(' ', [$metric['page'], $metric['network'], $metric['metric']]);
                $value = (int) round($metric['value'] * ($metric['metric'] === 'CLS' ? 1000 : 1));
                $histograms[$key][$value] = ($histograms[$key][$value] ?? 0) + 1;
            }
        }

        if ($histograms === []) {
            $this->info('No Web Vitals samples in that window.');

            return self::SUCCESS;
        }

        ksort($histograms);
        $rows = [];
        foreach ($histograms as $key => $histogram) {
            [$page, $network, $metric] = explode(' ', $key);
            ksort($histogram, SORT_NUMERIC);
            $total = array_sum($histogram);
            $rank = (int) ceil($total * 0.75);
            foreach ($histogram as $value => $count) {
                $rank -= $count;
                if ($rank <= 0) {
                    $rows[] = [$page, $network, $metric, $total, $metric === 'CLS' ? $value / 1000 : "{$value} ms"];
                    break;
                }
            }
        }

        $this->table(['Page', 'Network', 'Metric', 'Samples', 'p75'], $rows);

        return self::SUCCESS;
    }
}
