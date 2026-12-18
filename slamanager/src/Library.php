<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

final class Library
{
    private const STOCK = [
        'c1' => ['Critique', 'sla-ttr', ['incident-p6']],
        'c2' => ['Critique', 'sla-ttr', ['incident-p5']],
        'c15' => ['Critique', 'sla-tto', ['incident-p6', 'incident-p5']],
        's4' => ['Standard', 'sla-ttr', ['incident-p4']],
        's8' => ['Standard', 'sla-ttr', ['incident-p3']],
        's30' => ['Standard', 'sla-tto', ['incident-p4']],
        's60' => ['Standard', 'sla-tto', ['incident-p3']],
        'b3' => ['Basse priorité', 'sla-ttr', ['incident-p2']],
        'b5' => ['Basse priorité', 'sla-ttr', ['incident-p1']],
        'dem' => ['Demande de service', 'sla-ttr', ['demande']],
        'susp' => ['Avec suspension', 'sla-ttr', ['attente']],
        'oc15' => ['Critique', 'ola-tto', ['incident-p6', 'incident-p5']],
        'os30' => ['Standard', 'ola-tto', ['incident-p4', 'incident-p3']],
        'n1' => ['Niveau 1', 'ola-ttr', ['incident-p3', 'incident-p2', 'demande']],
        'n2' => ['Niveau 2', 'ola-ttr', ['incident-p5', 'incident-p4']],
        'n3' => ['Niveau 3', 'ola-ttr', ['expertise-p6', 'expertise-p5', 'expertise-p4']],
    ];

    public static function entries(string $source): array
    {
        $path = match ($source) {
            'severity' => 'severity.json',
            'socle' => 'base-historique.json',
            default => throw new \DomainException('Bibliothèque inconnue.'),
        };
        $rules = Policy::parse(file_get_contents(dirname(__DIR__) . '/examples/' . $path), 'json')[
            'rules'
        ];
        $list = [];
        if ($source === 'severity') {
            foreach ($rules as $key => $r) {
                foreach ($r['targets'] as $t => $v) {
                    $list[$key . '-' . $t] = [$r['name'], $t, [$key], $v];
                }
            }
        } else {
            foreach (self::STOCK as $ref => [$label, $t, $keys]) {
                $list[$ref] = [$label, $t, $keys, $rules[$keys[0]]['targets'][$t]];
            }
        }
        return compact('list', 'rules');
    }

    // Stable identity used in the original publication keys, never shown on a ticket.
    public static function label(string $key, string $target): string
    {
        foreach (self::STOCK as $ref => [$label, $t, $keys]) {
            if ($target === $t && in_array($key, $keys, true)) {
                return $label . ' / ' . $ref;
            }
        }
        if (
            preg_match('/^[a-z0-9][a-z0-9_.-]*-s([1-4])$/D', $key, $matches) &&
            in_array($target, ['gti', 'gtr'], true)
        ) {
            return 'S' . $matches[1] . ' · ' . strtoupper($target);
        }
        return $key . ' / ' . $target;
    }

    public static function ticketName(string $key, string $target, string $rule, array $value): string
    {
        $subject = trim((string) preg_replace('/^\[(SLA|OLA)\]\s*/iu', '', $rule));
        foreach (self::STOCK as [$label, $metric, $keys]) {
            if ($target === $metric && in_array($key, $keys, true)) {
                $subject = $label;
                break;
            }
        }
        if (
            preg_match('/^[a-z0-9][a-z0-9_.-]*-s([1-4])$/D', $key, $match) &&
            in_array($target, ['gti', 'gtr'], true)
        ) {
            $subject = match ($match[1]) {
                '1' => 'S1 bloquant avec impact',
                '2' => 'S2 bloquant sans impact',
                '3' => 'S3 majeur',
                '4' => 'S4 mineur',
            };
        }
        $metric = $value['metric'] === 'TTO' ? 'Prise en charge' : 'Résolution';
        $unit = match ($value['unit']) {
            'minute' => 'min',
            'hour' => 'h',
            'day' => $value['duration'] === 1 ? 'jour' : 'jours',
            'month' => 'mois',
        };
        $prefix = $value['kind'] === 'OLA' ? 'OLA · ' : '';
        $duration = $value['duration'];
        $subject = $subject === '' ? '' : $subject . ' · ';
        return "$prefix$subject$metric sous $duration $unit";
    }

    public static function prepare(
        string $source,
        array $picked,
        string $calendar,
        array $groups,
    ): array {
        $shelf = self::entries($source);
        $rules = [];
        if (!$picked || count($picked) > count($shelf['list'])) {
            throw new \DomainException('Cochez au moins un objectif.');
        }
        foreach ($picked as $ref) {
            if (!is_string($ref) || !isset($shelf['list'][$ref])) {
                throw new \DomainException('Objectif inconnu.');
            }
            [, $t, $keys] = $shelf['list'][$ref];
            foreach ($keys as $k) {
                $r = $shelf['rules'][$k];
                $v = $r['targets'][$t];
                $v['calendar'] = trim($calendar) ?: 'ticket';
                $v['group'] =
                    $v['kind'] === 'OLA' && (int) GLPI_VERSION >= 12
                        ? trim($groups[$ref] ?? '')
                        : '';
                if (!isset($rules[$k])) {
                    $r['targets'] = [];
                    $r['enabled'] = 1;
                    $rules[$k] = $r;
                }
                $rules[$k]['targets'][$t] = $v;
            }
        }
        return Policy::normalize(['version' => 2, 'rules' => $rules]);
    }

    public static function matrix(array $data, array $input): array
    {
        if (empty($input['complete']) || !is_array($input['enabled'] ?? [])) {
            throw new \DomainException(
                'Sélectionnez au moins une règle et vérifiez le formulaire.',
            );
        }
        $calendar = trim($input['calendar'] ?? '');
        $group = trim($input['group'] ?? '');
        foreach ($data['rules'] as $k => &$r) {
            $r['enabled'] = (int) isset($input['enabled'][$k]);
            if ($r['enabled']) {
                foreach ($r['targets'] as &$v) {
                    if ($calendar !== '') {
                        $v['calendar'] = $calendar;
                    }
                    if ($group !== '' && $v['kind'] === 'OLA' && (int) GLPI_VERSION >= 12) {
                        $v['group'] = $group;
                    }
                }
            }
        }
        return Policy::normalize($data);
    }
}
