<?php

// SPDX-License-Identifier: GPL-3.0-or-later

if (PHP_SAPI !== 'cli' || getenv('SLAMANAGER_DISPOSABLE_DB') === false) {
    exit(1);
}
$root = getenv('GLPI_ROOT_TEST') ?: '';
require $root . '/vendor/autoload.php';
$kernel = new Glpi\Kernel\Kernel();
$kernel->boot();
global $DB;
if ($DB->dbdefault !== getenv('SLAMANAGER_DISPOSABLE_DB')) {
    throw new \RuntimeException('Le nom de la base de recette doit correspondre exactement.');
}

require_once __DIR__ . '/helpers.php';

$user = new User();
if (!$user->getFromDBbyName('glpi')) {
    throw new \RuntimeException('Administrateur de recette absent.');
}
$auth = new Auth();
$auth->auth_succeded = true;
$auth->user = $user;
Session::init($auth);
(new Plugin())->init();
Session::changeActiveEntities(0, false);
$run = bin2hex(random_bytes(5));
$store = PluginSlamanagerStore::class;
$workflow = PluginSlamanagerWorkflow::class;
$access = PluginSlamanagerAccess::class;
$refs = array_keys(PluginSlamanagerLibrary::entries('severity')['list']);
$policy = PluginSlamanagerLibrary::prepare('severity', $refs, 'ticket', []);
verify_slamanager(
    $policy ===
        PluginSlamanagerPolicy::parse(
            file_get_contents(dirname(__DIR__) . '/examples/severity.json'),
            'json',
        ),
    'Sélection complète par sévérité',
);
$entity = (new Entity())->add(['entities_id' => 0, 'name' => 'Essai par sévérité ' . $run]);
Session::changeActiveEntities($entity, false);
$id = $workflow::import('severity-' . $run, $policy, 0, 0, '');
$sim = $workflow::simulation($id);
$workflow::publish($id, (int) $store::catalog($id)['revision'], $sim['digest'], true);
$live = $store::decode($store::catalog($id)['live']);
verify_slamanager(count($live['rules']) === 4, GLPI_VERSION . ' · 4 règles créées');
$targets = [];
$portalId = (new RequestType())->add([
    'name' => 'Portail ' . $run,
    'is_ticketheader' => 1,
    'is_active' => 1,
]);
if (!$portalId) {
    throw new RuntimeException('origine portail');
}
$reqs = iterator_to_array(
    $DB->request([
        'FROM' => 'glpi_requesttypes',
        'SELECT' => ['id', 'name'],
        'WHERE' => ['OR' => [['name' => 'E-Mail'], ['id' => $portalId]]],
    ]),
);
verify_slamanager(count($reqs) === 2, 'mail et portail');
foreach ([5 => [20, 4], 4 => [60, 8], 3 => [120, 16], 2 => [0, 48]] as $prio => [$gti, $gtr]) {
    foreach ($reqs as $origin) {
        $ticket = new Ticket();
        $tid = $ticket->add([
            'name' => 'Severity ' . $run,
            'content' => 'Recette',
            'entities_id' => $entity,
            'type' => 1,
            'urgency' => $prio,
            'impact' => $prio,
            'priority' => $prio,
            'requesttypes_id' => $origin['id'],
        ]);
        if (!$tid || !$ticket->getFromDB($tid)) {
            throw new RuntimeException('Création ticket refusée');
        }
        if ($prio === 5) {
            $firstTicket = $tid;
        }
        $times = [];
        foreach (['tto', 'ttr'] as $name) {
            $sla = new SLA();
            $key = (int) $ticket->fields['slas_id_' . $name];
            $times[$name] = 0;
            if ($key && $sla->getFromDB($key)) {
                $t = $sla->fields;
                $times[$name] =
                    (int) $t['number_time'] *
                match ($t['definition_time']) {
                    'minute' => 1,
                    'hour' => 60,
                    default => throw new RuntimeException('Unité inattendue'),
                };
                $targets[$key] = 1;
            }
        }
        echo 'S' . (6 - $prio) . ' / ' . $origin['name'] . ' · ' . json_encode($times) . ' min ';
        verify_slamanager(
            $times['tto'] === $gti && $times['ttr'] === $gtr * 60,
            'durées sur ticket',
        );
    }
}
verify_slamanager(count($targets) === 7, '7 SLA distincts');
$ticket = new Ticket();
$ticket->getFromDB(
    $ticket->add([
        'name' => 'Test demande',
        'content' => 'recette',
        'entities_id' => $entity,
        'type' => 2,
        'urgency' => 5,
        'impact' => 5,
        'priority' => 5,
    ]),
);
verify_slamanager(
    !$ticket->fields['slas_id_tto'] && !$ticket->fields['slas_id_ttr'],
    'demandes exclues',
);

