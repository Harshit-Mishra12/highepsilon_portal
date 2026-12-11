<?php

namespace HighEpsilon\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Three labelled SAMPLE subscription plans so Lawyers can see and try the plan flow. The owner has not supplied real prices, seats or
 * trial terms, so these are placeholders: names carry "(sample)", they are refused outside local/testing, and Admin can withdraw them
 * or publish real plan versions at any time. Safe to run again: existing sample plans are left untouched.
 */
class SeedSamplePlans extends Command
{
    protected $signature = 'platform:sample-plans';

    protected $description = 'Create three labelled sample subscription plans (local/testing only)';

    public const PLANS = [
        ['Solo (sample)', 'monthly', 99900, 1],
        ['Chambers (sample)', 'monthly', 249900, 3],
        ['Firm (sample)', 'yearly', 2499900, 10],
    ];

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Refused: sample plans are for local or testing environments only.');

            return self::FAILURE;
        }
        foreach (self::PLANS as [$name, $term, $price, $seats]) {
            DB::table('subscription_plans')->where('name', $name)->exists()
                || DB::table('subscription_plans')->insert(['name' => $name, 'term' => $term, 'price_minor' => $price, 'currency' => 'INR', 'lawyer_seats' => $seats,
                    'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->info('Sample plans ready.');

        return self::SUCCESS;
    }
}
