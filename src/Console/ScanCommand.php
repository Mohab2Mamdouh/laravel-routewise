<?php

namespace Routewise\Console;

use Routewise\Routewise;
use Routewise\Readiness;
use Illuminate\Console\Command;

class ScanCommand extends Command
{
    protected $signature = 'routewise:scan {--json : Print the report as JSON} {--min= : Fail (exit 1) when the overall score is below this, for CI}';

    protected $description = 'Score how ready the app\'s tools are for an AI agent to use';

    public function handle(): int
    {
        $min = $this->option('min');
        if ($min !== null && (! is_numeric($min) || $min < 0 || $min > 100)) {
            $this->error('--min must be a score from 0 to 100.');

            return self::INVALID;
        }

        $report = Readiness::server(Routewise::declared());

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } elseif ($report['tools'] === []) {
            $this->warn('No tools found. Register tool sets with Routewise::register() or enable routewise.routes.');
        } else {
            $this->table(['Tool', 'Kind', 'Score', 'Issues'], collect($report['tools'])
                ->sortBy('score')
                ->map(fn ($t, $name) => [$name, $t['kind'], $t['score'], implode("\n", $t['issues']) ?: '-'])
                ->values()->all());
            foreach ($report['issues'] as $issue) {
                $this->warn($issue);
            }
            $this->info(count($report['tools'])." tools, overall score {$report['score']}/100.");
        }

        return $min !== null && $report['score'] < (float) $min ? self::FAILURE : self::SUCCESS;
    }
}
