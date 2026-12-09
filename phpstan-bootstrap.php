<?php
// PHPStan bootstrap: the constants and autoloader Pika code expects at runtime.
// Composer's vendor dir is /usr/share/composer/vendor on servers; CI installs
// it elsewhere and sets PIKA_COMPOSER_AUTOLOAD to match.
define('ROOT_DIR', __DIR__ . '/vufind/web');
require_once getenv('PIKA_COMPOSER_AUTOLOAD') ?: '/usr/share/composer/vendor/autoload.php';
