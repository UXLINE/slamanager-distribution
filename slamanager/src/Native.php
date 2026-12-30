<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use Calendar;
use DbUtils;
use Entity;
use Group;
use ITILCategory;
use OLA;
use RuleAction;
use RuleCriteria;
use RuleTicket;
use Session;
use SLA;
use SLM;

final class Native
{
    public static function readAccess(): void
    {
        if (!Session::haveRight('rule_ticket', READ) || !Session::haveRight('slm', READ)) {
            throw new \DomainException(
                'La simulation requiert la lecture des règles de tickets et des niveaux de service.',
            );
        }
    }

    private static function visibleScope(): array
    {
        $scope = Store::scope();
        $parents = (new DbUtils())->getAncestorsOf(Entity::getTable(), $scope['entities_id']);
        return $parents
            ? ['OR' => [$scope, ['entities_id' => array_values($parents), 'is_recursive' => 1]]]
            : $scope;
    }

    /** @return array<int, string> Assignable groups visible in the active entity. */
    public static function supportGroups(): array
    {
        global $DB;
        $rows = $DB->request([
            'FROM' => Group::getTable(),
            'WHERE' => self::visibleScope() + ['is_assign' => 1],
            'ORDERBY' => ['completename', 'id'],
        ]);
        $options = [];
        foreach ($rows as $row) {
            $group = new Group();
            $group->getFromResultSet($row);
            $id = (int) $group->getID();
            if ($group->can($id, READ)) {
                $options[$id] = sprintf('%s (#%d)', $group->fields['completename'], $id);
            }
        }
        return $options;
    }

    public static function resolve(string $class, string $label): int
    {
        $field = $class === Calendar::class ? 'name' : 'completename';
        $where = self::visibleScope() + [$field => $label];
        if ($class === Group::class) {
            $where['is_assign'] = 1;
        }
        $ids = [];
        foreach (Store::rows($class::getTable(), $where, ['SELECT' => ['id']]) as $r) {
            $id = (int) $r['id'];
            if ((new $class())->can($id, READ)) {
                $ids[] = $id;
            }
        }
        if (count($ids) !== 1) {
            throw new \DomainException("Correspondance absente, ambiguë ou inaccessible : $label.");
        }
        return $ids[0];
    }

    private static function signature(array $data): string
    {
        return hash('sha256', Store::json($data));
    }

    public static function fingerprint(string $class, int $id): string
    {
        return self::itemHash($class, $id, true);
    }

    public static function matchesPublication(string $class, array $record): bool
    {
        return hash_equals($record['hash'], self::itemHash($class, $record['id'], false));
    }

    private static function itemHash(
        string $class,
        int $id,
        bool $checkRead,
        ?string $previousName = null,
    ): string {
        if (!in_array($class, [RuleTicket::class, SLA::class, OLA::class, SLM::class], true)) {
            throw new \DomainException('Type d’objet géré inconnu.');
        }
        $item = new $class();
        if (
            !$item->getFromDB($id) ||
            (int) ($item->fields['entities_id'] ?? -1) !== Access::entity() ||
            ($checkRead && !$item->can($id, READ))
        ) {
            throw new \DomainException('Un objet géré a disparu ou est inaccessible.');
        }
        $fields = $item->fields;
        if ($previousName !== null) {
            $fields['name'] = $previousName;
        }
        unset($fields['date_mod'], $fields['date_creation'], $fields['is_active']);
        if ($class === RuleTicket::class) {
            foreach ([RuleCriteria::getTable(), RuleAction::getTable()] as $child) {
                $fields[$child] = Store::rows($child, ['rules_id' => $id], ['ORDERBY' => 'id']);
            }
        }
        if ($class === OLA::class) {
            $fields['groups_id'] = (int) ($fields['groups_id'] ?? 0);
        }
        if ($class === SLA::class || $class === OLA::class) {
            $prefix = $class === SLA::class ? 'sla' : 'ola';
            $levels = Store::rows(
                'glpi_' . $prefix . 'levels',
                [$prefix . 's_id' => $id],
                ['ORDERBY' => 'id'],
            );
            $fields['levels'] = $levels;
            if ($levels) {
                foreach (['actions', 'criterias'] as $suffix) {
                    $fields[$suffix] = Store::rows(
                        'glpi_' . $prefix . 'level' . $suffix,
                        [$prefix . 'levels_id' => array_column($levels, 'id')],
                        ['ORDERBY' => 'id'],
                    );
                }
            }
        }
        ksort($fields);
        return self::signature($fields);
    }

