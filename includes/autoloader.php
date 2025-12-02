<?php
/**
 * Autoloader для классов плагина
 */

namespace WP_Yametrika;

if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(function ($class) {
    // Префикс namespace плагина
    $prefix = 'WP_Yametrika\\';
    
    // Базовая директория для namespace
    $base_dir = WP_YAMETRIKA_PLUGIN_DIR . 'includes/';
    
    // Проверяем, использует ли класс наш namespace
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    // Получаем относительное имя класса
    $relative_class = substr($class, $len);
    
    // Заменяем namespace разделители на разделители директорий
    // и добавляем .php
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    // Если файл существует, подключаем его
    if (file_exists($file)) {
        require $file;
    }
});
