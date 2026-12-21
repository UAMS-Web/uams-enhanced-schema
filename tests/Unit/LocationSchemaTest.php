<?php

/**
 * uams_location_schema() reads a location's ACF fields (or its parent's), its
 * hours group, related conditions and treatments, providers and closing status,
 * and writes the MedicalClinic JSON-LD. Each test pins what the writer does today.
 */

declare(strict_types=1);

use UamsEnhancedSchema\Tests\Support\FakeWpQuery;

use function Brain\Monkey\Functions\when;

if (! class_exists('WP_Query', false)) {
    class_alias(FakeWpQuery::class, 'WP_Query');
}

/**
 * Run uams_location_schema() against a fake WordPress and return the decoded schema.
 *
 * Options: `fields` (ACF values by post id then field name), `terms` (by taxonomy then
 * term id; `error` stands for a WP_Error), `parent` (what get_post() finds for the parent),
 * `thumbs` (post id to attachment id), `attachments` (attachment id to URL), `queries`
 * (post titles a conditions or treatments query finds, by post type), `status` and
 * `titles` (by post id), `page_title`.
 *
 * @param  array{fields?: array<int, array<array-key, mixed>>, terms?: array<string, array<int, mixed>>, parent?: mixed, thumbs?: array<int, int>, attachments?: array<int, string>, queries?: array<string, list<string>>, status?: array<int, string>, titles?: array<int, string>, page_title?: string, hidden?: list<int>}  $o
 * @return array<array-key, mixed>
 */
function location_schema_for(array $o = []): array
{
    $fields = $o['fields'] ?? [];
    $terms = $o['terms'] ?? [];
    $status = $o['status'] ?? [];
    $titles = $o['titles'] ?? [];
    $thumbs = $o['thumbs'] ?? [];
    $attachments = $o['attachments'] ?? [];

    FakeWpQuery::reset();
    FakeWpQuery::$titles = $o['queries'] ?? [];

    when('wp_json_encode')->alias('json_encode');
    when('uamswp_fad_location_hides_address')->alias(static fn (int $id): bool => in_array($id, $o['hidden'] ?? [], true));
    when('wp_strip_all_tags')->alias('strip_tags');
    when('wp_reset_postdata')->alias(static function (): void {
        FakeWpQuery::$resets++;
    });
    when('get_the_ID')->justReturn(10);
    when('get_post_field')->alias(static fn (string $field, object $post) => $post->$field);
    when('get_post')->justReturn($o['parent'] ?? false);
    when('get_permalink')->alias(static fn (int $id): string => "https://uamshealth.com/p/$id/");
    when('get_the_title')->alias(static fn (?int $id = null): string => $id === null ? ($o['page_title'] ?? 'Clinic') : ($titles[$id] ?? "Title $id"));
    when('get_stylesheet_directory_uri')->justReturn('https://uamshealth.com/theme');
    when('is_wp_error')->alias(static fn ($thing): bool => $thing === 'error');
    when('get_term')->alias(static fn (int $id, string $taxonomy) => $terms[$taxonomy][$id] ?? false);
    when('get_post_status')->alias(static fn (int $id) => $status[$id] ?? false);
    when('get_post_thumbnail_id')->alias(static fn (int $id) => $thumbs[$id] ?? 0);
    when('wp_get_attachment_image_url')->alias(static fn (int $id, ?string $size = null) => $size === 'large' ? ($attachments[$id] ?? false) : false);
    when('get_field')->alias(static function (string $name, int $id) use ($fields) {
        $set = $fields[$id] ?? [];

        return array_key_exists($name, $set) ? $set[$name] : false;
    });

    ob_start();
    uams_location_schema();
    $out = (string) ob_get_clean();

    $schema = decode_jsonld($out);

    expect(schema_at($schema, '@context'))->toBe('https://schema.org')
        ->and(schema_at($schema, '@type'))->toBe('MedicalClinic');

    return $schema;
}

/**
 * The fields of location 10 with an hours group set.
 *
 * @param  array<array-key, mixed>  $group
 * @return array{fields: array<int, array<array-key, mixed>>}
 */
function location_with_hours(array $group): array
{
    return ['fields' => [10 => ['location_hours_group' => $group]]];
}

const LOCATION_ALL_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

