<?php

namespace HighEpsilon\Platform\Api;

use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use JsonSerializable;

/**
 * Type-preserving JSON for page data. The backend exports the exact data a page view needs; the Website imports it back
 * into objects, arrays, collections and paginators so the same Blade views render without any database access.
 * Tags: o = object, a = associative array, c = collection, p = paginator, d = date. Lists stay JSON arrays.
 */
final class ViewData
{
    public static function export(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_scalar($value) => $value,
            $value instanceof LengthAwarePaginator => ['__t' => 'p', 'items' => self::export(collect($value->items())), 'total' => $value->total(),
                'per_page' => $value->perPage(), 'page' => $value->currentPage(), 'page_name' => $value->getPageName()],
            $value instanceof Collection => ['__t' => 'c', 'v' => self::export($value->all())],
            $value instanceof DateTimeInterface => ['__t' => 'd', 'v' => Carbon::instance($value)->toIso8601String()],
            $value instanceof Model => ['__t' => 'o', 'v' => self::map($value->attributesToArray())],
            $value instanceof \stdClass => ['__t' => 'o', 'v' => self::map((array) $value)],
            is_array($value) => array_is_list($value) ? array_map([self::class, 'export'], $value) : ['__t' => 'a', 'v' => self::map($value)],
            $value instanceof Arrayable => self::export($value->toArray()),
            $value instanceof JsonSerializable => self::export($value->jsonSerialize()),
            default => throw new \InvalidArgumentException('Page data of type '.get_debug_type($value).' cannot be exported.'),
        };
    }

    private static function map(array $values): array|\stdClass
    {
        $out = [];
        foreach ($values as $key => $item) {
            $out[$key] = self::export($item);
        }

        return $out ?: new \stdClass; // keep "{}" so an empty map does not become a list
    }

    /** @param string $path the page path used to build pagination links on the receiving side */
    public static function import(mixed $value, string $path = '/', array $query = []): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn ($item) => self::import($item, $path, $query), $value);
        }
        $inner = fn ($v) => collect((array) $v)->map(fn ($item) => self::import($item, $path, $query))->all();

        return match ($value['__t'] ?? null) {
            'o' => (object) $inner($value['v'] ?? []),
            'a' => $inner($value['v'] ?? []),
            'c' => collect(self::import($value['v'] ?? [], $path, $query)),
            'd' => Carbon::parse($value['v']),
            'p' => (new LengthAwarePaginator(self::import($value['items'], $path, $query), $value['total'], max(1, $value['per_page']), $value['page'],
                ['path' => $path, 'pageName' => $value['page_name'] ?? 'page', 'query' => collect($query)->except($value['page_name'] ?? 'page')->all()])),
            default => $inner($value),
        };
    }
}
