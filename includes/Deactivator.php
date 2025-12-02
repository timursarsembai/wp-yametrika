<?php
/**
 * Класс деактивации плагина
 */

namespace WP_Yametrika;

if (!defined('ABSPATH')) {
    exit;
}

class Deactivator {
    
    /**
     * Действия при деактивации плагина
     */
    public static function deactivate() {
        // Очистка кэша
        delete_transient('wp_yametrika_counters');
        delete_transient('wp_yametrika_statistics');
        
        flush_rewrite_rules();
    }
}
