<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use Ticket;
use Session;
use RuleTicket;
use SLA;

final class Severity
{
    // Only switch between two fully identified, unchanged and active severity rules.
    public static function reclassify(Ticket $ticket): void
    {
        $in = $ticket->input;
        $f = $ticket->fields;
        if (
            !isset($in['priority'], $f['priority']) ||
            (int) $in['priority'] === (int) $f['priority'] ||
            !empty($in['_skip_rules']) ||
            !empty($in['_skip_sla_assign']) ||
            (int) $f['type'] !== 1 ||
            (int) ($in['type'] ?? 1) !== 1 ||
            (int) $f['status'] >= 5 ||
            (int) ($in['status'] ?? 0) >= 5 ||
            empty($f['slas_id_ttr']) ||
            !Session::haveRight('ticket', Ticket::CHANGEPRIORITY) ||
            !Session::haveRight('ticket', UPDATE) ||
            (int) $f['entities_id'] !== Access::entity() ||
            (isset($in['entities_id']) && (int) $in['entities_id'] !== (int) $f['entities_id'])
        ) {
            return;
        }
        foreach (['slas_id_ttr', 'slas_id_tto', 'time_to_own', 'time_to_resolve'] as $field) {
            if (array_key_exists($field, $in) && (string) $in[$field] !== (string) $f[$field]) {
                return;
            }
        }
        foreach (Store::rows(Store::CATALOG, Store::scope(), ['SELECT' => ['live']]) as $row) {
            $live = Store::decode($row['live']);
            // Require one complete four-level matrix. Older publications retain their own key prefix.
            if (count($live['plan'] ?? []) !== 4) {
                continue;
            }
            $byPriority = [];
            $prefix = null;
            foreach ($live['plan'] ?? [] as $key => $r) {
                if (
                    !preg_match('/^([a-z0-9][a-z0-9_.-]*)-s([1-4])$/D', $key, $parts) ||
                    ($prefix !== null && $prefix !== $parts[1]) ||
                    !($r['event'] & 2) ||
                    count($r['criteria']) !== 2 ||
                    ($r['criteria']['type'] ?? 0) !== 1 ||
                    !isset($r['criteria']['priority'], $live['bindings'][$key]['gtr']) ||
                    ($r['targets']['gtr']['field'] ?? '') !== 'slas_id_ttr' ||
                    ($r['targets']['gti']['field'] ?? 'slas_id_tto') !== 'slas_id_tto' ||
                    array_diff(array_keys($r['targets']), ['gti', 'gtr']) ||
                    ($parts[2] !== '4' && !isset($r['targets']['gti']))
                ) {
                    continue;
                }
                $prefix = $parts[1];
                $byPriority[$r['criteria']['priority']] = $key;
            }
            if (count($byPriority) !== 4) {
                continue;
            }
            $from = $byPriority[$f['priority']] ?? null;
            $to = $byPriority[(int) $in['priority']] ?? null;
            if (!$from || !$to) {
                continue;
            }
            $old = $live['bindings'][$from];
            $new = $live['bindings'][$to];
            if (
                (int) $old['gtr'] !== (int) $f['slas_id_ttr'] ||
                (int) ($old['gti'] ?? 0) !== (int) $f['slas_id_tto'] ||
                (empty($old['gti']) && !empty($f['time_to_own']))
            ) {
                continue;
            }
            foreach ([$from, $to] as $k) {
                $rule = $live['rules'][$k];
                if (
                    !Store::rows(
                        RuleTicket::getTable(),
                        Store::scope() + ['id' => $rule['id'], 'is_active' => 1],
                    ) ||
                    !Native::matchesPublication(RuleTicket::class, $rule)
                ) {
                    return;
                }
            }
            $wanted = array_unique(array_merge(array_values($old), array_values($new)));
            foreach ($live['objects'] as $obj) {
                if (
                    $obj['class'] === SLA::class &&
                    in_array($obj['id'], $wanted, true) &&
                    Native::matchesPublication(SLA::class, $obj)
                ) {
                    $wanted = array_diff($wanted, [$obj['id']]);
                }
            }
            if ($wanted) {
                return;
            }
            $ticket->input['slas_id_ttr'] = $new['gtr'];
            $ticket->input['slas_id_tto'] = $new['gti'] ?? 0;
            if (empty($new['gti'])) {
                $ticket->input['time_to_own'] = 'NULL';
            }
            return;
        }
    }
}
