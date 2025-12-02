<?php
/**
 * Counter Manager - Управление счетчиками и автоматический подбор
 */

namespace WP_Yametrika\API;

if (!defined('ABSPATH')) {
    exit;
}

class Counter_Manager {
    
    private $api_manager;
    
    public function __construct() {
        $this->api_manager = new API_Manager();
    }
    
    /**
     * Нормализация домена для сравнения
     */
    private function normalize_domain($url) {
        $parsed = parse_url($url);
        $host = isset($parsed['host']) ? $parsed['host'] : $url;
        
        // Убираем www
        $host = preg_replace('/^www\./', '', $host);
        
        return strtolower(trim($host));
    }
    
    /**
     * Проверка совпадения доменов
     */
    private function domains_match($domain1, $domain2) {
        return $this->normalize_domain($domain1) === $this->normalize_domain($domain2);
    }
    
    /**
     * Автоматический поиск подходящего счетчика
     */
    public function find_matching_counter() {
        $counters_data = $this->api_manager->get_counters();
        
        if (is_wp_error($counters_data)) {
            return $counters_data;
        }
        
        // Получаем текущий URL сайта
        $current_site = get_site_url();
        $current_domain = $this->normalize_domain($current_site);
        
        // Ищем счетчики
        if (!isset($counters_data['counters']) || empty($counters_data['counters'])) {
            return new \WP_Error('no_counters', __('У вас нет счетчиков Яндекс.Метрики', 'wp-yametrika'));
        }
        
        $counters = $counters_data['counters'];
        $matching_counters = [];
        
        // Ищем точные совпадения
        foreach ($counters as $counter) {
            $counter_site = isset($counter['site']) ? $counter['site'] : '';
            $counter_domain = $this->normalize_domain($counter_site);
            
            if ($this->domains_match($current_domain, $counter_domain)) {
                $matching_counters[] = $counter;
            }
        }
        
        // Если найдены совпадающие счетчики
        if (!empty($matching_counters)) {
            // Если один - возвращаем его
            if (count($matching_counters) === 1) {
                return [
                    'type' => 'single_match',
                    'counter' => $matching_counters[0],
                    'all_counters' => $counters,
                ];
            }
            
            // Если несколько - предлагаем выбрать
            return [
                'type' => 'multiple_matches',
                'matching_counters' => $matching_counters,
                'all_counters' => $counters,
            ];
        }
        
        // Если совпадений нет - показываем все счетчики для ручного выбора
        return [
            'type' => 'no_match',
            'all_counters' => $counters,
            'current_domain' => $current_domain,
        ];
    }
    
    /**
     * Автоматический выбор и сохранение счетчика
     */
    public function auto_select_counter() {
        $result = $this->find_matching_counter();
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Если найдено точное одно совпадение - автоматически выбираем
        if ($result['type'] === 'single_match') {
            $counter = $result['counter'];
            $this->save_selected_counter($counter['id']);
            
            return [
                'success' => true,
                'message' => sprintf(
                    __('Автоматически выбран счетчик: %s (ID: %s)', 'wp-yametrika'),
                    esc_html($counter['name']),
                    esc_html($counter['id'])
                ),
                'counter' => $counter,
            ];
        }
        
        // Если несколько совпадений или нет совпадений - требуется ручной выбор
        return [
            'success' => false,
            'requires_selection' => true,
            'result' => $result,
        ];
    }
    
    /**
     * Сохранить выбранный счетчик
     */
    public function save_selected_counter($counter_id) {
        // Храним выбранный счётчик отдельно, чтобы форма настроек не затирала значение
        update_option('wp_yametrika_counter_selected', intval($counter_id));
        
        // Очищаем кэш статистики при смене счетчика
        $this->api_manager->clear_cache();
        
        return true;
    }
    
    /**
     * Получить текущий выбранный счетчик
     */
    public function get_selected_counter() {
        $counter_id = get_option('wp_yametrika_counter_selected', 0);
        return intval($counter_id);
    }
    
    /**
     * Получить информацию о выбранном счетчике
     */
    public function get_selected_counter_info() {
        $counter_id = $this->get_selected_counter();
        
        if (empty($counter_id)) {
            return null;
        }
        
        // Сначала пытаемся найти в кэшированном списке
        $counters_data = $this->api_manager->get_counters();
        
        if (!is_wp_error($counters_data) && isset($counters_data['counters'])) {
            foreach ($counters_data['counters'] as $counter) {
                if (intval($counter['id']) === $counter_id) {
                    return $counter;
                }
            }
        }
        
        // Если не найден в списке, запрашиваем отдельно
        $counter_info = $this->api_manager->get_counter($counter_id);
        
        if (is_wp_error($counter_info)) {
            return null;
        }
        
        return isset($counter_info['counter']) ? $counter_info['counter'] : $counter_info;
    }
    
    /**
     * Проверить, настроен ли счетчик
     */
    public function is_counter_configured() {
        return $this->get_selected_counter() > 0;
    }
    
    /**
     * Получить все счетчики пользователя
     */
    public function get_all_counters() {
        $counters_data = $this->api_manager->get_counters();
        
        if (is_wp_error($counters_data)) {
            return $counters_data;
        }
        
        return isset($counters_data['counters']) ? $counters_data['counters'] : [];
    }
    
    /**
     * Обновить список счетчиков (очистить кэш и получить заново)
     */
    public function refresh_counters() {
        delete_transient('wp_yametrika_counters');
        return $this->get_all_counters();
    }
}
