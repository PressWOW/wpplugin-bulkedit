<?php
/**
 * Language source contract.
 *
 * @package PressWOW\BulkEdit\Services
 */

declare( strict_types=1 );

namespace PressWOW\BulkEdit\Services;

use WP_Query;

interface Language_Source {

	/** @return array<string, string> */
	public function get_languages(): array;

	/** @return array<int, int> */
	public function get_post_translation_ids( int $post_id ): array;

	/** @param array<string, mixed> $args */
	public function query_posts( array $args, string $language ): WP_Query;
}
