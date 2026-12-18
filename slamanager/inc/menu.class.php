<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Menu;

require_once dirname(__DIR__) . '/src/Menu.php';

class_alias(Menu::class, 'PluginSlamanagerMenu');
