<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Social UGC item template.
 *
 * @package Ugcify
 *
 * Expected vars:
 * @var string $html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$html = isset( $html ) ? (string) $html : '';

/**
 * Filter social UGC display HTML.
 *
 * @param string $html Rendered HTML.
 */
echo wp_kses_post( apply_filters( 'ugcify_social_display_html', $html ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
