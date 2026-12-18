<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Policy;

require_once dirname(__DIR__) . '/src/Policy.php';

class_alias(Policy::class, 'PluginSlamanagerPolicy');
