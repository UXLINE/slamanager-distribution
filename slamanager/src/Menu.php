<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

use CommonGLPI;

class Menu extends CommonGLPI
{
    public static function canView(): bool
    {
        return Access::permitted(Access::BASE);
    }

    public static function getMenuName(): string
    {
        return 'SLA/OLA Manager';
    }

    public static function getTypeName($nb = 0): string
    {
        return self::getMenuName();
    }

    public static function getMenuContent(): array
    {
        return self::canView()
            ? [
                'title' => self::getMenuName(),
                'page' => '/plugins/slamanager/front/index.php',
                'icon' => 'ti ti-clock-check',
            ]
            : [];
    }
}
