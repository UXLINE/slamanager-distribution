<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Access;

require_once dirname(__DIR__) . '/src/Access.php';

class_alias(Access::class, 'PluginSlamanagerAccess');
