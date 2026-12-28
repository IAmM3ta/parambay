<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ParamBay_Admin_Settings {
	public const OPTION_KEY = 'parambay_settings';

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function add_settings_page(): void {
		add_options_page(
			'ParamBay 3D Configurator',
			'ParamBay',
			'manage_options',
			'parambay-settings',
			array( $this, 'render_page' )
		);
	}

	public function register_settings(): void {
		register_setting(
			'parambay_settings_group',
			self::OPTION_KEY,
			array( $this, 'sanitize_settings' )
		);

		add_settings_section(
			'parambay_crm_section',
			'CRM Adapter & Webhook Routing',
			'__return_false',
			'parambay-settings'
		);

		add_settings_field( 'crm_adapter', 'Active CRM Adapter', array( $this, 'render_adapter_field' ), 'parambay-settings', 'parambay_crm_section' );
		add_settings_field( 'webhook_url', 'Endpoint / Webhook URL', array( $this, 'render_webhook_field' ), 'parambay-settings', 'parambay_crm_section' );
		add_settings_field( 'api_token', 'Bearer API Token', array( $this, 'render_token_field' ), 'parambay-settings', 'parambay_crm_section' );
		add_settings_field( 'default_preset', 'Default 3D Preset', array( $this, 'render_preset_field' ), 'parambay-settings', 'parambay_crm_section' );

		add_settings_section(
			'parambay_sf_section',
			'Salesforce OAuth Refresh (optional)',
			array( $this, 'render_sf_section_intro' ),
			'parambay-settings'
		);
		add_settings_field( 'sf_client_id', 'Consumer Key (client_id)', array( $this, 'render_sf_client_id_field' ), 'parambay-settings', 'parambay_sf_section' );
		add_settings_field( 'sf_client_secret', 'Consumer Secret (client_secret)', array( $this, 'render_sf_client_secret_field' ), 'parambay-settings', 'parambay_sf_section' );
		add_settings_field( 'sf_refresh_token', 'Refresh Token', array( $this, 'render_sf_refresh_token_field' ), 'parambay-settings', 'parambay_sf_section' );
		add_settings_field( 'sf_login_url', 'Login Host', array( $this, 'render_sf_login_url_field' ), 'parambay-settings', 'parambay_sf_section' );
		add_settings_field( 'webhook_secret', 'Webhook Signing Secret', array( $this, 'render_webhook_secret_field' ), 'parambay-settings', 'parambay_crm_section' );

		add_settings_section(
			'parambay_notify_section',
			'Lead Notifications & Storage',
			array( $this, 'render_notify_section_intro' ),
			'parambay-settings'
		);
		add_settings_field( 'notify_enabled', 'Email Notifications', array( $this, 'render_notify_enabled_field' ), 'parambay-settings', 'parambay_notify_section' );
		add_settings_field( 'notify_email', 'Notification Email', array( $this, 'render_notify_email_field' ), 'parambay-settings', 'parambay_notify_section' );
	}

	public static function defaults(): array {
		return array(
			'crm_adapter'     => 'hubspot',
			'webhook_url'     => '',
			'api_token'       => '',
			'default_preset'  => 'canopy',
			'sf_client_id'    => '',
			'sf_client_secret' => '',
			'sf_refresh_token' => '',
			'sf_login_url'    => 'https://login.salesforce.com',
			'webhook_secret'  => '',
			'notify_enabled'  => '1',
			'notify_email'    => '',
		);
	}

	public function sanitize_settings( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$allowed_adapters = array( 'hubspot', 'salesforce', 'webhook', 'none' );
		$allowed_presets  = array( 'canopy', 'curtain-wall', 'pavilion' );

		$adapter = sanitize_key( $input['crm_adapter'] ?? 'hubspot' );
		$preset  = sanitize_key( $input['default_preset'] ?? 'canopy' );

		$notify_raw = (string) ( $input['notify_email'] ?? '' );
		$notify     = array();
		foreach ( preg_split( '/[,;\s]+/', $notify_raw ) as $candidate ) {
			$candidate = sanitize_email( trim( (string) $candidate ) );
			if ( '' !== $candidate && is_email( $candidate ) ) {
				$notify[] = $candidate;
			}
		}
		$notify_email   = implode( ', ', array_unique( $notify ) );
		$notify_enabled = empty( $input['notify_enabled'] ) ? '0' : '1';

		$login = esc_url_raw( trim( (string) ( $input['sf_login_url'] ?? '' ) ) );
		if ( '' === $login || 0 !== strpos( $login, 'https://' ) ) {
			$login = 'https://login.salesforce.com';
		}

		// Mirror notification preferences into dedicated options.
		update_option( ParamBay_Notifier::EMAIL_OPTION, $notify_email );
		update_option( ParamBay_Notifier::ENABLED_OPTION, $notify_enabled );

		// Secrets: write-only fields. Blank keeps the stored value, the clear checkbox removes it.
		$previous = (array) get_option( self::OPTION_KEY, array() );
		$clear    = isset( $input['clear_secret'] ) && is_array( $input['clear_secret'] ) ? $input['clear_secret'] : array();
		$secrets  = array();
		foreach ( ParamBay_Secrets::SECRET_KEYS as $secret_key ) {
			$stored_raw = (string) ( $previous[ $secret_key ] ?? '' );
			$submitted  = sanitize_text_field( $input[ $secret_key ] ?? '' );
			if ( ! empty( $clear[ $secret_key ] ) ) {
				$secrets[ $secret_key ] = '';
			} elseif ( ParamBay_Secrets::is_encrypted( $submitted ) ) {
				// WordPress runs sanitize_option twice per save (options.php, then update_option).
				// The second pass receives the value encrypted by the first pass; keep it as is.
				$secrets[ $secret_key ] = $submitted;
			} elseif ( '' !== $submitted ) {
				$secrets[ $secret_key ] = ParamBay_Secrets::encrypt( $submitted );
			} elseif ( '' !== $stored_raw && ! ParamBay_Secrets::is_encrypted( $stored_raw ) ) {
				// Migrate a legacy plaintext value to encrypted storage.
				$secrets[ $secret_key ] = ParamBay_Secrets::encrypt( $stored_raw );
			} else {
				$secrets[ $secret_key ] = $stored_raw;
			}
		}

		// A changed refresh token invalidates any cached access token.
		$prev_refresh = ParamBay_Secrets::decrypt( (string) ( $previous['sf_refresh_token'] ?? '' ) );
		if ( $prev_refresh !== ParamBay_Secrets::decrypt( $secrets['sf_refresh_token'] ) ) {
			delete_option( 'parambay_sf_access_token' );
		}

		return array(
			'crm_adapter'      => in_array( $adapter, $allowed_adapters, true ) ? $adapter : 'hubspot',
			'webhook_url'      => esc_url_raw( $input['webhook_url'] ?? '' ),
			'api_token'        => $secrets['api_token'],
			'default_preset'   => in_array( $preset, $allowed_presets, true ) ? $preset : 'canopy',
			'sf_client_id'     => sanitize_text_field( $input['sf_client_id'] ?? '' ),
			'sf_client_secret' => $secrets['sf_client_secret'],
			'sf_refresh_token' => $secrets['sf_refresh_token'],
			'sf_login_url'     => $login,
			'webhook_secret'   => $secrets['webhook_secret'],
			'notify_enabled'   => $notify_enabled,
			'notify_email'     => $notify_email,
		);
	}

	public function get_settings(): array {
		$settings = wp_parse_args( (array) get_option( self::OPTION_KEY, array() ), self::defaults() );
		// Dedicated options win when present so they can be managed independently.
		$email = get_option( ParamBay_Notifier::EMAIL_OPTION, null );
		if ( null !== $email && false !== $email ) {
			$settings['notify_email'] = (string) $email;
		}
		$enabled = get_option( ParamBay_Notifier::ENABLED_OPTION, null );
		if ( null !== $enabled && false !== $enabled ) {
			$settings['notify_enabled'] = '0' === (string) $enabled ? '0' : '1';
		}
		// Runtime secrets: wp-config.php constants win, otherwise decrypt the stored value.
		foreach ( ParamBay_Secrets::SECRET_KEYS as $secret_key ) {
			$settings[ $secret_key ] = ParamBay_Secrets::resolve( $secret_key, $settings[ $secret_key ] ?? '' );
		}
		return $settings;
	}

	/**
	 * Render a write-only secret input. The stored value is never written into the HTML.
	 */
	private function render_secret_field( string $key ): void {
		$constant = ParamBay_Secrets::constant_name( $key );
		if ( '' !== $constant ) {
			printf(
				'<input type="password" class="regular-text" value="" autocomplete="new-password" disabled="disabled" placeholder="%s" /><p class="description">%s</p>',
				esc_attr( 'Defined in wp-config.php' ),
				esc_html( sprintf( 'Defined in wp-config.php (%s). The constant takes precedence over any value saved here.', $constant ) )
			);
			return;
		}
		$stored = (string) ( ( (array) get_option( self::OPTION_KEY, array() ) )[ $key ] ?? '' );
		$saved  = '' !== $stored;
		printf(
			'<input type="password" class="regular-text" name="%s" value="" autocomplete="new-password" placeholder="%s" />',
			$this->field_name( $key ),
			esc_attr( $saved ? 'Saved (leave blank to keep existing secret)' : 'Not set' )
		);
		if ( $saved ) {
			printf(
				'<p class="description">Saved (leave blank to keep existing secret). <label><input type="checkbox" name="%s[clear_secret][%s]" value="1" /> Clear saved secret</label></p>',
				esc_attr( self::OPTION_KEY ),
				esc_attr( $key )
			);
		}
	}

	public function render_webhook_secret_field(): void {
		$this->render_secret_field( 'webhook_secret' );
		echo '<p class="description">Optional. When set, Generic Webhook deliveries include an <code>X-ParamBay-Signature</code> HMAC-SHA256 header of the raw JSON body.</p>';
	}

	private function field_name( string $key ): string {
		return esc_attr( self::OPTION_KEY ) . '[' . esc_attr( $key ) . ']';
	}

	public function render_adapter_field(): void {
		$s = $this->get_settings();
		echo '<select name="' . esc_attr( self::OPTION_KEY ) . '[crm_adapter]">';
		foreach ( array( 'hubspot' => 'HubSpot v3', 'salesforce' => 'Salesforce REST', 'webhook' => 'Generic Webhook', 'none' => 'None (store locally + email only)' ) as $k => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $s['crm_adapter'], $k, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public function render_webhook_field(): void {
		$s = $this->get_settings();
		printf(
			'<input type="url" class="regular-text" name="%s[webhook_url]" value="%s" placeholder="https://api.hubapi.com/crm/v3/objects/contacts" />',
			esc_attr( self::OPTION_KEY ),
			esc_attr( $s['webhook_url'] )
		);
	}

	public function render_token_field(): void {
		$this->render_secret_field( 'api_token' );
	}

	public function render_preset_field(): void {
		$s = $this->get_settings();
		echo '<select name="' . esc_attr( self::OPTION_KEY ) . '[default_preset]">';
		foreach ( array( 'canopy' => 'Cantilevered Canopy', 'curtain-wall' => 'Curtain-Wall Bay', 'pavilion' => 'Architectural Pavilion' ) as $k => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $s['default_preset'], $k, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public function render_sf_section_intro(): void {
		echo '<p>When a client ID and refresh token are set, ParamBay refreshes the Salesforce access token automatically if it is missing or Salesforce returns HTTP 401, then retries the lead once.</p>';
	}

	public function render_sf_client_id_field(): void {
		$s = $this->get_settings();
		printf( '<input type="text" class="regular-text" name="%s" value="%s" autocomplete="off" />', $this->field_name( 'sf_client_id' ), esc_attr( $s['sf_client_id'] ) );
	}

	public function render_sf_client_secret_field(): void {
		$this->render_secret_field( 'sf_client_secret' );
	}

	public function render_sf_refresh_token_field(): void {
		$this->render_secret_field( 'sf_refresh_token' );
	}

	public function render_sf_login_url_field(): void {
		$s = $this->get_settings();
		printf( '<input type="url" class="regular-text" name="%s" value="%s" placeholder="https://login.salesforce.com" /><p class="description">Use https://test.salesforce.com for sandboxes.</p>', $this->field_name( 'sf_login_url' ), esc_attr( $s['sf_login_url'] ) );
	}

	public function render_notify_section_intro(): void {
		echo '<p>Every submitted quote is saved to the local leads table before any CRM dispatch. Email notifications go out for each stored lead, including when CRM sync is disabled or fails.</p>';
	}

	public function render_notify_enabled_field(): void {
		$s = $this->get_settings();
		printf(
			'<label><input type="checkbox" name="%s" value="1" %s /> Send an email notification for every new lead</label>',
			$this->field_name( 'notify_enabled' ),
			checked( '1', (string) $s['notify_enabled'], false )
		);
	}

	public function render_notify_email_field(): void {
		$s     = $this->get_settings();
		$admin = (string) get_option( 'admin_email', '' );
		printf(
			'<input type="text" class="regular-text" name="%s" value="%s" placeholder="%s" /><p class="description">Comma-separated list. Leave blank to use the WordPress admin email (%s).</p>',
			$this->field_name( 'notify_email' ),
			esc_attr( $s['notify_email'] ),
			esc_attr( $admin ),
			esc_html( $admin )
		);
	}

	public function render_page(): void {
		echo '<div class="wrap"><h1>ParamBay 3D Configurator</h1>';
		echo '<p>Embed on any page or post with <code>[parambay_configurator preset="canopy"]</code>. Review stored quotes under <a href="' . esc_url( admin_url( 'admin.php?page=parambay-leads' ) ) . '">ParamBay &rarr; Leads</a>.</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'parambay_settings_group' );
		do_settings_sections( 'parambay-settings' );
		submit_button();
		echo '</form></div>';
	}
}
