<?php
/**
 * Класс активации плагина
 */

namespace WP_Yametrika;

if (!defined('ABSPATH')) {
    exit;
}

class Activator {
    
    /**
     * Действия при активации плагина
     */
    public static function activate() {
        // Проверка минимальной версии WordPress
        if (version_compare(get_bloginfo('version'), '5.0', '<')) {
            wp_die(__('Для этого плагина требуется WordPress версии 5.0 или выше.', 'wp-yametrika'));
        }
        
        // Проверка минимальной версии PHP
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            wp_die(__('Для этого плагина требуется PHP версии 7.4 или выше.', 'wp-yametrika'));
        }
        
        // Создание опций по умолчанию
        add_option('wp_yametrika_settings', [
            'counter_id' => '',
            'oauth_token' => '',
            'oauth_refresh_token' => '',
            'oauth_expires' => 0,
            'selected_counter' => '',
            'exclude_admins' => true,
            'auto_detect' => true,
        ]);
        
        // Очистка кэша
        flush_rewrite_rules();
    }
}
