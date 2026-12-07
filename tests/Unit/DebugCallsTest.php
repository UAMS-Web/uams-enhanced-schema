<?php

/**
 * Keeps debug output calls out of the plugin file.
 *
 * Pest's arch() rules need a class or namespace to target, and uams-enhanced-schema.php is one file
 * of global functions, so they cannot see it (UAMS-Web/uams-enhanced-schema#122). This test reads the
 * file's tokens instead: output from var_dump() or print_r() would print ahead of the JSON-LD on every page.
 *
 * `exit` and `die` are not scanned: the ABSPATH guard at the top of the plugin file is an `exit`.
 */

// cspell:ignore ABSPATH NULLSAFE

declare(strict_types=1);

/**
 * The calls that must not appear in the plugin file.
 */
const DEBUG_CALLS = ['var_dump', 'print_r', 'var_export', 'dd', 'dump', 'eval', 'error_log'];

/**
 * List the debug calls a PHP source makes, by name, in the order they appear.
 *
 * A name counts only when it is called: a method call, a static call, a declaration or a constant of the same name does not,
 * and neither does a function of the same name in a namespace.
 *
 * @param  string  $source  PHP source, opening tag included.
 * @return list<string> The called names, lower case.
 */
function debug_calls_in(string $source): array
{
    $tokens = array_values(array_filter(
        token_get_all($source),
        static fn ($token): bool => ! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
    ));

    $found = [];
    foreach ($tokens as $index => $token) {
        if (! is_array($token) || ! in_array($token[0], [T_STRING, T_EVAL, T_NAME_FULLY_QUALIFIED], true)) {
            continue;
        }

        // PHP 8 reads a name with a leading backslash as one fully qualified token; a name qualified by a namespace is not the global function.
        $name = strtolower(ltrim($token[1], '\\'));
        if (! in_array($name, DEBUG_CALLS, true) || ($tokens[$index + 1] ?? null) !== '(') {
            continue;
        }

        $before = $tokens[$index - 1] ?? null;
        $isMember = is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true);
        if (! $isMember) {
            $found[] = $name;
        }
    }

    return $found;
}

it('keeps every debug call out of the plugin file', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/uams-enhanced-schema.php');

    // An empty read would scan nothing and pass.
    expect(strlen($source))->toBeGreaterThan(0);
    expect(debug_calls_in($source))->toBe([]);
});

it('finds a call to each banned function', function (string $name): void {
    expect(debug_calls_in("<?php\n{$name}(1);\n"))->toBe([$name]);
})->with(DEBUG_CALLS);

it('finds a call written with a leading backslash or in capitals', function (string $source): void {
    expect(debug_calls_in($source))->toBe(['var_dump']);
})->with([
    'backslash' => ['<?php \var_dump($x);'],
    'capitals' => ['<?php VAR_DUMP($x);'],
    'inside an expression' => ['<?php $y = array_map(fn ($v) => var_dump($v), $x);'],
]);

it('lets exit, comments, strings, members and declarations through', function (string $source): void {
    expect(debug_calls_in($source))->toBe([]);
})->with([
    'the ABSPATH guard' => ["<?php\nif (! defined('ABSPATH')) {\n    exit;\n}\n"],
    'a comment' => ["<?php\n// var_dump(1);\n/* print_r(1); */\n"],
    'a string' => ['<?php $a = "var_dump(1)"; $b = \'eval(1)\';'],
    'a method call' => ['<?php $logger->dump(1); $logger?->error_log(1);'],
    'a static call' => ['<?php Debug::dump(1);'],
    'a declaration' => ['<?php function dump($x) { return $x; }'],
    'a constant' => ['<?php $a = DUMP;'],
    'a namespaced function' => ['<?php Debug\dump(1);'],
]);
