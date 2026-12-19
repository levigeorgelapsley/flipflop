<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

date_default_timezone_set('Asia/Manila');
mb_internal_encoding('UTF-8');

foreach (glob(__DIR__ . '/lib/*.php') as $lib) {
    require_once $lib;
}
foreach (glob(__DIR__ . '/modules/*.php') as $module) {
    require_once $module;
}
