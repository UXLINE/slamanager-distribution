<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Severity;

require_once dirname(__DIR__) . '/src/Severity.php';

class_alias(Severity::class, 'PluginSlamanagerSeverity');
