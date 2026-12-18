<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use GlpiPlugin\Slamanager\Access;
use GlpiPlugin\Slamanager\Report;

function plugin_slamanager_install(): bool
{
    global $DB;
    $DB->runFile(__DIR__ . '/sql/install.sql');
    // Grant only missing rights to the installing privileged profile.
    $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
    if ($profile && Session::haveRight('profile', UPDATE) && Session::haveRight('config', UPDATE)) {
        $names = array_keys(Access::LABELS);
        $existing = ProfileRight::getProfileRights($profile, $names);
        $missing = array_diff($names, array_keys($existing));
        if ($missing) {
            $grants = array_fill_keys($missing, READ | UPDATE);
            if (isset($grants[Access::EXPORT])) {
                $grants[Access::EXPORT] = READ;
            }
            ProfileRight::updateProfileRights($profile, $grants);
        }
    }
    return true;
}

function plugin_slamanager_uninstall(): bool
{
    $migration = new Migration(PLUGIN_SLAMANAGER_VERSION);
    $tables = [
        'catalogs',
        'batches',
        'preferences',
        'actors',
        'templates',
        'templatelevels',
        'suspension_causes',
        'auditlog',
        'imports',
        'escalations',
        'supportgroups',
        'kpi_thresholds',
    ];
    foreach ($tables as $name) {
        $migration->dropTable('glpi_plugin_slamanager_' . $name);
    }
    $migration->executeMigration();
    ProfileRight::deleteProfileRights(array_keys(Access::LABELS));
    return true;
}

function plugin_slamanager_group_added(Group_Ticket $actor): void
{
    Report::record($actor, 'add');
}

function plugin_slamanager_group_removed(Group_Ticket $actor): void
{
    Report::record($actor, 'remove');
}

function plugin_slamanager_priority(Ticket $ticket): void
{
    try {
        \GlpiPlugin\Slamanager\Severity::reclassify($ticket);
    } catch (Throwable $e) {
        global $PHPLOGGER;
        $PHPLOGGER->warning('SLA Manager : requalification ignorée', ['exception' => $e]);
    }
}
