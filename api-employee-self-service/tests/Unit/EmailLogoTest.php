<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The email templates (ess, approval_request) embed storage/logo/logo.png. Without the file every ESS email fails to build
 * ("Email not sent", 10-12-2026: the file was left out of the clean snapshot of this repo). Keep it committed.
 */
class EmailLogoTest extends TestCase
{
    public function test_the_logo_embedded_by_the_email_templates_is_in_the_repository(): void
    {
        $logo = dirname(__DIR__, 2).'/storage/logo/logo.png';
        $this->assertFileExists($logo);
        $this->assertSame("\x89PNG", substr((string) file_get_contents($logo), 0, 4));
    }
}