    // Lock native objects and their child ranges before re-reading the reviewed state.
    public static function lockOwned(array ...$snapshots): void
    {
        global $DB;
        $sets = [];
        foreach ($snapshots as $snapshot) {
            foreach ($snapshot['rules'] ?? [] as $rule) {
                $ruleTables = [
                    'glpi_rules' => 'id',
                    'glpi_ruleactions' => 'rules_id',
                    'glpi_rulecriterias' => 'rules_id',
                ];
                foreach ($ruleTables as $table => $column) {
                    $sets[$table][$column][(int) $rule['id']] = true;
                }
            }
            foreach ($snapshot['objects'] ?? [] as $obj) {
                $table = match ($obj['class']) {
                    SLA::class => 'glpi_slas',
                    OLA::class => 'glpi_olas',
                    SLM::class => 'glpi_slms',
                    default => throw new \DomainException('Objet géré inconnu.'),
                };
                $sets[$table]['id'][(int) $obj['id']] = true;
            }
        }
        ksort($sets);
        foreach ($sets as $table => $cols) {
            foreach ($cols as $column => $ids) {
                $ids = array_keys($ids);
                sort($ids, SORT_NUMERIC);
                foreach (array_chunk($ids, 200) as $chunk) {
                    $marks = implode(',', array_fill(0, count($chunk), '?'));
                    $sql =
                        'SELECT id FROM ' .
                        $DB::quoteName($table) .
                        ' WHERE ' .
                        $DB::quoteName($column) .
                        " IN ($marks) ORDER BY id FOR UPDATE";
                    $stmt = $DB->prepare($sql);
                    $DB->executeStatement($stmt, $chunk);
                    $stmt->get_result()->free();
                    $stmt->close();
                }
            }
        }
    }

    public static function verify(array $live, bool $active): void
    {
        foreach ($live['rules'] ?? [] as $rule) {
            $id = $rule['id'];
            $item = new RuleTicket();
            if (
                self::fingerprint(RuleTicket::class, $id) !== $rule['hash'] ||
                !$item->getFromDB($id) ||
                (bool) $item->fields['is_active'] !== $active
            ) {
                throw new \DomainException("La règle native #$id a changé. Vérifiez-la dans GLPI.");
            }
        }
        foreach ($live['objects'] ?? [] as $obj) {
            if (self::fingerprint($obj['class'], $obj['id']) !== $obj['hash']) {
                throw new \DomainException(
                    'Un objectif ou un calendrier de service géré a changé dans GLPI.',
                );
            }
        }
    }

