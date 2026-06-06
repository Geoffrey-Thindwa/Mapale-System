<?php

class DB
{
    private static $connection = null;

    public static function conn(): PDO
    {
        if (self::$connection === null) {

            try {

                $dsn = "mysql:host=" . DB_HOST .
                    ";port=" . DB_PORT .
                    ";dbname=" . DB_NAME .
                    ";charset=" . DB_CHARSET;

                self::$connection = new PDO(
                    $dsn,
                    DB_USER,
                    DB_PASS,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]
                );

            } catch (PDOException $e) {

                die("Connection Failed: " . $e->getMessage());

            }
        }

        return self::$connection;
    }

    /**
     * Fetch a single row as associative array or null if none
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Fetch all rows as array of associative arrays
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Execute a statement (INSERT/UPDATE/DELETE). Returns number of affected rows.
     */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Get last insert id
     */
    public static function lastInsertId(): string
    {
        return self::conn()->lastInsertId();
    }

    /**
     * Transaction helpers
     */
    public static function beginTransaction(): bool
    {
        return self::conn()->beginTransaction();
    }

    public static function commit(): bool
    {
        return self::conn()->commit();
    }

    public static function rollBack(): bool
    {
        return self::conn()->rollBack();
    }
}