$t = new Ticket();
if (!$t->getFromDB($firstTicket)) {
    throw new RuntimeException('ticket S1');
}
$before = array_intersect_key(
    $t->fields,
    array_flip(['priority', 'slas_id_tto', 'slas_id_ttr', 'time_to_own', 'time_to_resolve']),
);

$updated = $t->update(['id' => $firstTicket, 'priority' => 2, 'urgency' => 2, 'impact' => 2]);
$t->getFromDB($firstTicket);

verify_slamanager(
    $updated &&
        (int) $t->fields['slas_id_tto'] === 0 &&
        empty($t->fields['time_to_own']) &&
        (int) $t->fields['slas_id_ttr'] === (int) $live['bindings']['support-s4']['gtr'],
    'S1 vers S4 avec retrait de la GTI',
);
verify_slamanager(
    $t->update(['id' => $firstTicket, 'priority' => 5, 'urgency' => 5, 'impact' => 5]) &&
        $t->getFromDB($firstTicket) &&
        (int) $t->fields['slas_id_tto'] === (int) $before['slas_id_tto'] &&
        (int) $t->fields['slas_id_ttr'] === (int) $before['slas_id_ttr'],
    'S4 vers S1 avec rétablissement des deux SLA',
);

$now = date('Y-m-d H:i:s');
$DB->update(
    Ticket::getTable(),
    ['status' => Ticket::SOLVED, 'solvedate' => $now, 'time_to_resolve' => $now],
    ['id' => $firstTicket],
);
$key = 'SLA-' . $before['slas_id_ttr'];
$stats = PluginSlamanagerReport::run(
    7,
    0,
    $id,
    'all',
    1,
    false,
    $key,
    (int) $t->fields['requesttypes_id'],
);
verify_slamanager(
    count($stats['tiles']) === 7 &&
        $stats['tiles'][$key]['ok'] === 1 &&
        $stats['matches'] === 1 &&
        $stats['rows'][0]['id'] == $firstTicket,
    'Tuile, origine et ticket filtré',
);
$other = PluginSlamanagerReport::run(
    7,
    0,
    $id,
    'all',
    1,
    false,
    'SLA-' . $live['bindings']['support-s2']['gtr'],
);
verify_slamanager(!$other['matches'], 'Aucun ticket hors engagement');
$metrics = PluginSlamanagerMeasures::class;
verify_slamanager(
    $metrics::limits([$key => ['95', '80', '65']], []) === [$key => [95, 80, 65]],
    'Seuil individuel',
);
reject_slamanager(
    fn() => $metrics::limits(['common' => ['90', '93', '0']], []),
    'Seuils inversés refusés',
);
$events = [
    ['event' => 'add', 'groups_id' => 1],
    ['event' => 'remove', 'groups_id' => 1],
    ['event' => 'add', 'groups_id' => 2],
];
verify_slamanager(
    $metrics::path([], $events, [2]) === [[1, 2], true],
    'Ordre du parcours N1 puis N2',
);
verify_slamanager(
    !$metrics::path([], [$events[0], $events[2]], [1, 2])[1],
    'Affectation simultanée exclue',
);
$decision = [
    'users_id' => 1,
    'date_creation' => $now,
    'status' => CommonITILValidation::ACCEPTED,
    'users_id_approval' => 2,
    'date_approval' => $now,
];
$requesters = [['users_id' => 2]];
verify_slamanager(
    $metrics::first([$decision], [], $requesters, false) === true,
    'Solution acceptée par le demandeur',
);
verify_slamanager(
    $metrics::first([$decision], [], [], false) === null,
    'Clôture sans confirmation exclue',
);
verify_slamanager(
    $metrics::first([$decision], [['date' => $now, 'users_id' => 1]], $requesters, false) === false,
    'Autre réponse publique exclue du FCR',
);
verify_slamanager(
    $metrics::first([$decision], [], $requesters, true) === false,
    'Réouverture exclue du FCR',
);
$stock = PluginSlamanagerLibrary::entries('socle')['list'];
verify_slamanager(count($stock) === 16, 'Bibliothèque de 16 références');
foreach ($stock as $ref => $entry) {
    $one = PluginSlamanagerLibrary::prepare('socle', [$ref], 'ticket', []);
    verify_slamanager(count($one['rules']) === count($entry[2]), 'Sélection individuelle ' . $ref);
}

