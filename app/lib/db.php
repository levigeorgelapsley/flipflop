<?php
declare(strict_types=1);

function db(): PDO
{
    $pdo = $GLOBALS['__pdo'] ?? null;
    if ($pdo === null) {
        $c = config('db');
        if (isset($GLOBALS['__db_name'])) {
            $c['name'] = $GLOBALS['__db_name'];   // tests switch databases this way
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00', sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        $GLOBALS['__pdo'] = $pdo;
    }
    return $pdo;
}

/** Run a prepared statement. Every query in the app goes through here or db()->prepare(). */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function q_row(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_value(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    foreach ($cols as $c) {
        if (!preg_match('/^[a-z_]+$/', $c)) {
            throw new InvalidArgumentException("Bad column name: $c");
        }
    }
    if (!preg_match('/^[a-z_]+$/', $table)) {
        throw new InvalidArgumentException("Bad table name: $table");
    }
    $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols), implode(', ', array_fill(0, count($cols), '?')));
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

function update(string $table, array $data, string $where, array $whereParams): int
{
    if (!preg_match('/^[a-z_]+$/', $table)) {
        throw new InvalidArgumentException("Bad table name: $table");
    }
    $sets = [];
    foreach (array_keys($data) as $c) {
        if (!preg_match('/^[a-z_]+$/', $c)) {
            throw new InvalidArgumentException("Bad column name: $c");
        }
        $sets[] = "$c = ?";
    }
    return q(sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $sets), $where), [...array_values($data), ...$whereParams])->rowCount();
}

/** Run $fn inside one transaction; roll back on any exception. */
function transaction(callable $fn): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
