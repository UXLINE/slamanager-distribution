<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use OLA;

final class Workflow
{
    public static function export(int $id, int $rev): array
    {
        Access::require(Access::IMPORT);
        Access::require(Access::EXPORT);
        return Store::atomic(static function () use ($id, $rev) {
            $row = Store::catalog($id);
            Store::checkRevision($row, $rev);
            $key = Policy::key($row['catalog_key']);
            $draft = Policy::normalize(Store::decode($row['draft']));
            $document = Store::json($draft);
            Store::log($row, 'export');
            return [$key, $document];
        });
    }

    public static function import(string $key, array $data, int $id, int $rev, string $choice): int
    {
        Access::require(Access::IMPORT, UPDATE);
        if ($id) {
            Access::require(Access::EDIT, UPDATE);
        }
        $key = Policy::key($key);
        $data = Policy::normalize($data);
        return Store::atomic(static function () use ($key, $data, $id, $rev, $choice) {
            global $DB;
            $s = Store::class;
            $scope = $s::scope();
            if (!$id) {
                if ($s::rows($s::CATALOG, $scope + ['catalog_key' => $key])) {
                    throw new \DomainException(
                        'Cette clé existe. Ouvrez le référentiel pour réimporter une révision.',
                    );
                }
                $json = $s::json($data);
                $DB->insert(
                    $s::CATALOG,
                    $scope + [
                        'catalog_key' => $key,
                        'source' => $json,
                        'draft' => $json,
                        'live' => '[]',
                    ],
                );
                $id = (int) $DB->insertId();
            } else {
                $row = $s::catalog($id);
                $s::checkRevision($row, $rev);
                if ($row['catalog_key'] !== $key) {
                    throw new \DomainException('La clé du référentiel doit rester identique.');
                }
                $merged = Policy::merge(
                    $s::decode($row['source']),
                    $s::decode($row['draft']),
                    $data,
                    $choice,
                );
                $DB->update(
                    $s::CATALOG,
                    [
                        'source' => $s::json($data),
                        'draft' => $s::json(Policy::normalize($merged)),
                        'revision' => $rev + 1,
                    ],
                    $scope + ['id' => $id],
                );
            }
            $s::log($s::catalog($id), 'import');
            return $id;
        });
    }

    public static function edit(int $id, int $rev, array $data): void
    {
        Access::require(Access::EDIT, UPDATE);
        $data = Policy::normalize($data);
        Store::atomic(static function () use ($id, $rev, $data) {
            global $DB;
            $s = Store::class;
            $row = $s::catalog($id);
            $s::checkRevision($row, $rev);
            $DB->update(
                $s::CATALOG,
                ['draft' => $s::json($data), 'revision' => $rev + 1],
                $s::scope() + ['id' => $id],
            );
            $s::log($s::catalog($id), 'edit');
        });
    }

    public static function simulation(int $id): array
    {
        Access::require(Access::DEPLOY);
        $plan = Native::plan(Store::catalog($id));
        $_SESSION['slamanager_review'][Access::token()][$id] = $plan['digest'];
        return $plan;
    }

    public static function publish(int $id, int $rev, string $digest, bool $ack): void
    {
        Access::publish();
        $context = Access::token();
        if (
            !hash_equals($_SESSION['slamanager_review'][$context][$id] ?? 'missing', $digest) ||
            !$ack
        ) {
            throw new \DomainException('Relisez et confirmez la simulation.');
        }
        Store::atomic(static function () use ($id, $rev, $digest) {
            global $DB;
            $s = Store::class;
            $row = $s::catalog($id);
            $s::checkRevision($row, $rev);
            $before = $s::decode($row['live']);
            Native::lockOwned($before);
            $plan = Native::plan($row);
            if (!hash_equals($plan['digest'], $digest) || !$plan['changed']) {
                throw new \DomainException('Simulation périmée ou déjà publiée.');
            }
            $after = Native::materialize($row, $plan['planned'], $before);
            Native::switchRules($before, false);
            Native::switchRules($after, true);
            $DB->update(
                $s::CATALOG,
                ['live' => $s::json($after), 'revision' => $rev + 1],
                $s::scope() + ['id' => $id],
            );
            $s::log($row, 'publish', ['before' => $before, 'after' => $after]);
        }, true);
        unset($_SESSION['slamanager_review'][$context][$id]);
    }

