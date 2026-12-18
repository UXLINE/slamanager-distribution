<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Workflow;

require_once dirname(__DIR__) . '/src/Workflow.php';

class_alias(Workflow::class, 'PluginSlamanagerWorkflow');
