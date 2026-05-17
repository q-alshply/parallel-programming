<?php

namespace App\Console\Commands\Demo;

use App\Services\LoadDistributionSimulator;
use Illuminate\Console\Command;

class LoadAfterCommand extends Command
{
    protected $signature = 'demo:05-load-after
                            {--requests=120 : Number of simulated incoming requests}
                            {--servers=3 : Number of available servers}
                            {--capacity=10 : Concurrent capacity per server}
                            {--strategy=round-robin : round-robin or least-loaded}';

    protected $description = 'AFTER load distribution: distribute requests across multiple servers.';

    public function handle(LoadDistributionSimulator $simulator): int
    {
        $requestsCount = (int) $this->option('requests');
        $servers = (int) $this->option('servers');
        $capacity = (int) $this->option('capacity');
        $strategy = (string) $this->option('strategy');

        if ($requestsCount < 1 || $servers < 1 || $capacity < 1) {
            $this->error('requests, servers, and capacity must be greater than zero.');
            return self::FAILURE;
        }

        if (! in_array($strategy, ['round-robin', 'least-loaded'], true)) {
            $this->error('Invalid strategy. Use round-robin or least-loaded.');
            return self::FAILURE;
        }

        $requests = $simulator->generateRequests($requestsCount);

        $result = match ($strategy) {
            'round-robin' => $simulator->simulateRoundRobin(
                requests: $requests,
                servers: $servers,
                capacity: $capacity
            ),
            'least-loaded' => $simulator->simulateLeastLoaded(
                requests: $requests,
                servers: $servers,
                capacity: $capacity
            ),
        };

        $this->newLine();
        $this->info('AFTER LOAD DISTRIBUTION - MULTI SERVER ROUTING');
        $this->line('Scenario: incoming requests are distributed across multiple servers.');
        $this->line("Requests: {$requestsCount}");
        $this->line("Available Servers: {$servers}");
        $this->line("Capacity Per Server: {$capacity}");
        $this->line("Strategy: {$strategy}");
        $this->newLine();

        $this->printSummary($result);

        $this->info('Result: traffic was distributed across available servers.');
        $this->line($this->strategyExplanation($strategy));

        return self::SUCCESS;
    }

    private function printSummary(array $result): void
    {
        $this->table(
            ['Metric', 'Value'],
            [
                ['Strategy', $result['strategy']],
                ['Total Requests', $result['total_requests']],
                ['Estimated Total Processing Time', $result['estimated_total_duration_ms'] . ' ms'],
            ]
        );

        $this->line('Server Distribution:');

        $this->table(
            ['Server', 'Handled Requests', 'Distribution %', 'Total Work', 'Estimated Finish'],
            collect($result['servers'])
                ->map(fn($server) => [
                    $server['server'],
                    $server['handled_requests'],
                    $server['distribution_percent'] . '%',
                    $server['total_work_ms'] . ' ms',
                    $server['estimated_finish_ms'] . ' ms',
                ])
                ->toArray()
        );

        $this->line('Sample Assignments:');

        $this->table(
            ['Request', 'Simulated Endpoint', 'Duration', 'Server', 'Start', 'Finish'],
            collect($result['assignments'])
                ->take(15)
                ->map(fn($request) => [
                    $request['request_no'],
                    $request['type'],
                    $request['duration_ms'] . ' ms',
                    $request['server'],
                    $request['start_at_ms'] . ' ms',
                    $request['finish_at_ms'] . ' ms',
                ])
                ->toArray()
        );
    }

    private function strategyExplanation(string $strategy): string
    {
        return match ($strategy) {
            'round-robin' => 'Round Robin was selected because all servers are assumed to have similar capacity, so requests can be distributed evenly.',
            'least-loaded' => 'Least Loaded was selected because it routes each request to the server with the lowest estimated current load.',
            default => '',
        };
    }
}
