<?php
/**
 * File as base object for the support of editors and page builders.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty\PageBuilder;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ThirdParty\ThirdParty;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdParty_Base;
use WP_Post;

/**
 * Object as base for each editor and page builder.
 *
 * It tells where a page builder saves its data, so files used in it are found: also if the page builder is not active
 * anymore. So nothing of the page builder itself is used for the search, only for the link to its editor.
 *
 * All functions return defaults, so further functions could be added without breaking page builders added by other
 * plugins via the hook "efml_third_party_support".
 *
 * @since 7.0.0 Available since 7.0.0.
 */
abstract class Page_Builder_Base extends ThirdParty_Base implements ThirdParty {
	/**
	 * Return the internal name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return sanitize_key( str_replace( ' ', '-', $this->get_label() ) );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return '';
	}

	/**
	 * Return the names of the themes, which contain this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_theme_names(): array {
		return array();
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array();
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array();
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array();
	}

	/**
	 * Return the names of the URL parameters, with which this page builder shows its editor in the frontend.
	 *
	 * The URLs of external files are not replaced then, so the editor does not save the replaced ones.
	 *
	 * @return array<int,string>
	 */
	public function get_editor_parameters(): array {
		return array();
	}

	/**
	 * Return the given value of this page builder as readable text, if it is encoded.
	 *
	 * @param string $value The value, as it is saved in the database.
	 * @param string $key   The key of the post meta, the name of the option or "post_content".
	 *
	 * @return string
	 */
	public function decode( string $value, string $key ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		return $value;
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		foreach ( $this->get_meta_keys() as $key ) {
			if ( ! empty( get_post_meta( $post->ID, $key, true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the ID of the post, which shows the given post (e.g. for page builders, which use an own post for the
	 * contents of a page).
	 *
	 * @param WP_Post $post The post with the contents.
	 *
	 * @return int
	 */
	public function get_related_post_id( WP_Post $post ): int {
		return $post->ID;
	}

	/**
	 * Return the URL to edit the given post with this page builder. An empty string for the editor of WordPress.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return string
	 */
	public function get_builder_url( WP_Post $post ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return '';
	}

	/**
	 * Return the URL to edit the given post: with this page builder, if it is active.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return string
	 */
	public function get_edit_url( WP_Post $post ): string {
		$url = $this->is_active() ? $this->get_builder_url( $post ) : '';
		return '' !== $url ? $url : (string) get_edit_post_link( $post->ID, 'raw' );
	}

	/**
	 * Return whether this page builder is active, as plugin or as part of the theme (or its parent theme).
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		// check for the plugin.
		if ( $this->is_supported_plugin_active() ) {
			return true;
		}

		// bail if no theme contains it.
		if ( empty( $this->get_theme_names() ) ) {
			return false;
		}

		// check the theme and its parent theme.
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		return in_array( (string) $theme->get( 'Name' ), $this->get_theme_names(), true ) || ( $parent && in_array( (string) $parent->get( 'Name' ), $this->get_theme_names(), true ) );
	}

	/**
	 * Return the permalink of the given post with the given parameters.
	 *
	 * @param WP_Post              $post       The post.
	 * @param array<string,string> $parameters The parameters.
	 *
	 * @return string
	 */
	protected function get_permalink_with( WP_Post $post, array $parameters ): string {
		return add_query_arg( $parameters, (string) get_permalink( $post ) );
	}
}
