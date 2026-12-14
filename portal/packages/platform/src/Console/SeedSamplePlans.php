<?php

namespace HighEpsilon\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The three subscription plans at the prices and seats the owner confirmed on 14 December 2026, for seeding local and test databases.
 * On a hosted site an Admin publishes plan versions under Plans. Safe to run again: existing plans with these names are left untouched.
 */
class SeedSamplePlans extends Command
{
    protected $signature = 'platform:sample-plans';

    protected $description = 'Seed the Solo, Chambers and Firm plans (local/testing only)';

    public const PLANS = [
        ['Solo', 'monthly', 99900, 1],
        ['Chambers', 'monthly', 249900, 3],
        ['Firm', 'yearly', 2499900, 10],
    ];

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Refused: plan seeding is for local or testing environments only; publish plans from Admin.');

            return self::FAILURE;
        }
        foreach (self::PLANS as [$name, $term, $price, $seats]) {
            DB::table('subscription_plans')->where('name', $name)->exists()
                || DB::table('subscription_plans')->insert(['name' => $name, 'term' => $term, 'price_minor' => $price, 'currency' => 'INR', 'lawyer_seats' => $seats,
                    'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->info('Plans ready.');

        return self::SUCCESS;
    }
}
