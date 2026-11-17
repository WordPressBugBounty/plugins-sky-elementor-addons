<?php

namespace Sky_Addons\Templates;

use Elementor\TemplateLibrary\Source_Base;
use Elementor\TemplateLibrary\Source_Remote;
use Elementor\TemplateLibrary\Classes\Images;
use Elementor\Api;
use Elementor\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor template library remote source.
 */
class Library_Api extends Source_Base {

	/**
	 * Library option key.
	 */
	const LIBRARY_OPTION_KEY = 'sky_addons_templates_library_info';

	/**
	 * Timestamp cache key to trigger library sync.
	 */
	const LIBRARY_TIMESTAMP_CACHE_KEY = 'sky_addons_remote_update_timestamp';

	/**
	 * API info URL.
	 *
	 * Holds the URL of the info API.
	 *
	 * @access public
	 * @static
	 *
	 * @var string API info URL.
	 */
	const API_INFO_URL = 'https://skyaddons.com/wp-json/templates-library/v1/data/';

	/**
	 * Hosts a template JSON file may be downloaded from.
	 */
	const TEMPLATE_HOSTS = [ 'skyaddons.com', 'templates.skyaddons.com' ];

	/**
	 * Directly Grab JSON file to import
	 * Now not using
	 * Used first on Alpha Version
	 */
	// const API_DATA_URL = 'https://wowdevs.com/templates/json/%d.json';

	public function get_id() {
		return 'sky-templates-library';
	}

	public function get_title() {
		return esc_html__( 'Sky Templates Library', 'sky-elementor-addons' );
	}

	public function register_data() {
	}

	public function get_items( $args = [] ) {
		$library_data = self::get_library_data();
		$templates    = [];
		if ( ! empty( $library_data['templates'] ) ) {
			foreach ( $library_data['templates'] as $template_data ) {
				$templates[] = $this->prepare_template( $template_data );
			}
		}
		return $templates;
	}

	public function get_tags() {
		$library_data = self::get_library_data();
		return ( ! empty( $library_data['tags'] ) ? $library_data['tags'] : [] );
	}

	public function get_type_tags() {
		$library_data = self::get_library_data();
		return ( ! empty( $library_data['type_tags'] ) ? $library_data['type_tags'] : [] );
		// return (!empty($library_data['type_tags']) ? $library_data['type_tags'] : [
		// 'section' => ['tag-1', 'tag-2', 'tag-3'],
		// 'page' => ['tag-1', 'tag-2', 'tag-3'],
		// ]);
	}


	private function prepare_template( array $template_data ) {
		return [
			'template_id' => $template_data['template_id'],
			'title'       => $template_data['title'],
			'type'        => $template_data['type'],
			'thumbnail'   => $template_data['thumbnail'],
			'date'        => $template_data['created_at'],
			'tags'        => $template_data['tags'],
			'isPro'       => $template_data['is_pro'],
			'url'         => $template_data['liveurl'],
			'liveurl'     => $template_data['liveurl'],
			'favorite'    => ! empty( $template_data['template_id'] ),
			'json_url'    => $template_data['json_url'],
		];
	}


