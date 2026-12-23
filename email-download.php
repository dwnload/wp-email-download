<?php
/**
 * Plugin Name: Email Download
 * Plugin URI: https://github.com/dwnload/wp-email-download
 * Description: Allow users to download any WordPress managed file if they're subscribed to you MailChimp list.
 * Version: 0.10.1
 * Requires at least: 6.7
 * Tested up to: 7.1
 * Requires PHP: 8.4
 * Author: Austin Passy
 * Author URI: https://austin.passy.co
 * Text Domain: email-download
 * Domain Path: /languages
 * GitHub Plugin URI: https://github.com/dwnload/wp-email-download
 * Primary Branch: develop
 * Release Asset: true
 * Copyright (c) 2019 - 2026 Passy.co, LLC (https://passy.co/)
 */

use Dwnload\WpEmailDownload\EmailDownload;
use function Dwnload\WpEmailDownload\php_version_text;

if (PHP_VERSION_ID >= 80400) {
    if (
        file_exists(__DIR__ . '/vendor/autoload.php') &&
        !defined('Dwnload\WpEmailDownload\PLUGIN_NAME')
    ) {
        require_once __DIR__ . '/vendor/autoload.php';
    }

    EmailDownload::setFile(__FILE__);
    // This file must parse on older PHP so it can show the version notice: keep the parentheses.
    // phpcs:ignore TheFrostyCodingStandard.PHP.ParenthesesAroundNew.Unnecessary
    (new EmailDownload())->hookup();
} else {
    require_once __DIR__ . '/src/includes/functions.php';
    if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
        WP_CLI::warning(php_version_text());
    } else {
        add_action('admin_notices', '\Dwnload\WpEmailDownload\version_error');
    }
}
