<?php

/**
 * Renders the footer of a singular provider page for the Integration suite.
 */

declare(strict_types=1);

namespace UamsEnhancedSchema\Tests\Support;

use WP_Post;

/**
 * Registers a minimal `provider` post type, requests one provider and returns what `wp_footer` prints.
 *
 * The real post type belongs to the Find-a-Doc plugin, which this repository does not carry.
 */
trait RendersProviderPage
{
    /**
     * Request a published provider page and return the `@type` of every JSON-LD block its footer prints.
     *
     * @return list<string> The block types, in the order they were printed.
     */
    protected function providerFooterTypes(): array
    {
        register_post_type('provider', ['public' => true]);

        $post = self::factory()->post->create_and_get(['post_type' => 'provider', 'post_title' => 'Test Provider']);
        $this->assertInstanceOf(WP_Post::class, $post);

        $this->go_to((string) get_permalink($post->ID));
        $this->assertTrue(is_singular('provider'), 'The request did not resolve to a singular provider page.');

        // Core's own footer hook for the block template skip link is deprecated since WordPress 6.4 and fails the run.
        remove_action('wp_footer', 'the_block_template_skip_link');

        ob_start();
        do_action('wp_footer');
        $footer = (string) ob_get_clean();

        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $footer, $blocks);

        $types = [];
        foreach ($blocks[1] as $json) {
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded, 'A JSON-LD block did not decode.');
            $type = $decoded['@type'] ?? '';
            $this->assertIsString($type, 'A JSON-LD block has no text @type.');
            $types[] = $type;
        }

        return $types;
    }
}

// cspell:ignore ldjson