it('writes the fixed properties for a location with nothing filled in', function (): void {
    $schema = location_schema_for(['page_title' => 'Main Clinic']);

    expect($schema)->toBe([
        '@context' => 'https://schema.org',
        '@type' => 'MedicalClinic',
        'name' => 'Main Clinic',
        'url' => 'https://uamshealth.com/p/10/',
        'logo' => 'https://uamshealth.com/theme/assets/svg/uams-logo_health_horizontal_dark_386x50.png',
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => '',
            'addressLocality' => '',
            'addressRegion' => '',
            'postalCode' => '',
            'addressCountry' => 'US',
        ],
        'isPartOf' => ['@type' => 'MedicalOrganization', 'name' => 'UAMS Health', 'url' => 'https://uamshealth.com'],
    ]);
});

it('writes the address, with the second line from address_2 when there is no building or suite', function (): void {
    $schema = location_schema_for(['fields' => [10 => [
        'location_address_1' => '4301 W Markham',
        'location_address_2' => 'Room 4',
        'location_city' => 'Little Rock',
        'location_state' => 'AR',
        'location_zip' => '72205',
    ]]]);

    expect(schema_at($schema, 'address'))->toBe([
        '@type' => 'PostalAddress',
        'streetAddress' => '4301 W Markham Room 4',
        'addressLocality' => 'Little Rock',
        'addressRegion' => 'AR',
        'postalCode' => '72205',
        'addressCountry' => 'US',
    ]);
});

it('prefers the building and suite over address_2', function (): void {
    $schema = location_schema_for([
        'fields' => [10 => [
            'location_address_1' => '4301 W Markham',
            'location_building' => 7,
            'location_suite' => 'Suite 200',
            'location_address_2' => 'Ignored',
        ]],
        'terms' => ['building' => [7 => (object) ['name' => 'Jones Building', 'slug' => 'jones']]],
    ]);

    expect(schema_at($schema, 'address.streetAddress'))->toBe('4301 W Markham Jones Building Suite 200');
});

it('ignores the placeholder building and a building term that does not resolve', function (mixed $term): void {
    $schema = location_schema_for([
        'fields' => [10 => ['location_address_1' => '1 Main', 'location_building' => 7, 'location_suite' => 'Suite 9']],
        'terms' => ['building' => [7 => $term]],
    ]);

    expect(schema_at($schema, 'address.streetAddress'))->toBe('1 Main Suite 9');
})->with([
    'placeholder' => [(object) ['name' => 'None', 'slug' => '_none']],
    'error' => ['error'],
    'missing' => [false],
]);

it('reads the address, map and phone source from the parent when a child location has a parent post', function (): void {
    $schema = location_schema_for([
        'fields' => [
            10 => ['location_parent' => true, 'location_parent_id' => 60, 'location_city' => 'Child City', 'location_phone' => '5015550100'],
            60 => ['location_city' => 'Parent City', 'location_map' => ['lat' => 1.5, 'lng' => 2.5]],
        ],
        'parent' => (object) ['ID' => 60],
    ]);

    expect(schema_at($schema, 'address.addressLocality'))->toBe('Parent City')
        ->and(schema_at($schema, 'geo.latitude'))->toBe(1.5)
        ->and(schema_at($schema, 'telephone'))->toBe('+1-501-555-0100');
});

it('keeps the own address unless the flag, the id and the parent post are all present', function (array $set, mixed $parent): void {
    $schema = location_schema_for([
        'fields' => [10 => $set + ['location_city' => 'Child City'], 60 => ['location_city' => 'Parent City']],
        'parent' => $parent,
    ]);

    expect(schema_at($schema, 'address.addressLocality'))->toBe('Child City');
})->with([
    'flag only' => [['location_parent' => true], (object) ['ID' => 60]],
    'id only' => [['location_parent_id' => 60], (object) ['ID' => 60]],
    'parent post missing' => [['location_parent' => true, 'location_parent_id' => 60], false],
]);

it('writes the geo coordinates only when both are present', function (mixed $map, bool $written): void {
    $schema = location_schema_for(['fields' => [10 => ['location_map' => $map]]]);

    if ($written) {
        expect(schema_at($schema, 'geo'))->toBe(['@type' => 'GeoCoordinates', 'latitude' => 34.7, 'longitude' => -92.3]);

        return;
    }

    expect($schema)->not->toHaveKey('geo');
})->with([
    'both' => [['lat' => 34.7, 'lng' => -92.3], true],
    'latitude only' => [['lat' => 34.7], false],
    'longitude only' => [['lng' => -92.3], false],
    'no map' => [false, false],
]);

