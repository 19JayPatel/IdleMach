<?php

declare(strict_types=1);

require __DIR__.'/../Concurrent/Mysql/Support/MysqlEnvironmentGuard.php';

Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard::captureOriginalProcessEnvironment();
Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard::markMysqlMode();
Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard::applySafeMysqlPhpunitEnvironment();

require dirname(__DIR__, 2).'/vendor/autoload.php';