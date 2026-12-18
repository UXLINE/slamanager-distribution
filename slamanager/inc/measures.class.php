<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Measures;

require_once dirname(__DIR__) . '/src/Measures.php';

class_alias(Measures::class, 'PluginSlamanagerMeasures');