it('writes the featured image of the address post', function (): void {
    $schema = location_schema_for([
        'thumbs' => [10 => 5],
        'attachments' => [5 => 'https://uamshealth.com/uploads/clinic.jpg'],
    ]);

    expect(schema_at($schema, 'image'))->toBe('https://uamshealth.com/uploads/clinic.jpg');
});

it('writes no image when the location has no featured image', function (): void {
    expect(location_schema_for())->not->toHaveKey('image');
});

it('takes the image from the parent unless the child overrides it with its own featured image', function (array $set, string $expected): void {
    $schema = location_schema_for([
        'fields' => [10 => ['location_parent' => true, 'location_parent_id' => 60] + $set],
        'parent' => (object) ['ID' => 60],
        'thumbs' => [10 => 5, 60 => 6],
        'attachments' => [5 => 'child.jpg', 6 => 'parent.jpg'],
    ]);

    expect(schema_at($schema, 'image'))->toBe($expected);
})->with([
    'both override flags' => [['location_image_override_parent' => true, 'location_image_override_parent_featured' => true], 'child.jpg'],
    'no override' => [[], 'parent.jpg'],
    'override without featured' => [['location_image_override_parent' => true], 'parent.jpg'],
    'featured without override' => [['location_image_override_parent_featured' => true], 'parent.jpg'],
]);

it('does not honor the image override on a location with no parent', function (): void {
    $schema = location_schema_for([
        'fields' => [10 => ['location_image_override_parent' => true, 'location_image_override_parent_featured' => true]],
        'thumbs' => [10 => 5],
        'attachments' => [5 => 'own.jpg'],
    ]);

    expect(schema_at($schema, 'image'))->toBe('own.jpg');
});

it('describes the location with the short description, stripped of tags', function (): void {
    $schema = location_schema_for(['fields' => [10 => [
        'location_short_desc' => '<p>Short <b>text</b></p>',
        'location_about' => 'Long',
    ]]]);

    expect(schema_at($schema, 'description'))->toBe('Short text');
});

it('falls back to the about text, cut to 250 characters', function (): void {
    $schema = location_schema_for(['fields' => [10 => ['location_about' => '<p>'.str_repeat('a', 300).'</p>']]]);

    expect(schema_at($schema, 'description'))->toBe(str_repeat('a', 247).'...');
});

it('keeps a short about text whole', function (): void {
    $schema = location_schema_for(['fields' => [10 => ['location_about' => '<i>Brief</i>']]]);

    expect(schema_at($schema, 'description'))->toBe('Brief');
});

it('formats the phone number', function (): void {
    $schema = location_schema_for(['fields' => [10 => ['location_phone' => '(501) 555-0100']]]);

    expect(schema_at($schema, 'telephone'))->toBe('+1-501-555-0100');
});

it('writes weekly opening hours, skipping closed days and incomplete rows', function (): void {
    $schema = location_schema_for(location_with_hours(['location_hours' => [
        ['day' => 'Monday', 'open' => '8:00 am', 'close' => '5:00 pm'],
        ['day' => 'Mon - Fri', 'open' => '9:30 am', 'close' => '4:15 pm'],
        ['day' => 'Saturday', 'open' => '1:00 pm', 'close' => '11:45 pm'],
        ['day' => 'Tuesday', 'open' => '8:00 am', 'close' => '5:00 pm', 'closed' => true],
        ['day' => 'Wednesday', 'open' => '8:00 am'],
        ['day' => 'Thursday', 'close' => '5:00 pm'],
        ['day' => 'Someday', 'open' => '8:00 am', 'close' => '5:00 pm'],
        ['open' => '8:00 am', 'close' => '5:00 pm'],
    ]]));

    expect(schema_at($schema, 'openingHours'))->toBe(['Mo 08:00-17:00', 'Mo-Fr 09:30-16:15', 'Sa 13:00-23:45']);
});

it('writes round-the-clock hours for a 24/7 location', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_24_7' => true,
        'location_hours' => [['day' => 'Monday', 'open' => '8:00 am', 'close' => '5:00 pm']],
    ]));

    expect(schema_at($schema, 'openingHours'))->toBe(['Mo-Su 00:00-23:59']);
});

