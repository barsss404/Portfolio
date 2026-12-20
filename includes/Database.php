<?php
// includes/Databse.php

declare(strict_types=1);

/**
 * Thin PDO wrapper. All queries MUST use placeholders (never put user input inside the SQL string).
 */
final class Database
{
    private static ?PDO $pdo = null;

    private function __construct() {}

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) config('database.host'),
            (int) config('database.port'),
            (string) config('database.name'),
            (string) config('database.charset')
        );

        try {
            $pdo = new PDO($dsn, (string) config('database.user'), (string) config('database.pass'), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            // Align MySQL's session clock with the app timezone (matters for the 30-day purge).
            $offset = (new DateTimeImmutable('now', new DateTimeZone((string) config('app.timezone'))))->format('P');
            $pdo->exec("SET time_zone = '" . $offset . "'");
        } catch (PDOException $e) {
            // The original error is kept for logs/debug; the visible message stays generic.
            throw new RuntimeException('Database connection failed.', 0, $e);
        }

        return self::$pdo = $pdo;
    }

    /** @param array<int|string,mixed> $params */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /**
     * @param array<int|string,mixed> $params
     * @return array<string,mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string,mixed> $params */
    public static function fetchValue(string $sql, array $params = []): mixed
    {
        $value = self::query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** Runs INSERT/UPDATE/DELETE and returns the number of affected rows. */
    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    /** Runs an INSERT and returns the new auto-increment id. */
    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::connection()->lastInsertId();
    }

    /** Runs $callback inside a transaction; rolls back on any exception. */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();

        if ($pdo->inTransaction()) {
            return $callback();
        }

        $pdo->beginTransaction();
        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}