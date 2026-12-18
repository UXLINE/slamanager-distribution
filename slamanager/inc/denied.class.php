<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Denied;

require_once dirname(__DIR__) . '/src/Denied.php';

class_alias(Denied::class, 'PluginSlamanagerDenied');