it('writes no hours when they vary, even for a 24/7 or modified-hours location', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_hours_variable' => true,
        'location_24_7' => true,
        'location_modified_hours' => true,
        'location_modified_hours_group' => [['location_modified_hours_24_7' => true]],
    ]));

    expect($schema)->not->toHaveKeys(['openingHours', 'openingHoursSpecification']);
});

/**
 * The fields of location 10 with an hours group set and a closing date that has passed.
 *
 * @param  array<array-key, mixed>  $group
 * @return array{fields: array<int, array<array-key, mixed>>}
 */
function location_with_hours_and_closing(array $group): array
{
    return ['fields' => [10 => [
        'location_hours_group' => $group,
        'location_closing' => true,
        'location_closing_length' => 'temporary',
        'location_closing_date' => '2020-01-01',
    ]]];
}

const LOCATION_HOURS_PROPERTIES = ['openingHours', 'openingHoursSpecification', 'specialOpeningHoursSpecification'];

it('writes no opening-hours property for a location whose varying hours are on a calendar', function (mixed $answer): void {
    $schema = location_schema_for(location_with_hours_and_closing([
        'location_hours_variable' => true,
        'location_hours_variable_calendar' => $answer,
        'location_24_7' => true,
        'location_hours' => [['day' => 'Monday', 'open' => '8:00 am', 'close' => '5:00 pm']],
        'location_modified_hours' => true,
        'location_modified_hours_group' => [['location_modified_hours_24_7' => true]],
    ]));

    expect($schema)->not->toHaveKeys(LOCATION_HOURS_PROPERTIES);
})->with(['true' => [true], 'stored as 1' => ['1'], 'stored as the number 1' => [1]]);

it('keeps the temporarily closed entry when varying hours are not on a calendar', function (mixed $answer): void {
    $schema = location_schema_for(location_with_hours_and_closing([
        'location_hours_variable' => true,
        'location_hours_variable_calendar' => $answer,
    ]));

    expect(schema_at($schema, 'specialOpeningHoursSpecification'))->toHaveKey('description', 'Temporarily closed');
})->with(['no' => [false], 'stored as 0' => ['0'], 'not answered' => [null]]);

it('writes the hours rules when the hours do not vary, whatever a leftover calendar answer says', function (): void {
    $schema = location_schema_for(location_with_hours_and_closing([
        'location_hours_variable' => false,
        'location_hours_variable_calendar' => true,
        'location_hours' => [['day' => 'Monday', 'open' => '8:00 am', 'close' => '5:00 pm']],
    ]));

    expect(schema_at($schema, 'openingHours'))->toBe(['Mo 08:00-17:00'])
        ->and($schema)->toHaveKey('specialOpeningHoursSpecification');
});

it('writes no hours when the hours are not a list or there is no hours group', function (mixed $group): void {
    $schema = location_schema_for(['fields' => [10 => ['location_hours_group' => $group]]]);

    expect($schema)->not->toHaveKey('openingHours');
})->with([
    'not a list' => [['location_hours' => 'closed']],
    'empty group' => [[]],
    'no group' => [false],
]);

it('writes a 24/7 modified-hours specification with its dates', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_start_date' => '2030-12-24',
        'location_modified_hours_end' => true,
        'location_modified_hours_end_date' => '2030-12-26',
        'location_modified_hours_group' => [['location_modified_hours_24_7' => true]],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification'))->toBe([[
        '@type' => 'OpeningHoursSpecification',
        'dayOfWeek' => LOCATION_ALL_DAYS,
        'opens' => '00:00',
        'closes' => '23:59',
        'validFrom' => '2030-12-24',
        'validThrough' => '2030-12-26',
    ]]);
});

it('leaves the end date out unless the end is known and dated', function (array $set): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_group' => [['location_modified_hours_24_7' => true]],
    ] + $set));

    expect(schema_at($schema, 'openingHoursSpecification.0'))->not->toHaveKey('validThrough');
})->with([
    'end not known' => [['location_modified_hours_end_date' => '2030-12-26']],
    'no end date' => [['location_modified_hours_end' => true]],
]);

it('leaves the start date out when there is none', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_group' => [['location_modified_hours_24_7' => true]],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification.0'))->not->toHaveKey('validFrom');
});

