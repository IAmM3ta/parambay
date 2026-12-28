<?php
/**
 * Plugin Name:       ParamBay 3D Configurator & CRM Engine
 * Plugin URI:        https://github.com/IAmM3ta/parambay
 * Description:       Theme-independent parametric 3D product configurator shortcode with live UTM/GCLID attribution, deterministic PHP lead scoring, local lead storage with CSV export, honeypot and rate-limit spam protection, server-side estimate validation, email notifications, and pluggable CRM adapters (HubSpot upsert, Salesforce OAuth refresh, Generic Webhook).
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Metta
 * Author URI:        https://m0rphos.vercel.app
 * License:           MIT
 * Text Domain:       parambay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PARAMBAY_VERSION', '1.2.0' );
define( 'PARAMBAY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PARAMBAY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PARAMBAY_PLUGIN_DIR . 'includes/interface-parambay-crm-adapter.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-hubspot-adapter.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-salesforce-adapter.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-webhook-adapter.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-lead-scorer.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-lead-store.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-rate-limiter.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-pricing-validator.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-notifier.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-secrets.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-admin-settings.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-leads-admin.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-rest-controller.php';
require_once PARAMBAY_PLUGIN_DIR . 'includes/class-parambay-plugin.php';

register_activation_hook( __FILE__, array( 'ParamBay_Plugin', 'activate' ) );

ParamBay_Plugin::boot();
