<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concurrent\Mysql\Support\Barrier;
use Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard;

$configurationPath = $argv[1] ?? '';
$workerId = $argv[2] ?? '';

if ($configurationPath === '' || $workerId === '') {
    fwrite(STDERR, 'Worker requires a configuration path and worker id.'.PHP_EOL);
    exit(2);
}

try {
    $configuration = json_decode(
        (string) file_get_contents($configurationPath),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (Throwable $exception) {
    fwrite(STDERR, 'Unable to read worker configuration.'.PHP_EOL);
    exit(2);
}

if (! is_array($configuration)) {
    fwrite(STDERR, 'Worker configuration must be an object.'.PHP_EOL);
    exit(2);
}

require __DIR__.'/Support/Barrier.php';
$barrier = new Barrier((string) $configuration['barrier_dir']);

try {
    require __DIR__.'/Support/MysqlEnvironmentGuard.php';
    MysqlEnvironmentGuard::captureOriginalProcessEnvironment();
    MysqlEnvironmentGuard::markMysqlMode();
    MysqlEnvironmentGuard::applySafeMysqlPhpunitEnvironment();
    $processEnvironment = MysqlEnvironmentGuard::captureProcessEnvironment();

    require __DIR__.'/../../../vendor/autoload.php';
} catch (Throwable $exception) {
    $barrier->write('result-'.$workerId, [
        'ok' => false,
        'phase' => 'environment',
        'reason' => $exception->getMessage(),
    ]);
    exit(10);
}

try {
    $app = require __DIR__.'/../../../bootstrap/app.php';
    $app->make(ConsoleKernel::class)->bootstrap();
    $safety = MysqlEnvironmentGuard::assertBootstrapped($processEnvironment);

    $lockWaitTimeout = (int) ($configuration['lock_wait_timeout'] ?? 2);
    DB::statement('SET SESSION innodb_lock_wait_timeout = '.$lockWaitTimeout);
} catch (Throwable $exception) {
    $barrier->write('result-'.$workerId, [
        'ok' => false,
        'phase' => 'safety',
        'reason' => $exception->getMessage(),
    ]);
    exit(11);
}

try {
    $barrier->ready($workerId, [
        'pid' => getmypid(),
        'connection_id' => $safety['connection_id'],
    ]);
    $barrier->waitFor('go', 30.0);

    $releaseGate = $configuration['release_gates'][$workerId] ?? null;
    if (is_string($releaseGate)) {
        $barrier->waitFor($releaseGate, 30.0);
    }

    $operation = $configuration['operations'][$workerId] ?? null;
    if (! is_array($operation)) {
        throw new RuntimeException('Worker operation is not configured.');
    }

    $user = User::query()->findOrFail((int) $operation['user_id']);
    Auth::guard('web')->setUser($user);

    $session = $app['session']->driver();
    $session->start();
    $token = $session->token();
    $session->save();

    $request = Request::create(
        (string) $operation['uri'],
        (string) ($operation['method'] ?? 'POST'),
        is_array($operation['payload'] ?? null) ? $operation['payload'] : [],
        [$session->getName() => $session->getId()],
        [],
        [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ]
    );
    $request->setLaravelSession($session);

    $startedAt = microtime(true);
    $barrier->write('started-'.$workerId, [
        'pid' => getmypid(),
        'connection_id' => $safety['connection_id'],
    ]);

    $httpKernel = $app->make(HttpKernel::class);
    if ($operation['kind'] === 'expire') {
        $exit = $app->make(ConsoleKernel::class)->call('bookings:expire');
        $response = response()->json([], $exit === 0 ? 200 : 500);
    } else {
        $response = $httpKernel->handle($request);
    }
    $finishedAt = microtime(true);
    $httpKernel->terminate($request, $response);

    $sessionErrors = [];
    $errorBag = $request->session()->get('errors');
    if (is_object($errorBag) && method_exists($errorBag, 'toArray')) {
        $sessionErrors = $errorBag->toArray();
    }

    $content = $response->getContent();
    $json = null;
    if (is_string($content) && $content !== '') {
        $decoded = json_decode($content, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $json = $decoded;
        }
    }

    $status = $response->getStatusCode();
    $responseErrors = is_array($json) && is_array($json['errors'] ?? null) ? $json['errors'] : [];
    $succeeded = $status >= 200 && $status < 400 && $sessionErrors === [] && $responseErrors === [];

    $sanitizedBody = null;
    if (is_string($content) && $content !== '') {
        $sanitizedBody = preg_replace('/(?i)(csrf[_-]?token["\']?\s*[:=]\s*["\']?)([^"\'\s,&]+)/', '$1[REDACTED]', $content);
        $sanitizedBody = is_string($sanitizedBody) ? $sanitizedBody : $content;
        if (strlen($sanitizedBody) > 2000) {
            $sanitizedBody = substr($sanitizedBody, 0, 2000)."\n...[truncated]";
        }
    }

    $barrier->write('result-'.$workerId, [
        'ok' => true,
        'operation' => (string) ($operation['kind'] ?? 'unknown'),
        'succeeded' => $succeeded,
        'status' => $status,
        'errors' => $sessionErrors !== [] ? $sessionErrors : $responseErrors,
        'json' => $json,
        'location' => $response->headers->get('Location'),
        'response_body_snippet' => $sanitizedBody,
        'pid' => getmypid(),
        'connection_id' => $safety['connection_id'],
        'db_name' => $safety['db_name'],
        'db_user' => $safety['db_user'],
        'started_at' => $startedAt,
        'finished_at' => $finishedAt,
    ]);

    exit(0);
} catch (Throwable $exception) {
    $barrier->write('result-'.$workerId, [
        'ok' => false,
        'phase' => 'operation',
        'reason' => $exception->getMessage(),
        'exception' => $exception::class,
        'pid' => getmypid(),
        'connection_id' => $safety['connection_id'] ?? null,
    ]);

    exit(12);
}
