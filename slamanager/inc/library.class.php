<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Library;

require_once dirname(__DIR__) . '/src/Library.php';

class_alias(Library::class, 'PluginSlamanagerLibrary');
