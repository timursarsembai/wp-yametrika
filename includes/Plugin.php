<?php
/**
 * Главный класс плагина
 */

namespace WP_Yametrika;

if (!defined('ABSPATH')) {
    exit;
}

class Plugin {
    
    /**
     * Инициализация компонентов плагина
     */
    public function run() {
        // Загрузка текстового домена для локализации
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        
        // Инициализация админ-части
        if (is_admin()) {
            $admin = new Admin\Settings();
            $dashboard = new Admin\Dashboard();
            $reports = new Admin\Reports();
        }
        
        // Инициализация фронтенда (вставка счетчика)
        $frontend = new Frontend\Counter();
        // Принимаем OAuth callback даже без авторизованной админ-сессии
        add_action('admin_post_nopriv_wp_yametrika_oauth_callback', [new \WP_Yametrika\API\OAuth_Handler(), 'handle_callback']);
    }
    
    /**
     * Загрузка текстового домена
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'wp-yametrika',
            false,
            dirname(WP_YAMETRIKA_PLUGIN_BASENAME) . '/languages'
        );
    }
}
