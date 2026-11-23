<?php
/**
 * Plugin Name: Generator QR do przelewu
 * Description: Kod QR do przelewu w standardzie 2D Związku Banków Polskich. Shortcode [QR2DZBP].
 * Version: 1.1.0
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * License: GPL-3.0-or-later
 * Text Domain: generator-qr-2d-zrp
 */

namespace QR2DZBP;

defined('ABSPATH') || exit;

const VERSION = '1.1.0';
const PLUGIN_FILE = __FILE__;
const OPTION = 'qr2dzbp_settings';
const SLUG = 'generator-qr-2d-zrp';

require_once __DIR__ . '/includes/payment.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/frontend.php';

add_action('admin_init', __NAMESPACE__ . '\\register_settings');
add_action('admin_menu', __NAMESPACE__ . '\\add_settings_page');
add_action('admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_settings_assets');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\register_assets');
add_action('init', static function (): void {
    add_shortcode('QR2DZBP', __NAMESPACE__ . '\\render_shortcode');
});
add_action('wp_ajax_qr2dzbp_payment', __NAMESPACE__ . '\\serve_payment');
add_action('wp_ajax_nopriv_qr2dzbp_payment', __NAMESPACE__ . '\\serve_payment');
