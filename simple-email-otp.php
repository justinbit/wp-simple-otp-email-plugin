<?php
/**
 * Plugin Name: Simple Email OTP
 * Description: Adds Two-Factor Authentication via Email. Checks credentials first, then demands OTP.
 * Version: 1.0.0
 * Author: T3 Chat
 * Text Domain: simple-email-otp
 * Requires PHP: 8.2
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('SEO_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SEO_PLUGIN_PATH', plugin_dir_path(__FILE__));

require_once SEO_PLUGIN_PATH . 'includes/class-otp-auth.php';

// Initialize the plugin
new \SimpleEmailOTP\OTP_Auth();