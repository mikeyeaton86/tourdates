<?php
/**
 * Docs: every child page of the Docs page gets a sidebar and next/previous links.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Docs root page, or null.
 *
 * @return WP_Post|null
 */
function lamsite_docs_root() {
	return get_page_by_path( 'docs' );
}

/**
 * Is the current page in the docs?
 *
 * @return bool
 */
function lamsite_is_docs() {
	$root = lamsite_docs_root();
	if ( ! $root || ! is_page() ) {
		return false;
	}
	$id = get_queried_object_id();
	return $id === $root->ID || in_array( $root->ID, get_post_ancestors( $id ), true );
}

/**
 * Docs pages in reading order.
 *
 * @return WP_Post[]
 */
function lamsite_docs_pages() {
	$root = lamsite_docs_root();
	if ( ! $root ) {
		return array();
	}
	return get_pages(
		array(
			'child_of'    => $root->ID,
			'sort_column' => 'menu_order,post_title',
		)
	);
}

/**
 * Sidebar, grouped by the "_lamsite_group" meta the setup script sets.
 */
function lamsite_docs_sidebar() {
	$root   = lamsite_docs_root();
	$cur    = get_queried_object_id();
	$groups = array();
	foreach ( lamsite_docs_pages() as $p ) {
		$g              = get_post_meta( $p->ID, '_lamsite_group', true );
		$g              = $g ? $g : __( 'Guides', 'laminate-site' );
		$groups[ $g ][] = $p;
	}
	echo '<nav class="gs-docnav" aria-label="' . esc_attr__( 'Docs', 'laminate-site' ) . '">';
	echo '<a class="gs-docnav__home" href="' . esc_url( get_permalink( $root ) ) . '"' . ( $cur === $root->ID ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'All docs', 'laminate-site' ) . '</a>';
	foreach ( $groups as $g => $pages ) {
		echo '<p class="gs-label">' . esc_html( $g ) . '</p><ul>';
		foreach ( $pages as $p ) {
			echo '<li><a href="' . esc_url( get_permalink( $p ) ) . '"' . ( $cur === $p->ID ? ' aria-current="page"' : '' ) . '>' . esc_html( $p->post_title ) . '</a></li>';
		}
		echo '</ul>';
	}
	echo '</nav>';
}

/**
 * Previous / next links at the foot of a docs page.
 */
function lamsite_docs_pager() {
	$pages = lamsite_docs_pages();
	$cur   = get_queried_object_id();
	$ids   = wp_list_pluck( $pages, 'ID' );
	$i     = array_search( $cur, $ids, true );
	if ( false === $i ) {
		return;
	}
	echo '<nav class="gs-pager">';
	if ( $i > 0 ) {
		echo '<a class="gs-pager__prev" href="' . esc_url( get_permalink( $pages[ $i - 1 ] ) ) . '"><span class="gs-label">' . esc_html__( 'Previous', 'laminate-site' ) . '</span>' . esc_html( $pages[ $i - 1 ]->post_title ) . '</a>';
	}
	if ( $i < count( $pages ) - 1 ) {
		echo '<a class="gs-pager__next" href="' . esc_url( get_permalink( $pages[ $i + 1 ] ) ) . '"><span class="gs-label">' . esc_html__( 'Next', 'laminate-site' ) . '</span>' . esc_html( $pages[ $i + 1 ]->post_title ) . '</a>';
	}
	echo '</nav>';
}

/**
 * Docs index: cards for each group, shown under the Docs page's own text.
 */
function lamsite_docs_index() {
	$groups = array();
	foreach ( lamsite_docs_pages() as $p ) {
		$g              = get_post_meta( $p->ID, '_lamsite_group', true );
		$groups[ $g ? $g : 'Guides' ][] = $p;
	}
	echo '<div class="gs-docindex">';
	foreach ( $groups as $g => $pages ) {
		echo '<section><h2>' . esc_html( $g ) . '</h2><ul>';
		foreach ( $pages as $p ) {
			echo '<li><a href="' . esc_url( get_permalink( $p ) ) . '"><b>' . esc_html( $p->post_title ) . '</b><span>' . esc_html( wp_trim_words( wp_strip_all_tags( $p->post_excerpt ? $p->post_excerpt : $p->post_content ), 14 ) ) . '</span></a></li>';
		}
		echo '</ul></section>';
	}
	echo '</div>';
}