    public static function previewLabels(int $id): array
    {
        Access::publish();
        $row = Store::catalog($id);
        $changes = Native::labelChanges(Store::decode($row['live']));
        $digest = hash('sha256', Store::json([$id, $row['revision'], $changes, Access::token()]));
        return compact('changes', 'digest');
    }

    public static function renameLabels(int $id, int $rev, string $digest, bool $confirmed): void
    {
        Access::publish();
        if (!$confirmed) {
            throw new \DomainException('Confirmez les nouveaux intitulés.');
        }
        Store::atomic(static function () use ($id, $rev, $digest) {
            global $DB;
            $row = Store::catalog($id);
            Store::checkRevision($row, $rev);
            $live = Store::decode($row['live']);
            Native::lockOwned($live);
            $proposal = self::previewLabels($id);
            if (!$proposal['changes'] || !hash_equals($proposal['digest'], $digest)) {
                throw new \DomainException('Aperçu périmé. Vérifiez à nouveau les intitulés.');
            }
            $changes = Native::rename($proposal['changes']);
            $after = Native::updateLabelHashes($live, $changes);
            Native::verify($after, true);
            if (
                !$DB->update(
                    Store::CATALOG,
                    ['live' => Store::json($after), 'revision' => $rev + 1],
                    Store::scope() + ['id' => $id, 'revision' => $rev],
                )
            ) {
                throw new \DomainException('Impossible d’enregistrer la révision.');
            }
            Store::log($row, 'labels', $changes);
        }, true);
    }

    public static function rollback(int $id, int $rev, int $batch): void
    {
        Access::publish();
        Store::atomic(static function () use ($id, $rev, $batch) {
            global $DB;
            $s = Store::class;
            $row = $s::catalog($id);
            $s::checkRevision($row, $rev);
            $events = $s::rows(
                $s::BATCH,
                $s::scope() + ['catalogs_id' => $id, 'event' => ['publish', 'rollback']],
                ['ORDERBY' => 'id DESC', 'LIMIT' => 1],
            );
            if (
                !$events ||
                (int) $events[0]['id'] !== $batch ||
                $events[0]['event'] !== 'publish'
            ) {
                throw new \DomainException('Seule la dernière publication active est réversible.');
            }
            $snap = $s::decode($events[0]['snapshot']);
            // Replay only audited label changes on objects shared by both revisions.
            $history = $s::rows(
                $s::BATCH,
                $s::scope() + ['catalogs_id' => $id, 'event' => 'labels', 'id' => ['>', $batch]],
                ['ORDERBY' => 'id'],
            );
            foreach ($history as $event) {
                $changes = $s::decode($event['snapshot']);
                foreach (['before', 'after'] as $side) {
                    $snap[$side] = Native::updateLabelHashes($snap[$side], $changes);
                }
            }
            if ($snap['after'] !== $s::decode($row['live'])) {
                throw new \DomainException('État publié incohérent.');
            }
            if (
                isset($snap['before']['major']) &&
                $snap['before']['major'] !== (int) GLPI_VERSION &&
                in_array(OLA::class, array_column($snap['before']['objects'], 'class'), true)
            ) {
                throw new \DomainException(
                    'La publication précédente utilise les OLA d’une autre version majeure. ' .
                        'Publiez une variante compatible.',
                );
            }
            Native::lockOwned($snap['before'], $snap['after']);
            Native::verify($snap['after'], true);
            Native::verify($snap['before'], false);
            Native::switchRules($snap['after'], false);
            Native::switchRules($snap['before'], true);
            $DB->update(
                $s::CATALOG,
                ['live' => $s::json($snap['before']), 'revision' => $rev + 1],
                $s::scope() + ['id' => $id],
            );
            $s::log($row, 'rollback', ['batch' => $batch]);
        }, true);
    }
}
