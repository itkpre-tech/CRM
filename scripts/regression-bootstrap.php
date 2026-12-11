<?php
/**
 * Shared offline regression bootstrap. No department suite is executed here.
 * Uses the installed Laravel compiler, real controller and layout, and a dummy PDO.
 * No real database connection, reads or writes are permitted in this script.
 */
declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// The full runner compiles the views once before launching each suite.
if (!in_array('--skip-blade-lint', $argv ?? [], true)) {
    require __DIR__.'/lint-blade-views.php';
}

$app['config']->set('session.driver', 'array');
$app['config']->set('cache.default', 'array');
$app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
$app['config']->set('call_center.first_days', 2);
$app['config']->set('call_center.second_days', 15);
$app['config']->set('database.default', 'mysql');
// Remove connection URL/read overrides for the test; this connection never opens a socket.
$app['config']->set('database.connections', ['mysql' => [
    'driver' => 'mysql', 'host' => 'offline.invalid', 'database' => 'offline_regression',
    'username' => '', 'password' => '', 'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true, 'engine' => 'InnoDB',
]]);
DB::purge('mysql');
$connection = DB::connection('mysql');
$connection->setPdo(new class extends PDO {
    public function __construct() {}
    // Query-logging interpolation only. No actual SQL is sent to PDO.
    public function quote(string $string, int $type = PDO::PARAM_STR): string|false
    {
        return "'".str_replace("'", "''", $string)."'";
    }
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_SERVER_VERSION) {
            return '8.4.0';
        }
        throw new LogicException('Unexpected PDO attribute in offline test.');
    }
});
$connection->setReadPdo($connection->getPdo());
$connection->setReconnector(static function (): never {
    throw new LogicException('A live database reconnect is prohibited in offline regression tests.');
});
$user = new User(['name' => 'Regression fixture', 'role' => 'owner', 'active' => true, 'password' => bin2hex(random_bytes(24))]);
$user->id = 1;
$viewCache = sys_get_temp_dir().DIRECTORY_SEPARATOR.'crm-regression-'.bin2hex(random_bytes(12));
if (!mkdir($viewCache, 0700)) {
    throw new RuntimeException('Cannot create isolated view cache.');
}
register_shutdown_function(static function () use ($viewCache): void {
    foreach (glob($viewCache.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
        if (is_file($file)) { unlink($file); }
    }
    rmdir($viewCache);
});
$app['config']->set('view.compiled', $viewCache);
$app['view']->share('errors', new ViewErrorBag());

$requestFor = static function (string $path) use ($app, $user): Request {
    $request = Request::create('http://localhost'.$path);
    $app->instance('request', $request);
    $request->setLaravelSession($app['session']->driver());
    $request->session()->start();
    $route = $app['router']->getRoutes()->match($request);
    $request->setRouteResolver(static fn () => $route);
    $request->setUserResolver(static fn () => $user);
    $app['auth']->guard()->setUser($user);
    return $request;
};
$paginator = static fn (array $rows) => new LengthAwarePaginator($rows, count($rows), 20, 1);
$checkHtml = static function (string $html, string $expected): void {
    requireCondition(str_contains($html, e($expected)), 'Expected content missing: '.$expected);
    requireCondition(!preg_match('/@(endif|endforeach|endforelse|elseif|forelse|foreach)\b/', $html), 'Uncompiled directive in HTML');
};
