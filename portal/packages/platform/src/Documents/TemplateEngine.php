<?php

namespace HighEpsilon\Platform\Documents;

/**
 * Placeholder engine for reviewed formats. {{key}} inserts an escaped value; {{#group}}...{{/group}} repeats a section per row
 * of a "repeat" field, with {{sub}} and {{@number}} inside. No expressions, conditions or code: formats stay reviewable.
 */
final class TemplateEngine
{
    public const TYPES = ['text', 'textarea', 'date', 'number', 'select', 'repeat'];

    private const KEY = '[a-z][a-z0-9_]{0,59}';

    /** @return list<string> problems that block publication */
    public static function schemaProblems(string $body, array $fields): array
    {
        $problems = [];
        $byKey = [];
        foreach ($fields as $i => $field) {
            $key = $field['key'] ?? null;
            if (! is_string($key) || ! preg_match('/^'.self::KEY.'$/', $key)) {
                $problems[] = 'Field '.($i + 1).' has an invalid key.';

                continue;
            }
            if (isset($byKey[$key])) {
                $problems[] = "Duplicate field key: $key.";
            }
            if (! in_array($field['type'] ?? null, self::TYPES, true)) {
                $problems[] = "Field $key has an unsupported type.";
            }
            if (empty($field['label'])) {
                $problems[] = "Field $key needs a label.";
            }
            if (($field['type'] ?? null) === 'select' && empty($field['options'])) {
                $problems[] = "Selection field $key needs options.";
            }
            if (($field['type'] ?? null) === 'repeat') {
                foreach ($field['fields'] ?? [] as $sub) {
                    if (! preg_match('/^'.self::KEY.'$/', $sub['key'] ?? '') || ! in_array($sub['type'] ?? null, ['text', 'textarea', 'date', 'number', 'select'], true) || empty($sub['label'])) {
                        $problems[] = "Repeating field $key has an invalid sub-field.";
                    }
                }
                if (empty($field['fields'])) {
                    $problems[] = "Repeating field $key needs sub-fields.";
                }
            }
            $byKey[$key] = $field;
        }
        // Sections must map to repeat fields and their inner placeholders to sub-fields.
        $outside = preg_replace_callback('/\{\{#('.self::KEY.')\}\}(.*?)\{\{\/\1\}\}/s', function ($m) use ($byKey, &$problems) {
            $field = $byKey[$m[1]] ?? null;
            if (! $field || $field['type'] !== 'repeat') {
                $problems[] = "Section {$m[1]} is not a repeating field.";

                return '';
            }
            $subs = collect($field['fields'] ?? [])->pluck('key')->all();
            preg_match_all('/\{\{(@?'.self::KEY.')\}\}/', $m[2], $inner);
            foreach ($inner[1] as $name) {
                if ($name !== '@number' && ! in_array($name, $subs, true)) {
                    $problems[] = "Placeholder $name inside section {$m[1]} is not mapped.";
                }
            }

            return '';
        }, $body);
        if (preg_match('/\{\{[#\/]/', $outside)) {
            $problems[] = 'A repeating section is not closed correctly.';
        }
        preg_match_all('/\{\{\s*([^}]*)\s*\}\}/', $outside, $all);
        foreach ($all[1] as $name) {
            $name = trim($name);
            if (! isset($byKey[$name]) || $byKey[$name]['type'] === 'repeat') {
                $problems[] = "Placeholder {{{$name}}} is not mapped to a field.";
            }
        }

        return array_values(array_unique($problems));
    }

    /** @return array<string,string> field => message */
    public static function valueErrors(array $fields, array $values): array
    {
        $errors = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            if ($field['type'] === 'repeat') {
                $rows = array_values(array_filter($values[$key] ?? [], fn ($row) => is_array($row) && collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty()));
                if (count($rows) < (int) ($field['min'] ?? ($field['required'] ?? false ? 1 : 0))) {
                    $errors[$key] = "{$field['label']}: at least ".max(1, (int) ($field['min'] ?? 1)).' entr'.(((int) ($field['min'] ?? 1)) === 1 ? 'y is' : 'ies are').' required.';
                }
                foreach ($rows as $n => $row) {
                    foreach ($field['fields'] as $sub) {
                        if ($message = self::fieldError($sub, $row[$sub['key']] ?? null)) {
                            $errors[$key.'.'.$n.'.'.$sub['key']] = $field['label'].' #'.($n + 1).' — '.$message;
                        }
                    }
                }

                continue;
            }
            if ($message = self::fieldError($field, $values[$key] ?? null)) {
                $errors[$key] = $message;
            }
        }

