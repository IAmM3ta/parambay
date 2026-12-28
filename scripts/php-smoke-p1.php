<?php
/**
 * ParamBay P1 PHP CLI smoke test.
 * Mocks the minimal WordPress functions used by the plugin and exercises
 * pricing validation, CSV neutralization, rate limiting, honeypot, lead storage,
 * HubSpot 409 upsert, Salesforce OAuth refresh, notifications, and uninstall.
 *
 * Usage: php scripts/php-smoke-p1.php
 */

define( 'ABSPATH', sys_get_temp_dir() . '/parambay-smoke/' );
define( 'WP_UNINSTALL_PLUGIN', true );
@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/upgrade.php', "<?php\n" );

$GLOBALS['opts'] = array( 'admin_email' => 'admin@example.com' );
$GLOBALS['transients'] = array();
$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array();
$GLOBALS['mail_log'] = array();
$GLOBALS['filters'] = array();
$GLOBALS['rows'] = array();
$GLOBALS['queries'] = array();

class WP_Error { private $m; public function __construct( $c = '', $m = '' ) { $this->m = $m; } public function get_error_message() { return $this->m; } }
function is_wp_error( $t ) { return $t instanceof WP_Error; }

class WP_REST_Response {
	public $data; public $status; public $headers = array();
	public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function header( $k, $v ) { $this->headers[ $k ] = $v; }
}
class WP_REST_Request {
	private $body; private $headers;
	public function __construct( array $body, array $headers = array() ) { $this->body = $body; $this->headers = $headers; }
	public function get_json_params() { return $this->body; }
	public function get_params() { return $this->body; }
	public function get_header( $k ) { return $this->headers[ $k ] ?? null; }
}

class Smoke_wpdb {
	public $prefix = 'wp_';
	public $options = 'wp_options';
	public $insert_id = 0;
	public $fail_next_insert = false;
	public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4'; }
	public function prepare( $q, ...$args ) { if ( 1 === count( $args ) && is_array( $args[0] ) ) { $args = $args[0]; } foreach ( $args as $a ) { $q = preg_replace( '/%[sd]/', is_int( $a ) ? (string) $a : "'" . addslashes( (string) $a ) . "'", $q, 1 ); } return $q; }
	public function get_var( $q ) {
		if ( stripos( $q, 'SHOW TABLES' ) !== false ) { return $GLOBALS['table_exists'] ? 'wp_parambay_leads' : null; }
		if ( stripos( $q, 'COUNT(*)' ) !== false ) { return count( $GLOBALS['rows'] ); }
		return null;
	}
	public function insert( $table, $data ) {
		if ( $this->fail_next_insert ) { $this->fail_next_insert = false; return false; }
		$GLOBALS['rows'][] = $data + array( 'id' => count( $GLOBALS['rows'] ) + 1 );
		$this->insert_id = count( $GLOBALS['rows'] );
		$GLOBALS['insert_order'][] = 'insert';
		return 1;
	}
	public function update( $table, $data, $where ) {
		foreach ( $GLOBALS['rows'] as $i => $r ) { if ( (int) $r['id'] === (int) $where['id'] ) { $GLOBALS['rows'][ $i ] = array_merge( $r, $data ); } }
		return 1;
	}
	public function get_results( $q, $o = null ) { $rows = array_reverse( $GLOBALS['rows'] ); return $rows; }
	public function query( $q ) { $GLOBALS['queries'][] = $q; if ( stripos( $q, 'DROP TABLE' ) !== false ) { $GLOBALS['rows'] = array(); } return 1; }
	public function get_col( $q ) { return array_values( array_filter( array_keys( $GLOBALS['opts'] ), function ( $k ) { return 0 === strpos( $k, 'parambay_' ) || 0 === strpos( $k, '_transient_parambay_' ) || 0 === strpos( $k, '_transient_timeout_parambay_' ); } ) ); }
	public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
}
$GLOBALS['wpdb'] = new Smoke_wpdb();
$GLOBALS['table_exists'] = true;