it('writes a specification per modified-hours row', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_start_date' => '2030-07-01',
        'location_modified_hours_end' => true,
        'location_modified_hours_end_date' => '2030-07-05',
        'location_modified_hours_group' => [[
            'location_modified_hours_times' => [
                ['location_modified_hours_day' => 'Mon - Fri', 'location_modified_hours_open' => '9:00 am', 'location_modified_hours_close' => '3:00 pm'],
                ['location_modified_hours_day' => 'Saturday', 'location_modified_hours_closed' => true],
            ],
        ]],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification'))->toBe([
        [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            'opens' => '09:00',
            'closes' => '15:00',
            'validFrom' => '2030-07-01',
            'validThrough' => '2030-07-05',
        ],
        [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => 'Saturday',
            'opens' => '00:00',
            'closes' => '00:00',
            'validFrom' => '2030-07-01',
            'validThrough' => '2030-07-05',
        ],
    ]);
});

it('writes the modified hours of an afternoon opening in 24-hour time', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_group' => [[
            'location_modified_hours_times' => [
                ['location_modified_hours_day' => 'Sunday', 'location_modified_hours_open' => '1:00 pm', 'location_modified_hours_close' => '11:30 pm'],
            ],
        ]],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification.0'))->toMatchArray(['opens' => '13:00', 'closes' => '23:30']);
});

it('leaves the end date out of a modified-hours row unless the end is known and dated', function (array $set): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_group' => [[
            'location_modified_hours_times' => [['location_modified_hours_day' => 'Sunday', 'location_modified_hours_closed' => true]],
        ]],
    ] + $set));

    expect(schema_at($schema, 'openingHoursSpecification.0'))->not->toHaveKey('validThrough');
})->with([
    'end not known' => [['location_modified_hours_end_date' => '2030-12-26']],
    'no end date' => [['location_modified_hours_end' => true]],
]);

it('writes modified hours next to the weekly hours', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_hours' => [['day' => 'Monday', 'open' => '8:00 am', 'close' => '5:00 pm']],
        'location_modified_hours' => true,
        'location_modified_hours_group' => [['location_modified_hours_24_7' => true]],
    ]));

    expect(schema_at($schema, 'openingHours'))->toBe(['Mo 08:00-17:00'])
        ->and(schema_at($schema, 'openingHoursSpecification'))->toHaveCount(1);
});

it('writes no specification for modified hours that are off or malformed', function (array $group): void {
    $schema = location_schema_for(location_with_hours($group));

    expect($schema)->not->toHaveKey('openingHoursSpecification');
})->with([
    'flag off' => [['location_modified_hours_group' => [['location_modified_hours_24_7' => true]]]],
    'groups not a list' => [['location_modified_hours' => true, 'location_modified_hours_group' => 'x']],
    'times not a list' => [['location_modified_hours' => true, 'location_modified_hours_group' => [['location_modified_hours_times' => 'x']]]],
    'no groups' => [['location_modified_hours' => true]],
]);

it('lists published condition and treatment titles as specialties', function (): void {
    $schema = location_schema_for([
        'fields' => [10 => ['location_conditions_cpt' => [1, 2], 'location_treatments_cpt' => [3]]],
        'queries' => ['condition' => ['Asthma', 'Angina'], 'treatment' => ['Stent']],
    ]);

    expect(schema_at($schema, 'medicalSpecialty'))->toBe(['Asthma', 'Angina', 'Stent'])
        ->and(FakeWpQuery::$built)->toBe([
            ['post_type' => 'condition', 'post_status' => 'publish', 'posts_per_page' => -1, 'post__in' => [1, 2], 'orderby' => 'title', 'order' => 'ASC'],
            ['post_type' => 'treatment', 'post_status' => 'publish', 'posts_per_page' => -1, 'post__in' => [3], 'orderby' => 'title', 'order' => 'ASC'],
        ]);
});

it('de-duplicates and re-indexes specialty titles', function (): void {
    $schema = location_schema_for([
        'fields' => [10 => ['location_conditions_cpt' => [1], 'location_treatments_cpt' => [3]]],
        'queries' => ['condition' => ['Same', 'Same', 'Other'], 'treatment' => ['Other']],
    ]);

    expect(schema_at($schema, 'medicalSpecialty'))->toBe(['Same', 'Other']);
});

