<?php

namespace Sky_Addons\Starter_Sites;

use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes of the Starter Sites screen: `skyaddons/v1/starter-sites/*`.
 *
 * Every route needs `manage_options`. The dashboard sends the `wp_rest` nonce,
 * which WordPress checks before it accepts the cookie login.
 */
class Rest_Controller {

	const REST_NAMESPACE = 'skyaddons/v1';

	const REST_BASE = '/starter-sites';

	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		$routes = [
			'/kits'         => [ WP_REST_Server::READABLE, 'get_kits' ],
			'/requirements' => [ WP_REST_Server::READABLE, 'get_requirements' ],
			'/install'      => [ WP_REST_Server::CREATABLE, 'install_plugin' ],
			'/import'       => [ WP_REST_Server::CREATABLE, 'start_import' ],
			'/import/step'  => [ WP_REST_Server::CREATABLE, 'run_step' ],
			'/remove'       => [ WP_REST_Server::CREATABLE, 'remove_import' ],
			'/keep'         => [ WP_REST_Server::CREATABLE, 'keep_import' ],
		];

		foreach ( $routes as $route => $config ) {
			register_rest_route(
				self::REST_NAMESPACE,
				self::REST_BASE . $route,
				[
					'methods'             => $config[0],
					'callback'            => [ $this, $config[1] ],
					'permission_callback' => [ $this, 'permissions_check' ],
				]
			);
		}
	}

	public function permissions_check() {
		return current_user_can( 'manage_options' );
	}

	public function get_kits( WP_REST_Request $request ) {
		$index = Kits_Api::get_index( (bool) $request->get_param( 'refresh' ) );

		if ( is_wp_error( $index ) ) {
			return $this->error( $index );
		}

		return rest_ensure_response(
			[
				'kits'       => array_map( [ Kits_Api::class, 'public_kit' ], array_values( $index['kits'] ) ),
				'categories' => (object) $index['categories'],
				'groups'     => isset( $index['groups'] ) ? $index['groups'] : [],
				'session'    => Session::summary(),
				'supported'  => Importer::is_supported(),
			]
		);
	}

	public function get_requirements( WP_REST_Request $request ) {
		$kit = Kits_Api::get_kit( $request->get_param( 'slug' ) );

		if ( is_wp_error( $kit ) ) {
			return $this->error( $kit );
		}

		return rest_ensure_response( Requirements::check( $kit ) );
	}

	public function install_plugin( WP_REST_Request $request ) {
		$kit = Kits_Api::get_kit( $request->get_param( 'slug' ) );

		if ( is_wp_error( $kit ) ) {
			return $this->error( $kit );
		}

		$result = Requirements::install_plugin( $kit, $request->get_param( 'plugin' ) );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result );
		}

		return rest_ensure_response( Requirements::check( $kit ) );
	}

	public function start_import( WP_REST_Request $request ) {
		$kit = Kits_Api::get_kit( $request->get_param( 'slug' ) );

		if ( is_wp_error( $kit ) ) {
			return $this->error( $kit );
		}

		$requirements = Requirements::check( $kit );

		if ( ! $requirements['can_import'] ) {
			return $this->error( new \WP_Error( 'sky_import_requirements', esc_html__( 'This site does not meet the requirements of the ready website yet.', 'sky-elementor-addons' ) ) );
		}

		$options = [
			'settings'    => $this->flag( $request, 'settings', true ),
			'theme_parts' => $this->flag( $request, 'theme_parts', true ),
			'keep_theme'  => $this->flag( $request, 'keep_theme', false ),
		];

		$result = Importer::start( $kit, $options );

		return is_wp_error( $result ) ? $this->error( $result ) : rest_ensure_response( $result );
	}

	public function run_step() {
		$result = Importer::run_next();

		return is_wp_error( $result ) ? $this->error( $result ) : rest_ensure_response( $result );
	}

	public function remove_import( WP_REST_Request $request ) {
		$result = Importer::remove( $this->flag( $request, 'include_edited', false ) );

		return is_wp_error( $result ) ? $this->error( $result ) : rest_ensure_response( $result );
	}

	public function keep_import() {
		Importer::keep();

		return rest_ensure_response( [ 'session' => null ] );
	}

	private function flag( WP_REST_Request $request, $key, $fallback ) {
		$value = $request->get_param( $key );

		return null === $value ? $fallback : rest_sanitize_boolean( $value );
	}

	private function error( \WP_Error $error ) {
		$error->add_data( [ 'status' => 400 ] );

		return $error;
	}
}
