<?php

namespace Tests\Mysql\Connection;

use Illuminate\Support\Facades\DB;
use Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard;
use Tests\TestCase;

class MysqlConnectionVerificationTest extends TestCase
{
    public function test_isolated_mysql_connection(): void
    {
        MysqlEnvironmentGuard::assertMysqlModeBootstrapped();

        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('idlemach_phase5_test', config('database.connections.mysql.database'));
        $this->assertSame('idlemach_tester', config('database.connections.mysql.username'));

        $connection = DB::selectOne('SELECT DATABASE() AS db_name, CURRENT_USER() AS db_user');

        $this->assertSame('idlemach_phase5_test', $connection->db_name);
        $this->assertSame('idlemach_tester@localhost', $connection->db_user);
    }
}