<?php

// SPDX-License-Identifier: GPL-3.0-or-later

namespace GlpiPlugin\Slamanager;

final class Policy
{
    public const MAX_BYTES = 524288;
    public const HEADERS = [
        'key',
        'name',
        'enabled',
        'order',
        'event',
        'type',
        'priority',
        'category',
        'target',
        'kind',
        'metric',
        'duration',
        'unit',
        'calendar',
        'group',
    ];

    private const MATRIX_HEADERS = [
        'key',
        'name',
        'enabled',
        'order',
        'event',
        'type',
        'priority',
        'status',
        'category',
        'calendar',
        'unit',
        'sla_tto',
        'sla_ttr',
        'ola_tto',
        'ola_ttr',
        'group',
    ];

    private static function matrixRow(array $r): array
    {
        $rule = array_intersect_key(
            $r,
            array_flip([
                'name',
                'enabled',
                'order',
                'event',
                'type',
                'priority',
                'status',
                'category',
            ]),
        );
        $rule['targets'] = [];
        foreach (['sla_tto', 'sla_ttr', 'ola_tto', 'ola_ttr'] as $field) {
            if ($r[$field] === '') {
                continue;
            }
            [$kind, $metric] = explode('_', strtoupper($field));
            $rule['targets'][$field] = [
                'kind' => $kind,
                'metric' => $metric,
                'duration' => $r[$field],
                'unit' => $r['unit'],
                'calendar' => $r['calendar'],
                'group' => $kind === 'OLA' ? $r['group'] : '',
            ];
        }
        return $rule;
    }

    private static function fields(array $row, array $keys): void
    {
        if (array_diff(array_keys($row), $keys)) {
            throw new \DomainException('Colonne ou propriété inconnue. Utilisez le modèle fourni.');
        }
    }

    private static function text(mixed $value, int $max = 200): string
    {
        if (
            !is_string($value) ||
            strlen($value) > $max ||
            preg_match('/[\x00-\x1f\x7f]/', $value) ||
            preg_match('/[\x{202a}-\x{202e}\x{2066}-\x{2069}]|<\s*[a-z!?\/]/iu', $value) !== 0
        ) {
            throw new \DomainException('Texte invalide ou trop long.');
        }
        return trim($value);
    }

