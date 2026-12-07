<?php

/**
 * Renders a provider page with UAMS_SCHEMA_MODE set to 'safe' (UAMS-Web/uams-enhanced-schema#125).
 */

declare(strict_types=1);

namespace UamsEnhancedSchema\Tests\Integration\SafeMode;

use UamsEnhancedSchema\Tests\Support\IntegrationTestCase;
use UamsEnhancedSchema\Tests\Support\RendersProviderPage;

/**
 * Runs in its own process, from tests/Integration/phpunit.safe.xml, because the constant is defined once
 * per process and that file defines it before the plugin loads.
 */
final class ProviderPageSafeModeTest extends IntegrationTestCase
{
    use RendersProviderPage;

    public function test_the_process_runs_in_safe_mode(): void
    {
        $this->assertSame('safe', UAMS_SCHEMA_MODE);
    }

    public function test_a_provider_page_prints_the_breadcrumb_and_no_physician_block(): void
    {
        $types = $this->providerFooterTypes();

        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('Physician', $types);
    }
}
