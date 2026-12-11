<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Support\Scanner;
use Tests\TestCase;

class UploadScanningSwitchTest extends TestCase
{
    public function test_scanning_is_on_by_default_and_fails_closed_without_a_scanner(): void
    {
        config(['credentials.scanner_binary' => null]);

        $this->assertTrue(config('credentials.scanning'));
        $this->assertSame('scanner_unavailable', Scanner::scan(__FILE__));
    }

    public function test_uploads_pass_only_when_scanning_is_explicitly_turned_off(): void
    {
        config(['credentials.scanning' => false, 'credentials.scanner_binary' => null]);

        $this->assertSame('clean', Scanner::scan(__FILE__));
    }
}
