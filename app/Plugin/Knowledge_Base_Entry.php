<?php
/**
 * File with the base object for each entry of the knowledge base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Base object for each entry of the knowledge base.
 *
 * An entry answers a question or explains an error message and what to do. Extend this object and add its class via the
 * hook "efml_knowledge_base_entries" to add own entries.
 */
abstract class Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = '';

	/**
	 * The group of this entry, see Knowledge_Base::get_groups().
	 *
	 * @var string
	 */
	protected string $group = 'support';

	/**
	 * Return the internal name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Return the name of the group.
	 *
	 * @return string
	 */
	public function get_group(): string {
		return $this->group;
	}

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	abstract public function get_title(): string;

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	abstract public function get_text(): string;

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * Each text could be a part of the message. Placeholders like "%1$s" match any value, so the translated messages of
	 * this plugin could be used. Upper and lower case do not matter.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array();
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return '';
	}

	/**
	 * Return whether the actual user should see this entry.
	 *
	 * @return bool
	 */
	public function is_visible(): bool {
		return true;
	}

	/**
	 * Return the texts for a status of an HTTP request in the messages of this plugin.
	 *
	 * @param int ...$codes The status codes.
	 *
	 * @return array<int,string>
	 */
	protected function get_status_patterns( int ...$codes ): array {
		$list = array();
		foreach ( $codes as $code ) {
			/* translators: %1$s will be replaced by the HTTP-Status. */
			$list[] = str_replace( '%1$s', (string) $code, __( 'Specified URL response with HTTP-status %1$s.', 'external-files-in-media-library' ) );
			/* translators: %1$d will be replaced by the HTTP-Status. */
			$list[] = str_replace( '%1$d', (string) $code, __( 'The list could not be downloaded. The URL responded with HTTP status %1$d.', 'external-files-in-media-library' ) );
			$list[] = __( 'External URL response with unexpected HTTP-status:', 'external-files-in-media-library' ) . ' ' . $code;
			$list[] = 'http_' . $code;
		}
		return $list;
	}

	/**
	 * Return a paragraph for each given text.
	 *
	 * @param string ...$texts The texts (HTML).
	 *
	 * @return string
	 */
	protected function get_paragraphs( string ...$texts ): string {
		return '<p>' . implode( '</p><p>', array_filter( $texts ) ) . '</p>';
	}

	/**
	 * Return a list with the given entries.
	 *
	 * @param array<int,string> $items   The entries (HTML).
	 * @param bool              $ordered Whether these are steps, which follow each other.
	 *
	 * @return string
	 */
	protected function get_list( array $items, bool $ordered = false ): string {
		$tag = $ordered ? 'ol' : 'ul';
		return '<' . $tag . '><li>' . implode( '</li><li>', $items ) . '</li></' . $tag . '>';
	}

	/**
	 * Return the link to a setting. Users without access to the settings get a hint instead.
	 *
	 * @param string $label   The label.
	 * @param string $tab     The tab.
	 * @param string $setting The setting to highlight (optional).
	 *
	 * @return string
	 */
	protected function get_settings_link( string $label, string $tab, string $setting = '' ): string {
		$settings = Settings::get_instance();
		if ( ! current_user_can( $settings->get_settings_obj()->get_capability() ) ) {
			/* translators: %1$s will be replaced by the name of a setting. */
			return esc_html( sprintf( __( 'Settings: %1$s (only for administrators)', 'external-files-in-media-library' ), $label ) );
		}

		// use the parent tab for the sub-tabs of the advanced settings.
		$sub_tab = '';
		if ( str_starts_with( $tab, 'eml_advanced_' ) ) {
			$sub_tab = $tab;
			$tab     = 'eml_advanced';
		}
		return '<a href="' . esc_url( '' !== $setting ? $settings->get_setting_url( $setting, $tab, $sub_tab ) : $settings->get_url( $tab, $sub_tab ) ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Return the link to a documentation.
	 *
	 * @param string $name The name, see Helper::get_documentation_url().
	 *
	 * @return string
	 */
	protected function get_documentation_link( string $name ): string {
		return '<a href="' . esc_url( Helper::get_documentation_url( $name ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read more in the documentation', 'external-files-in-media-library' ) . Helper::get_a11n_window_hint() . '</a>';
	}

	/**
	 * Return the link to a page in the backend.
	 *
	 * @param string $label The label.
	 * @param string $url   The URL.
	 *
	 * @return string
	 */
	protected function get_page_link( string $label, string $url ): string {
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}
}
