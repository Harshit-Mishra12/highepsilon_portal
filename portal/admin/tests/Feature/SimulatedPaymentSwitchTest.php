<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Payments\Payments;
use Tests\TestCase;

class SimulatedPaymentSwitchTest extends TestCase
{
    public function test_simulator_stays_off_in_production_unless_explicitly_allowed(): void
    {
        $this->app['env'] = 'production';
        config(['workspace.payments_driver' => 'simulated', 'workspace.allow_simulated_payments' => false]);
        $this->assertFalse(Payments::simulated());

        config(['workspace.allow_simulated_payments' => true]);
        $this->assertTrue(Payments::simulated());

        config(['workspace.payments_driver' => 'none']);
        $this->assertFalse(Payments::simulated());
    }
}
