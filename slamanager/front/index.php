<?php

// SPDX-License-Identifier: GPL-3.0-or-later

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Slamanager\Access;
use GlpiPlugin\Slamanager\Denied;
use GlpiPlugin\Slamanager\Menu;
use GlpiPlugin\Slamanager\Library;
use GlpiPlugin\Slamanager\Measures;
use GlpiPlugin\Slamanager\Native;
use GlpiPlugin\Slamanager\Policy;
use GlpiPlugin\Slamanager\Report;
use GlpiPlugin\Slamanager\Store;
use GlpiPlugin\Slamanager\Workflow;

global $DB;
Session::checkLoginUser();
if (!Plugin::isPluginActive('slamanager') || !Menu::canView()) {
    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

$base = plugin_slamanager_web_dir();
$url = $base . '/front/index.php';
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'home';
$a = Access::class;
$s = Store::class;
$w = Workflow::class;
$report = Report::class;
$sections = [
    'home' => ['Mise en place', 'ti-adjustments', $a::IMPORT],
    'catalog' => ['Bibliothèque', 'ti-books', $a::IMPORT],
    'rules' => ['Règles', 'ti-list-check', $a::EDIT],
    'deploy' => ['Déploiements', 'ti-rocket', $a::DEPLOY],
    'report' => ['Pilotage', 'ti-chart-pie', $a::BASE],
    'settings' => ['Paramètres', 'ti-settings', $a::ADMIN],
];
if ($page === 'home' && !$a::permitted($a::IMPORT)) {
    $page = $a::permitted($a::EDIT) ? 'rules' : ($a::permitted($a::DEPLOY) ? 'deploy' : 'report');
}
if (!isset($sections[$page]) || !$a::permitted($sections[$page][2])) {
    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}
$id = max(0, (int) ($_GET['id'] ?? 0));
$nav = array_filter($sections, static fn($section) => $a::permitted($section[2]));
$view = [
    'page' => $page,
    'nav' => $nav,
    'title' => $sections[$page][0],
    'base' => $base,
    'url' => $url,
    'major' => (int) GLPI_VERSION,
    'can_export' => $a::permitted($a::IMPORT) && $a::permitted($a::EXPORT),
    'can_import' => $a::permitted($a::IMPORT, UPDATE),
    'can_edit' => $a::permitted($a::EDIT, UPDATE),
    'can_publish' => $a::permitted($a::DEPLOY, UPDATE),
    'can_config' => $a::permitted($a::ADMIN, UPDATE),
    'series_names' => $report::SERIES,
    'kpi_names' => $report::KPI,
];
try {
    $entity = $a::entity();
    $view['entity'] = Dropdown::getDropdownName(Entity::getTable(), $entity);
    $view['token'] = $a::token();
    $view['csrf'] = (int) GLPI_VERSION < 12 ? Session::getNewCSRFToken() : '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a::post();
        $revision = (int) ($_POST['revision'] ?? 0);
        $op = $_POST['op'] ?? '';
        if ($op === 'export' && $page === 'catalog') {
            [$key, $document] = $w::export($id, $revision);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $key . '.json"');
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Content-Type-Options: nosniff');
            header('Content-Security-Policy: default-src \'none\'; sandbox');
            echo $document;
            exit();
        } elseif ($op === 'prepare') {
            $a::require($a::IMPORT, UPDATE);
            $data = Library::prepare(
                (string) ($_POST['source'] ?? ''),
                (array) ($_POST['picked'] ?? []),
                (string) ($_POST['calendar'] ?? ''),
                (array) ($_POST['groups'] ?? []),
            );
            $id = $w::import((string) ($_POST['key'] ?? ''), $data, 0, 0, '');
            $page = 'home';
        } elseif ($op === 'matrix') {
            $a::require($a::EDIT, UPDATE);
            $data = Library::matrix($s::decode($s::catalog($id)['draft']), $_POST);
            $row = $s::catalog($id);
            $s::checkRevision($row, $revision);
            if ($data !== $s::decode($row['draft'])) {
                $w::edit($id, $revision, $data);
            }
            if (isset($_POST['review']) && $a::permitted($a::DEPLOY)) {
                Html::redirect($url . '?page=deploy&id=' . $id . '&simulate=1');
            }
            $page = 'home';
        } elseif (in_array($op, ['import', 'legacy', 'starter'], true)) {
            $a::require($a::IMPORT, UPDATE);
            if ($op === 'starter') {
                $data = Policy::parse(
                    file_get_contents(dirname(__DIR__) . '/examples/base-historique.json'),
                    'json',
                );
            } elseif ($op === 'legacy') {
                $table = 'glpi_plugin_slamanager_templates';
                if (!$DB->tableExists($table)) {
                    throw new \DomainException('Aucune table historique disponible.');
                }
                $templates = $s::rows($table, $s::scope() + ['is_deleted' => 0], ['LIMIT' => 101]);
                if (!$templates) {
                    throw new \DomainException('Aucun modèle dans cette entité.');
                }
                $data = Policy::parse(
                    $s::json(['format_version' => '1.0', 'templates' => $templates]),
                    'json',
                );
            } else {
                $file = $_FILES['source'] ?? [];
                if (
                    ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
                    !is_string($file['tmp_name'] ?? null) ||
                    !is_string($file['name'] ?? null) ||
                    !is_uploaded_file($file['tmp_name']) ||
                    filesize($file['tmp_name']) > Policy::MAX_BYTES
                ) {
                    throw new \DomainException('Choisissez un fichier valide de 512 Kio maximum.');
                }
                $data = Policy::parse(
                    (string) file_get_contents(
                        $file['tmp_name'],
                        false,
                        null,
                        0,
                        Policy::MAX_BYTES + 1,
                    ),
                    strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)),
                );
            }
            $id = $w::import(
                (string) ($_POST['key'] ?? ''),
                $data,
                $id,
                $revision,
                (string) ($_POST['choice'] ?? ''),
            );
            $page = 'home';
        } elseif ($op === 'edit' || $op === 'json') {
            $a::require($a::EDIT, UPDATE);
            if ($op === 'json') {
                $a::require($a::EXPORT);
                $a::require($a::IMPORT, UPDATE);
                $data = Policy::parse((string) ($_POST['document'] ?? ''), 'json');
            } else {
                $row = $s::catalog($id);
                $data = $s::decode($row['draft']);
                $key = Policy::key($_POST['key'] ?? '');
                if (!isset($data['rules'][$key]) || !is_array($_POST['rule'] ?? null)) {
                    throw new \DomainException('Règle inconnue.');
                }
                $rule = $_POST['rule'];
                foreach (array_keys((array) ($_POST['remove'] ?? [])) as $t) {
                    unset($rule['targets'][$t]);
                }
                $add = $_POST['add'] ?? '';
                if (in_array($add, ['sla-tto', 'sla-ttr', 'ola-tto', 'ola-ttr'], true)) {
                    $ref = $add;
                    for ($i = 2; isset($rule['targets'][$ref]); $i++) {
                        $ref = $add . '-' . $i;
                    }
                    [$kind, $metric] = explode('-', strtoupper($add));
                    $rule['targets'][$ref] = compact('kind', 'metric') + [
                        'unit' => 'hour',
                        'duration' => 1,
                        'calendar' => 'ticket',
                        'group' => '',
                    ];
                }
                $data['rules'][$key] = $rule;
            }
            $w::edit($id, $revision, $data);
            $page = $a::permitted($a::IMPORT) ? 'home' : 'rules';
            if (isset($key) && !empty($add)) {
                Html::redirect(
                    $url . '?' . http_build_query(['page' => 'rules', 'id' => $id, 'rule' => $key]),
                );
            }
        } elseif ($op === 'labels' && $page === 'deploy') {
            $w::renameLabels($id, $revision, (string) ($_POST['digest'] ?? ''), isset($_POST['ack']));
        } elseif ($op === 'publish') {
            $w::publish($id, $revision, (string) ($_POST['digest'] ?? ''), isset($_POST['ack']));
            $page = 'deploy';
        } elseif ($op === 'rollback' && isset($_POST['ack'])) {
            $w::rollback($id, $revision, (int) ($_POST['batch'] ?? 0));
            $page = 'deploy';
        } elseif ($op === 'settings') {
            $a::require($a::ADMIN, UPDATE);
            if (empty($_POST['complete'])) {
                throw new \DomainException(
                    'Formulaire incomplet. Vérifiez la limite de champs PHP.',
                );
            }
            $report::save($_POST);
            $page = 'settings';
        } else {
            throw new \DomainException('Opération ou confirmation manquante.');
        }
        Session::addMessageAfterRedirect(
            $op === 'settings' ? 'Paramètres de l’entité enregistrés.' : 'Modification enregistrée.',
        );
        Html::redirect($url . '?' . http_build_query(['page' => $page, 'id' => $id]));
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        throw new \DomainException('Méthode non prise en charge.');
    }
    if (isset($_GET['export'])) {
        throw new Denied('Utilisez le bouton d’export dans la bibliothèque.');
    }
    $catalogAccess =
        in_array($page, ['catalog', 'rules', 'deploy'], true) || $a::permitted($a::IMPORT);
    $catalogs = $catalogAccess
        ? $s::rows($s::CATALOG, $s::scope(), [
            'SELECT' => ['id', 'catalog_key', 'revision'],
            'ORDERBY' => 'catalog_key',
        ])
        : [];
    $view['catalogs'] = $catalogs;
    if ($page === 'catalog' || ($page === 'home' && !$catalogs)) {
        $view['socle'] = Library::entries('socle')['list'];
        $view['severity'] = Library::entries('severity')['rules'];
    }
    if (isset($_GET['example']) && $page === 'catalog') {
        $examples = [
            'csv' => 'support.csv',
            'matrix' => 'matrice.csv',
            'json' => 'groupes-glpi12.json',
        ];
        $name = $examples[$_GET['example']] ?? throw new \DomainException('Exemple inconnu.');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile(dirname(__DIR__) . '/examples/' . $name);
        exit();
    }
    if (in_array($page, ['catalog', 'rules', 'deploy', 'home'], true)) {
        $view['has_legacy'] =
            $page === 'catalog' && $DB->tableExists('glpi_plugin_slamanager_templates');
        if (!$id && $page !== 'catalog' && $catalogs) {
            $id = (int) $catalogs[0]['id'];
        }
        if ($id) {
            $row = $s::catalog($id);
            $draft = $s::decode($row['draft']);
            $view['row'] = $row;
            $view['published'] = !empty($s::decode($row['live'])['rules']);
            $view['rules'] = $draft['rules'];
            if ($page === 'rules') {
                $k = $_GET['rule'] ?? array_key_first($draft['rules']);
                $view['key'] = $k;
                $view['rule'] = $draft['rules'][$k] ?? null;
                if ($view['can_export'] && $view['can_edit'] && $view['can_import']) {
                    $view['document'] = json_encode(
                        $draft,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                    );
                    if (strlen($view['document']) > Policy::MAX_BYTES) {
                        $view['document'] = $s::json($draft);
                    }
                }
            }
            if ($page === 'deploy') {
                $view['history'] = $s::rows($s::BATCH, $s::scope() + ['catalogs_id' => $id], [
                    'SELECT' => ['id', 'revision', 'event', 'users_id', 'date_creation'],
                    'ORDERBY' => 'id DESC',
                    'LIMIT' => 100,
                ]);
                foreach ($view['history'] as $e) {
                    if (in_array($e['event'], ['publish', 'rollback'], true)) {
                        $view['rollback'] = $e['event'] === 'publish' ? $e['id'] : null;
                        break;
                    }
                }
                if (isset($_GET['labels'])) {
                    $view['labels'] = $w::previewLabels($id);
                } elseif (isset($_GET['simulate'])) {
                    $view['plan'] = $w::simulation($id);
                    if (isset($_GET['test_type'])) {
                        $input = [
                            'type' => (int) $_GET['test_type'],
                            'priority' => (int) ($_GET['test_priority'] ?? 0),
                            'status' => (int) ($_GET['test_status'] ?? 1),
                            'itilcategories_id' => empty($_GET['test_category'])
                                ? 0
                                : Native::resolve(
                                    ITILCategory::class,
                                    (string) $_GET['test_category'],
                                ),
                        ];
                        $view['sample'] = [];
                        foreach ($view['plan']['planned'] as $k => $r) {
                            if (
                                $r['event'] & (int) ($_GET['test_event'] ?? 1) &&
                                !array_diff_assoc($r['criteria'], $input)
                            ) {
                                $view['sample'][] = $r;
                            }
                        }
                    }
                }
            }
        }
    }
    if ($page === 'report') {
        $days = (int) ($_GET['days'] ?? 30);
        $groupName = trim((string) ($_GET['group'] ?? ''));
        $group = $groupName === '' ? 0 : Native::resolve(Group::class, $groupName);
        $segment = (string) ($_GET['segment'] ?? 'all');
        $pageNo = max(1, (int) ($_GET['n'] ?? 1));
        $view['channels'] = $s::rows(
            RequestType::getTable(),
            ['is_active' => 1],
            ['SELECT' => ['id', 'name'], 'ORDERBY' => 'name'],
        );
        $view['filters'] = [
            'page' => 'report',
            'channel' => (int) ($_GET['channel'] ?? 0),
            'target' => (string) ($_GET['target'] ?? ''),
            'days' => $days,
            'group' => $groupName,
            'catalog' => (int) ($_GET['catalog'] ?? 0),
            'segment' => $segment,
        ];
        $view['n'] = $pageNo;
        $view['report'] = $report::run(
            $days,
            $group,
            $view['filters']['catalog'],
            $segment,
            $pageNo,
            false,
            $view['filters']['target'],
            $view['filters']['channel'],
        );
    }
    if ($page === 'settings') {
        $prefs = $report::settings();
        $groupOptions = Native::supportGroups();
        $levels = [1 => [], 2 => [], 3 => []];
        $optionsByLevel = array_fill(1, 3, $groupOptions);
        $view['restricted_groups'] = false;
        foreach ($prefs['levels'] as $gid => $level) {
            if (!isset($groupOptions[$gid])) {
                $name = $report::groupName((int) $gid);
                if ($name === null) {
                    $view['restricted_groups'] = true;
                    continue;
                }
                // Keep a previously selected group removable if it leaves the assignable list.
                $optionsByLevel[$level][$gid] = sprintf('%s (#%d, hors sélection)', $name, $gid);
            }
            $levels[$level][] = (int) $gid;
        }
        $view['prefs'] = $prefs;
        $view['tiles'] = Measures::tiles(0);
        $view['group_options'] = $optionsByLevel;
        $view['levels'] = $levels;
        $view['settings_hash'] = $report::settingsHash($prefs);
    }
} catch (\Glpi\Exception\RedirectException $e) {
    throw $e;
} catch (Denied $e) {
    $view['error'] = $e->getMessage();
    http_response_code(403);
} catch (\DomainException $e) {
    $view['error'] = $e->getMessage();
    http_response_code(422);
} catch (\Throwable $e) {
    global $PHPLOGGER;
    $PHPLOGGER->error('SLA Manager : échec de la requête', ['exception' => $e]);
    $view['error'] = 'L’opération a échoué. Consultez le journal GLPI.';
    http_response_code(500);
}
Html::header('SLA/OLA Manager', $url, 'tools', Menu::class);
TemplateRenderer::getInstance()->display('@slamanager/app.html.twig', $view);
Html::footer();
