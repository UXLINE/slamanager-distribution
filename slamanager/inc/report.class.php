<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Report;

require_once dirname(__DIR__) . '/src/Report.php';

class_alias(Report::class, 'PluginSlamanagerReport');