// Optional integration test, only inside the disposable entity created above.
if (getenv('SLAMANAGER_TEST_FIELDS') !== '1') {
    return;
}
verify_slamanager(Plugin::isPluginActive('fields'), 'Fields actif pour la recette demandée');
if (!Plugin::isPluginActive('fields')) {
    return;
}
$container = new PluginFieldsContainer();
$cid = $container->add([
    'entities_id' => $entity,
    'label' => 'Recette SLA ' . substr($run, 0, 5),
    'type' => 'tab',
    'itemtypes' => ['Ticket'],
    'is_active' => 1,
    'is_recursive' => 0,
]);
verify_slamanager((bool) $cid, 'Bloc Fields');
$container->getFromDB($cid);
$field = new PluginFieldsField();
$field->fields['plugin_fields_containers_id'] = $cid;
$fid = $field->add([
    'plugin_fields_containers_id' => $cid,
    'label' => 'Erreur de qualification',
    'type' => 'yesno',
    'is_active' => 1,
    'mandatory' => 0,
    'is_readonly' => 0,
    'default_value' => '',
]);
verify_slamanager((bool) $fid, 'Champ booléen');
$field->getFromDB($fid);
$DB->update(
    PluginFieldsProfile::getTable(),
    ['right' => READ],
    ['profiles_id' => $_SESSION['glpiactiveprofile']['id'], 'plugin_fields_containers_id' => $cid],
);
$DB->listFields(
    getTableForItemType(PluginFieldsContainer::getClassname('Ticket', $container->fields['name'])),
    false,
);
$meta = PluginSlamanagerMeasures::field();
verify_slamanager(!empty($meta), 'Détection du champ');
$DB->insert($meta['table'], [
    'itemtype' => 'Ticket',
    'items_id' => $firstTicket,
    'plugin_fields_containers_id' => $cid,
    $meta['column'] => 1,
]);
verify_slamanager(
    PluginSlamanagerMeasures::errors($meta, [$firstTicket]) === [$firstTicket => true],
    'Lecture erreur de qualification',
);
$now = date('Y-m-d H:i:s');
$DB->update(
    Ticket::getTable(),
    ['status' => Ticket::SOLVED, 'solvedate' => $now],
    ['id' => $firstTicket],
);
$gs = [];
foreach (['N1', 'N2'] as $label) {
    $gs[] = (new Group())->add([
        'entities_id' => $entity,
        'name' => $label . ' ' . $run,
        'is_assign' => 1,
    ]);
}
$actor = new Group_Ticket();
$aid = $actor->add([
    'groups_id' => $gs[0],
    'tickets_id' => $firstTicket,
    'type' => CommonITILActor::ASSIGN,
]);
$actor->delete(['id' => $aid], true);
$aid = (new Group_Ticket())->add([
    'groups_id' => $gs[1],
    'tickets_id' => $firstTicket,
    'type' => CommonITILActor::ASSIGN,
]);
$report = PluginSlamanagerReport::run(7, 0, $id, 'wrong', 1);
verify_slamanager(
    $report['kpis']['wrong'] === [1, 1] &&
        $report['matches'] === 1 &&
        $report['rows'][0]['distinct'] === 2,
    'Transfert N1 puis N2 et qualification Oui',
);
$DB->update($meta['table'], [$meta['column'] => 0], ['items_id' => $firstTicket]);
$report = PluginSlamanagerReport::run(7, 0, $id, 'wrong', 1);
verify_slamanager(
    $report['kpis']['wrong'] === [0, 1] && $report['matches'] === 0,
    'Qualification Non',
);
$DB->update(
    PluginFieldsProfile::getTable(),
    ['right' => 0],
    ['profiles_id' => $_SESSION['glpiactiveprofile']['id'], 'plugin_fields_containers_id' => $cid],
);
verify_slamanager(
    PluginSlamanagerMeasures::field() === null,
    'Champ masqué pour le profil sans droit',
);