        return $errors;
    }

    private static function fieldError(array $field, mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '') {
            return ! empty($field['required']) ? "{$field['label']} is required." : null;
        }

        return match ($field['type']) {
            'number' => is_numeric($value) && (float) $value >= 0 ? null : "{$field['label']} must be a non-negative number.",
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? null : "{$field['label']} must be a date.",
            'select' => in_array($value, $field['options'] ?? [], true) ? null : "{$field['label']} has an unsupported choice.",
            default => mb_strlen((string) $value) > 5000 ? "{$field['label']} is too long." : null,
        };
    }

    /** Only keeps values for known fields, normalised to strings. */
    public static function normalise(array $fields, array $values): array
    {
        $clean = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            if ($field['type'] === 'repeat') {
                $rows = [];
                foreach (array_values((array) ($values[$key] ?? [])) as $row) {
                    $item = [];
                    foreach ($field['fields'] as $sub) {
                        $item[$sub['key']] = trim((string) (is_array($row) ? ($row[$sub['key']] ?? '') : ''));
                    }
                    if (collect($item)->filter(fn ($v) => $v !== '')->isNotEmpty()) {
                        $rows[] = $item;
                    }
                }
                $clean[$key] = $rows;
            } else {
                $clean[$key] = trim((string) ($values[$key] ?? ''));
            }
        }

        return $clean;
    }

    /**
     * Everything that stops a final PDF: required or invalid details, and any placeholder in the printable text with no value
     * (an optional field still has to be filled when the text uses it).
     *
     * @return array<string,string> field key ("group.row.sub" inside a repeating group) => message
     */
    public static function finalProblems(string $body, array $fields, array $values): array
    {
        $problems = self::valueErrors($fields, $values);
        $gaps = [];
        self::render($body, $fields, $values, $gaps);
        $known = array_column($fields, 'key');
        foreach ($gaps as $key => $label) {
            $problems[$key] ??= in_array(explode('.', $key)[0], $known, true)
                ? "$label is empty, but the document text uses it."
                : 'The document text contains {{'.$key.'}}, which is not one of the fields. Remove it from the text.';
        }

        return $problems;
    }

    /**
     * Escaped substitution. Missing values are shown as visible markers so a preview never hides a gap.
     *
     * @param  array<string,string>  $gaps  filled with every placeholder that had no value: key => label
     */
    public static function render(string $body, array $fields, array $values, array &$gaps = []): string
    {
        $labels = collect($fields)->mapWithKeys(fn ($f) => [$f['key'] => $f])->all();
        $escape = fn ($v) => nl2br(htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
        $missing = function (string $key, string $shown, ?string $label = null) use (&$gaps) {
            $gaps[$key] ??= $label ?? $shown;

            return '<span class="missing">[missing: '.htmlspecialchars($shown, ENT_QUOTES, 'UTF-8').']</span>';
        };
        $body = preg_replace_callback('/\{\{#('.self::KEY.')\}\}(.*?)\{\{\/\1\}\}/s', function ($m) use ($values, $labels, $escape, $missing) {
            $group = $labels[$m[1]]['label'] ?? $m[1];
            $subs = collect($labels[$m[1]]['fields'] ?? [])->mapWithKeys(fn ($f) => [$f['key'] => $f['label']]);
            $rows = $values[$m[1]] ?? [];
            if (! $rows) {
                return $missing($m[1], $group);
            }

            return collect($rows)->values()->map(fn ($row, $i) => preg_replace_callback('/\{\{(@?'.self::KEY.')\}\}/', fn ($p) => $p[1] === '@number' ? (string) ($i + 1)
                : (($row[$p[1]] ?? '') !== '' ? $escape($row[$p[1]]) : $missing("$m[1].$i.$p[1]", $subs[$p[1]] ?? $p[1], $group.' #'.($i + 1).' — '.($subs[$p[1]] ?? $p[1]))), $m[2]))->implode('');
        }, $body);

        return preg_replace_callback('/\{\{\s*('.self::KEY.')\s*\}\}/', fn ($m) => ($values[$m[1]] ?? '') !== '' && ! is_array($values[$m[1]] ?? null)
            ? $escape($values[$m[1]]) : $missing($m[1], $labels[$m[1]]['label'] ?? $m[1]), $body);
    }

    public static function hasMissing(string $rendered): bool
    {
        return str_contains($rendered, 'class="missing"');
    }
}
