<?php

namespace App\Domain\Catalog\Support;

use App\Domain\Catalog\Exceptions\ProductRuleViolation;

/**
 * Product specification sections: cleaning staff input, and turning pasted
 * text (from a website table, Excel or a brochure) into sections.
 */
final class Specifications
{
    public const MAX_GROUPS = 20;

    public const MAX_ROWS = 60;

    public const NAME_MAX = 120;

    public const VALUE_MAX = 500;

    public const TITLE_MAX = 120;

    /**
     * Plain text only; empty rows and sections are dropped.
     *
     * @return list<array{title: string, rows: list<array{name: string, value: string}>}>
     *
     * @throws ProductRuleViolation
     */
    public static function clean(mixed $groups): array
    {
        $out = [];
        foreach (is_array($groups) ? array_values($groups) : [] as $group) {
            if (! is_array($group)) {
                continue;
            }
            $rows = [];
            foreach (is_array($group['rows'] ?? null) ? array_values($group['rows']) : [] as $row) {
                $name = self::text($row['name'] ?? '');
                $value = self::text($row['value'] ?? '');
                if ($name === '' && $value === '') {
                    continue;
                }
                if ($name === '' || $value === '') {
                    throw new ProductRuleViolation('Each specification row needs a name and a value.', 'specification_groups');
                }
                if (mb_strlen($name) > self::NAME_MAX || mb_strlen($value) > self::VALUE_MAX) {
                    throw new ProductRuleViolation('Keep specification names to '.self::NAME_MAX.' and values to '.self::VALUE_MAX.' characters.', 'specification_groups');
                }
                $rows[] = ['name' => $name, 'value' => $value];
            }
            if ($rows === []) {
                continue;
            }
            if (count($rows) > self::MAX_ROWS) {
                throw new ProductRuleViolation('Use up to '.self::MAX_ROWS.' rows in a section.', 'specification_groups');
            }
            $title = self::text($group['title'] ?? '');
            if (mb_strlen($title) > self::TITLE_MAX) {
                throw new ProductRuleViolation('Keep section titles to '.self::TITLE_MAX.' characters.', 'specification_groups');
            }
            $out[] = ['title' => $title, 'rows' => $rows];
        }
        if (count($out) > self::MAX_GROUPS) {
            throw new ProductRuleViolation('Use up to '.self::MAX_GROUPS.' specification sections.', 'specification_groups');
        }

        return $out;
    }

    /**
     * "Key: value", "Key<TAB>value" or "Key - value" lines become rows; a
     * short line on its own starts a new section (FlowTech paste importer).
     *
     * @return list<array{title: string, rows: list<array{name: string, value: string}>}>
     */
    public static function parse(string $text): array
    {
        $groups = [];
        $current = ['title' => '', 'rows' => []];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', str_replace("\t", ' | ', strip_tags($line))) ?? '');
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s*(?:\|\s*|:\s+|:$|\s[-–—]\s)\s*/u', $line, 2);
            if (is_array($parts) && count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
                $current['rows'][] = ['name' => mb_substr(trim($parts[0]), 0, self::NAME_MAX), 'value' => mb_substr(trim($parts[1], ' |'), 0, self::VALUE_MAX)];

                continue;
            }
            if (mb_strlen($line) <= 60) {
                if ($current['rows'] !== []) {
                    $groups[] = $current;
                }
                $current = ['title' => rtrim($line, ':'), 'rows' => []];
            }
        }
        if ($current['rows'] !== []) {
            $groups[] = $current;
        }

        return array_slice($groups, 0, self::MAX_GROUPS);
    }

    private static function text(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)) ?? '');
    }
}
