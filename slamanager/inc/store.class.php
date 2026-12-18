<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Store;

require_once dirname(__DIR__) . '/src/Store.php';

class_alias(Store::class, 'PluginSlamanagerStore');
