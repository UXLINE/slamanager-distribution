<?php

// SPDX-License-Identifier: GPL-3.0-or-later

if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/inc/policy.class.php';

require_once __DIR__ . '/helpers.php';

$policy = PluginSlamanagerPolicy::class;
$csv = file_get_contents(dirname(__DIR__) . '/examples/support.csv');
$data = $policy::parse($csv, 'csv');
verify_slamanager(count($data['rules']['incident-p1']['targets']) === 2, 'CSV multilignes');
verify_slamanager($data === $policy::parse(json_encode($data), 'json'), 'aller-retour JSON');
reject_slamanager(
    fn() => $policy::parse($csv . explode("\n", $csv)[1], 'csv'),
    'doublons incompatibles',
);
reject_slamanager(fn() => $policy::parse(str_repeat('x', 524289), 'json'), 'limite des imports');
reject_slamanager(fn() => $policy::parse('{"version":8}', 'json'), 'version inconnue');
reject_slamanager(
    fn() => $policy::normalize(['version' => 2, 'rules' => [], 'extra' => 9]),
    'clé non reconnue',
);
$original = ['name' => 'A', 'duration' => 4];
$local = ['name' => 'B', 'duration' => 4];
verify_slamanager(
    $policy::merge($original, $local, ['name' => 'A', 'duration' => 2]) === [
        'name' => 'B',
        'duration' => 2,
    ],
    'fusion de champs indépendants',
);
reject_slamanager(
    fn() => $policy::merge($original, $local, ['name' => 'C', 'duration' => 4]),
    'conflit de réimport',
);
verify_slamanager(
    $policy::merge($original, $local, [], 'incoming') === [],
    'retrait explicite lors du réimport',
);
$ola = ['kind' => 'OLA', 'group' => 'N2', 'metric' => 'TTR'];
reject_slamanager(fn() => $policy::action($ola, 11), 'OLA par groupe refusée en version 11');
verify_slamanager(
    $policy::action($ola, 12) === ['olas_id', 'append'],
    'ajout natif d’une OLA en version 12',
);
reject_slamanager(
    fn() => $policy::action(array_replace($ola, ['group' => '']), 12),
    'OLA sans groupe refusée en version 12',
);
$legacy = $policy::parse(
    '{"format_version":"1.0","templates":[{"name":"Contrat",' .
        '"duration_unit":"hours","duration_value":2,' .
        '"sla_type":"SLA","target_type":"resolution","calendar_mode":"business"}]}',
    'json',
);
$rule = reset($legacy['rules']);
verify_slamanager(
    $rule['enabled'] === 0 && $rule['targets']['objectif']['calendar'] === '?',
    'reprise historique en brouillon',
);
$matrix = $policy::parse(file_get_contents(dirname(__DIR__) . '/examples/matrice.csv'), 'csv');
verify_slamanager(
    count($matrix['rules']) === 2 &&
        count($matrix['rules']['incident-p1']['targets']) === 2 &&
        count($matrix['rules']['demande']['targets']) === 1,
    'matrice CSV avec cible facultative',
);

$single = $policy::parse(file_get_contents(dirname(__DIR__) . '/examples/severity.json'), 'json');
$good = json_encode($single, JSON_THROW_ON_ERROR);
$invalidInputs = [
    'propriété répétée' => '{"version":2,' . substr($good, 1),
    'clé équivalente après décodage' => '{"versi\u006fn":2,' . substr($good, 1),
    'doublon dans un objectif' => str_replace('"gti":{', '"gti":{"duration":3,', $good),
    'format imbriqué au-delà de la limite' => str_repeat('[', 25) . '0' . str_repeat(']', 25),
    'propriété étrangère' => '{"secret":"exemple",' . substr($good, 1),
    'fichier vide' => '',
    'liste sans règle' => '{"version":2,"rules":{}}',
    'format historique ambigu' => '{"templates":[],"format_version":"1.0",' . substr($good, 1),
    'type historique incorrect' =>
        '{"format_version":"1.0","templates":[{"name":"a","duration_unit":[]}]}',
    'propriété non textuelle' => str_replace('"duration":20', '"duration":[]', $good),
    'encodage incorrect' => $good . "\xff",
    'dépassement du plafond' => $good . str_repeat(' ', $policy::MAX_BYTES),
];
foreach ($invalidInputs as $case => $invalid) {
    reject_slamanager(fn() => $policy::parse($invalid, 'json'), 'Rejet · ' . $case);
}
$single['rules']['support-s1']['name'] = 'Contrat {exemple} "urgence" · \\ · 95 %';
verify_slamanager(
    $policy::parse(json_encode($single), 'json') === $single,
    'Guillemets, accolades et valeur échappée conservés',
);
$single['rules']['support-s1']['name'] = '<b>Contrat</b>';
reject_slamanager(fn() => $policy::parse(json_encode($single), 'json'), 'Balises refusées');
reject_slamanager(fn() => $policy::parse($good, 'txt'), 'Extension non prise en charge');

require_once dirname(__DIR__) . '/inc/library.class.php';
$names = PluginSlamanagerLibrary::class;
foreach (
    [
    ['incident-p4', 'sla-tto', 'TTO', 30, 'minute', 'Standard · Prise en charge sous 30 min'],
    ['incident-p4', 'sla-ttr', 'TTR', 4, 'hour', 'Standard · Résolution sous 4 h'],
    ['incident-p4', 'sla-ttr', 'TTR', 6, 'hour', 'Standard · Résolution sous 6 h'],
    ['support-s1', 'gti', 'TTO', 20, 'minute', 'S1 bloquant avec impact · Prise en charge sous 20 min'],
    ['support-s4', 'gtr', 'TTR', 48, 'hour', 'S4 mineur · Résolution sous 48 h'],
    ['vpn', 'client', 'TTR', 1, 'day', 'Accès VPN · Résolution sous 1 jour'],
    ['vpn', 'client', 'TTO', 2, 'day', 'Accès VPN · Prise en charge sous 2 jours'],
    ['vpn', 'client', 'TTR', 1, 'month', 'Accès VPN · Résolution sous 1 mois'],
    ] as [$key, $target, $metric, $duration, $unit, $expected]
) {
    $value = compact('metric', 'duration', 'unit') + ['kind' => 'SLA'];
    verify_slamanager($names::ticketName($key, $target, '[SLA] Accès VPN', $value) === $expected, $expected);
}
verify_slamanager(
    $names::ticketName('incident-p3', 'ola-ttr', '', [
        'kind' => 'OLA', 'metric' => 'TTR', 'duration' => 4, 'unit' => 'hour',
    ]) === 'OLA · Niveau 1 · Résolution sous 4 h',
    'intitulé OLA',
);
