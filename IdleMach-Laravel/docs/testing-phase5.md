# Phase 5 MySQL Testing Guide

This guide covers the **isolated MySQL** Phase 5 verification flow for `IdleMach-Laravel`. It is testing infrastructure only (no production booking behavior changes).

## Safety model (fail-closed)

MySQL test runs use `phpunit.mysql.xml` + `tests/Mysql/bootstrap.php` + `Tests\Concurrent\Mysql\Support\MysqlEnvironmentGuard`.

- The MySQL bootstrap captures the **original process environment** before autoload/app boot and marks MySQL mode.
- MySQL functional tests using `RefreshDatabase` also run a pre-refresh guard (`Tests\Concerns\GuardsMysqlSafety`) so safety checks happen **before** migrations/refresh/transactions/fixture writes.
- The concurrency worker (`tests/Concurrent/Mysql/worker.php`) applies the same guard before bootstrapping the app and before any DB operation.
- No `.env` fallback is trusted for safety decisions. Missing/unsafe original process config fails closed.
- Cached Laravel config is rejected.
- The guard verifies the **actual** connected DB and MySQL user (`DATABASE()`, `CURRENT_USER()`) before DB-touching work.

### Required isolated MySQL process environment

All values must be provided as **process environment variables** for the PHPUnit process (and inherited by workers):

- `APP_ENV=testing`
- `DB_CONNECTION=mysql`
- `DB_HOST=localhost`
- `DB_PORT=3306`
- `DB_DATABASE=idlemach_phase5_test`
- `DB_USERNAME=idlemach_tester`
- `DB_PASSWORD=<explicit non-empty password>` (never hardcode, never commit)
- `DB_URL` must be empty

### Windows PowerShell 5.1 compatibility (`DB_URL`)

Windows PowerShell 5.1 removes process environment variables when assigned an empty string (`$env:DB_URL = ''` makes `getenv('DB_URL')` false in PHP). The MySQL test bootstrap handles this safely:

- An **absent original `DB_URL`** is accepted only because the MySQL bootstrap explicitly normalizes the effective process `DB_URL` to an empty string **before** Laravel configuration is loaded.
- An **explicitly empty original `DB_URL`** is also accepted.
- Any **non-empty original `DB_URL`** (including whitespace-only) is rejected.
- The guard also verifies the effective Laravel MySQL connection `url` is null/empty before connecting.

This preserves safety while supporting PowerShell 5.1. It does **not** allow `.env` DB URLs or unsafe URLs to pass.

## Default SQLite tests (normal local regression)

These use `phpunit.xml` (in-memory SQLite). They do **not** require MySQL env vars and do **not** run the MySQL-only connection verification test.

```powershell
php artisan test
# or
.\vendor\bin\phpunit
```

Expected baseline (verified): **416 tests, 2892 assertions, 0 failures**.

## Isolated MySQL test setup (PowerShell)

Run in a fresh PowerShell session in `D:\Project\IdleMach-Laravel`. Set process env vars only for that session.

### PowerShell 5.1 (Windows PowerShell)

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = 'localhost'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'idlemach_phase5_test'
$env:DB_USERNAME = 'idlemach_tester'
$env:DB_URL = ''   # PowerShell 5.1 removes the variable; bootstrap safely normalizes this case

$secure = Read-Host "Enter MySQL password for idlemach_tester" -AsSecureString
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try {
    $env:DB_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
}
```

### PowerShell 7+ (pwsh)

Same commands work. (PowerShell 7 can preserve empty-string env vars, but the test guard accepts both the explicit-empty and PowerShell 5.1 absent-original-DB_URL cases.)

## MySQL commands

### 1) Connection verification (isolated DB/user only)
```powershell
.\vendor\bin\phpunit -c phpunit.mysql.xml --testsuite=MysqlConnection
```
Expected: **1 test, 6 assertions**.

### 2) Phase 5 MySQL functional regression (only the 4 intended classes)
```powershell
.\vendor\bin\phpunit -c phpunit.mysql.xml --testsuite=MysqlFunctional
```
Expected: **46 tests, 189 assertions**.

Includes only:
- `Tests\Feature\BuyerBookingRequestTest`
- `Tests\Feature\BuyerBookingRequestHardeningTest`
- `Tests\Feature\BuyerBookingSecurityTest`
- `Tests\Feature\BuyerBookingTimezoneTest`

### 3) MySQL concurrency regression
```powershell
$env:IDLEMACH_CONCURRENCY_REPETITIONS = '2'   # optional; default is 2, max 5
.\vendor\bin\phpunit -c phpunit.mysql.xml --testsuite=MysqlConcurrency
```
Previous verified baseline (5 repetitions): **12 tests, 803 assertions**.

### 4) Targeted deadlock-correction / race repro check (same-slot-on-different-machines case)
```powershell
$env:IDLEMACH_CONCURRENCY_REPETITIONS = '5'
.\vendor\bin\phpunit -c phpunit.mysql.xml --testsuite=MysqlConcurrency --filter test_same_slot_on_different_machines_both_succeed
```

## Combined MySQL baseline (verified)

- `MysqlConnection`: 1 test, 6 assertions
- `MysqlFunctional`: 46 tests, 189 assertions
- `MysqlConcurrency`: 12 tests, 803 assertions (5 configured repetitions)
- **Combined:** 59 tests, 998 assertions

## Exit / cleanup before starting the normal app

Run in the same PowerShell session after MySQL testing:

```powershell
Remove-Item Env:DB_PASSWORD -ErrorAction SilentlyContinue
Remove-Item Env:DB_USERNAME -ErrorAction SilentlyContinue
Remove-Item Env:DB_DATABASE -ErrorAction SilentlyContinue
Remove-Item Env:DB_HOST -ErrorAction SilentlyContinue
Remove-Item Env:DB_PORT -ErrorAction SilentlyContinue
Remove-Item Env:DB_CONNECTION -ErrorAction SilentlyContinue
Remove-Item Env:APP_ENV -ErrorAction SilentlyContinue
Remove-Item Env:DB_URL -ErrorAction SilentlyContinue
Remove-Item Env:IDLEMACH_CONCURRENCY_REPETITIONS -ErrorAction SilentlyContinue
php artisan optimize:clear
```

If config was cached outside this safe test shell, clear cache only from a safe local environment (never point tests at live/unsafe DB). Do not run MySQL tests after clearing env vars unless the required isolated env vars are set again.

## Limitations / not claimed

- The **exact MySQL index-level deadlock mechanism remains unverified**.
- **Dedicated exhausted-deadlock-retry coverage remains unverified**.
- Passing concurrency runs do **not** prove every possible concurrency issue is eliminated.
- MySQL suites require the real isolated `idlemach_phase5_test` DB and `idlemach_tester` credentials; they are intentionally fail-closed when config is missing/unsafe.