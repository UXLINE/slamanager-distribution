<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Native;

require_once dirname(__DIR__) . '/src/Native.php';

class_alias(Native::class, 'PluginSlamanagerNative');
