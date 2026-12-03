<?php
/**
 * Plugin Name:       JobCapture
 * Plugin URI:        https://pumpitupmarketing.com/jobcapture
 * Description:       Renders completed-job posts pushed from the Job Capture control plane — a self-contained jc_job CPT + shortcode/block for any WordPress site. The standalone counterpart to the Job Capture plugin.
 * Version:           0.3.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Pump It Up Marketing
 * License:           GPL-2.0-or-later
 * Text Domain:       jobcapture
 *
 * @package JobCapture\Plugin
 */

namespace JobCapture\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

define('JOBCAPTURE_VERSION', '0.3.0');
define('JOBCAPTURE_FILE', __FILE__);
define('JOBCAPTURE_DIR', plugin_dir_path(__FILE__));
define('JOBCAPTURE_URL', plugin_dir_url(__FILE__));

require_once JOBCAPTURE_DIR . 'includes/autoload.php';

Plugin::instance()->boot();

register_activation_hook(__FILE__, [Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [Plugin::class, 'deactivate']);
