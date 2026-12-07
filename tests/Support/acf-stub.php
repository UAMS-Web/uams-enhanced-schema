<?php

/**
 * Stands in for Advanced Custom Fields in the Integration suite.
 *
 * The plugin reads every provider and location value through get_field(), which ACF defines and the
 * test WordPress does not carry. ACF returns false for a field that has no value, so the stub does the
 * same unless a test stores a value in `$GLOBALS['uams_acf_values']` under the field name: a page then
 * renders from its title and permalink alone. The lookups read that array so that static analysis does
 * not narrow these functions to a constant and report the plugin's own calls as dead code.
 */

declare(strict_types=1);

if (! function_exists('get_field')) {
    /**
     * Return the stored value for a field, or false as ACF does for a field with no value.
     *
     * @param  string  $selector  The field name.
     * @param  int|false  $post_id  The post to read; unused.
     * @return mixed The stored value, or false.
     */
    function get_field(string $selector, $post_id = false)
    {
        return $GLOBALS['uams_acf_values'][$selector] ?? false;
    }
}

if (! function_exists('have_rows')) {
    /**
     * Report whether a repeater has a row, which is never so unless a test stores one.
     *
     * The plugin's row loop calls the_row() after this returns true, so a test that stores a row must define it too.
     *
     * @param  string  $selector  The repeater name.
     * @param  int|false  $post_id  The post to read; unused.
     * @return bool True while the repeater has a row to read.
     */
    function have_rows(string $selector, $post_id = false): bool
    {
        return isset($GLOBALS['uams_acf_rows'][$selector]);
    }
}

// cspell:ignore ACF
