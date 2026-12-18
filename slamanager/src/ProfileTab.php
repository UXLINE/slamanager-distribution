<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Profile;
use ProfileRight;
use Session;

class ProfileTab extends CommonGLPI
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        return $item instanceof Profile &&
            Session::getCurrentInterface() === 'central' &&
            $item->can($item->getID(), READ)
            ? 'SLA/OLA Manager'
            : '';
    }

    private static function mayGrant(string $name, int $bit): bool
    {
        return Session::haveRight('config', UPDATE) || Session::haveRight($name, $bit);
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0,
    ): bool {
        if (
            !($item instanceof Profile) ||
            !$item->can($item->getID(), READ) ||
            Session::getCurrentInterface() !== 'central'
        ) {
            return false;
        }
        $id = (int) $item->getID();
        $rights = ProfileRight::getProfileRights($id, array_keys(Access::LABELS));
        $matrix = [];
        foreach (Access::LABELS as $name => $label) {
            $cells = [];
            foreach ($name === Access::EXPORT ? [READ] : [READ, UPDATE] as $bit) {
                $cells[] = [
                    'bit' => $bit,
                    'checked' => (bool) (($rights[$name] ?? 0) & $bit),
                    'editable' => self::mayGrant($name, $bit),
                ];
            }
            $matrix[] = compact('name', 'label', 'cells');
        }
        TemplateRenderer::getInstance()->display('@slamanager/profile.html.twig', [
            'id' => $id,
            'matrix' => $matrix,
            'editable' => $item->can($id, UPDATE),
            'token' => Access::token(),
            'csrf' => (int) GLPI_VERSION < 12 ? Session::getNewCSRFToken() : '',
            'url' => plugin_slamanager_web_dir() . '/front/profile.form.php',
        ]);
        return true;
    }

    public static function save(int $id, array $posted): void
    {
        if (
            Session::getCurrentInterface() !== 'central' ||
            !(new Profile())->can($id, UPDATE) ||
            $id <= 0
        ) {
            throw new \DomainException('Profil indisponible.');
        }
        $old = ProfileRight::getProfileRights($id, array_keys(Access::LABELS));
        $values = [];
        foreach (Access::LABELS as $name => $label) {
            $value = (int) ($old[$name] ?? 0);
            foreach ($name === Access::EXPORT ? [READ] : [READ, UPDATE] as $bit) {
                if (self::mayGrant($name, $bit)) {
                    $value = isset($posted[$name][$bit]) ? $value | $bit : $value & ~$bit;
                }
            }
            $values[$name] = $value;
        }
        ProfileRight::updateProfileRights($id, $values);
    }
}
