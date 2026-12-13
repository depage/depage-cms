<?php

require_once(__DIR__ . '/../vendor/autoload.php');

// the code under test reads these constants at class-load time; the unit
// tests do not touch the filesystem they point into, so local stubs are
// enough. they are only defined when absent so a real installation can load
// the same bootstrap without being overwritten.
if (!defined('DEPAGE_BASE')) {
    define('DEPAGE_BASE', 'http://base.test/');
}
if (!defined('DEPAGE_FM_PATH')) {
    define('DEPAGE_FM_PATH', dirname(__DIR__) . '/lib/');
}
if (!defined('DEPAGE_PATH')) {
    define('DEPAGE_PATH', dirname(__DIR__) . '/');
}
if (!defined('DEPAGE_LOGS_PATH')) {
    define('DEPAGE_LOGS_PATH', sys_get_temp_dir() . '/depage-cms-test-logs/');
}
