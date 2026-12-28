<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ParamBay_Plugin {
	private static ?ParamBay_Plugin $instance = null;
	private static int $embed_counter = 0;
	private static bool $config_localized = false;
	private ParamBay_Admin_Settings $admin_settings;
	private ParamBay_Rest_Controller $rest_controller;
	private ParamBay_Leads_Admin $leads_admin;

	public static function boot(): ParamBay_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function activate(): void {
		ParamBay_Lead_Store::install();
		if ( false === get_option( ParamBay_Notifier::ENABLED_OPTION, false ) ) {
			add_option( ParamBay_Notifier::ENABLED_OPTION, '1' );
		}
		if ( false === get_option( ParamBay_Notifier::EMAIL_OPTION, false ) ) {
			add_option( ParamBay_Notifier::EMAIL_OPTION, '' );
		}
	}

	private function __construct() {
		$this->admin_settings  = new ParamBay_Admin_Settings();
		$this->leads_admin     = new ParamBay_Leads_Admin();
		$scorer                = new ParamBay_Lead_Scorer();
		$adapters              = apply_filters(
			'parambay_crm_adapters',
			array(
				new ParamBay_HubSpot_Adapter(),
				new ParamBay_Salesforce_Adapter(),
				new ParamBay_Webhook_Adapter(),
			)
		);
		$this->rest_controller = new ParamBay_Rest_Controller( $scorer, $this->admin_settings, $adapters );

		$this->admin_settings->register_hooks();
		$this->leads_admin->register_hooks();
		add_action( 'plugins_loaded', array( 'ParamBay_Lead_Store', 'maybe_install' ) );
		add_action( 'rest_api_init', array( $this->rest_controller, 'register_routes' ) );
		// Register early: block themes can render shortcodes in template parts before wp_head fires wp_enqueue_scripts.
		add_action( 'init', array( $this, 'register_assets' ) );
		add_filter( 'script_loader_tag', array( $this, 'add_module_attribute' ), 10, 3 );
		add_shortcode( 'parambay_configurator', array( $this, 'render_shortcode' ) );
	}

	public function register_assets(): void {
		wp_register_style(
			'parambay-app',
			PARAMBAY_PLUGIN_URL . 'assets/parambay.css',
			array(),
			PARAMBAY_VERSION
		);
		wp_register_script(
			'parambay-app',
			PARAMBAY_PLUGIN_URL . 'assets/parambay.js',
			array(),
			PARAMBAY_VERSION,
			true
		);
	}

	public function add_module_attribute( string $tag, string $handle, string $src ): string {
		if ( 'parambay-app' !== $handle ) {
			return $tag;
		}
		if ( false !== strpos( $tag, 'type="module"' ) || false !== strpos( $tag, "type='module'" ) ) {
			return $tag;
		}
		// Add type="module" to the existing tag. Replacing the whole tag would drop the
		// inline ParamBayWpConfig printed by wp_localize_script() before it.
		$updated = preg_replace( '/<script(?=[\s>])/i', '<script type="module"', $tag, 1 );
		return is_string( $updated ) ? $updated : $tag;
	}

	public function render_shortcode( $atts = array() ): string {
		$opts = $this->admin_settings->get_settings();
		$atts = shortcode_atts(
			array(
				'preset' => $opts['default_preset'],
				'title'  => '',
				'accent' => '',
				'theme'  => 'dark',
			),
			$atts,
			'parambay_configurator'
		);

		$this->register_assets();
		wp_enqueue_style( 'parambay-app' );
		wp_enqueue_script( 'parambay-app' );

		if ( ! self::$config_localized ) {
			wp_localize_script(
				'parambay-app',
				'ParamBayWpConfig',
				array(
					'restUrl'       => esc_url_raw( rest_url( 'parambay/v1/leads' ) ),
					'nonce'         => wp_create_nonce( 'wp_rest' ),
					'defaultPreset' => sanitize_key( $opts['default_preset'] ),
					'defaultCrm'    => sanitize_key( $opts['crm_adapter'] ),
					'mode'          => 'wordpress',
				)
			);
			self::$config_localized = true;
		}

		self::$embed_counter++;
		$instance_id = 'parambay-embed-' . self::$embed_counter;

		return sprintf(
			'<div id="%s" class="parambay-embed-root" data-preset="%s" data-title="%s" data-accent="%s" data-theme="%s"></div>',
			esc_attr( $instance_id ),
			esc_attr( sanitize_key( $atts['preset'] ) ),
			esc_attr( sanitize_text_field( (string) $atts['title'] ) ),
			esc_attr( sanitize_hex_color( (string) $atts['accent'] ) ?: '' ),
			esc_attr( 'light' === strtolower( trim( (string) $atts['theme'] ) ) ? 'light' : 'dark' )
		);
	}
}