it('runs no query for a related-posts field that is not a list', function (): void {
    $schema = location_schema_for([
        'fields' => [10 => ['location_conditions_cpt' => '1', 'location_treatments_cpt' => '3']],
        'queries' => ['condition' => ['Asthma'], 'treatment' => ['Stent']],
    ]);

    expect($schema)->not->toHaveKey('medicalSpecialty')
        ->and(FakeWpQuery::$built)->toBe([]);
});

it('lists published providers with their degrees', function (): void {
    $schema = location_schema_for([
        'fields' => [
            10 => ['physician_locations' => [101, 102, 103]],
            101 => ['physician_degree' => [1, 2]],
            103 => ['physician_degree' => [9, 3]],
        ],
        'status' => [101 => 'publish', 102 => 'draft', 103 => 'publish'],
        'titles' => [101 => 'Ada Lovelace', 103 => 'Grace Hopper'],
        'terms' => ['degree' => [1 => (object) ['name' => 'MD'], 2 => (object) ['name' => 'PhD'], 3 => 'error']],
    ]);

    expect(schema_at($schema, 'availableService'))->toBe([
        ['@type' => 'Physician', 'name' => 'Ada Lovelace, MD, PhD', 'url' => 'https://uamshealth.com/p/101/'],
        ['@type' => 'Physician', 'name' => 'Grace Hopper', 'url' => 'https://uamshealth.com/p/103/'],
    ]);
});

it('ignores a provider degree field that is not a list', function (): void {
    $schema = location_schema_for([
        'fields' => [10 => ['physician_locations' => [101]], 101 => ['physician_degree' => '1']],
        'status' => [101 => 'publish'],
        'titles' => [101 => 'Ada Lovelace'],
        'terms' => ['degree' => [1 => (object) ['name' => 'MD']]],
    ]);

    expect(schema_at($schema, 'availableService.0.name'))->toBe('Ada Lovelace');
});

it('lists at most the first 50 providers', function (): void {
    $ids = range(101, 160);

    $schema = location_schema_for([
        'fields' => [10 => ['physician_locations' => $ids]],
        'status' => array_fill_keys($ids, 'publish'),
    ]);

    expect(schema_at($schema, 'availableService'))->toHaveCount(50)
        ->and(schema_at($schema, 'availableService.49.url'))->toBe('https://uamshealth.com/p/150/');
});

it('writes no providers when none are published or the field is not a list', function (mixed $ids): void {
    $schema = location_schema_for(['fields' => [10 => ['physician_locations' => $ids]], 'status' => [101 => 'draft']]);

    expect($schema)->not->toHaveKey('availableService');
})->with(['unpublished' => [[101]], 'not a list' => ['101']]);

it('marks a location temporarily closed once the closing date has passed', function (): void {
    $schema = location_schema_for(['fields' => [10 => [
        'location_closing' => true,
        'location_closing_length' => 'temporary',
        'location_closing_date' => '2020-01-01',
    ]]]);

    expect(schema_at($schema, 'specialOpeningHoursSpecification'))->toBe([
        '@type' => 'OpeningHoursSpecification',
        'dayOfWeek' => LOCATION_ALL_DAYS,
        'opens' => '00:00',
        'closes' => '00:00',
        'description' => 'Temporarily closed',
    ]);
});

it('does not mark a location closed for a permanent closing, a future date, no date, or closing off', function (array $set): void {
    $schema = location_schema_for(['fields' => [10 => $set]]);

    expect($schema)->not->toHaveKey('specialOpeningHoursSpecification');
})->with([
    'permanent' => [['location_closing' => true, 'location_closing_length' => 'permanent', 'location_closing_date' => '2020-01-01']],
    'future date' => [['location_closing' => true, 'location_closing_length' => 'temporary', 'location_closing_date' => '2999-01-01']],
    'no date' => [['location_closing' => true, 'location_closing_length' => 'temporary']],
    'closing off' => [['location_closing' => false, 'location_closing_length' => 'temporary', 'location_closing_date' => '2020-01-01']],
]);

it('keeps reading the weekly hours after a closed row', function (): void {
    $schema = location_schema_for(location_with_hours(['location_hours' => [
        ['day' => 'Monday', 'open' => '8:00 am', 'close' => '5:00 pm', 'closed' => true],
        ['day' => 'Friday', 'open' => '8:00 am', 'close' => '5:00 pm'],
    ]]));

    expect(schema_at($schema, 'openingHours'))->toBe(['Fr 08:00-17:00']);
});

