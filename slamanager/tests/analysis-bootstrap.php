<?php

// SPDX-License-Identifier: GPL-3.0-or-later

if (PHP_SAPI !== 'cli') {
    exit();
}
$autoload = (getenv('GLPI_ROOT_TEST') ?: dirname(__DIR__, 3)) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new \RuntimeException('Définissez GLPI_ROOT_TEST vers la distribution GLPI à analyser.');
}
require_once $autoload;
