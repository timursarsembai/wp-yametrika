<?php
/**
 * Frontend Counter - Вставка кода счетчика на фронтенде
 */

namespace WP_Yametrika\Frontend;

use WP_Yametrika\API\Counter_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Counter {
    
    private $counter_manager;
    
    public function __construct() {
        $this->counter_manager = new Counter_Manager();
        
        // Добавляем счетчик в head
        add_action('wp_head', [$this, 'insert_counter_code'], 10);
    }
    
    /**
     * Вставка кода счетчика
     */
    public function insert_counter_code() {
        // Проверяем, настроен ли счетчик
        if (!$this->counter_manager->is_counter_configured()) {
            error_log('WP Yametrika Frontend: counter not configured');
            return;
        }
        
        // Проверяем настройку исключения админов
        if ($this->should_exclude_user()) {
            error_log('WP Yametrika Frontend: excluded current user from tracking');
            return;
        }
        
        // Получаем ID счетчика
        $counter_id = $this->counter_manager->get_selected_counter();
        
        if (empty($counter_id)) {
            error_log('WP Yametrika Frontend: selected_counter is empty');
            return;
        }
        
        error_log('WP Yametrika Frontend: injecting counter id ' . $counter_id);
        // Генерируем и выводим код счетчика
        echo $this->generate_counter_code($counter_id);
    }
    
    /**
     * Генерация кода счетчика Яндекс.Метрики
     */
    private function generate_counter_code($counter_id) {
        $counter_id = intval($counter_id);
        
        // Стандартный код счетчика Яндекс.Метрики
        $code = "
<!-- Yandex.Metrika counter -->
<script type=\"text/javascript\">
   (function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
   m[i].l=1*new Date();
   for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}
   k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})
   (window, document, \"script\", \"https://mc.yandex.ru/metrika/tag.js\", \"ym\");

   ym({$counter_id}, \"init\", {
        clickmap:true,
        trackLinks:true,
        accurateTrackBounce:true,
        webvisor:true
   });
</script>
<noscript><div><img src=\"https://mc.yandex.ru/watch/{$counter_id}\" style=\"position:absolute; left:-9999px;\" alt=\"\" /></div></noscript>
<!-- /Yandex.Metrika counter -->
";
        
        return $code;
    }
    
    /**
     * Проверка, нужно ли исключить текущего пользователя
     */
    private function should_exclude_user() {
        $settings = get_option('wp_yametrika_settings', []);
        $exclude_admins = isset($settings['exclude_admins']) ? $settings['exclude_admins'] : true;
        
        // Если опция включена и пользователь - администратор
        if ($exclude_admins && current_user_can('manage_options')) {
            return true;
        }
        
        return false;
    }
}