    public static function key(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-z0-9][a-z0-9_.-]{0,62}$/D', $value)) {
            throw new \DomainException(
                'La clé doit contenir de 1 à 63 caractères minuscules, chiffres, points, tirets ou soulignés.',
            );
        }
        return $value;
    }

    private static function number(mixed $n, int $min, int $max): int
    {
        if (
            (!is_int($n) && !is_string($n)) ||
            !ctype_digit((string) $n) ||
            (int) $n < $min ||
            (int) $n > $max
        ) {
            throw new \DomainException("Entier attendu entre $min et $max.");
        }
        return (int) $n;
    }

    private static function choice(mixed $value, array $choices): string
    {
        if (!in_array($value, $choices, true)) {
            throw new \DomainException('Valeur attendue parmi ' . implode(', ', $choices) . '.');
        }
        return $value;
    }

    /**
     * PHP keeps only the last occurrence of a repeated JSON property.
     * Scan validated JSON strings, decoding escaped names before comparison.
     */
    private static function uniqueProperties(string $json): void
    {
        $objects = [];
        $length = strlen($json);
        for ($i = 0; $i < $length; ++$i) {
            if ($json[$i] === '{') {
                $objects[] = [];
                continue;
            }
            if ($json[$i] === '}') {
                array_pop($objects);
                continue;
            }
            if ($json[$i] !== '"') {
                continue;
            }
            $start = $i++;
            while ($i < $length && $json[$i] !== '"') {
                $i += $json[$i] === '\\' ? 2 : 1;
            }
            $next = $i + 1;
            $next += strspn($json, " \t\n\r", $next);
            if (($json[$next] ?? '') !== ':') {
                continue;
            }
            $key = json_decode(
                substr($json, $start, $i - $start + 1),
                true,
                2,
                JSON_THROW_ON_ERROR,
            );
            $depth = count($objects) - 1;
            if (isset($objects[$depth][$key])) {
                throw new \DomainException(
                    'Propriété JSON répétée. Corrigez le fichier avant de continuer.',
                );
            }
            $objects[$depth][$key] = true;
        }
    }

    public static function parse(string $bytes, string $format): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES || !preg_match('//u', $bytes)) {
            throw new \DomainException('Fichier UTF-8 requis, 512 Kio maximum.');
        }
        $bytes = preg_replace('/^\xEF\xBB\xBF/', '', $bytes);
        if ($format === 'csv') {
            return self::normalize(['version' => 2, 'rules' => self::csv($bytes)]);
        }
        if ($format !== 'json') {
            throw new \DomainException('Choisissez un fichier CSV ou JSON.');
        }
        try {
            $data = json_decode($bytes, true, 24, JSON_THROW_ON_ERROR);
            self::uniqueProperties($bytes);
        } catch (\JsonException $e) {
            throw new \DomainException('JSON illisible. Vérifiez les virgules et les guillemets.');
        }
        if (!is_array($data)) {
            throw new \DomainException('Un objet JSON est attendu.');
        }
        if (
            ($data['format_version'] ?? null) === '1.0' &&
            isset($data['templates']) &&
            is_array($data['templates'])
        ) {
            self::fields($data, ['format_version', 'templates']);
            return self::legacy($data['templates']);
        }
        return self::normalize($data);
    }

    private static function csv(string $bytes): array
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $bytes);
        rewind($stream);
        $rules = [];
        try {
            $headers = fgetcsv($stream, 0, ';', '"', '');
            if ($headers !== self::HEADERS && $headers !== self::MATRIX_HEADERS) {
                throw new \DomainException(
                    'En-têtes CSV incorrects. Séparateur attendu : point-virgule.',
                );
            }
            while (($line = fgetcsv($stream, 0, ';', '"', '')) !== false) {
                if ($line === [null]) {
                    continue;
                }
                if (count($line) !== count($headers)) {
                    throw new \DomainException('Nombre de colonnes CSV incorrect.');
                }
                $r = array_combine($headers, $line);
                $k = self::key($r['key']);
                if ($headers === self::MATRIX_HEADERS) {
                    if (isset($rules[$k])) {
                        throw new \DomainException("Clé répétée dans la matrice : $k.");
                    }
                    $rules[$k] = self::matrixRow($r);
                    continue;
                }
                $t = self::key($r['target']);
                $rule = array_intersect_key(
                    $r,
                    array_flip([
                        'name',
                        'enabled',
                        'order',
                        'event',
                        'type',
                        'priority',
                        'category',
                    ]),
                );
                if (isset($rules[$k]) && array_diff_assoc($rule, $rules[$k])) {
                    throw new \DomainException("Colonnes incompatibles pour la règle $k.");
                }
                $rules[$k] ??= $rule + ['targets' => []];
                if (isset($rules[$k]['targets'][$t])) {
                    throw new \DomainException("Objectif répété dans $k.");
                }
                $rules[$k]['targets'][$t] = array_intersect_key(
                    $r,
                    array_flip(['kind', 'metric', 'duration', 'unit', 'calendar', 'group']),
                );
            }
        } finally {
            fclose($stream);
        }
        return $rules;
    }

    private static function legacy(array $items): array
    {
        $rules = [];
        if (!$items || count($items) > 100) {
            throw new \DomainException('Entre 1 et 100 modèles historiques sont attendus.');
        }
        foreach ($items as $r) {
            if (!is_array($r) || !isset($r['name'])) {
                throw new \DomainException('Modèle historique illisible.');
            }
            foreach (['sla_type', 'target_type', 'duration_unit', 'calendar_mode'] as $field) {
                if (isset($r[$field]) && !is_string($r[$field])) {
                    throw new \DomainException('Format de modèle historique incorrect.');
                }
            }
            $name = self::text($r['name']);
            $k =
                'legacy-' .
                substr(
                    hash(
                        'sha256',
                        $name . '|' . ($r['sla_type'] ?? '') . '|' . ($r['target_type'] ?? ''),
                    ),
                    0,
                    20,
                );
            if (isset($rules[$k])) {
                throw new \DomainException('Deux objectifs historiques ont la même identité.');
            }
            $unit =
                ['minutes' => 'minute', 'hours' => 'hour', 'days' => 'day'][
                    $r['duration_unit'] ?? ''
                ] ?? '';
            $rules[$k] = [
                'name' => $name,
                'enabled' => 0,
                'order' => count($rules) + 1,
                'event' => 1,
                'type' => 0,
                'priority' => 0,
                'category' => '',
                'targets' => [
                    'objectif' => [
                        'kind' => $r['sla_type'] ?? '',
                        'metric' => match ($r['target_type'] ?? '') {
                            'reaction' => 'TTO',
                            'resolution' => 'TTR',
                            default => '',
                        },
                        'duration' => $r['duration_value'] ?? 0,
                        'unit' => $unit,
                        'calendar' => ($r['calendar_mode'] ?? '') === '24x7' ? '24x7' : '?',
                        'group' => '',
                    ],
                ],
            ];
        }
        return self::normalize(['version' => 2, 'rules' => $rules]);
    }

    public static function normalize(array $data): array
    {
        self::fields($data, ['version', 'rules']);
        if (
            ($data['version'] ?? null) !== 2 ||
            !is_array($data['rules'] ?? null) ||
            !$data['rules'] ||
            count($data['rules']) > 100
        ) {
            throw new \DomainException('Format version 2 attendu, avec 1 à 100 règles.');
        }
        $rules = [];
        foreach ($data['rules'] as $k => $r) {
            self::key((string) $k);
            if (!is_array($r)) {
                throw new \DomainException('Règle invalide.');
            }
            self::fields($r, [
                'name',
                'enabled',
                'order',
                'event',
                'type',
                'priority',
                'status',
                'category',
                'targets',
            ]);
            $name = self::text($r['name'] ?? '');
            if (
                $name === '' ||
                !is_array($r['targets'] ?? null) ||
                !$r['targets'] ||
                count($r['targets']) > 16
            ) {
                throw new \DomainException(
                    "Nom ou objectifs manquants pour $k (16 objectifs maximum).",
                );
            }
            $targets = [];
            foreach ($r['targets'] as $t => $v) {
                self::key((string) $t);
                if (!is_array($v)) {
                    throw new \DomainException('Objectif invalide.');
                }
                self::fields($v, ['kind', 'metric', 'duration', 'unit', 'calendar', 'group']);
                $targets[$t] = [
                    'kind' => self::choice($v['kind'] ?? '', ['SLA', 'OLA']),
                    'metric' => self::choice($v['metric'] ?? '', ['TTO', 'TTR']),
                    'duration' => self::number($v['duration'] ?? '', 1, 10000),
                    'unit' => self::choice($v['unit'] ?? '', ['minute', 'hour', 'day', 'month']),
                    'calendar' => self::text($v['calendar'] ?? '', 255),
                    'group' => self::text($v['group'] ?? '', 255),
                ];
            }
            ksort($targets);
            $rules[$k] = [
                'name' => $name,
                'enabled' => self::number($r['enabled'] ?? 1, 0, 1),
                'order' => self::number($r['order'] ?? 100, 1, 99999),
                'event' => self::number($r['event'] ?? 1, 1, 3),
                'type' => self::number($r['type'] ?? 0, 0, 2),
                'priority' => self::number($r['priority'] ?? 0, 0, 6),
                'status' => self::number($r['status'] ?? 0, 0, 6),
                'category' => self::text($r['category'] ?? '', 255),
                'targets' => $targets,
            ];
        }
        ksort($rules);
        $result = ['version' => 2, 'rules' => $rules];
        $serialized = json_encode(
            $result,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        if (strlen($serialized) > self::MAX_BYTES) {
            throw new \DomainException('Le brouillon normalisé dépasse 512 Kio. Scindez la base.');
        }
        return $result;
    }

    // Structural three-way merge. Missing keys represent deliberate additions or removals.
    public static function merge(
        mixed $base,
        mixed $local,
        mixed $incoming,
        string $choice = '',
        string $path = '',
    ): mixed {
        if ($local === $base || $incoming === $local) {
            return $incoming;
        }
        if ($incoming === $base) {
            return $local;
        }
        if (is_array($base) && is_array($local) && is_array($incoming)) {
            $result = [];
            $keys = array_unique(
                array_merge(array_keys($base), array_keys($local), array_keys($incoming)),
            );
            foreach ($keys as $key) {
                $next = self::merge(
                    $base[$key] ?? null,
                    $local[$key] ?? null,
                    $incoming[$key] ?? null,
                    $choice,
                    "$path/$key",
                );
                if ($next !== null) {
                    $result[$key] = $next;
                }
            }
            return $result;
        }
        return match ($choice) {
            'local' => $local,
            'incoming' => $incoming,
            default => throw new \DomainException(
                "Conflit sur $path. Choisissez la source à conserver pour les conflits puis réimportez.",
            ),
        };
    }

    public static function action(array $target, int $major): array
    {
        if ($target['kind'] === 'OLA' && $major >= 12) {
            if ($target['group'] === '') {
                throw new \DomainException('Chaque OLA de GLPI 12 nécessite un groupe support.');
            }
            return ['olas_id', 'append'];
        }
        if ($target['group'] !== '') {
            throw new \DomainException('Le groupe cible est réservé aux OLA de GLPI 12.');
        }
        return [strtolower($target['kind']) . 's_id_' . strtolower($target['metric']), 'assign'];
    }
}
