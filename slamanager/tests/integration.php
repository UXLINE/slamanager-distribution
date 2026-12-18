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
$policy = PluginSlamanagerPolicy::parse(
    file_get_contents(dirname(__DIR__) . '/examples/groupes-glpi12.json'),
    'json',
);
$entity = (new Entity())->add(['entities_id' => 0, 'name' => 'Recette ' . $run]);
Session::changeActiveEntities($entity, false);
$groups = [];
foreach (['qualification', 'expertise'] as $key) {
    $target = &$policy['rules']['incident-reseau']['targets'][$key];
    $group = new Group();
    $gid = $group->add([
        'entities_id' => $entity,
        'name' => $target['group'] . ' ' . $run,
        'is_assign' => 1,
    ]);
    $group->getFromDB($gid);
    $target['group'] = $group->fields['completename'];
    $groups[] = (int) $gid;
    unset($target);
}
$id = $workflow::import('qa-' . $run, $policy, 0, 0, '');
if ((int) GLPI_VERSION === 11) {
    reject_slamanager(fn() => $workflow::simulation($id), 'incompatibilité groupes OLA GLPI 11');
    unset($policy['rules']['incident-reseau']['targets']['expertise']);
    $policy['rules']['incident-reseau']['targets']['qualification']['group'] = '';
    $workflow::edit($id, 1, $policy);
}
$rev = (int) $store::catalog($id)['revision'];
$sim = $workflow::simulation($id);
$profile = $_SESSION['glpiactiveprofile'];
$_SESSION['glpiactiveprofile'][$access::EXPORT] = 0;
reject_slamanager(fn() => $workflow::export($id, $rev), 'export refusé sans droit dédié');
$_SESSION['glpiactiveprofile'][$access::EXPORT] = READ;
$_SESSION['glpiactiveprofile'][$access::IMPORT] = 0;
reject_slamanager(
    fn() => $workflow::export($id, $rev),
    'export refusé sans lecture de bibliothèque',
);
$_SESSION['glpiactiveprofile'][$access::IMPORT] = READ;
reject_slamanager(
    fn() => $workflow::import('refus', $policy, 0, 0, ''),
    'import refusé au lecteur',
);
[$downloadName, $json] = $workflow::export($id, $rev);
verify_slamanager(
    $downloadName === 'qa-' . $run &&
        $policy === PluginSlamanagerPolicy::parse($json, 'json') &&
        array_keys(json_decode($json, true)) === ['version', 'rules'],
    'aller-retour du brouillon sans métadonnées internes',
);
$logs = $store::rows($store::BATCH, $store::scope() + ['event' => 'export', 'catalogs_id' => $id]);
verify_slamanager(
    count($logs) === 1 &&
        $logs[0]['snapshot'] === '[]' &&
        (int) $logs[0]['users_id'] === (int) Session::getLoginUserID(),
    'journalisation de l’export sans copie du document',
);
reject_slamanager(fn() => $workflow::export($id, $rev + 1), 'export périmé refusé');
$_SESSION['glpiactiveprofile'][$access::IMPORT] = READ | UPDATE;
$_SESSION['glpiactiveprofile'][$access::EDIT] = READ;
reject_slamanager(
    fn() => $workflow::import('qa-' . $run, $policy, $id, $rev, 'incoming'),
    'réimport refusé sans droit de modification du brouillon',
);
$_SESSION['glpiactiveprofile'] = $profile;
$_SESSION['glpiactiveprofile'][$access::DEPLOY] = READ;
reject_slamanager(
    fn() => $workflow::publish($id, $rev, $sim['digest'], true),
    'publication refusée au lecteur',
);
$_SESSION['glpiactiveprofile'] = $profile;
$_SESSION['glpiactiveprofile']['slm'] = READ;
reject_slamanager(
    fn() => $workflow::publish($id, $rev, $sim['digest'], true),
    'publication refusée sans droits natifs',
);
$_SESSION['glpiactiveprofile'] = $profile;
Session::changeActiveEntities(0, false);
$_SESSION['glpiactiveprofile'][$access::EXPORT] = READ;
reject_slamanager(fn() => $workflow::export($id, $rev), 'export interentités refusé');
$_SESSION['glpiactiveprofile'] = $profile;
reject_slamanager(fn() => $store::catalog($id), 'isolation des référentiels entre entités');
Session::changeActiveEntities($entity, false);
$sim = $workflow::simulation($id);
$workflow::publish($id, $rev, $sim['digest'], true);
reject_slamanager(
    fn() => $workflow::publish($id, $rev, $sim['digest'], true),
    'double soumission refusée',
);
$live = $store::decode($store::catalog($id)['live']);
$ticket = new Ticket();
$tid = $ticket->add([
    'name' => 'Recette ' . $run,
    'content' => 'Ticket de vérification',
    'entities_id' => $entity,
    'type' => 1,
    'urgency' => 5,
    'impact' => 5,
    'priority' => 5,
    '_actors' => [
        'assign' => [
            ['itemtype' => Group::class, 'items_id' => $groups[0]],
            ['itemtype' => Group::class, 'items_id' => $groups[1]],
        ],
    ],
]);
verify_slamanager(
    $tid && $ticket->getFromDB($tid) && $ticket->fields['slas_id_ttr'] > 0,
    'affectation SLA sur un vrai ticket',
);
if ((int) GLPI_VERSION >= 12) {
    $links = $store::rows(Item_Ola::getTable(), ['itemtype' => Ticket::class, 'items_id' => $tid]);
    $seen = [];
    foreach ($links as $link) {
        $ola = new OLA();
        $ola->getFromDB($link['olas_id']);
        $seen[] = (int) $ola->fields['groups_id'];
        verify_slamanager((bool) $link['due_time'], 'échéance interne calculée');
    }
    sort($seen);
    sort($groups);
    verify_slamanager(
        $seen === $groups,
        'deux OLA distinctes associées aux deux groupes sur le même ticket',
    );
} else {
    verify_slamanager(
        $ticket->fields['olas_id_tto'] > 0,
        'OLA de prise en charge portée par le ticket',
    );
}
$nativeSla = $ticket->fields['slas_id_ttr'];
$batch = $store::rows($store::BATCH, ['catalogs_id' => $id, 'event' => 'publish'])[0];
$workflow::rollback($id, $rev + 1, (int) $batch['id']);
PluginSlamanagerNative::verify($live, false);
$ticket->getFromDB($tid);
verify_slamanager(
    $ticket->fields['slas_id_ttr'] === $nativeSla && (new SLA())->getFromDB($nativeSla),
    'retour arrière préservant le ticket existant',
);
$sim = $workflow::simulation($id);
$workflow::publish($id, $rev + 2, $sim['digest'], true);
$live = $store::decode($store::catalog($id)['live']);
$rid = $live['rules']['incident-reseau']['id'];
(new RuleTicket())->update(['id' => $rid, 'name' => 'Revue manuelle ' . $run]);
reject_slamanager(fn() => $workflow::simulation($id), 'modification native détectée');

