<?php

declare(strict_types=1);

namespace Tests\Concurrent\Mysql\Support;

use RuntimeException;

/**
 * File-based barrier used only by the MySQL-only concurrency harness.
 *
 * Poll intervals are bounded; correctness depends on the presence of marker
 * files, not on elapsed sleep time.
 */
final class Barrier
{
    private string $directory;

    private float $timeoutSeconds;

    public function __construct(string $directory, float $timeoutSeconds = 30.0)
    {
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create concurrency barrier directory.');
        }

        $this->directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $this->timeoutSeconds = $timeoutSeconds;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function write(string $name, array $payload = []): void
    {
        $path = $this->path($name);
        $temporary = $path.'.tmp-'.getmypid().'-'.bin2hex(random_bytes(4));

        $payload['at'] = $payload['at'] ?? microtime(true);
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        if (file_put_contents($temporary, $encoded, LOCK_EX) === false) {
            throw new RuntimeException(sprintf('Unable to write barrier marker %s.', $name));
        }

        if (file_exists($path) && ! unlink($path)) {
            throw new RuntimeException(sprintf('Unable to replace barrier marker %s.', $name));
        }

        if (! rename($temporary, $path)) {
            throw new RuntimeException(sprintf('Unable to publish barrier marker %s.', $name));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function read(string $name): ?array
    {
        $path = $this->path($name);
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    public function exists(string $name): bool
    {
        return is_file($this->path($name));
    }

    /**
     * @param  list<string>  $workerIds
     */
    public function ready(string $workerId, array $payload = []): void
    {
        $this->write('ready-'.$workerId, $payload);
    }

    /**
     * @param  list<string>  $workerIds
     */
    public function waitForReady(array $workerIds, float $timeoutSeconds): void
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (true) {
            $this->throwOnFailedResults();

            $missing = array_values(array_filter(
                $workerIds,
                fn (string $id): bool => ! $this->exists('ready-'.$id)
            ));

            if ($missing === []) {
                return;
            }

            $this->throwIfAborted();
            $this->throwIfExpired($deadline, 'ready markers: '.implode(', ', $missing));
            usleep(10000);
        }
    }

    public function waitFor(string $name, ?float $timeoutSeconds = null): void
    {
        $deadline = microtime(true) + ($timeoutSeconds ?? $this->timeoutSeconds);

        while (! $this->exists($name)) {
            $this->throwOnFailedResults();
            $this->throwIfAborted();
            $this->throwIfExpired($deadline, $name);
            usleep(10000);
        }
    }

    public function abort(string $reason): void
    {
        $this->write('abort', ['reason' => $reason]);
    }

    public function path(string $name): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_.-]/', '_', $name) ?? $name;

        return $this->directory.DIRECTORY_SEPARATOR.$safe.'.json';
    }

    private function throwOnFailedResults(): void
    {
        $paths = glob($this->directory.DIRECTORY_SEPARATOR.'result-*.json') ?: [];

        foreach ($paths as $path) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (! is_array($decoded) || ($decoded['ok'] ?? true) !== false) {
                continue;
            }

            throw new RuntimeException(sprintf(
                'Worker failed before the barrier: %s',
                (string) ($decoded['reason'] ?? 'unknown reason')
            ));
        }
    }

    private function throwIfAborted(): void
    {
        if ($this->exists('abort')) {
            $reason = (string) ($this->read('abort')['reason'] ?? 'barrier aborted');
            throw new RuntimeException('Concurrency barrier aborted: '.$reason);
        }
    }

    private function throwIfExpired(float $deadline, string $waitingFor): void
    {
        if (microtime(true) > $deadline) {
            throw new RuntimeException(sprintf('Timed out waiting for %s.', $waitingFor));
        }
    }
}
