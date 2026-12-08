<?php

namespace App\Audit;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Saves the audit row on its own connection "audit_trail": a copy of the API's default connection (same host, user,
 * password) pointed at config('audit.database'), and at config('audit.host') when set, so no .env entry is needed.
 * Being a separate connection it never joins a transaction of the API, and it connects only when there is something
 * to save. Connect timeout 2 s.
 */
class AuditWriter
{
    public const CONNECTION = 'audit_trail';

    /** Set when connecting failed once: later calls in the same request fail at once instead of waiting again. */
    private static ?string $down = null;

    public static function write(array $row): void
    {
        self::connection()->table((string) config('audit.table', 'trn_audit_trail'))->insert($row);
    }

    public static function connection(): Connection
    {
        if (self::$down !== null) throw new RuntimeException('audit database not reachable: ' . self::$down);

        if (!config('database.connections.' . self::CONNECTION)) {
            $base = (array) config('database.connections.' . config('database.default'), []);
            unset($base['url']);
            $base['database'] = (string) config('audit.database');
            if (config('audit.host')) $base['host'] = (string) config('audit.host');
            $base['prefix'] = '';
            $base['charset'] = 'utf8mb4';
            $base['collation'] = 'utf8mb4_general_ci';
            $base['options'] = [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
            config(['database.connections.' . self::CONNECTION => $base]);
        }

        $connection = DB::connection(self::CONNECTION);
        try {
            $connection->getPdo();
        } catch (Throwable $e) {
            self::$down = $e->getMessage();
            throw $e;
        }

        return $connection;
    }
}
