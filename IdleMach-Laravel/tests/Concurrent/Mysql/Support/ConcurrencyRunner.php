<?php

declare(strict_types=1);

namespace Tests\Concurrent\Mysql\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Starts one independent PHP process per worker and coordinates them through
 * file barriers. Credentials are inherited from the parent process; they are
 * never written to the run configuration.
 */
final class ConcurrencyRunner
{
    /**
     * @param  array<string, mixed>  $configuration
     * @param  list<string>  $workerIds
     * @return array<string, array{exit_code: int, result: array<string, mixed>, stdout: string, stderr: string}>
     */
    public static function run(
        array $configuration,
        array $workerIds,
        string $workerScript,
        float $timeoutSeconds = 90.0
    ): array {
        $barrierDir = (string) $configuration['barrier_dir'];
        $barrier = new Barrier($barrierDir, $timeoutSeconds);
        $configurationPath = $barrier->path('run');

        if (file_put_contents($configurationPath, json_encode(
            $configuration,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ), LOCK_EX) === false) {
            throw new RuntimeException('Unable to write worker configuration.');
        }

        /** @var array<string, Process> $processes */
        $processes = [];

        foreach ($workerIds as $workerId) {
            $process = new Process([PHP_BINARY, $workerScript, $configurationPath, $workerId]);
            $process->setTimeout($timeoutSeconds);
            $process->setIdleTimeout($timeoutSeconds);
            $process->start();
            $processes[$workerId] = $process;
        }

        try {
            $barrier->waitForReady($workerIds, 30.0);

            foreach ($configuration['ordered_gates'] ?? [] as $gate => $trigger) {
                $barrier->write('go', ['phase' => 'ordered']);
                $barrier->waitFor((string) $trigger, 30.0);
                $barrier->write((string) $gate, ['phase' => 'release']);
            }

            if (! array_key_exists('ordered_gates', $configuration)) {
                $barrier->write('go', ['phase' => 'concurrent']);
            }

            $deadline = microtime(true) + $timeoutSeconds;

            while (true) {
                $running = false;
                foreach ($processes as $process) {
                    if ($process->isRunning()) {
                        $running = true;
                        break;
                    }
                }

                if (! $running) {
                    break;
                }

                if (microtime(true) > $deadline) {
                    throw new RuntimeException('Worker processes exceeded the bounded execution timeout.');
                }

                usleep(20000);
            }
        } catch (\Throwable $exception) {
            try {
                $barrier->abort($exception->getMessage());
            } catch (\Throwable) {
                // The original failure is the useful one.
            }

            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            throw $exception;
        }

        $results = [];

        foreach ($workerIds as $workerId) {
            $process = $processes[$workerId];
            $result = $barrier->read('result-'.$workerId) ?? [];

            if (! is_array($result)) {
                $result = [];
            }

            $results[$workerId] = [
                'exit_code' => $process->getExitCode() ?? -1,
                'result' => $result,
                'stdout' => $process->getOutput(),
                'stderr' => $process->getErrorOutput(),
            ];
        }

        return $results;
    }
}