// A resolved fixture with a measured deadline makes aggregate and detail ACLs observable.
$now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
$DB->update(
    Ticket::getTable(),
    ['status' => Ticket::SOLVED, 'solvedate' => $now, 'time_to_resolve' => $now],
    ['id' => $tid],
);
$stats = PluginSlamanagerReport::run(7, 0, 0, 'ok', 1);
verify_slamanager(
    $stats['total'] === 1 && $stats['matches'] === 1 && $stats['series']['ok'] === 1,
    'mesure et liste du ticket accessible',
);
$prior = $_SESSION['glpiactiveprofile'];
$_SESSION['glpiactiveprofile']['ticket'] = 0;
$stats = PluginSlamanagerReport::run(7, 0, 0, 'all', 1);
verify_slamanager(
    $stats['total'] === 0 && $stats['rows'] === [],
    'ticket invisible exclu du graphique et du détail',
);
$_SESSION['glpiactiveprofile'] = $prior;

$targetId = $live['bindings']['incident-reseau']['client'];
$actual = new SLA();
verify_slamanager(
    $actual->getFromDB($targetId) && $actual->fields['name'] === 'Incident réseau critique · Résolution sous 4 h',
    'nom lisible de la règle importée dans GLPI',
);
reject_slamanager(fn() => $workflow::previewLabels($id), 'aucun renommage en cas de dérive native');
