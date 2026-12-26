<?php

declare(strict_types=1);
/**
 * This file is part of OpenSwoole.
 * @link     https://openswoole.com
 * @contact  hello@openswoole.com
 */

namespace OpenSwoole\Core\Tests;

use OpenSwoole\Core\Helper;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 * @coversNothing
 */
class StatsToOpenMetricsTest extends TestCase
{
    public function testEventLoopLagMetricsAreExportedForEveryScope()
    {
        $stats = $this->stats();
        $stats += $this->lag(0.0, 12.5, 3.25);
        $stats['event_workers'][] = $this->worker(0) + $this->lag(1.25, 4.5, 2.75);
        $stats['event_workers'][] = $this->worker(1) + $this->lag(2.25, 5.5, 3.75);
        $stats['task_workers'][] = $this->worker(2) + $this->lag(0.0, 6.5, 1.25);
        $stats['task_workers'][] = $this->worker(3);
        $stats['reactor_threads'][] = ['reactor_id' => 0] + $this->lag(3.25, 7.5, 4.75);

        $metrics = Helper::statsToOpenMetrics($stats);
        foreach ([
            'event_loop_lag_ms'     => [0, 1.25, 2.25, 0, 3.25],
            'event_loop_lag_max_ms' => [12.5, 4.5, 5.5, 6.5, 7.5],
            'event_loop_lag_avg_ms' => [3.25, 2.75, 3.75, 1.25, 4.75],
        ] as $field => $values) {
            $this->assertStringContainsString("# TYPE openswoole_{$field} gauge\nopenswoole_{$field} {$values[0]}\n", $metrics);
            $this->assertStringContainsString("# TYPE openswoole_event_workers_{$field} gauge\nopenswoole_event_workers_{$field}{worker_id=\"0\"} {$values[1]}\nopenswoole_event_workers_{$field}{worker_id=\"1\"} {$values[2]}\n", $metrics);
            $this->assertStringContainsString("# TYPE openswoole_task_workers_{$field} gauge\nopenswoole_task_workers_{$field}{worker_id=\"2\"} {$values[3]}\n", $metrics);
            $this->assertStringNotContainsString("openswoole_task_workers_{$field}{worker_id=\"3\"}", $metrics);
            $this->assertStringContainsString("# TYPE openswoole_reactor_threads_{$field} gauge\nopenswoole_reactor_threads_{$field}{reactor_id=\"0\"} {$values[4]}\n", $metrics);
            $this->assertSame(1, substr_count($metrics, "# TYPE openswoole_event_workers_{$field} gauge\n"));
        }

        $this->assertStringContainsString("openswoole_event_workers_request_count{worker_id=\"0\"} 0\n", $metrics);
        $this->assertStringEndsWith('# EOF', $metrics);
    }

    public function testAbsentLagMetricsAreOmitted()
    {
        $stats = $this->stats();
        $stats['event_workers'][] = $this->worker(0);
        $stats['task_workers'][] = $this->worker(1);

        $metrics = Helper::statsToOpenMetrics($stats);

        $this->assertStringNotContainsString('event_loop_lag', $metrics);
        $this->assertStringContainsString("openswoole_task_workers_start_time{worker_id=\"1\"} 0\n", $metrics);
        $this->assertStringEndsWith('# EOF', $metrics);
    }

    private function stats(): array
    {
        return ['version' => '26.2.0', 'event_workers' => [], 'task_workers' => [], 'user_workers' => []]
            + array_fill_keys([
                'up', 'reactor_threads_num', 'requests_total', 'start_time', 'max_conn',
                'coroutine_num', 'start_seconds', 'workers_total', 'workers_idle',
                'task_workers_total', 'task_workers_idle', 'user_workers_total',
                'dispatch_total', 'connections_accepted', 'connections_active',
                'connections_closed', 'reload_count', 'reload_last_time',
                'worker_vm_object_num', 'worker_vm_resource_num', 'worker_memory_usage',
            ], 0);
    }

    private function worker(int $id): array
    {
        return ['worker_id' => $id, 'start_time' => 0, 'start_seconds' => 0, 'dispatch_count' => 0, 'request_count' => 0];
    }

    private function lag(float $lag, float $max, float $avg): array
    {
        return ['event_loop_lag_ms' => $lag, 'event_loop_lag_max_ms' => $max, 'event_loop_lag_avg_ms' => $avg];
    }
}
