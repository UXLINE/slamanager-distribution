<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use CommonITILActor;
use DateTimeImmutable;
use Group;
use Group_Ticket;
use Html;
use OLA;
use Session;
use SLM;
use Ticket;

final class Report
{
    public const SERIES = [
        'ok' => 'Dans le délai',
        'late' => 'Hors délai',
        'unknown' => 'Sans objectif mesurable',
    ];
    public const KPI = [
        'sla' => 'Résolutions dans le délai SLA',
        'n1' => 'Autonomie du N1',
        'up' => 'Escalades depuis le N1',
        'back' => 'Retours au groupe initial',
        'first' => 'FCR confirmé · première réponse',
        'wrong' => 'Escalades erronées',
    ];

    public static function record(Group_Ticket $actor, string $event): void
    {
        global $DB;
        $f = $actor->fields;
        $ticket = new Ticket();
        if (
            (int) ($f['type'] ?? 0) !== CommonITILActor::ASSIGN ||
            empty($f['groups_id']) ||
            !$ticket->getFromDB((int) ($f['tickets_id'] ?? 0))
        ) {
            return;
        }
        $DB->insert(Store::ACTOR, [
            'entities_id' => $ticket->fields['entities_id'],
            'tickets_id' => $ticket->getID(),
            'groups_id' => $f['groups_id'],
            'event' => $event,
        ]);
    }

    public static function settings(): array
    {
        $s = Store::class;
        $rows = $s::rows($s::PREF, $s::scope());
        $defaults = [
            'colors' => array_fill_keys(array_keys(self::SERIES), ''),
            'levels' => [],
            'thresholds' => [
                'sla' => 90,
                'n1' => 70,
                'up' => 30,
                'back' => 10,
                'first' => 70,
                'wrong' => 10,
            ],
            'limits' => ['common' => Measures::DEFAULTS],
        ];
        if ($rows) {
            $prefs = $s::decode($rows[0]['settings']) + $defaults;
            $prefs['thresholds'] += $defaults['thresholds'];
            return $prefs;
        }
        global $DB;
        $oldGroups = 'glpi_plugin_slamanager_supportgroups';
        if ($DB->tableExists($oldGroups)) {
            foreach ($s::rows($oldGroups, $s::scope() + ['is_active' => 1]) as $r) {
                if (in_array($r['category'], ['N1', 'N2', 'N3'], true)) {
                    foreach (json_decode($r['groups_ids_json'] ?? '[]', true) ?: [] as $id) {
                        $defaults['levels'][(int) $id] = (int) substr($r['category'], 1);
                    }
                }
            }
        }
        $oldThresholds = 'glpi_plugin_slamanager_kpi_thresholds';
        if ($DB->tableExists($oldThresholds)) {
            $map = [
                'resolution_rate' => 'sla',
                'autonomy_rate' => 'n1',
                'escalation_rate' => 'up',
                'wrong_escalation_rate' => 'wrong',
            ];
            foreach ($s::rows($oldThresholds, $s::scope()) as $r) {
                if (isset($map[$r['kpi_key']])) {
                    $defaults['thresholds'][$map[$r['kpi_key']]] = (float) $r['target'];
                }
            }
        }
        return $defaults;
    }

    public static function save(array $input): void
    {
        Access::require(Access::ADMIN, UPDATE);
        $colors = $thresholds = [];
        if (($input['group_selector'] ?? null) !== 'ids') {
            throw new \DomainException('Rechargez les paramètres avant de sélectionner les groupes.');
        }
        foreach (self::SERIES as $k => $label) {
            $c = $input['colors'][$k] ?? '';
            if (!is_string($c) || ($c !== '' && !preg_match('/^#[a-f0-9]{6}$/iD', $c))) {
                throw new \DomainException('Une couleur doit être au format #RRGGBB.');
            }
            $colors[$k] = $c;
        }
        foreach (self::KPI as $key => $label) {
            $n = filter_var($input['thresholds'][$key] ?? null, FILTER_VALIDATE_FLOAT);
            if ($n === false || $n < 0 || $n > 100) {
                throw new \DomainException('Les seuils sont des pourcentages entre 0 et 100.');
            }
            $thresholds[$key] = $n;
        }
        Store::atomic(static function () use ($colors, $thresholds, $input) {
            global $DB;
            $s = Store::class;
            $current = self::settings();
            if (!hash_equals(self::settingsHash($current), (string) ($input['settings_hash'] ?? ''))) {
                throw new \DomainException('Les paramètres ont changé. Rechargez la page.');
            }
            $options = Native::supportGroups();
            $preserved = [];
            foreach (array_diff_key($current['levels'], $options) as $gid => $level) {
                if (self::groupName((int) $gid) === null) {
                    $preserved[$gid] = $level;
                }
            }
            $editable = array_diff_key($current['levels'], $preserved);
            $levels = self::selectedLevels($input, $options, $editable) + $preserved;
            $limits = Measures::limits($input['limits'] ?? [], $current['limits']);
            $data = ['settings' => $s::json(compact('colors', 'levels', 'thresholds', 'limits'))];
            if ($s::rows($s::PREF, $s::scope())) {
                $DB->update($s::PREF, $data, $s::scope());
            } else {
                $DB->insert($s::PREF, $s::scope() + $data);
            }
        });
    }

