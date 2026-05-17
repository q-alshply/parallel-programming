<?php

namespace App\Console\Commands\Demo;

use App\Services\LoadDistributionSimulator;
use Illuminate\Console\Command;

class LoadBeforeCommand extends Command
{
    protected $signature = 'demo:05-load-before
                            {--requests=120 : Number of simulated incoming requests}
                            {--servers=3 : Number of available servers}
                            {--capacity=10 : Concurrent capacity per server}';

    protected $description = 'BEFORE load distribution: send all requests to one server.';

    public function handle(LoadDistributionSimulator $simulator): int
    {
        $requestsCount = (int) $this->option('requests');
        $servers = (int) $this->option('servers');
        $capacity = (int) $this->option('capacity');

        if ($requestsCount < 1 || $servers < 1 || $capacity < 1) {
            $this->error('requests, servers, and capacity must be greater than zero.');
            return self::FAILURE;
        }

        $requests = $simulator->generateRequests($requestsCount);

        $result = $simulator->simulateSingleServer(
            requests: $requests,
            servers: $servers,
            capacity: $capacity
        );

        $this->newLine();
        $this->warn('BEFORE LOAD DISTRIBUTION - SINGLE SERVER BOTTLENECK');
        $this->line('Scenario: all incoming requests are routed to Server-1 only.');
        $this->line("Requests: {$requestsCount}");
        $this->line("Available Servers: {$servers}");
        $this->line("Capacity Per Server: {$capacity}");
        $this->newLine();

        $this->printSummary($result);

        $this->error('Problem: Server-1 receives all traffic while other servers remain idle.');
        $this->line('This creates a bottleneck and wastes available infrastructure.');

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
}