it('writes an empty day for a modified-hours row with no day', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_group' => [[
            'location_modified_hours_times' => [['location_modified_hours_closed' => true]],
        ]],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification.0.dayOfWeek'))->toBe('');
});

it('resets the post data after each related-posts query', function (): void {
    location_schema_for(['fields' => [10 => ['location_conditions_cpt' => [1]]]]);
    $afterOne = FakeWpQuery::$resets;

    location_schema_for(['fields' => [10 => ['location_conditions_cpt' => [1], 'location_treatments_cpt' => [3]]]]);

    expect($afterOne)->toBe(1)
        ->and(FakeWpQuery::$resets)->toBe(2);
});

it('skips a weekly row whose open or close text is not a time', function (string $open, string $close): void {
    $schema = location_schema_for(location_with_hours(['location_hours' => [
        ['day' => 'Monday', 'open' => $open, 'close' => $close],
        ['day' => 'Tuesday', 'open' => '8:00 am', 'close' => '5:00 pm'],
    ]]));

    expect(schema_at($schema, 'openingHours'))->toBe(['Tu 08:00-17:00']);
})->with([
    'open is not a time' => ['soon', '5:00 pm'],
    'close is not a time' => ['8:00 am', 'later'],
]);

it('leaves opens and closes out of a modified-hours entry whose time is not a time', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_group' => [[
            'location_modified_hours_times' => [
                ['location_modified_hours_day' => 'Sunday', 'location_modified_hours_open' => 'soon', 'location_modified_hours_close' => '11:30 pm'],
                ['location_modified_hours_day' => 'Monday', 'location_modified_hours_open' => '1:00 pm', 'location_modified_hours_close' => 'later'],
            ],
        ]],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification.0'))->toBe(['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'Sunday', 'closes' => '23:30'])
        ->and(schema_at($schema, 'openingHoursSpecification.1'))->toBe(['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'Monday', 'opens' => '13:00']);
});

it('leaves the validity dates out when they are not dates', function (): void {
    $schema = location_schema_for(location_with_hours([
        'location_modified_hours' => true,
        'location_modified_hours_start_date' => 'someday',
        'location_modified_hours_end' => true,
        'location_modified_hours_end_date' => 'never',
        'location_modified_hours_group' => [
            ['location_modified_hours_24_7' => true],
            ['location_modified_hours_times' => [['location_modified_hours_day' => 'Sunday', 'location_modified_hours_open' => '1:00 pm', 'location_modified_hours_close' => '2:00 pm']]],
        ],
    ]));

    expect(schema_at($schema, 'openingHoursSpecification.0'))->not->toHaveKeys(['validFrom', 'validThrough'])
        ->and(schema_at($schema, 'openingHoursSpecification.1'))->not->toHaveKeys(['validFrom', 'validThrough']);
});

it('writes no address or coordinates for a mobile unit and leaves the rest unchanged', function (): void {
    $fields = [10 => [
        'location_city' => 'Little Rock',
        'location_phone' => '5015550100',
        'location_map' => ['lat' => 34.75, 'lng' => -92.32],
    ]];

    $shown = location_schema_for(['fields' => $fields]);
    $hidden = location_schema_for(['fields' => $fields, 'hidden' => [10]]);

    expect($shown)->toHaveKeys(['address', 'geo', 'telephone'])
        ->and($hidden)->toBe(array_diff_key($shown, ['address' => true, 'geo' => true]));
});

it('asks about the location on the page, not the parent its address comes from', function (): void {
    $schema = location_schema_for([
        'fields' => [
            10 => ['location_parent' => true, 'location_parent_id' => 7],
            7 => ['location_city' => 'Little Rock', 'location_map' => ['lat' => 34.75, 'lng' => -92.32]],
        ],
        'parent' => (object) ['post_title' => 'P'],
        'hidden' => [10],
    ]);

    expect($schema)->not->toHaveKeys(['address', 'geo']);
});

it('keeps the address when the function it would ask does not exist', function (): void {
    load_plugin();

    expect(uams_location_hides_address(10, 'uams_no_such_function'))->toBeFalse();
});

it('hides the address only when the function it asks answers true', function (string $function, bool $hides): void {
    load_plugin();

    expect(uams_location_hides_address(10, $function))->toBe($hides);
})->with([
    'true' => ['boolval', true],
    'something truthy that is not true' => ['intval', false],
]);
