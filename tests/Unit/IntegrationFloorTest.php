<?php

declare(strict_types=1);

/**
 * Read one value out of a JSON file under the repository root, or null when a step of the path is missing.
 */
function floor_json(string $path, string ...$keys): mixed
{
    $node = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/'.$path), true, 512, JSON_THROW_ON_ERROR);

    foreach ($keys as $key) {
        $node = is_array($node) ? ($node[$key] ?? null) : null;
    }

    return $node;
}

/**
 * Read one header of the plugin file.
 */
function plugin_header(string $name): string
{
    $plugin = (string) file_get_contents(dirname(__DIR__, 2).'/uams-enhanced-schema.php');
    preg_match('/^\s*\*\s*'.preg_quote($name, '/').':\s*(\S+)/m', $plugin, $match);

    return $match[1] ?? '';
}

it('declares the floor that the floor setup tests', function (): void {
    expect(plugin_header('Requires PHP'))->toBe('8.2')
        ->and(plugin_header('Requires at least'))->toBe('6.8');
});

it('keeps the floor setup on the declared PHP and WordPress', function (): void {
    $php = plugin_header('Requires PHP').'.0';
    $wordpress = plugin_header('Requires at least');
    $json = 'tests/IntegrationFloor/composer.json';
    $lock = 'tests/IntegrationFloor/composer.lock';

    $packages = floor_json($lock, 'packages-dev');
    $locked = is_array($packages) ? array_column($packages, 'version', 'name') : [];

    expect(floor_json($json, 'config', 'platform', 'php'))->toBe($php)
        ->and(floor_json($json, 'require-dev', 'wp-phpunit/wp-phpunit'))->toBe('~'.$wordpress.'.0')
        ->and(floor_json($lock, 'platform-overrides', 'php'))->toBe($php)
        ->and($locked['wp-phpunit/wp-phpunit'] ?? '')->toStartWith($wordpress.'.');
});

it('runs the floor leg with the floor setup and requires it', function (): void {
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');

    expect($workflow)->toContain("php-version: '8.2'")
        ->toContain('integration-path: tests/IntegrationFloor')
        ->toContain('needs: [checks, decision-log, integration, integration-floor]');
});
