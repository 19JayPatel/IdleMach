<?php

namespace Tests\Concerns;

use Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard;

trait GuardsMysqlSafety
{
    /**
     * Fail closed before RefreshDatabase can migrate/refresh/transaction-wrap.
     */
    protected function guardMysqlSafetyBeforeRefreshingDatabase(): void
    {
        if (MysqlEnvironmentGuard::isMysqlMode()) {
            MysqlEnvironmentGuard::assertMysqlModeBootstrapped();
        }
    }
}