function dbDelta( $sql ) { $GLOBALS['dbdelta'][] = $sql; $GLOBALS['table_exists'] = true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v ) { if ( ! array_key_exists( $k, $GLOBALS['opts'] ) ) { $GLOBALS['opts'][ $k ] = $v; } return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function wp_salt( $s = 'auth' ) { return 'smoke-salt'; }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $v ) ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_email( $v ) { return trim( (string) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function is_email( $v ) { return (bool) filter_var( $v, FILTER_VALIDATE_EMAIL ); }
function esc_url_raw( $v ) { return trim( (string) $v ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function current_time( $t, $gmt = false ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_verify_nonce( $n, $a ) { return 'good' === $n; }
function apply_filters( $tag, $value, ...$args ) { foreach ( $GLOBALS['filters'][ $tag ] ?? array() as $cb ) { $value = $cb( $value, ...$args ); } return $value; }
function has_filter( $tag, $cb = false ) { return ! empty( $GLOBALS['filters'][ $tag ] ); }
function add_filter( $tag, $cb ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function wp_mail( $to, $subject, $body, $headers = array() ) { $GLOBALS['mail_log'][] = compact( 'to', 'subject', 'body', 'headers' ); return true; }
function get_bloginfo( $k ) { return 'Smoke Site'; }
function wp_specialchars_decode( $s, $q = null ) { return $s; }
function admin_url( $p = '' ) { return 'https://example.com/wp-admin/' . $p; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function is_multisite() { return false; }

function smoke_http( $url, $args ) {
	$GLOBALS['http_log'][] = array( 'url' => $url, 'method' => $args['method'] ?? 'POST', 'headers' => $args['headers'] ?? array(), 'body' => $args['body'] ?? '' );
	$GLOBALS['insert_order'][] = 'http';
	if ( empty( $GLOBALS['http_queue'] ) ) { return new WP_Error( 'none', 'no mock response queued' ); }
	$next = array_shift( $GLOBALS['http_queue'] );
	return $next;
}
function wp_safe_remote_post( $url, $args = array() ) { $args['method'] = 'POST'; return smoke_http( $url, $args ); }
function wp_safe_remote_request( $url, $args = array() ) { return smoke_http( $url, $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function resp( int $code, $body = '' ) { return array( 'code' => $code, 'body' => is_string( $body ) ? $body : json_encode( $body ) ); }

$plugin = dirname( __DIR__ ) . '/wordpress-plugin/parambay/includes/';
foreach ( array( 'interface-parambay-crm-adapter.php', 'class-parambay-hubspot-adapter.php', 'class-parambay-salesforce-adapter.php', 'class-parambay-webhook-adapter.php', 'class-parambay-lead-scorer.php', 'class-parambay-lead-store.php', 'class-parambay-rate-limiter.php', 'class-parambay-pricing-validator.php', 'class-parambay-notifier.php', 'class-parambay-secrets.php', 'class-parambay-admin-settings.php', 'class-parambay-leads-admin.php', 'class-parambay-rest-controller.php' ) as $f ) {
	require_once $plugin . $f;
}

$pass = 0; $fail = 0;
function check( string $name, bool $cond, string $detail = '' ): void {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "PASS  {$name}\n"; } else { $fail++; echo "FAIL  {$name} {$detail}\n"; }
}

// ---------- Pricing parity with the TypeScript estimator ----------
$fixture_path = __DIR__ . '/../.smoke-estimates.json';
if ( ! is_file( $fixture_path ) ) {
	// Fresh checkout: regenerate the fixture from the TypeScript estimator.
	$gen = escapeshellarg( __DIR__ . '/generate-smoke-estimates.mjs' ) . ' ' . escapeshellarg( $fixture_path );
	passthru( 'node ' . $gen, $gen_status );
	if ( 0 !== (int) $gen_status || ! is_file( $fixture_path ) ) {
		fwrite( STDERR, "Could not generate {$fixture_path}. Run: node scripts/generate-smoke-estimates.mjs
" );
		exit( 1 );
	}
}
$fixture = json_decode( (string) file_get_contents( $fixture_path ), true );
if ( ! is_array( $fixture ) || empty( $fixture ) ) {
	fwrite( STDERR, "Estimator fixture {$fixture_path} is empty or invalid.
" );
	exit( 1 );
}
$validator = new ParamBay_Pricing_Validator();
$mismatch = 0;
foreach ( $fixture as $case ) {
	$res = $validator->validate( $case['input'] );
	if ( (int) $res['server_estimate'] !== (int) $case['mid'] || $res['sku'] !== $case['sku'] ) {
		$mismatch++;
		if ( $mismatch < 4 ) { echo '  mismatch ' . json_encode( $case ) . ' got ' . $res['server_estimate'] . ' ' . $res['sku'] . "\n"; }
	}
}
check( 'server pricing matches TS estimator across ' . count( $fixture ) . ' configurations', 0 === $mismatch, "mismatches={$mismatch}" );

$tampered = $validator->validate( array( 'structure' => 'canopy', 'widthFt' => 24, 'depthFt' => 12, 'heightFt' => 12, 'finish' => 'ruthenium', 'glazing' => 'low-iron', 'loadZone' => 'standard', 'budgetMidUsd' => 1 ) );
check( 'tampered client estimate is overridden by server estimate', $tampered['server_estimate'] > 1 && $tampered['estimate_overridden'] && 1 === $tampered['client_estimate'] );

$clamped = $validator->validate( array( 'structure' => 'pavilion', 'widthFt' => 500, 'depthFt' => -3, 'heightFt' => 'abc' ) );
check( 'dimension bounds are clamped', 48 === $clamped['config']['widthFt'] && 8 === $clamped['config']['depthFt'] && 12 === $clamped['config']['heightFt'], json_encode( $clamped['config'] ) );

$custom = $validator->validate( array( 'structure' => 'pergola-x', 'budgetMidUsd' => 42000 ) );
check( 'unknown product without pricing callback is rejected and never trusts client estimate', ! empty( $custom['rejected'] ) && 'parambay_unknown_product' === ( $custom['reject_code'] ?? '' ) && 0 === $custom['server_estimate'] && ! $custom['product_known'] , json_encode( $custom ) );
add_filter( 'parambay_validate_estimate', function ( $r, $body ) { if ( 'pergola-x' === $r['product_id'] ) { $r['server_estimate'] = 39000; } return $r; } );
$custom2 = $validator->validate( array( 'structure' => 'pergola-x', 'budgetMidUsd' => 42000 ) );
check( 'parambay_validate_estimate filter can supply custom module totals', 39000 === $custom2['server_estimate'] && empty( $custom2['rejected'] ), json_encode( $custom2 ) );
$custom3 = $validator->validate( array( 'structure' => 'gazebo-z', 'budgetMidUsd' => 51000 ) );
check( 'unknown product not priced by the registered callback is still rejected', ! empty( $custom3['rejected'] ) && 0 === $custom3['server_estimate'], json_encode( $custom3 ) );

check( 'score clamp floor/ceiling', 0 === ParamBay_Pricing_Validator::clamp_score( array( 'total' => -5 ) )['total'] && 100 === ParamBay_Pricing_Validator::clamp_score( array( 'total' => 140 ) )['total'] && 'Hot' === ParamBay_Pricing_Validator::clamp_score( array( 'total' => 80 ) )['tier'] );

// ---------- CSV neutralization ----------
foreach ( array( '=1+1', '+cmd', '-2+3', '@SUM(A1)', "\t=x", ' =HYPERLINK("x")' ) as $bad ) {
	check( 'csv neutralizes ' . json_encode( $bad ), "'" === ParamBay_Lead_Store::csv_safe( $bad )[0] );
}
check( 'csv leaves normal text alone', 'Jordan Mercer' === ParamBay_Lead_Store::csv_safe( 'Jordan Mercer' ) );
check( 'csv keeps plain negative numbers', '-1' === ParamBay_Lead_Store::csv_safe( '-1' ) );
$csv = ParamBay_Lead_Store::to_csv( array( array( 'full_name' => '=HYPERLINK("http://evil")', 'email' => 'a@b.c' ) ) );
check( 'csv export quotes neutralized formula cell', false !== strpos( $csv, "'=HYPERLINK" ) );

// ---------- Rate limit + honeypot ----------
$rl = new ParamBay_Rate_Limiter( 10, 600 );
$h = ParamBay_Rate_Limiter::hash_ip( '203.0.113.9' );
$allowed = 0;
for ( $i = 0; $i < 10; $i++ ) { if ( $rl->hit( $h, 1000 + $i )['allowed'] ) { $allowed++; } }
$blocked = $rl->hit( $h, 1011 );
check( 'rate limit allows 10 hits per window', 10 === $allowed );
check( 'rate limit blocks the 11th hit with retry_after', ! $blocked['allowed'] && $blocked['retry_after'] > 0 && $blocked['retry_after'] <= 600 );
check( 'rate limit resets after window', $rl->hit( $h, 1000 + 601 )['allowed'] );
check( 'rate limit is per IP hash', $rl->hit( ParamBay_Rate_Limiter::hash_ip( '203.0.113.10' ), 1011 )['allowed'] );
check( 'ip hash does not contain raw IP', false === strpos( $h, '203.0.113.9' ) && 64 === strlen( $h ) );
check( 'honeypot detects filled field', ParamBay_Rate_Limiter::honeypot_tripped( array( 'website_hp' => 'http://spam' ) ) );
check( 'honeypot ignores empty field', ! ParamBay_Rate_Limiter::honeypot_tripped( array( 'website_hp' => '' ) ) && ! ParamBay_Rate_Limiter::honeypot_tripped( array() ) );

// ---------- REST flow ----------
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
$settings = new ParamBay_Admin_Settings();
$controller = new ParamBay_Rest_Controller( new ParamBay_Lead_Scorer(), $settings, array( new ParamBay_HubSpot_Adapter(), new ParamBay_Salesforce_Adapter(), new ParamBay_Webhook_Adapter() ) );

$base = array(
	'leadId' => 'PB-2026-TEST0001', 'fullName' => 'Jordan Mercer', 'workEmail' => 'jmercer@studio-arch.com', 'company' => 'Mercer Architectural Group',
	'phone' => '(555) 010-0194', 'timeline' => 'immediate', 'notes' => 'Lobby canopy with stainless finish and coastal wind load.',
	'structure' => 'canopy', 'widthFt' => 24, 'depthFt' => 12, 'heightFt' => 12, 'finish' => 'ruthenium', 'glazing' => 'low-iron', 'loadZone' => 'standard',
	'specCode' => 'PB-CNPY-24x12x12-RUT-STD', 'budgetMidUsd' => 5, 'channel' => 'Paid Search', 'utmSource' => 'google', 'website_hp' => '',
);

$GLOBALS['rows'] = array(); $GLOBALS['insert_order'] = array();
$r = $controller->handle_submit_lead( new WP_REST_Request( array_merge( $base, array( 'website_hp' => 'filled-by-bot' ) ) ) );
check( 'honeypot submission returns 200 and stores nothing', 200 === $r->status && empty( $GLOBALS['rows'] ) );

// HubSpot live success
$GLOBALS['opts']['parambay_settings'] = array( 'crm_adapter' => 'hubspot', 'api_token' => 'pat-test' );
$GLOBALS['http_queue'] = array( resp( 201, array( 'id' => '1' ) ) );
$r = $controller->handle_submit_lead( new WP_REST_Request( $base ) );
$row = $GLOBALS['rows'][0] ?? array();
check( 'valid lead stored and returns 201', 201 === $r->status && 1 === count( $GLOBALS['rows'] ), json_encode( $r->data ) );
check( 'lead stored BEFORE CRM dispatch', array( 'insert', 'http' ) === array_slice( $GLOBALS['insert_order'], 0, 2 ), json_encode( $GLOBALS['insert_order'] ) );
check( 'stored estimate is server-validated, client value kept separately', (int) $row['estimated_price'] > 5 && 5 === (int) $row['client_estimated_price'] );
check( 'stored crm status synced', 'synced' === $row['crm_status'] && 201 === (int) $row['crm_response_code'] );
check( 'ip stored as hash only', 64 === strlen( $row['ip_hash'] ) && false === strpos( $row['ip_hash'], '198.51.100' ) );
check( 'admin email notification sent to admin_email fallback', ! empty( $GLOBALS['mail_log'] ) && array( 'admin@example.com' ) === end( $GLOBALS['mail_log'] )['to'] );

// CRM failure still keeps lead and emails
$GLOBALS['http_queue'] = array( resp( 500, 'err' ) );
$mails_before = count( $GLOBALS['mail_log'] );
$r = $controller->handle_submit_lead( new WP_REST_Request( $base ) );
$row = end( $GLOBALS['rows'] );
check( 'CRM failure keeps lead stored with failed status', 201 === $r->status && 'failed' === $row['crm_status'] && 500 === (int) $row['crm_response_code'] );
check( 'email sent when CRM fails', count( $GLOBALS['mail_log'] ) === $mails_before + 1 && false !== strpos( end( $GLOBALS['mail_log'] )['body'], 'CRM sync did not deliver' ) );

// CRM disabled
$GLOBALS['opts']['parambay_settings'] = array( 'crm_adapter' => 'none' );
$r = $controller->handle_submit_lead( new WP_REST_Request( $base ) );
check( 'CRM disabled stores lead as disabled', 'disabled' === end( $GLOBALS['rows'] )['crm_status'] );

// custom notify email
update_option( 'parambay_notify_email', 'sales@example.com, ops@example.com' );
ParamBay_Notifier::send( array( 'lead_ref' => 'X' ), 'synced' );
check( 'custom notify email list used', array( 'sales@example.com', 'ops@example.com' ) === end( $GLOBALS['mail_log'] )['to'] );
update_option( 'parambay_notify_enabled', '0' );
$mb = count( $GLOBALS['mail_log'] );
ParamBay_Notifier::send( array(), 'synced' );
check( 'notifications can be disabled', count( $GLOBALS['mail_log'] ) === $mb );
update_option( 'parambay_notify_enabled', '1' );

// invalid lead
$r = $controller->handle_submit_lead( new WP_REST_Request( array_merge( $base, array( 'workEmail' => 'bad' ) ) ) );
check( 'invalid email rejected with 400', 400 === $r->status );

// rate limit via controller
$_SERVER['REMOTE_ADDR'] = '198.51.100.99';
$last = null;
for ( $i = 0; $i < 11; $i++ ) { $last = $controller->handle_submit_lead( new WP_REST_Request( $base ) ); }
check( 'controller returns 429 with Retry-After after 10 submissions', 429 === $last->status && isset( $last->headers['Retry-After'] ), (string) $last->status );

// ---------- HubSpot 409 upsert ----------
$hs = new ParamBay_HubSpot_Adapter();
$lead = array( 'full_name' => 'Jordan Mercer', 'work_email' => 'jmercer@studio-arch.com', 'score' => array( 'tier' => 'Hot', 'total' => 80 ) );
$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array( resp( 409, array( 'status' => 'error', 'message' => 'Contact already exists. Existing ID: 512', 'category' => 'CONFLICT' ) ), resp( 200, array( 'id' => '512' ) ) );
$d = $hs->dispatch( $lead, array( 'api_token' => 'pat' ) );
$patch = $GLOBALS['http_log'][1] ?? array();
check( 'HubSpot 409 upserts via PATCH on existing id', ! empty( $d['ok'] ) && 'PATCH' === ( $patch['method'] ?? '' ) && 'https://api.hubapi.com/crm/v3/objects/contacts/512' === ( $patch['url'] ?? '' ), json_encode( $d ) );
check( 'HubSpot PATCH does not downgrade lifecyclestage', false === strpos( (string) ( $patch['body'] ?? '' ), 'lifecyclestage' ) );

$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array( resp( 409, array( 'message' => 'conflict' ) ), resp( 200, array( 'results' => array( array( 'id' => '777' ) ) ) ), resp( 200, array( 'id' => '777' ) ) );
$d = $hs->dispatch( $lead, array( 'api_token' => 'pat' ) );
check( 'HubSpot 409 without id falls back to email search then PATCH', ! empty( $d['ok'] ) && false !== strpos( $GLOBALS['http_log'][1]['url'], '/contacts/search' ) && 'https://api.hubapi.com/crm/v3/objects/contacts/777' === $GLOBALS['http_log'][2]['url'] );
check( 'HubSpot existing id parser', '512' === ParamBay_HubSpot_Adapter::extract_existing_id( '{"message":"Contact already exists. Existing ID: 512"}' ) );

// ---------- Salesforce refresh ----------
$sf = new ParamBay_Salesforce_Adapter();
delete_option( 'parambay_sf_access_token' );
$sf_settings = array( 'webhook_url' => 'https://example.my.salesforce.com/services/data/v59.0/sobjects/Lead/', 'api_token' => 'expired', 'sf_client_id' => 'cid', 'sf_client_secret' => 'sec', 'sf_refresh_token' => 'rt' );
$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array( resp( 401, array() ), resp( 200, array( 'access_token' => 'fresh', 'instance_url' => 'https://example.my.salesforce.com' ) ), resp( 201, array( 'id' => 'L1' ) ) );
$d = $sf->dispatch( $lead, $sf_settings );
check( 'Salesforce 401 triggers refresh and one retry', ! empty( $d['ok'] ) && 3 === count( $GLOBALS['http_log'] ) && false !== strpos( $GLOBALS['http_log'][1]['url'], '/services/oauth2/token' ) && 'Bearer fresh' === ( $GLOBALS['http_log'][2]['headers']['Authorization'] ?? '' ), json_encode( $GLOBALS['http_log'] ) );

$GLOBALS['http_log'] = array();
delete_option( 'parambay_sf_access_token' );
$GLOBALS['http_queue'] = array( resp( 200, array( 'access_token' => 'fresh2', 'instance_url' => 'https://example.my.salesforce.com' ) ), resp( 201, array() ) );
$d = $sf->dispatch( $lead, array_merge( $sf_settings, array( 'api_token' => '' ) ) );
check( 'Salesforce missing access token refreshes before posting', ! empty( $d['ok'] ) && false !== strpos( $GLOBALS['http_log'][0]['url'], '/services/oauth2/token' ) );

$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array( resp( 401, array() ) );
$d = $sf->dispatch( $lead, array( 'webhook_url' => $sf_settings['webhook_url'], 'api_token' => 'expired' ) );
check( 'Salesforce 401 without refresh credentials fails cleanly', empty( $d['ok'] ) && 401 === $d['status_code'] );

// ---------- Schema + uninstall ----------
$GLOBALS['dbdelta'] = array();
ParamBay_Lead_Store::install();
$schema = $GLOBALS['dbdelta'][0] ?? '';
$missing = array();
foreach ( array( 'id', 'created_at', 'lead_ref', 'product_id', 'sku', 'full_name', 'email', 'company', 'phone', 'project_notes', 'config_json', 'estimated_price', 'lead_score', 'lead_tier', 'utm_json', 'referrer', 'crm_provider', 'crm_status', 'crm_response_code', 'crm_error', 'ip_hash' ) as $col ) {
	if ( ! preg_match( '/^\s*' . $col . '\s/m', $schema ) ) { $missing[] = $col; }
}
check( 'leads table schema has all required columns', empty( $missing ) && false !== strpos( $schema, 'wp_parambay_leads' ), implode( ',', $missing ) );

update_option( 'parambay_settings', array() );
set_transient( 'parambay_rl_x', 1 );
$GLOBALS['opts']['_transient_parambay_rl_x'] = 1;
update_option( 'unrelated_option', 1 );
require dirname( __DIR__ ) . '/wordpress-plugin/parambay/uninstall.php';
$left = array_filter( array_keys( $GLOBALS['opts'] ), function ( $k ) { return false !== strpos( $k, 'parambay_' ); } );
check( 'uninstall drops leads table', (bool) preg_grep( '/DROP TABLE IF EXISTS wp_parambay_leads/', $GLOBALS['queries'] ) );
check( 'uninstall deletes all parambay_* options and keeps others', empty( $left ) && isset( $GLOBALS['opts']['unrelated_option'] ), implode( ',', $left ) );


// ---------- P6: unknown product rejected over REST with HTTP 400 ----------
$_SERVER['REMOTE_ADDR'] = '198.51.100.40';
$GLOBALS['opts']['parambay_settings'] = array( 'crm_adapter' => 'none' );
$rows_before = count( $GLOBALS['rows'] );
$r = $controller->handle_submit_lead( new WP_REST_Request( array_merge( $base, array( 'structure' => 'gazebo-z', 'budgetMidUsd' => 999999 ) ) ) );
check( 'REST rejects unknown product with HTTP 400 parambay_unknown_product', 400 === $r->status && 'parambay_unknown_product' === ( $r->data['code'] ?? '' ) && $rows_before === count( $GLOBALS['rows'] ), json_encode( $r->data ) );

// ---------- P7: client channel / UTM / gclid cannot inflate the server score ----------
$_SERVER['REMOTE_ADDR'] = '198.51.100.41';
$scorer = new ParamBay_Lead_Scorer();
$score_base = array( 'work_email' => 'jmercer@studio-arch.com', 'company' => 'Mercer', 'budget_mid_usd' => 50000, 'timeline' => 'budgeting' );
$direct = $scorer->score( array_merge( $score_base, array( 'channel' => 'Direct' ) ) );
$paid   = $scorer->score( array_merge( $score_base, array( 'channel' => 'Paid Search', 'gclid' => 'Cj0FAKE', 'utm_source' => 'google', 'utm_medium' => 'cpc' ) ) );
$social = $scorer->score( array_merge( $score_base, array( 'channel' => 'Paid Social' ) ) );
check( 'client-claimed Paid Search / gclid does not raise server score', $direct['total'] === $paid['total'] && $direct['total'] === $social['total'], $direct['total'] . ' vs ' . $paid['total'] );
check( 'score labels attribution as self-reported', 'self_reported_attribution' === ( $paid['attribution_trust'] ?? '' ) );
$r = $controller->handle_submit_lead( new WP_REST_Request( array_merge( $base, array( 'channel' => 'Paid Search', 'gclid' => 'Cj0FAKE' ) ) ) );
$utm_saved = json_decode( (string) end( $GLOBALS['rows'] )['utm_json'], true );
check( 'stored attribution is labeled self_reported_attribution', 'self_reported_attribution' === ( $utm_saved['attribution_trust'] ?? '' ) && 'Paid Search' === ( $utm_saved['channel'] ?? '' ), json_encode( $utm_saved ) );

// ---------- P11: public REST response does not leak CRM dispatch payloads ----------
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';
$GLOBALS['opts']['parambay_settings'] = array( 'crm_adapter' => 'hubspot', 'api_token' => 'pat-test' );
$GLOBALS['http_queue'] = array( resp( 201, array( 'id' => '1', 'properties' => array( 'email' => 'jmercer@studio-arch.com' ) ) ) );
$r = $controller->handle_submit_lead( new WP_REST_Request( $base ) );
check( 'REST response omits raw CRM dispatch payload', 201 === $r->status && ! array_key_exists( 'dispatch', $r->data ) && false === strpos( json_encode( $r->data ), 'properties' ), json_encode( $r->data ) );
check( 'REST response reports stored and crm_synced flags', true === ( $r->data['stored'] ?? null ) && true === ( $r->data['crm_synced'] ?? null ) && ! empty( $r->data['leadRef'] ) );

// ---------- P3: encrypted, write-only secrets ----------
if ( ! defined( 'AUTH_KEY' ) ) { define( 'AUTH_KEY', 'smoke-auth-key' ); }
if ( ! defined( 'SECURE_AUTH_KEY' ) ) { define( 'SECURE_AUTH_KEY', 'smoke-secure-auth-key' ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
$enc = ParamBay_Secrets::encrypt( 'pat-super-secret-123' );
check( 'secret is encrypted at rest with parambay_enc_v1 prefix', 0 === strpos( $enc, 'parambay_enc_v1:' ) && false === strpos( $enc, 'pat-super-secret-123' ), $enc );
check( 'encrypted secret decrypts to original', 'pat-super-secret-123' === ParamBay_Secrets::decrypt( $enc ) );
check( 'legacy plaintext secret still readable', 'legacy-plain' === ParamBay_Secrets::decrypt( 'legacy-plain' ) );

$settings_api = new ParamBay_Admin_Settings();
$GLOBALS['opts']['parambay_settings'] = array( 'crm_adapter' => 'hubspot', 'api_token' => 'legacy-hubspot-token', 'sf_client_secret' => '', 'sf_refresh_token' => '' );
$saved = $settings_api->sanitize_settings( array( 'crm_adapter' => 'hubspot', 'api_token' => '', 'sf_client_secret' => 'sf-secret-xyz', 'sf_refresh_token' => 'sf-refresh-xyz' ) );
check( 'legacy plaintext token migrates to encrypted storage on save', ParamBay_Secrets::is_encrypted( $saved['api_token'] ) && 'legacy-hubspot-token' === ParamBay_Secrets::decrypt( $saved['api_token'] ), $saved['api_token'] );
check( 'new secrets are stored encrypted', ParamBay_Secrets::is_encrypted( $saved['sf_client_secret'] ) && false === strpos( $saved['sf_client_secret'], 'sf-secret-xyz' ) && ParamBay_Secrets::is_encrypted( $saved['sf_refresh_token'] ) );
$GLOBALS['opts']['parambay_settings'] = $saved;
$saved2 = $settings_api->sanitize_settings( array( 'crm_adapter' => 'hubspot', 'api_token' => '', 'sf_client_secret' => '', 'sf_refresh_token' => '' ) );
check( 'blank secret inputs preserve existing encrypted secrets', $saved2['api_token'] === $saved['api_token'] && $saved2['sf_client_secret'] === $saved['sf_client_secret'] && $saved2['sf_refresh_token'] === $saved['sf_refresh_token'] );
$runtime = $settings_api->get_settings();
check( 'runtime settings decrypt secrets for CRM adapters', 'legacy-hubspot-token' === $runtime['api_token'] && 'sf-secret-xyz' === $runtime['sf_client_secret'] && 'sf-refresh-xyz' === $runtime['sf_refresh_token'] );

ob_start();
$settings_api->render_token_field();
$settings_api->render_sf_client_secret_field();
$settings_api->render_sf_refresh_token_field();
$html = ob_get_clean();
check( 'settings form never renders stored secrets into HTML', false === strpos( $html, 'legacy-hubspot-token' ) && false === strpos( $html, 'sf-secret-xyz' ) && false === strpos( $html, 'sf-refresh-xyz' ) && false === strpos( $html, 'parambay_enc_v1' ) && 3 === substr_count( $html, 'value=""' ), $html );
check( 'saved secret fields show keep-existing placeholder and clear checkbox', 6 === substr_count( $html, 'Saved (leave blank to keep existing secret)' ) && 3 === substr_count( $html, '[clear_secret]' ) );

$saved3 = $settings_api->sanitize_settings( array( 'crm_adapter' => 'hubspot', 'api_token' => '', 'clear_secret' => array( 'sf_client_secret' => '1' ) ) );
check( 'clear checkbox removes a saved secret', '' === $saved3['sf_client_secret'] && $saved3['api_token'] === $saved['api_token'] );

define( 'PARAMBAY_HUBSPOT_ACCESS_TOKEN', 'const-hubspot-token' );
define( 'PARAMBAY_SALESFORCE_REFRESH_TOKEN', 'const-refresh' );
$runtime = $settings_api->get_settings();
check( 'wp-config.php constants take precedence over DB secrets', 'const-hubspot-token' === $runtime['api_token'] && 'const-refresh' === $runtime['sf_refresh_token'] );
ob_start();
$settings_api->render_token_field();
$html = ob_get_clean();
check( 'constant-defined secret shows Defined in wp-config.php notice', false !== strpos( $html, 'Defined in wp-config.php' ) && false === strpos( $html, 'const-hubspot-token' ), $html );

// Double sanitize pass (WordPress runs sanitize_option in options.php and again in update_option).
$GLOBALS['opts']['parambay_settings'] = $saved2;
$dbl1 = $settings_api->sanitize_settings( array( 'crm_adapter' => 'hubspot', 'api_token' => 'double-pass-secret' ) );
$GLOBALS['opts']['parambay_settings'] = $dbl1;
$dbl2 = $settings_api->sanitize_settings( $dbl1 );
check( 'second sanitize pass does not double-encrypt a new secret', 'double-pass-secret' === ParamBay_Secrets::decrypt( $dbl2['api_token'] ) && 'sf-refresh-xyz' === ParamBay_Secrets::decrypt( $dbl2['sf_refresh_token'] ), ParamBay_Secrets::decrypt( $dbl2['api_token'] ) );

// Cached Salesforce access token encrypted at rest
$sf2 = new ParamBay_Salesforce_Adapter();
delete_option( 'parambay_sf_access_token' );
$GLOBALS['http_queue'] = array( resp( 200, array( 'access_token' => 'fresh-cached', 'instance_url' => 'https://example.my.salesforce.com' ) ), resp( 201, array() ) );
$sf2->dispatch( $lead, array_merge( $sf_settings, array( 'api_token' => '' ) ) );
$cached_raw = (string) get_option( 'parambay_sf_access_token', '' );
check( 'cached Salesforce access token is encrypted at rest', ParamBay_Secrets::is_encrypted( $cached_raw ) && 'fresh-cached' === ParamBay_Secrets::decrypt( $cached_raw ), $cached_raw );
$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array( resp( 201, array() ) );
$d = $sf2->dispatch( $lead, array_merge( $sf_settings, array( 'api_token' => '' ) ) );
check( 'encrypted cached Salesforce token is decrypted for reuse', ! empty( $d['ok'] ) && 'Bearer fresh-cached' === ( $GLOBALS['http_log'][0]['headers']['Authorization'] ?? '' ), json_encode( $GLOBALS['http_log'] ) );

// Webhook HMAC signature
$wh = new ParamBay_Webhook_Adapter();
$GLOBALS['http_log'] = array();
$GLOBALS['http_queue'] = array( resp( 200, array() ) );
$wh->dispatch( $lead, array( 'webhook_url' => 'https://hooks.example.com/pb', 'webhook_secret' => 'whsec' ) );
$sent = $GLOBALS['http_log'][0] ?? array();
check( 'webhook delivery is HMAC signed when a signing secret is set', 'sha256=' . hash_hmac( 'sha256', (string) ( $sent['body'] ?? '' ), 'whsec' ) === ( $sent['headers']['X-ParamBay-Signature'] ?? '' ), json_encode( $sent ) );

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
