<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\ProfileTab;

require_once dirname(__DIR__) . '/src/ProfileTab.php';

class_alias(ProfileTab::class, 'PluginSlamanagerProfile');