    public static function plan(array $row): array
    {
        self::readAccess();
        $s = Store::class;
        $rules = $s::decode($row['draft'])['rules'];
        $live = $s::decode($row['live']);
        self::verify($live, true);
        $planned = [];
        $slots = [];
        $map = [];
        $notes = [];
        foreach ($rules as $key => $r) {
            if (!$r['enabled']) {
                continue;
            }
            $criteria = array_filter([
                'type' => $r['type'],
                'priority' => $r['priority'],
                'status' => $r['status'] ?? 0,
            ]);
            if ($r['category'] !== '') {
                $criteria['itilcategories_id'] = self::resolve(ITILCategory::class, $r['category']);
            }
            if (!$criteria) {
                throw new \DomainException("$key : précisez au moins un critère d’application.");
            }
            $targets = [];
            foreach ($r['targets'] as $t => $v) {
                [$field, $action] = Policy::action($v, (int) GLPI_VERSION);
                $group = $v['group'] === '' ? 0 : self::resolve(Group::class, $v['group']);
                $cal = match ($v['calendar']) {
                    '24x7' => 0,
                    'ticket' => -1,
                    '', '?' => throw new \DomainException("$key/$t : choisissez un calendrier."),
                    default => self::resolve(Calendar::class, $v['calendar']),
                };
                $slot = $field . '/' . $group . '/' . $v['metric'];
                if (isset($slots[$key][$slot])) {
                    throw new \DomainException("$key : deux objectifs visent le même engagement.");
                }
                $slots[$key][$slot] = true;
                $targets[$t] = compact('field', 'action', 'cal', 'group') + $v;
            }
            foreach ($planned as $other => $prior) {
                if (
                    $prior['event'] & $r['event'] &&
                    self::overlap($prior['criteria'], $criteria) &&
                    array_intersect_key($slots[$other], $slots[$key])
                ) {
                    throw new \DomainException(
                        "Chevauchement des règles $other et $key sur le même engagement.",
                    );
                }
            }
            $planned[$key] = [
                'name' => $r['name'],
                'event' => $r['event'],
                'order' => $r['order'],
                'criteria' => $criteria,
                'targets' => $targets,
            ];
        }
        uasort($planned, static fn($a, $b) => $a['order'] <=> $b['order']);
        $owned = array_column($live['rules'] ?? [], 'id');
        $external = $s::rows(
            RuleTicket::getTable(),
            self::visibleScope() + ['sub_type' => RuleTicket::class, 'is_active' => 1],
            [
                'SELECT' => ['id', 'name', 'condition', 'match', 'ranking'],
                'ORDERBY' => ['ranking', 'id'],
            ],
        );
        foreach ($external as $rule) {
            if (in_array((int) $rule['id'], $owned, true)) {
                continue;
            }
            $actions = $s::rows(
                RuleAction::getTable(),
                ['rules_id' => $rule['id']],
                ['ORDERBY' => 'id'],
            );
            $fields = array_column($actions, 'field');
            $conditions = $s::rows(
                RuleCriteria::getTable(),
                ['rules_id' => $rule['id']],
                ['ORDERBY' => 'id'],
            );
            $equalities = [];
            foreach ($conditions as $c) {
                if (
                    $rule['match'] === 'AND' &&
                    (int) $c['condition'] === 0 &&
                    in_array(
                        $c['criteria'],
                        ['type', 'priority', 'status', 'itilcategories_id'],
                        true,
                    )
                ) {
                    $equalities[$c['criteria']] = (int) $c['pattern'];
                }
            }
            foreach ($planned as $key => $r) {
                if (
                    (int) $rule['condition'] & $r['event'] &&
                    self::overlap($equalities, $r['criteria']) &&
                    array_intersect($fields, array_column($r['targets'], 'field'))
                ) {
                    $notes[] =
                        "$key : chevauchement possible avec la règle GLPI #" .
                        $rule['id'] .
                        ' (' .
                        $rule['name'] .
                        ').';
                    $map[] = [$rule, $actions, $conditions];
                }
            }
        }
        $labels = [];
        foreach ($planned as $key => $rule) {
            foreach ($rule['targets'] as $target => $value) {
                $labels[$key][$target] = Library::ticketName($key, $target, $rule['name'], $value);
            }
        }
        $digest = self::signature([
            $labels,
            $row['id'],
            $row['revision'],
            $planned,
            $live,
            $map,
            GLPI_VERSION,
        ]);
        $changed = $planned !== ($live['plan'] ?? []);
        $diff = [];
        $ruleKeys = array_unique(
            array_merge(array_keys($live['plan'] ?? []), array_keys($planned)),
        );
        foreach ($ruleKeys as $k) {
            $diff[$k] = !isset($planned[$k])
                ? 'Retirer'
                : (!isset($live['plan'][$k])
                    ? 'Créer'
                    : ($planned[$k] === $live['plan'][$k]
                        ? 'Conserver'
                        : 'Modifier'));
        }
        return compact('planned', 'notes', 'digest', 'changed', 'diff', 'labels');
    }

    private static function overlap(array $a, array $b): bool
    {
        foreach (array_intersect_key($a, $b) as $key => $v) {
            if ($v !== $b[$key]) {
                return false;
            }
        }
        return true;
    }

    private static function create(string $class, array $input): int
    {
        Access::native($class, -1, CREATE, $input);
        $obj = new $class();
        $id = $obj->add($input);
        if (!$id) {
            throw new \DomainException("GLPI a refusé la création de l’objet $class.");
        }
        return (int) $id;
    }

    public static function switchRules(array $live, bool $on): void
    {
        foreach ($live['rules'] ?? [] as $rule) {
            Access::native(RuleTicket::class, $rule['id'], UPDATE);
            if (!(new RuleTicket())->update(['id' => $rule['id'], 'is_active' => (int) $on])) {
                throw new \DomainException('GLPI a refusé le changement d’état de la règle.');
            }
        }
    }

    private static function object(
        array &$objects,
        array $old,
        string $key,
        string $class,
        array $input,
        int $revision,
    ): int {
        if (!isset($objects[$key])) {
            if ($class === SLM::class) {
                $input['name'] .= ' · v' . $revision;
            }
            $id = $old[$key]['id'] ?? self::create($class, $input);
            $objects[$key] = [
                'id' => $id,
                'class' => $class,
                'hash' => self::fingerprint($class, $id),
            ];
        }
        return $objects[$key]['id'];
    }

    public static function labelChanges(array $live): array
    {
        self::readAccess();
        self::verify($live, true);
        $owned = [];
        foreach ($live['objects'] ?? [] as $object) {
            $owned[$object['class'] . '/' . $object['id']] = $object;
        }
        $changes = [];
        foreach ($live['plan'] ?? [] as $key => $rule) {
            foreach ($rule['targets'] as $target => $value) {
                $class = $value['kind'] === 'OLA' ? OLA::class : SLA::class;
                $id = (int) ($live['bindings'][$key][$target] ?? 0);
                $ref = $class . '/' . $id;
                if (!$id || !isset($owned[$ref])) {
                    throw new \DomainException('La publication ne permet pas de retrouver cet engagement.');
                }
                $name = Library::ticketName($key, $target, $rule['name'], $value);
                $item = new $class();
                if (!$item->getFromDB($id)) {
                    throw new \DomainException('Engagement introuvable.');
                }
                $before = $item->fields['name'];
                if ($before !== $name) {
                    $changes[$ref] = compact('class', 'id', 'before', 'name') + [
                        'old_hash' => $owned[$ref]['hash'],
                    ];
                }
            }
        }
        return $changes;
    }

