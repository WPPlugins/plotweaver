<?php
/**
 * Plugin Name:       PlotWeaver
 * Plugin URI:        https://github.com/PlotweaverAI/plotweaver-wordpress
 * Description:       Let readers listen to your posts in Yorùbá, Hausa, Igbo, Nigerian Pidgin, Nigerian English and more African languages, voiced by PlotWeaver.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            PlotWeaver
 * Author URI:        https://www.plotweaver.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       plotweaver
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

define( 'PLOTWEAVER_VERSION', '0.1.0' );
define( 'PLOTWEAVER_FILE', __FILE__ );
define( 'PLOTWEAVER_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLOTWEAVER_URL', plugin_dir_url( __FILE__ ) );

require_once PLOTWEAVER_DIR . 'includes/class-plotweaver-settings.php';
require_once PLOTWEAVER_DIR . 'includes/class-plotweaver-api.php';
require_once PLOTWEAVER_DIR . 'includes/class-plotweaver-text.php';
require_once PLOTWEAVER_DIR . 'includes/class-plotweaver-audio.php';
require_once PLOTWEAVER_DIR . 'includes/class-plotweaver-player.php';
require_once PLOTWEAVER_DIR . 'includes/class-plotweaver-admin.php';

PlotWeaver_Settings::init();
PlotWeaver_Audio::init();
PlotWeaver_Player::init();
PlotWeaver_Admin::init();

register_deactivation_hook( __FILE__, array( 'PlotWeaver_Audio', 'deactivate' ) );