    private static function selectedLevels(array $input, array $options, array $previous): array
    {
        $levels = [];
        foreach ([1, 2, 3] as $level) {
            $selection = $input['level' . $level] ?? null;
            if ($selection === '') {
                continue; // An empty GLPI multiselect posts its hidden field.
            }
            if (!is_array($selection) || !array_is_list($selection)) {
                throw new \DomainException('Sélection de groupes incomplète. Rechargez les paramètres.');
            }
            foreach ($selection as $id) {
                if (
                    (!is_int($id) && !is_string($id)) ||
                    (!isset($options[$id]) && ($previous[$id] ?? null) !== $level)
                ) {
                    throw new \DomainException('Un groupe sélectionné est indisponible dans cette entité.');
                }
                if (isset($levels[$id])) {
                    throw new \DomainException('Un groupe peut appartenir à un seul niveau.');
                }
                $levels[$id] = $level;
            }
        }
        return $levels;
    }

    public static function settingsHash(?array $settings = null): string
    {
        return hash('sha256', Store::json($settings ?? self::settings()));
    }

    public static function groupName(int $id): ?string
    {
        $g = new Group();
        return $id && $g->can($id, READ) ? (string) $g->fields['completename'] : null;
    }

    private static function byTicket(
        string $table,
        string $fk,
        array $ids,
        array $where,
        array $columns = [],
    ): array {
        $grouped = [];
        $opts = ['ORDERBY' => 'id'];
        if ($columns) {
            $opts['SELECT'] = array_merge([$fk], $columns);
        }
        foreach (Store::rows($table, [$fk => $ids] + $where, $opts) as $row) {
            $grouped[$row[$fk]][] = $row;
        }
        return $grouped;
    }

