<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use OLA;
use SLA;
use SLM;
use Ticket;
use Session;
use RuleTicket;
use RuleAction;

final class Measures
{
    public const DEFAULTS = [90, 75, 50];

    public static function limits(array $posted, array $old): array
    {
        if (!$posted) {
            return $old;
        }
        $allowed = ['common' => true] + self::tiles(0);
        foreach ($posted as $key => $entry) {
            if (!isset($allowed[$key]) || !is_array($entry) || count($entry) !== 3) {
                throw new \DomainException('Objectif ou seuil indisponible.');
            }
            if ($key !== 'common' && array_values($entry) === ['', '', '']) {
                unset($old[$key]);
                continue;
            }
            $previous = 101;
            $values = [];
            foreach ($entry as $v) {
                $n = filter_var($v, FILTER_VALIDATE_INT);
                if ($n === false || $n < 0 || $n >= $previous) {
                    throw new \DomainException(
                        'Saisissez trois seuils entiers décroissants de 100 à 0, ou videz la ligne personnalisée.',
                    );
                }
                $values[] = $previous = $n;
            }
            $old[$key] = $values;
        }
        return $old;
    }

    public static function tiles(int $catalog): array
    {
        if ($catalog) {
            Access::require(Access::IMPORT);
        }
        if (!Session::haveRight('slm', READ)) {
            return [];
        }
        $where = Store::scope() + ['sub_type' => RuleTicket::class, 'is_active' => 1];
        if ($catalog) {
            $live = Store::decode(Store::catalog($catalog)['live']);
            $where['id'] = array_column($live['rules'] ?? [], 'id');
            if (!$where['id']) {
                return [];
            }
        }
        $rules = array_column(
            Store::rows(RuleTicket::getTable(), $where, ['SELECT' => ['id']]),
            'id',
        );
        if (!$rules) {
            return [];
        }
        $actions = Store::rows(RuleAction::getTable(), [
            'rules_id' => $rules,
            'field' => ['slas_id_tto', 'slas_id_ttr', 'olas_id_tto', 'olas_id_ttr', 'olas_id'],
            'action_type' => ['assign', 'append'],
        ]);
        $out = [];
        foreach ($actions as $a) {
            $id = (int) $a['value'];
            $class = str_starts_with($a['field'], 'sla') ? SLA::class : OLA::class;
            $key = $class . '-' . $id;
            $item = new $class();
            if (!$id || isset($out[$key]) || !$item->can($id, READ)) {
                continue;
            }
            $f = $item->fields;
            $gid = (int) ($f['groups_id'] ?? 0);
            $group = $gid ? Report::groupName($gid) : '';
            if ($group === null) {
                continue;
            }
            $out[$key] = [
                'name' => $f['name'],
                'kind' => $class,
                'group' => $group,
                'metric' => (int) $f['type'] === SLM::TTO ? 'TTO' : 'TTR',
                'duration' => $f['number_time'],
                'unit' => $f['definition_time'],
                'ok' => 0,
                'late' => 0,
                'unknown' => 0,
            ];
        }
        uasort($out, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    public static function states(array $t, array $olas): array
    {
        $states = [];
        $add = static function ($key, $due, $end) use (&$states) {
            $state = !$end || !$due ? 'unknown' : ($end <= $due ? 'ok' : 'late');
            $severity = ['ok' => 1, 'unknown' => 2, 'late' => 3];
            if (!isset($states[$key]) || $severity[$state] > $severity[$states[$key]]) {
                $states[$key] = $state;
            }
        };
        $dates = [
            'tto' => ['time_to_own', 'takeintoaccountdate'],
            'ttr' => ['time_to_resolve', 'solvedate'],
        ];
        foreach ($dates as $metric => [$date, $end]) {
            if (!empty($t['slas_id_' . $metric])) {
                $add('SLA-' . $t['slas_id_' . $metric], $t[$date], $t[$end]);
            }
            if (!empty($t['olas_id_' . $metric])) {
                $add('OLA-' . $t['olas_id_' . $metric], $t['internal_' . $date], $t[$end]);
            }
        }
        foreach ($olas as $o) {
            $add('OLA-' . $o['olas_id'], $o['due_time'], $o['end_time']);
        }
        return $states;
    }

    public static function field(): ?array
    {
        global $DB;
        if (
            !\Plugin::isPluginActive('fields') ||
            !class_exists(\PluginFieldsContainer::class) ||
            !class_exists(\PluginFieldsProfile::class) ||
            !class_exists(\PluginFieldsField::class)
        ) {
            return null;
        }
        try {
            $containers = \PluginFieldsContainer::getEntries('all', true)[Ticket::class] ?? [];
            $fields = Store::rows(\PluginFieldsField::getTable(), [
                'label' => 'Erreur de qualification',
                'type' => 'yesno',
                'is_active' => 1,
            ]);
            $matches = [];
            foreach ($fields as $f) {
                $id = (int) $f['plugin_fields_containers_id'];
                $c =
                    Store::rows(\PluginFieldsContainer::getTable(), [
                        'id' => $id,
                        'is_active' => 1,
                    ])[0] ?? null;
                if (
                    !$c ||
                    !isset($containers[$c['name']]) ||
                    \PluginFieldsProfile::getRightOnContainer(
                        (int) $_SESSION['glpiactiveprofile']['id'],
                        $id,
                    ) < READ ||
                    !Session::haveAccessToEntity(
                        (int) $c['entities_id'],
                        (bool) $c['is_recursive'],
                    ) ||
                    ((int) $c['entities_id'] !== Access::entity() &&
                        (!$c['is_recursive'] ||
                            !in_array(
                                Access::entity(),
                                getSonsOf('glpi_entities', $c['entities_id']),
                            )))
                ) {
                    continue;
                }
                $class = \PluginFieldsContainer::getClassname(Ticket::class, $c['name']);
                $table = getTableForItemType($class);
                $column = $f['name'];
                if (
                    preg_match('/^glpi_plugin_fields_[a-z0-9_]+$/D', $table) &&
                    preg_match('/^[a-z0-9_]+$/D', $column) &&
                    $DB->tableExists($table) &&
                    $DB->fieldExists($table, $column)
                ) {
                    $matches[] = compact('table', 'column', 'id');
                }
            }
            return count($matches) === 1 ? $matches[0] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function errors(?array $field, array $ids): array
    {
        if (!$field || !$ids) {
            return [];
        }
        $column = $field['column'];
        $out = [];
        $rows = Store::rows(
            $field['table'],
            [
                'items_id' => $ids,
                'itemtype' => Ticket::class,
                'plugin_fields_containers_id' => $field['id'],
            ],
            ['SELECT' => ['items_id', $column]],
        );
        foreach ($rows as $r) {
            if (in_array($r[$column], [0, 1, '0', '1'], true)) {
                $out[$r['items_id']] = (bool) $r[$column];
            }
        }
        return $out;
    }

    // Only an explicit requester decision can establish a confirmed resolution.
    public static function first(
        array $solutions,
        array $followups,
        array $requesters,
        bool $reopened,
    ): ?bool {
        if ($reopened || count($solutions) > 1) {
            return false;
        }
        if (!$solutions) {
            return $followups ? false : null;
        }
        if (count($followups) > 1) {
            return false;
        }
        $last = end($solutions);
        if ((int) $last['status'] === \CommonITILValidation::REFUSED) {
            return false;
        }
        if ($followups && $followups[0]['date'] < $last['date_creation']) {
            return false;
        }
        $who = (int) $last['users_id_approval'];
        if (
            !$who ||
            !$last['date_approval'] ||
            !$last['date_creation'] ||
            !$last['users_id'] ||
            $who === (int) $last['users_id'] ||
            !in_array($who, array_column($requesters, 'users_id')) ||
            (int) $last['status'] !== \CommonITILValidation::ACCEPTED
        ) {
            return null;
        }
        foreach ($followups as $f) {
            if (
                !$f['date'] ||
                $f['date'] < $last['date_creation'] ||
                ((int) $f['users_id'] !== $who || $f['date'] !== $last['date_approval'])
            ) {
                return false;
            }
        }
        return true;
    }

    public static function path(array $legacy, array $events, array $groups): array
    {
        $seq = $active = [];
        $reliable = true;
        foreach ($legacy as $e) {
            if (!$seq) {
                $seq[] = (int) $e['old_groups_id'];
            }
            $seq[] = (int) $e['new_groups_id'];
        }
        if ($seq) {
            $active[end($seq)] = true;
        }
        foreach ($events as $e) {
            $g = (int) $e['groups_id'];
            if ($e['event'] === 'remove') {
                if (!isset($active[$g])) {
                    $reliable = false;
                }
                unset($active[$g]);
            } else {
                $active[$g] = true;
                if (count($active) > 1) {
                    $reliable = false;
                }
                if (end($seq) !== $g) {
                    $seq[] = $g;
                }
            }
        }
        if (array_diff($groups, array_keys($active)) || array_diff(array_keys($active), $groups)) {
            $reliable = false;
        }
        return [$seq, $reliable];
    }
}
