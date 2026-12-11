<?php

namespace HighEpsilon\Platform\Support;

use Illuminate\Support\Facades\DB;

/** TX-02: the published per-page rate for a chargeable category. Rates are Admin-versioned; nothing is charged where no rate has been published. */
final class Rates
{
    public static function current(string $category): ?object
    {
        return DB::table('category_rates')->where('category', $category)->where('effective_from', '<=', now(config('workspace.display_timezone'))->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
    }

    /** Quote = chargeable pages × published rate (tax is added by the payment order). */
    public static function quote(string $category, int $pages): ?array
    {
        $rate = self::current($category);

        return $rate ? ['category' => $category, 'pages' => $pages, 'rate_minor' => (int) $rate->rate_minor, 'base_minor' => $pages * (int) $rate->rate_minor, 'rate_id' => (int) $rate->id] : null;
    }
}
