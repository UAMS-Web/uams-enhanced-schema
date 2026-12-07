<?php

/**
 * The control for the safe-mode render test: the same request in the default replace mode.
 */

declare(strict_types=1);

namespace UamsEnhancedSchema\Tests\Integration;

use UamsEnhancedSchema\Tests\Support\IntegrationTestCase;
use UamsEnhancedSchema\Tests\Support\RendersProviderPage;

/**
 * Runs in the default process, where UAMS_SCHEMA_MODE is left undefined and the plugin sets 'replace'.
 */
final class ProviderPageReplaceModeTest extends IntegrationTestCase
{
    use RendersProviderPage;

    public function test_the_process_runs_in_replace_mode(): void
    {
        $this->assertSame('replace', UAMS_SCHEMA_MODE);
    }

    public function test_a_provider_page_prints_the_physician_and_breadcrumb_blocks(): void
    {
        $types = $this->providerFooterTypes();

        $this->assertContains('Physician', $types);
        $this->assertContains('BreadcrumbList', $types);
    }
}