    public static function run(
        int $days,
        int $group,
        int $catalog,
        string $segment,
        int $page,
        bool $monthly = false,
        string $target = '',
        int $channel = 0,
    ): array {
        Access::require(Access::BASE);
        if (
            !in_array($days, [7, 30, 90], true) ||
            !in_array(
                $segment,
                [
                    'all',
                    'ok',
                    'late',
                    'unknown',
                    'n1',
                    'up',
                    'back',
                    'wrong',
                    'first',
                    'later',
                    'unverified',
                    'wrongUnknown',
                ],
                true,
            )
        ) {
            throw new \DomainException('Filtre de pilotage invalide.');
        }
        if ($group && self::groupName($group) === null) {
            throw new \DomainException('Groupe indisponible.');
        }
        $s = Store::class;
        $settings = self::settings();
        $tiles = Measures::tiles($catalog);
        $field = Measures::field();
        $hasField = $field !== null;
        if ($target !== '' && !isset($tiles[$target])) {
            throw new \DomainException('Engagement absent ou inaccessible.');
        }
        if ($channel && !$s::rows(\RequestType::getTable(), ['id' => $channel, 'is_active' => 1])) {
            throw new \DomainException('Origine inconnue.');
        }
        $months = $monthTotals = [];
        $coverage = ['unverified' => 0, 'later' => 0, 'wrongUnknown' => 0];
        $series = array_fill_keys(array_keys(self::SERIES), 0);
        $trend = [];
        $kpis = array_fill_keys(array_keys(self::KPI), [0, 0]);
        $rows = [];
        $matches = $last = $total = 0;
        $olaCache = $groupNames = [];
        $since = (new DateTimeImmutable('today'))
            ->modify('-' . ($days - 1) . ' days')
            ->format('Y-m-d H:i:s');
        if ($monthly) {
            $start = (new DateTimeImmutable('first day of this month'))->modify('-5 months');
            $since = $start->format('Y-m-01 00:00:00');
            for ($i = 0; $i < 6; ++$i) {
                $months[$start->modify("+$i months")->format('Y-m')] = $kpis;
            }
        }
        do {
            $batch = $s::rows(
                Ticket::getTable(),
                $s::scope() + [
                    ...$channel ? ['requesttypes_id' => $channel] : [],
                    'is_deleted' => 0,
                    'status' => [Ticket::SOLVED, Ticket::CLOSED],
                    'solvedate' => ['>=', $since],
                    'id' => ['>', $last],
                ],
                ['ORDERBY' => 'id', 'LIMIT' => 200],
            );
            $visible = [];
            foreach ($batch as $t) {
                $last = (int) $t['id'];
                if ((new Ticket())->can($last, READ)) {
                    $visible[$last] = $t;
                }
            }
            if (!$visible) {
                continue;
            }
            $ids = array_keys($visible);
            $solutions = self::byTicket(
                \ITILSolution::getTable(),
                'items_id',
                $ids,
                ['itemtype' => Ticket::class],
                ['users_id', 'date_creation', 'users_id_approval', 'status', 'date_approval'],
            );
            $followups = self::byTicket(
                \ITILFollowup::getTable(),
                'items_id',
                $ids,
                ['itemtype' => Ticket::class, 'is_private' => 0],
                ['date', 'users_id'],
            );
            $requesters = self::byTicket(
                \Ticket_User::getTable(),
                'tickets_id',
                $ids,
                ['type' => CommonITILActor::REQUESTER],
                ['users_id'],
            );
            $reopened = self::byTicket(
                \Log::getTable(),
                'items_id',
                $ids,
                [
                    'itemtype' => Ticket::class,
                    'id_search_option' => 12,
                    'old_value' => ['5', '6'],
                    'new_value' => ['1', '2', '3', '4'],
                ],
                ['id'],
            );
            $errors = Measures::errors($field, $ids);
            $actors = self::byTicket(Group_Ticket::getTable(), 'tickets_id', $ids, [
                'type' => CommonITILActor::ASSIGN,
            ]);
            $events = self::byTicket($s::ACTOR, 'tickets_id', $ids, $s::scope());
            $olas =
                (int) GLPI_VERSION >= 12
                    ? self::byTicket('glpi_items_olas', 'items_id', $ids, [
                        'itemtype' => Ticket::class,
                    ])
                    : [];
            global $DB;
            $oldTable = 'glpi_plugin_slamanager_escalations';
            $legacy = $DB->tableExists($oldTable)
                ? self::byTicket($oldTable, 'tickets_id', $ids, $s::scope())
                : [];
            foreach ($visible as $id => $t) {
                $groups = array_map('intval', array_column($actors[$id] ?? [], 'groups_id'));
                if ($group && !in_array($group, $groups, true)) {
                    continue;
                }
                $states = array_intersect_key(Measures::states($t, $olas[$id] ?? []), $tiles);
                if (($catalog && !$states) || ($target !== '' && !isset($states[$target]))) {
                    continue;
                }
                foreach ($states as $ref => $status) {
                    ++$tiles[$ref][$status];
                }
                ++$total;
                $month = substr($t['solvedate'], 0, 7);
                $state =
                    !$t['slas_id_ttr'] || !$t['time_to_resolve']
                        ? 'unknown'
                        : ($t['solvedate'] <= $t['time_to_resolve']
                            ? 'ok'
                            : 'late');
                if ($target !== '') {
                    $state = $states[$target];
                }
                ++$series[$state];
                $day = substr($t['solvedate'], 0, 10);
                $trend[$day] ??= array_fill_keys(array_keys(self::SERIES), 0);
                ++$trend[$day][$state];
                if ($state !== 'unknown') {
                    if ($monthly && isset($months[$month])) {
                        ++$months[$month]['sla'][1];
                        $months[$month]['sla'][0] += (int) ($state === 'ok');
                    }
                    ++$kpis['sla'][1];
                    $kpis['sla'][0] += (int) ($state === 'ok');
                }
                [$seq, $reliable] = Measures::path($legacy[$id] ?? [], $events[$id] ?? [], $groups);
                $first = Measures::first(
                    $solutions[$id] ?? [],
                    $followups[$id] ?? [],
                    $requesters[$id] ?? [],
                    isset($reopened[$id]),
                );
                $flags = [$state => true, 'all' => true];
                $monthTotals[$month] = ($monthTotals[$month] ?? 0) + 1;
                if ($first !== true) {
                    $reason = $first === null ? 'unverified' : 'later';
                    ++$coverage[$reason];
                    $flags[$reason] = true;
                }
                if ($first !== null) {
                    ++$kpis['first'][1];
                    $kpis['first'][0] += (int) $first;
                    $flags['first'] = $first;
                    if ($monthly && isset($months[$month])) {
                        ++$months[$month]['first'][1];
                        $months[$month]['first'][0] += (int) $first;
                    }
                }
                $levels = $settings['levels'];
                if (
                    $reliable &&
                    $seq &&
                    ($levels[$seq[0]] ?? 0) === 1 &&
                    !array_diff($seq, array_keys($levels))
                ) {
                    $up = count(array_filter($seq, static fn($g) => $levels[$g] > 1)) > 0;
                    $back = $up && end($seq) === $seq[0];
                    foreach (['n1' => !$up, 'up' => $up] as $k => $yes) {
                        if ($monthly && isset($months[$month])) {
                            ++$months[$month][$k][1];
                            $months[$month][$k][0] += (int) $yes;
                        }
                        ++$kpis[$k][1];
                        $kpis[$k][0] += (int) $yes;
                        $flags[$k] = $yes;
                    }
                    if ($up) {
                        if ($monthly && isset($months[$month])) {
                            ++$months[$month]['back'][1];
                            $months[$month]['back'][0] += (int) $back;
                        }
                        ++$kpis['back'][1];
                        $kpis['back'][0] += (int) $back;
                        $flags['back'] = $back;
                    }
                }
                if ($reliable && count(array_unique($seq)) > 1 && $hasField) {
                    if (isset($errors[$id])) {
                        ++$kpis['wrong'][1];
                        $kpis['wrong'][0] += (int) $errors[$id];
                        $flags['wrong'] = $errors[$id];
                        if ($monthly && isset($months[$month])) {
                            ++$months[$month]['wrong'][1];
                            $months[$month]['wrong'][0] += (int) $errors[$id];
                        }
                    } else {
                        ++$coverage['wrongUnknown'];
                        $flags['wrongUnknown'] = true;
                    }
                }
                if (empty($flags[$segment])) {
                    continue;
                }
                $offset = $matches++;
                if ($offset < ($page - 1) * 25 || count($rows) >= 25) {
                    continue;
                }
                $detail = [];
                if (Session::haveRight('slm', READ)) {
                    foreach ($olas[$id] ?? [] as $o) {
                        $oid = (int) $o['olas_id'];
                        if (!array_key_exists($oid, $olaCache)) {
                            $obj = new OLA();
                            $olaCache[$oid] = $obj->can($oid, READ) ? $obj->fields : [];
                        }
                        if (!$olaCache[$oid]) {
                            continue;
                        }
                        $gid = (int) $olaCache[$oid]['groups_id'];
                        $name = $groupNames[$gid] ??= self::groupName($gid);
                        if ($name !== null) {
                            $detail[] =
                                $name .
                                ' · ' .
                                ((int) $o['ola_type'] === SLM::TTO ? 'TTO' : 'TTR') .
                                ' · ' .
                                ($o['end_time']
                                    ? ($o['end_time'] > $o['due_time']
                                        ? 'Hors délai'
                                        : 'Dans le délai')
                                    : 'En cours') .
                                ' · ' .
                                Html::convDateTime($o['due_time']);
                        }
                    }
                    if ((int) GLPI_VERSION < 12) {
                        $deadlines = [
                            'tto' => 'internal_time_to_own',
                            'ttr' => 'internal_time_to_resolve',
                        ];
                        foreach ($deadlines as $m => $f) {
                            if (
                                !empty($t['olas_id_' . $m]) &&
                                !empty($t[$f]) &&
                                (new OLA())->can($t['olas_id_' . $m], READ)
                            ) {
                                $detail[] =
                                    strtoupper($m) . ' du ticket · ' . Html::convDateTime($t[$f]);
                            }
                        }
                    }
                }
                $route = [];
                foreach ($seq as $gid) {
                    $label = $groupNames[$gid] ??= self::groupName($gid);
                    if ($label === null) {
                        $route = [];
                        break;
                    }
                    $route[] = $label;
                }
                $rows[] = [
                    'route' => $route,
                    'distinct' => $route ? count(array_unique($seq)) : 0,
                    'reliable' => $reliable,
                    'first' => $first,
                    'wrong' => $flags['wrong'] ?? null,
                    'id' => $id,
                    'name' => $t['name'],
                    'url' => Ticket::getFormURLWithID($id),
                    'state' => self::SERIES[$state],
                    'date' => Html::convDateTime($t['solvedate']),
                    'olas' => $detail,
                ];
            }
        } while (count($batch) === 200);
        if ($kpis['first'][1]) {
            $kpis['first'][1] = $total;
        }
        foreach ($months as $key => $monthlyStats) {
            if ($monthlyStats['first'][1]) {
                $months[$key]['first'][1] = $monthTotals[$key];
            }
        }
        ksort($trend);
        return compact(
            'series',
            'kpis',
            'rows',
            'matches',
            'total',
            'settings',
            'months',
            'trend',
            'tiles',
            'hasField',
            'coverage',
        );
    }
}