    public static function rename(array $changes): array
    {
        Access::publish();
        foreach ($changes as $ref => $change) {
            $class = $change['class'];
            $id = $change['id'];
            if (!in_array($class, [SLA::class, OLA::class], true)) {
                throw new \DomainException('Type d’engagement incorrect.');
            }
            Access::native($class, $id, UPDATE);
            $item = new $class();
            if (
                self::fingerprint($class, $id) !== $change['old_hash'] ||
                !$item->update(['id' => $id, 'name' => $change['name']]) ||
                !$item->getFromDB($id) ||
                $item->fields['name'] !== $change['name'] ||
                self::itemHash($class, $id, true, $change['before']) !== $change['old_hash']
            ) {
                throw new \DomainException('GLPI n’a pas pu modifier le seul intitulé. Opération annulée.');
            }
            $changes[$ref]['new_hash'] = self::fingerprint($class, $id);
        }
        return $changes;
    }

    public static function updateLabelHashes(array $snapshot, array $changes): array
    {
        foreach ($snapshot['objects'] ?? [] as $key => $object) {
            $ref = $object['class'] . '/' . $object['id'];
            if (isset($changes[$ref]) && $object['hash'] === $changes[$ref]['old_hash']) {
                $snapshot['objects'][$key]['hash'] = $changes[$ref]['new_hash'];
            }
        }
        return $snapshot;
    }

    public static function materialize(array $row, array $planned, array $previous): array
    {
        $scope = Store::scope() + ['is_recursive' => 0];
        $rules = $objects = $bindings = [];
        $old = $previous['objects'] ?? [];
        foreach ($planned as $k => $r) {
            $id = self::create(
                RuleTicket::class,
                $scope + [
                    'name' => $r['name'],
                    'sub_type' => RuleTicket::class,
                    'condition' => $r['event'],
                    'match' => 'AND',
                    'is_active' => 0,
                    'comment' => 'SLA/OLA Manager : ' . $row['catalog_key'] . '/' . $k,
                ],
            );
            foreach ($r['criteria'] as $field => $value) {
                $child = new RuleCriteria(RuleTicket::class);
                if (
                    !$child->add([
                        'rules_id' => $id,
                        'criteria' => $field,
                        'condition' => 0,
                        'pattern' => (string) $value,
                    ])
                ) {
                    throw new \DomainException('GLPI a refusé un critère.');
                }
            }
            foreach ($r['targets'] as $t => $v) {
                $sm = self::object(
                    $objects,
                    $old,
                    'slm/' . $v['cal'],
                    SLM::class,
                    $scope + [
                        'name' => $row['catalog_key'] . ' / ' . $v['calendar'],
                        'calendars_id' => $v['cal'],
                    ],
                    (int) $row['revision'],
                );
                $class = $v['kind'] === 'OLA' ? OLA::class : SLA::class;
                $input = $scope + [
                    'name' => $row['catalog_key'] . ' / ' . Library::label($k, $t),
                    'slms_id' => $sm,
                    'type' => $v['metric'] === 'TTO' ? SLM::TTO : SLM::TTR,
                    'number_time' => $v['duration'],
                    'definition_time' => $v['unit'],
                ];
                if ($v['group']) {
                    $input['groups_id'] = $v['group'];
                }
                // Preserve the pre-2.0.1 identity even when a ticket label changes.
                $identity = self::signature([$class, $input]);
                $input['name'] = Library::ticketName($k, $t, $r['name'], $v);
                $objId = self::object(
                    $objects,
                    $old,
                    $identity,
                    $class,
                    $input,
                    (int) $row['revision'],
                );
                $bindings[$k][$t] = $objId;
                $act = new RuleAction(RuleTicket::class);
                if (
                    !$act->add([
                        'rules_id' => $id,
                        'action_type' => $v['action'],
                        'field' => $v['field'],
                        'value' => (string) $objId,
                    ])
                ) {
                    throw new \DomainException('GLPI a refusé une action de règle.');
                }
            }
            $rules[$k] = ['id' => $id, 'hash' => self::fingerprint(RuleTicket::class, $id)];
        }
        return [
            'major' => (int) GLPI_VERSION,
            'rules' => $rules,
            'objects' => $objects,
            'plan' => $planned,
            'bindings' => $bindings,
        ];
    }
}
