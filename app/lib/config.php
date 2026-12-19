<?php
declare(strict_types=1);

function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = APP_ROOT . '/config/config.php';
        if (!is_file($file)) {
            throw new RuntimeException('config/config.php is missing. Run: php bin/install.php');
        }
        $config = require $file;
        $env = app_env();
        if ($env !== 'dev' && isset($config['envs'][$env])) {
            $config = array_replace_recursive($config, $config['envs'][$env]);
        }
        unset($config['envs']);
    }
    $cfg = empty($GLOBALS['__config_override']) ? $config : array_replace_recursive($config, $GLOBALS['__config_override']);
    if ($key === null) {
        return $cfg;
    }
    $value = $cfg;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function app_env(): string
{
    $env = getenv('PAWS_ENV') ?: ($_SERVER['PAWS_ENV'] ?? $_SERVER['REDIRECT_PAWS_ENV'] ?? 'dev');
    return in_array($env, ['dev', 'test', 'e2e'], true) ? $env : 'dev';
}
