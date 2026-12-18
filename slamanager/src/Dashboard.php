<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

final class Dashboard
{
    private const CARDS = [
        'resolution_rate' => 'sla',
        'autonomy_rate' => 'n1',
        'escalation_rate' => 'up',
        'wrong_escalation_rate' => 'wrong',
        'first_contact_resolution' => 'first',
        'return_rate' => 'back',
    ];

    public static function cards($cards = []): array
    {
        $cards = is_array($cards) ? $cards : [];
        if (!Menu::canView()) {
            return $cards;
        }
        foreach (self::CARDS as $name => $k) {
            $cards['plugin_slamanager_' . $name] = [
                'widgettype' => ['bigNumber'],
                'label' => Report::KPI[$k],
                'provider' => self::class . '::number',
                'args' => ['key' => $k],
                'cache' => false,
                'icon' => 'ti ti-clock',
            ];
        }
        $widgets = [
            'all_kpis' => 'multipleNumber',
            'evolution' => 'lines',
            'evolution_areas' => 'areas',
        ];
        foreach ($widgets as $name => $widget) {
            $cards['plugin_slamanager_' . $name] = [
                'widgettype' => [$widget],
                'cache' => false,
                'label' =>
                    $name === 'all_kpis'
                        ? 'SLA/OLA Manager : indicateurs'
                        : 'SLA/OLA Manager : évolution sur six mois',
                'provider' => self::class . ($name === 'all_kpis' ? '::all' : '::trend'),
                'icon' => 'ti ti-chart-line',
            ];
        }
        return $cards;
    }

    private static function results(bool $months = false): array
    {
        Access::require(Access::BASE);
        static $cache = [];
        $key = Access::token() . (int) $months;
        return $cache[$key] ??= Report::run(30, 0, 0, 'all', 1, $months);
    }

    public static function number(string $key, array $params = []): array
    {
        [$value, $total] = self::results()['kpis'][$key];
        return [
            'number' => $total ? round(($value * 100) / $total, 1) . '%' : 'N/D',
            'url' =>
                plugin_slamanager_web_dir() .
                '/front/index.php?page=report&segment=' .
                ($key === 'sla' ? 'ok' : $key),
            'label' => Report::KPI[$key],
            'icon' => 'ti ti-clock',
        ];
    }

    public static function all(array $params = []): array
    {
        return [
            'data' => array_map([self::class, 'number'], array_values(self::CARDS)),
            'label' => 'Engagements de service',
        ];
    }

    public static function trend(array $params = []): array
    {
        $months = self::results(true)['months'];
        $series = [];
        foreach (Report::KPI as $key => $label) {
            $values = [];
            foreach ($months as $kpis) {
                [$n, $d] = $kpis[$key];
                $values[] = $d ? round(($n * 100) / $d, 1) : null;
            }
            $series[] = ['name' => $label, 'data' => $values];
        }
        return [
            'data' => ['labels' => array_keys($months), 'series' => $series],
            'multiple' => true,
            'label' => 'Taux mensuels (%)',
            'legend' => true,
            'show_points' => true,
        ];
    }
}
