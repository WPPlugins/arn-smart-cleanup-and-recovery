<?php
/**
 * Plugin Name: ARN Smart Cleanup and Recovery
 * Description: Guarded WordPress maintenance and recovery. Scan, review, verify, clean and audit your site's database, with backups, snapshots and rollback.
 * Author: ARN Smart
 * Author URI: https://arnsmart.com
 * Plugin URI: https://arnsmart.com/dualfix/
 * Text Domain: arn-smart-cleanup-and-recovery
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('ARNSMTCLARC_VERSION')) { define('ARNSMTCLARC_VERSION', '1.0.0'); }
if (!defined('ARNSMTCLARC_FILE')) { define('ARNSMTCLARC_FILE', __FILE__); }
if (!defined('ARNSMTCLARC_PATH')) { define('ARNSMTCLARC_PATH', plugin_dir_path(__FILE__)); }
if (!defined('ARNSMTCLARC_URL')) { define('ARNSMTCLARC_URL', plugin_dir_url(__FILE__)); }
if (!defined('ARNSMTCLARC_BASENAME')) { define('ARNSMTCLARC_BASENAME', plugin_basename(__FILE__)); }

require_once ARNSMTCLARC_PATH . 'includes/core/autoloader.php';
ARNSMTCLARC_Autoloader::register();

register_activation_hook(__FILE__, array('ARNSMTCLARC_Activator', 'activate'));
register_deactivation_hook(__FILE__, array('ARNSMTCLARC_Deactivator', 'deactivate'));

add_action('plugins_loaded', static function () {
    ARNSMTCLARC_Plugin::instance()->run();
});
