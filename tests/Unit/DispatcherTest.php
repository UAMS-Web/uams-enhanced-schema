<?php

/**
 * uams_enhanced_schema_write() picks the schema writer for the current singular
 * post type in replace mode, writes only the FAQPage block on condition and
 * treatment pages in any other mode, adds the breadcrumb on five types, and adds
 * the organization schema on the front page.
 */

declare(strict_types=1);

use function Brain\Monkey\Functions\expect as expectCall;
use function Brain\Monkey\Functions\when;

const UAMS_SCHEMA_WRITERS = [
    'uams_physician_schema',
    'uams_location_schema',
    'uams_condition_schema',
    'uams_treatment_schema',
    'uams_maybe_faq_schema',
    'uams_breadcrumb_schema',
    'uams_organization_schema',
];

/**
 * Run the dispatcher in a mode (null: through the wp_footer callback, in the constant's mode)
 * as the given singular post type (empty for none) and front-page flag.
 *
 * @param  list<string>  $expected  The writers that must run once; every other writer must not run.
 */
function dispatch_as(?string $mode, string $type, bool $frontPage, array $expected): void
{
    when('is_singular')->alias(
        static fn ($types): bool => $type !== '' && in_array($type, (array) $types, true)
    );
    when('is_front_page')->justReturn($frontPage);

    foreach (UAMS_SCHEMA_WRITERS as $writer) {
        if (in_array($writer, $expected, true)) {
            expectCall($writer)->once();
        } else {
            expectCall($writer)->never();
        }
    }

    if ($mode === null) {
        uams_enhanced_schema_output();
    } else {
        uams_enhanced_schema_write($mode);
    }
}

it('writes the matching schema and the breadcrumb for a post type in replace mode', function (string $type, string $writer): void {
    dispatch_as('replace', $type, false, [$writer, 'uams_breadcrumb_schema']);
})->with([
    'provider' => ['provider', 'uams_physician_schema'],
    'location' => ['location', 'uams_location_schema'],
    'condition' => ['condition', 'uams_condition_schema'],
    'treatment' => ['treatment', 'uams_treatment_schema'],
]);

it('writes only the breadcrumb on a provider or location page outside replace mode', function (string $mode, string $type): void {
    dispatch_as($mode, $type, false, ['uams_breadcrumb_schema']);
})->with(['safe', 'unknown' => ''])->with(['provider', 'location']);

it('writes only the FAQ and the breadcrumb on a condition or treatment page outside replace mode', function (string $mode, string $type): void {
    dispatch_as($mode, $type, false, ['uams_maybe_faq_schema', 'uams_breadcrumb_schema']);
})->with(['safe', 'unknown' => ''])->with(['condition', 'treatment']);

it('writes only the breadcrumb for an expertise page', function (string $mode): void {
    dispatch_as($mode, 'expertise', false, ['uams_breadcrumb_schema']);
})->with(['replace', 'safe']);

it('writes the organization schema on the front page only', function (string $mode): void {
    dispatch_as($mode, '', true, ['uams_organization_schema']);
})->with(['replace', 'safe']);

it('writes nothing on any other page', function (string $mode): void {
    dispatch_as($mode, '', false, []);
})->with(['replace', 'safe']);

it('writes in the mode the constant names from the wp_footer callback', function (): void {
    expect(UAMS_SCHEMA_MODE)->toBe('replace');

    dispatch_as(null, 'provider', false, ['uams_physician_schema', 'uams_breadcrumb_schema']);
});
