<?php

namespace App\Services;

class LoadDistributionSimulator
{
    public function generateRequests(int $requests): array
    {
        $generated = [];

        for ($i = 1; $i <= $requests; $i++) {
            $type = $this->requestType($i);

            $generated[] = [
                'request_no' => $i,
                'type' => $type,
                'duration_ms' => $this->durationForType($type),
            ];
        }

        return $generated;
    }

    public function simulateSingleServer(
        array $requests,
        int $servers,
        int $capacity
    ): array {
        $serverStates = $this->initializeServers($servers, $capacity);
        $assignments = [];

        foreach ($requests as $request) {
            $serverIndex = 0;

            $result = $this->assignRequestToServer(
                serverStates: $serverStates,
                serverIndex: $serverIndex,
                request: $request
            );

            $assignments[] = $result;
        }

        return $this->buildSummary(
            strategy: 'single-server',
            serverStates: $serverStates,
            assignments: $assignments
        );
    }

    public function simulateRoundRobin(
        array $requests,
        int $servers,
        int $capacity
    ): array {
        $serverStates = $this->initializeServers($servers, $capacity);
        $assignments = [];

        foreach ($requests as $index => $request) {
            $serverIndex = $index % $servers;

            $result = $this->assignRequestToServer(
                serverStates: $serverStates,
                serverIndex: $serverIndex,
                request: $request
            );

            $assignments[] = $result;
        }

        return $this->buildSummary(
            strategy: 'round-robin',
            serverStates: $serverStates,
            assignments: $assignments
        );
    }

    public function simulateLeastLoaded(
        array $requests,
        int $servers,
        int $capacity
    ): array {
        $serverStates = $this->initializeServers($servers, $capacity);
        $assignments = [];

        foreach ($requests as $request) {
            $serverIndex = $this->leastLoadedServerIndex($serverStates);

            $result = $this->assignRequestToServer(
                serverStates: $serverStates,
                serverIndex: $serverIndex,
                request: $request
            );

            $assignments[] = $result;
        }

        return $this->buildSummary(
            strategy: 'least-loaded',
            serverStates: $serverStates,
            assignments: $assignments
        );
    }

    private function initializeServers(int $servers, int $capacity): array
    {
        $serverStates = [];

        for ($i = 0; $i < $servers; $i++) {
            $serverStates[$i] = [
                'name' => 'Server-' . ($i + 1),
                'handled_requests' => 0,
                'total_work_ms' => 0,
                'slots' => array_fill(0, $capacity, 0),
            ];
        }

        return $serverStates;
    }

    private function assignRequestToServer(array &$serverStates, int $serverIndex, array $request): array
    {
        $slotIndex = $this->nextAvailableSlotIndex($serverStates[$serverIndex]['slots']);

        $startAt = $serverStates[$serverIndex]['slots'][$slotIndex];
        $finishAt = $startAt + $request['duration_ms'];

        $serverStates[$serverIndex]['slots'][$slotIndex] = $finishAt;
        $serverStates[$serverIndex]['handled_requests']++;
        $serverStates[$serverIndex]['total_work_ms'] += $request['duration_ms'];

        return [
            'request_no' => $request['request_no'],
            'type' => $request['type'],
            'duration_ms' => $request['duration_ms'],
            'server' => $serverStates[$serverIndex]['name'],
            'slot' => $slotIndex + 1,
            'start_at_ms' => $startAt,
            'finish_at_ms' => $finishAt,
        ];
    }

    private function nextAvailableSlotIndex(array $slots): int
    {
        $minIndex = 0;
        $minValue = $slots[0];

        foreach ($slots as $index => $value) {
            if ($value < $minValue) {
                $minValue = $value;
                $minIndex = $index;
            }
        }

        return $minIndex;
    }

    private function leastLoadedServerIndex(array $serverStates): int
    {
        $selectedIndex = 0;
        $selectedLoad = $this->serverEstimatedFinishTime($serverStates[0]);

        foreach ($serverStates as $index => $state) {
            $load = $this->serverEstimatedFinishTime($state);

            if ($load < $selectedLoad) {
                $selectedLoad = $load;
                $selectedIndex = $index;
            }
        }

        return $selectedIndex;
    }

    private function serverEstimatedFinishTime(array $serverState): int
    {
        return max($serverState['slots']);
    }

    private function buildSummary(string $strategy, array $serverStates, array $assignments): array
    {
        $totalRequests = count($assignments);
        $totalDuration = 0;

        foreach ($serverStates as $state) {
            $totalDuration = max($totalDuration, max($state['slots']));
        }

        $serverRows = [];

        foreach ($serverStates as $state) {
            $percentage = $totalRequests > 0
                ? round(($state['handled_requests'] / $totalRequests) * 100, 2)
                : 0;

            $serverRows[] = [
                'server' => $state['name'],
                'handled_requests' => $state['handled_requests'],
                'distribution_percent' => $percentage,
                'total_work_ms' => $state['total_work_ms'],
                'estimated_finish_ms' => max($state['slots']),
            ];
        }

        return [
            'strategy' => $strategy,
            'total_requests' => $totalRequests,
            'estimated_total_duration_ms' => $totalDuration,
            'servers' => $serverRows,
            'assignments' => $assignments,
        ];
    }

    private function requestType(int $requestNo): string
    {
        return match ($requestNo % 10) {
            0 => 'POST /api/orders/checkout',
            1, 2, 3, 4 => 'GET /api/products',
            5, 6 => 'POST /api/cart/items',
            7, 8 => 'GET /api/orders',
            default => 'POST /api/orders/{id}/pay',
        };
    }

    private function durationForType(string $type): int
    {
        return match ($type) {
            'GET /api/products' => 40,
            'POST /api/cart/items' => 70,
            'GET /api/orders' => 100,
            'POST /api/orders/{id}/pay' => 160,
            'POST /api/orders/checkout' => 220,
            default => 80,
        };
    }
}
