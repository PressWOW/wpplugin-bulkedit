<?php
/**
 * Language source contract.
 *
 * Abstracts the optional multilingual provider so the editor page never calls
 * provider APIs directly and can be tested without them.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Query;

/**
 * Provides the list of site languages for the bulk editor filter.
 */
interface Language_Source {

	/**
	 * Get the available site languages.
	 *
	 * Returns an ordered map of language slug => display name. An empty array
	 * means no multilingual plugin is active (or none are configured), and the
	 * language filter must not render.
	 *
	 * @return array<string, string>
	 */
	public function get_languages(): array;

	/**
	 * Get every post ID that shares a translation group with the given post.
	 *
	 * Returns the post's own ID plus the IDs of its translations in other
	 * languages. Implementations without a multilingual plugin (or for a post
	 * that has no translations) return just the given ID. An empty or invalid
	 * ID yields an empty array.
	 *
	 * @param int $post_id Post ID to expand into its translation group.
	 * @return array<int, int> List of post IDs including the original.
	 */
	public function get_post_translation_ids( int $post_id ): array;

	/**
	 * Execute a post query under the selected language context.
	 *
	 * The empty language follows the provider's current context, `all` requests
	 * an authorized all-language scope, and a configured code requests that
	 * explicit language.
	 *
	 * @param array<string, mixed> $args     Base WP_Query arguments.
	 * @param string               $language Empty, `all`, or a configured language code.
	 * @return WP_Query
	 */
	public function query_posts( array $args, string $language ): WP_Query;
}
