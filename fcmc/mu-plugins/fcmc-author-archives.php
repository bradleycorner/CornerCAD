<?php
/**
 * Plugin Name: FCMC Author Archives
 * Description: Author pages (/author/<name>/ and ?author=<id>) exist only for users with the Author or
 *              Editor role. For everyone else — members, officers, administrators — they return a 404,
 *              so a guessed URL can't confirm that a person has an account or reveal their login slug.
 *              The "View" link in wp-admin → Users is hidden for the same users.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Roles whose author page stays public. Administrators are deliberately left out: exposing an
 * admin's login slug is the most useful thing an enumeration attempt can learn.
 */
const FCMC_PUBLIC_AUTHOR_ROLES = array( 'author', 'editor' );

/**
 * True if this user's author page should be visible.
 *
 * @param WP_User|false|null $user
 */
function fcmc_author_page_is_public( $user ) {
	if ( ! $user instanceof WP_User ) {
		return false;
	}
	return (bool) array_intersect( FCMC_PUBLIC_AUTHOR_ROLES, (array) $user->roles );
}

/**
 * 404 the archive before WordPress's canonical redirect (priority 10) runs, so ?author=<id> is
 * never turned into a /author/<slug>/ redirect that leaks the slug.
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_author() ) {
			return;
		}
		$user = get_queried_object();
		if ( ! $user instanceof WP_User ) {
			$user = get_userdata( (int) get_query_var( 'author' ) );
		}
		if ( fcmc_author_page_is_public( $user ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	},
	1
);

/**
 * Hide the "View" row action in wp-admin → Users for users whose page is now a 404.
 */
add_filter(
	'user_row_actions',
	function ( $actions, $user ) {
		if ( ! fcmc_author_page_is_public( $user ) ) {
			unset( $actions['view'] );
		}
		return $actions;
	},
	10,
	2
);
