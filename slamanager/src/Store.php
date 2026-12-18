<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use Session;

final class Store
{
    public const CATALOG = 'glpi_plugin_slamanager_catalogs';
    public const BATCH = 'glpi_plugin_slamanager_batches';
    public const PREF = 'glpi_plugin_slamanager_preferences';
    public const ACTOR = 'glpi_plugin_slamanager_actors';

    public static function rows(string $table, array $where, array $options = []): array
    {
        global $DB;
        return iterator_to_array(
            $DB->request(['FROM' => $table, 'WHERE' => $where] + $options),
            false,
        );
    }

    public static function scope(): array
    {
        return ['entities_id' => Access::entity()];
    }

    public static function catalog(int $id): array
    {
        $rows = self::rows(self::CATALOG, self::scope() + ['id' => $id]);
        return $rows[0] ??
            throw new \DomainException('Référentiel indisponible dans cette entité.');
    }

    public static function json(array $data): string
    {
        return json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    public static function decode(string $json): array
    {
        return json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    }

    public static function atomic(callable $work, bool $nativeWrite = false): mixed
    {
        global $DB;
        $lock = 'slam2.' . Access::entity();
        if (!$DB->getLock($lock)) {
            throw new \DomainException('Une autre opération est en cours. Réessayez.');
        }
        try {
            if ($nativeWrite) {
                // Applies only to the next transaction. Native GLPI edits use separate connections.
                $DB->doQuery('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            }
            $DB->beginTransaction();
            try {
                $result = $work();
                $DB->commit();
                return $result;
            } catch (\Throwable $e) {
                $DB->rollBack();
                throw $e;
            }
        } finally {
            $DB->releaseLock($lock);
        }
    }

    public static function log(array $row, string $event, array $snapshot = []): void
    {
        global $DB;
        $DB->insert(
            self::BATCH,
            self::scope() + [
                'catalogs_id' => $row['id'],
                'revision' => $row['revision'],
                'event' => $event,
                'users_id' => Session::getLoginUserID(),
                'snapshot' => self::json($snapshot),
            ],
        );
    }

    public static function checkRevision(array $row, int $revision): void
    {
        if ((int) $row['revision'] !== $revision) {
            throw new \DomainException('Le référentiel a changé. Rechargez le brouillon.');
        }
    }
}
