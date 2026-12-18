<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Dashboard;

require_once dirname(__DIR__) . '/src/Dashboard.php';

class_alias(Dashboard::class, 'PluginSlamanagerDashboard');
