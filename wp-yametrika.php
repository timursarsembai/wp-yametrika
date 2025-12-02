<?php
/**
 * Plugin Name: WP Yandex Metrika
 * Plugin URI: https://github.com/yourusername/wp-yametrika
 * Description: Интеграция WordPress с Яндекс.Метрикой через OAuth с автоматическим подбором счетчика и дашбордом статистики
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://yourwebsite.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-yametrika
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

// Если файл вызван напрямую, выходим
if (!defined('ABSPATH')) {
    exit;
}

// Константы плагина
define('WP_YAMETRIKA_VERSION', '1.0.0');
define('WP_YAMETRIKA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WP_YAMETRIKA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WP_YAMETRIKA_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Подключаем autoloader
require_once WP_YAMETRIKA_PLUGIN_DIR . 'includes/autoloader.php';

// Хуки активации и деактивации
register_activation_hook(__FILE__, ['WP_Yametrika\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['WP_Yametrika\Deactivator', 'deactivate']);

// Инициализация плагина
function wp_yametrika_init() {
    $plugin = new WP_Yametrika\Plugin();
    $plugin->run();
}

add_action('plugins_loaded', 'wp_yametrika_init');
