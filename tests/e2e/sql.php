<?php
declare(strict_types=1);

putenv('PAWS_ENV=e2e');
require dirname(__DIR__, 2) . '/app/bootstrap.php';

[, $sql, $params] = $argv + [null, '', '[]'];
$stmt = q($sql, json_decode($params, true) ?: []);
echo json_encode(str_starts_with(strtoupper(ltrim($sql)), 'SELECT') ? $stmt->fetchAll() : ['affected' => $stmt->rowCount()]);
