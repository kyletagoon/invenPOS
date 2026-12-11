<?php

namespace App\Services\Presentation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Private, self-contained SQL backup. Never writes into the public directory. */
class DatabaseBackup
{
    public function create(): string
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Presentation preparation supports MySQL/MariaDB and SQLite only.');
        }
        $directory = storage_path('app/private/presentation-backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create the private backup directory. Nothing was replaced.');
        }
        $path = $directory.'/'.now()->format('Ymd-His').'-'.Str::uuid().'.sql';
        $handle = fopen($path, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot create the backup. Nothing was replaced.');
        }
        chmod($path, 0600);
        $write = static function (string $text) use ($handle): void {
            $offset = 0;
            while ($offset < strlen($text)) {
                $bytes = fwrite($handle, substr($text, $offset));
                if ($bytes === false || $bytes === 0) {
                    throw new RuntimeException('Backup write failed. Nothing was replaced.');
                }
                $offset += $bytes;
            }
        };
        $grammar = DB::connection()->getQueryGrammar();
        $tables = array_column(Schema::getTables($driver === 'mysql' ? DB::connection()->getDatabaseName() : 'main'), 'name');
        try {
            $write('-- InvenPOS database backup before fictional presentation data'.PHP_EOL);
            $write('-- Restore into a matching empty database using the same database engine.'.PHP_EOL);
            $write($driver === 'mysql' ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" : "PRAGMA foreign_keys=OFF;\n");
            DB::transaction(function () use ($driver, $tables, $grammar, $write) {
                foreach ($tables as $table) {
                    $quoted = $grammar->wrapTable($table);
                    $create = $driver === 'mysql'
                        ? array_values((array) DB::selectOne('SHOW CREATE TABLE '.$quoted))[1]
                        : DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
                    if (! $create) {
                        throw new RuntimeException('Could not back up schema for '.$table.'. Nothing was replaced.');
                    }
                    $write('DROP TABLE IF EXISTS '.$quoted.";\n".$create.";\n");
                }
                if ($driver === 'sqlite') {
                    foreach (DB::table('sqlite_master')->where('type', 'index')->whereNotNull('sql')->orderBy('name')->pluck('sql') as $index) {
                        $write($index.";\n");
                    }
                }
                foreach ($tables as $table) {
                    $quoted = $grammar->wrapTable($table);
                    foreach (DB::table($table)->orderByRaw('1')->lazy(500) as $row) {
                        $values = (array) $row;
                        $columns = implode(', ', array_map($grammar->wrap(...), array_keys($values)));
                        $literals = array_map(function ($value) use ($driver) {
                            if ($value === null) {
                                return 'NULL';
                            }
                            if (is_int($value) || is_float($value)) {
                                return (string) $value;
                            }
                            $hex = "X'".bin2hex((string) $value)."'";
                            if ($driver === 'sqlite') {
                                return 'CAST('.$hex.' AS TEXT)';
                            }

                            return mb_check_encoding((string) $value, 'UTF-8') ? 'CONVERT('.$hex.' USING utf8mb4)' : $hex;
                        }, array_values($values));
                        $write('INSERT INTO '.$quoted.' ('.$columns.') VALUES ('.implode(', ', $literals).");\n");
                    }
                }
            });
            $write($driver === 'mysql' ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n");
            if (! fflush($handle) || (function_exists('fsync') && ! fsync($handle))) {
                throw new RuntimeException('Could not flush the backup. Nothing was replaced.');
            }
            fclose($handle);

            return $path;
        } catch (Throwable $error) {
            fclose($handle);
            unlink($path);
            throw $error;
        }
    }
}
