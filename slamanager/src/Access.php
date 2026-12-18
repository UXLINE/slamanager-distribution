<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use Session;

final class Access
{
    public const BASE = 'plugin_slamanager';
    public const EDIT = 'plugin_slamanager_rules';
    public const IMPORT = 'plugin_slamanager_import';
    public const EXPORT = 'plugin_slamanager_export';
    public const DEPLOY = 'plugin_slamanager_deploy';
    public const ADMIN = 'plugin_slamanager_admin';
    public const LABELS = [
        self::BASE => 'Tableau de bord et pilotage',
        self::IMPORT => 'Référentiels et imports',
        self::EDIT => 'Brouillons et règles',
        self::EXPORT => 'Exporter les brouillons JSON',
        self::DEPLOY => 'Simulation, publication et historique',
        self::ADMIN => 'Paramètres des graphiques et du pilotage',
    ];

    public static function permitted(string $right, int $level = READ): bool
    {
        return Session::getLoginUserID() &&
            Session::getCurrentInterface() === 'central' &&
            Session::haveRight(self::BASE, READ) &&
            Session::haveRight($right, READ) &&
            Session::haveRight($right, $level);
    }

    public static function require(string $right, int $level = READ): void
    {
        if (!self::permitted($right, $level)) {
            throw new Denied('Droit insuffisant.');
        }
    }

    public static function entity(): int
    {
        $entity = $_SESSION['glpiactive_entity'] ?? null;
        if (
            $entity === null ||
            !ctype_digit((string) $entity) ||
            !Session::haveAccessToEntity((int) $entity)
        ) {
            throw new Denied('Sélectionnez une entité autorisée.');
        }
        return (int) $entity;
    }

    public static function token(): string
    {
        $key =
            Session::getLoginUserID() .
            '/' .
            ($_SESSION['glpiactiveprofile']['id'] ?? 0) .
            '/' .
            self::entity();
        return $_SESSION['slamanager_context'][$key] ??= bin2hex(random_bytes(32));
    }

    public static function post(): void
    {
        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
            !is_string($_POST['context'] ?? null) ||
            !hash_equals(self::token(), $_POST['context'])
        ) {
            throw new Denied('Le contexte a changé. Rechargez la page.');
        }
    }

    public static function native(string $class, int $id, int $right, array $input = []): void
    {
        $item = new $class();
        if (!$item->can($id, $right, $input)) {
            throw new Denied('Action non autorisée sur cet objet GLPI.');
        }
    }

    public static function publish(): void
    {
        self::require(self::DEPLOY, UPDATE);
        $rights = ['rule_ticket' => [READ, UPDATE], 'slm' => [READ, CREATE, UPDATE]];
        foreach ($rights as $name => $bits) {
            foreach ($bits as $bit) {
                if (!Session::haveRight($name, $bit)) {
                    throw new Denied(
                        'La publication requiert la lecture, la création et la modification des règles de tickets ' .
                            'et des niveaux de service.',
                    );
                }
            }
        }
    }
}
