<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Dashboard;
use GlpiPlugin\Slamanager\Menu;
use GlpiPlugin\Slamanager\ProfileTab;

const PLUGIN_SLAMANAGER_VERSION = '2.0.3-rc.1';

function plugin_slamanager_web_dir(): string
{
    global $CFG_GLPI;
    return rtrim($CFG_GLPI['root_doc'], '/') . '/plugins/slamanager';
}

function plugin_version_slamanager(): array
{
    return [
        'name' => 'SLA/OLA Manager',
        'version' => PLUGIN_SLAMANAGER_VERSION,
        'author' => 'Alexandre THEBAUD / UXLINE',
        'homepage' => 'https://github.com/UXLINE/slamanager-distribution',
        'license' => 'GPL-3.0-or-later',
        'requirements' => [
            'glpi' => ['min' => '11.0.0', 'max' => '13.0.0'],
            'php' => ['min' => '8.2'],
        ],
    ];
}

function plugin_init_slamanager(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['slamanager'] = true;
    $PLUGIN_HOOKS['menu_toadd']['slamanager'] = ['tools' => Menu::class];
    $PLUGIN_HOOKS['dashboard_cards']['slamanager'] = [Dashboard::class, 'cards'];
    Plugin::registerClass(ProfileTab::class, ['addtabon' => [Profile::class]]);
    $PLUGIN_HOOKS['pre_item_update']['slamanager'] = [
        Ticket::class => 'plugin_slamanager_priority',
    ];
    $PLUGIN_HOOKS['item_add']['slamanager'] = [
        Group_Ticket::class => 'plugin_slamanager_group_added',
    ];
    $PLUGIN_HOOKS['item_delete']['slamanager'] = [
        Group_Ticket::class => 'plugin_slamanager_group_removed',
    ];
    $PLUGIN_HOOKS['item_purge']['slamanager'] = [
        Group_Ticket::class => 'plugin_slamanager_group_removed',
    ];
}