	private static function request_library_data( $force_update = false ) {
		$data = get_option( self::LIBRARY_OPTION_KEY );

		$elementor_update_timestamp = get_option( '_transient_timeout_elementor_remote_info_api_data_' . ELEMENTOR_VERSION );
		$update_timestamp           = get_transient( self::LIBRARY_TIMESTAMP_CACHE_KEY );

		if ( $force_update || false === $data || ! $update_timestamp || $update_timestamp !== $elementor_update_timestamp ) {
			$timeout = ( $force_update ) ? 25 : 8;

			$apiUrl = self::API_INFO_URL . '?' . http_build_query([
				'action' => 'get_layouts',
				'tab'    => '',
			]);

			$response = wp_remote_get($apiUrl, [
				'timeout' => $timeout,
			]);

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				update_option( self::LIBRARY_OPTION_KEY, [] );
				return false;
			}

			$data = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( empty( $data ) || ! is_array( $data ) ) {
				update_option( self::LIBRARY_OPTION_KEY, [] );
				set_transient( self::LIBRARY_TIMESTAMP_CACHE_KEY, [], 2 * HOUR_IN_SECONDS );
				return false;
			}

			/**
			 * Update Data when Press Reload
			 */
			update_option( self::LIBRARY_OPTION_KEY, $data, 'yes' );
		}
		return $data;
	}

	/**
	 * Get templates data.
	 *
	 * Retrieve the templates data from a remote server.
	 *
	 * @access public
	 * @static
	 *
	 * @param bool $force_update Optional. Whether to force the data update or
	 *                                     not. Default is false.
	 *
	 * @return array The templates data.
	 */
	public static function get_library_data( $force_update = false ) {
		self::request_library_data( $force_update );
		$library_data = get_option( self::LIBRARY_OPTION_KEY );
		if ( empty( $library_data ) ) {
			return [];
		}
		return $library_data;
	}

	public function get_item( $template_id ) {
		$templates = $this->get_items();
		return $templates[ $template_id ];
	}

	public function save_item( $template_data ) {
		return new \WP_Error( 'invalid_request', 'Sorry, can\'t save the template to Sky Addons Library.' );
	}

	public function update_item( $new_data ) {
		return new \WP_Error( 'invalid_request', 'Sorry, can\'t update the template to Sky Addons Library.' );
	}

	public function delete_template( $template_id ) {
		return new \WP_Error( 'invalid_request', 'Sorry, can\'t delete the template from Sky Addons Library.' );
	}

	public function export_template( $template_id ) {
		return new \WP_Error( 'invalid_request', 'Sorry, can\'t export the template from Sky Addons Library.' );
	}

	/**
	 * Get template content.
	 *
	 * Retrieve the templates content received from a remote server.
	 *
	 * @access public
	 * @static
	 *
	 * The request URL is never taken from the client. It is resolved on the server
	 * from the library data that was fetched from the trusted API_INFO_URL.
	 *
	 * @param int $template_id The template ID.
	 *
	 * @return string The raw template JSON, or an empty string on failure.
	 */
	public static function request_template_data( $template_id ) {
		$json_url = self::get_template_json_url( $template_id );

		if ( '' === $json_url ) {
			return '';
		}

		$body = [
			'site_lang'        => get_bloginfo( 'language' ),
			'home_url'         => trailingslashit( home_url() ),
			'template_version' => SKY_ADDONS_VERSION,
		];

		/**
		 * API: Template body args.
		 *
		 * Filters the body arguments send with the GET request when fetching the content.
		 *
		 * @param array $body_args Body arguments.
		 */

		$body_args = apply_filters( 'elementor/api/get_templates/body_args', $body );

		// Redirects are not followed, so the request cannot be bounced off the allowed hosts.
		$response = wp_safe_remote_get(
			$json_url,
			[
				'body'               => $body_args,
				'timeout'            => 10,
				'redirection'        => 0,
				'reject_unsafe_urls' => true,
			]
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Resolve the JSON URL of a template from the trusted library data.
	 *
	 * @param int|string $template_id The template ID.
	 *
	 * @return string The JSON URL, or an empty string if the template is unknown
	 *                or its URL is not an HTTPS URL on an allowed host.
	 */
	private static function get_template_json_url( $template_id ) {
		if ( ! is_scalar( $template_id ) || '' === (string) $template_id ) {
			return '';
		}

		$template_id = (string) $template_id;

		// The editor has already synced the library; only hit the API when nothing is stored.
		$library_data = get_option( self::LIBRARY_OPTION_KEY );

		if ( empty( $library_data['templates'] ) ) {
			$library_data = self::get_library_data();
		}

		if ( empty( $library_data['templates'] ) || ! is_array( $library_data['templates'] ) ) {
			return '';
		}

		foreach ( $library_data['templates'] as $template ) {
			if ( ! isset( $template['template_id'], $template['json_url'] ) || (string) $template['template_id'] !== $template_id ) {
				continue;
			}

			$json_url = (string) $template['json_url'];
			$scheme   = wp_parse_url( $json_url, PHP_URL_SCHEME );
			$host     = wp_parse_url( $json_url, PHP_URL_HOST );

			if ( 'https' !== $scheme || ! is_string( $host ) || ! in_array( strtolower( $host ), self::TEMPLATE_HOSTS, true ) ) {
				return '';
			}

			return $json_url;
		}

		return '';
	}

	public function get_data( array $args, $context = 'display' ) {
		$data = self::request_template_data( $args['template_id'] );

		$data = json_decode( $data, true );
		if ( empty( $data ) || ! is_array( $data ) || empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
			throw new \Exception( esc_html__( 'Sorry, this Template does not have any content.', 'sky-elementor-addons' ) );
		}

		// Return only what the importer needs, never the whole remote object.
		$data = array_intersect_key( $data, array_flip( [ 'content', 'page_settings', 'version', 'title', 'type' ] ) );

		$data['content'] = $this->replace_elements_ids( $data['content'] );
		$data['content'] = $this->process_export_import_content( $data['content'], 'on_import' );

		$post_id  = ! empty( $args['editor_post_id'] ) ? absint( $args['editor_post_id'] ) : 0;
		$document = $post_id ? Plugin::$instance->documents->get( $post_id ) : false;
		if ( $document ) {
			$data['content'] = $document->get_elements_raw_data( $data['content'], true );
		}
		return $data;
	}
}
