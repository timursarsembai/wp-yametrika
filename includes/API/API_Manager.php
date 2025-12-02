<?php
/**
 * API Manager для работы с Яндекс.Метрика API
 */

namespace WP_Yametrika\API;

if (!defined('ABSPATH')) {
    exit;
}

class API_Manager {
    
    private $oauth_handler;
    
    const API_BASE_URL = 'https://api-metrika.yandex.net';
    
    public function __construct() {
        $this->oauth_handler = new OAuth_Handler();
    }
    
    /**
     * Выполнить API запрос
     */
    private function make_request($endpoint, $method = 'GET', $body = null) {
        $token = $this->oauth_handler->get_access_token();
        
        if (is_wp_error($token)) {
            return $token;
        }
        
        $url = self::API_BASE_URL . $endpoint;
        
        $args = [
            'method' => $method,
            'headers' => [
                'Authorization' => 'OAuth ' . $token,
                'Content-Type' => 'application/json',
            ],
            'timeout' => 30,
        ];
        
        if ($body && ($method === 'POST' || $method === 'PUT')) {
            $args['body'] = json_encode($body);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $data = json_decode($response_body, true);
        
        // Обработка ошибок API
        if ($response_code !== 200) {
            $error_message = isset($data['message']) ? $data['message'] : __('Ошибка API', 'wp-yametrika');
            return new \WP_Error('api_error', $error_message, ['status' => $response_code]);
        }
        
        return $data;
    }
    
    /**
     * Получить список всех счетчиков пользователя
     */
    public function get_counters() {
        // Проверяем кэш
        $cached = get_transient('wp_yametrika_counters');
        if ($cached !== false) {
            return $cached;
        }
        
        $result = $this->make_request('/management/v1/counters');
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Кэшируем на 1 час
        set_transient('wp_yametrika_counters', $result, HOUR_IN_SECONDS);
        
        return $result;
    }
    
    /**
     * Получить информацию о конкретном счетчике
     */
    public function get_counter($counter_id) {
        $result = $this->make_request('/management/v1/counter/' . intval($counter_id));
        
        return $result;
    }
    
    /**
     * Получить статистику по счетчику
     */
    public function get_statistics($counter_id, $date1, $date2, $metrics = 'ym:s:visits,ym:s:pageviews,ym:s:users,ym:s:bounceRate') {
        // Создаем уникальный ключ для кэша
        $cache_key = 'wp_yametrika_stats_' . md5($counter_id . $date1 . $date2 . $metrics);
        
        // Проверяем кэш
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }
        
        $endpoint = sprintf(
            '/stat/v1/data?id=%d&date1=%s&date2=%s&metrics=%s',
            intval($counter_id),
            sanitize_text_field($date1),
            sanitize_text_field($date2),
            urlencode($metrics)
        );
        
        $result = $this->make_request($endpoint);
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Кэшируем на 12 часов
        set_transient($cache_key, $result, 12 * HOUR_IN_SECONDS);
        
        return $result;
    }
    
    /**
     * Получить популярные страницы
     */
    public function get_popular_pages($counter_id, $date1, $date2, $limit = 10) {
        $cache_key = 'wp_yametrika_pages_' . md5($counter_id . $date1 . $date2);
        
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }
        
        $endpoint = sprintf(
            '/stat/v1/data?id=%d&date1=%s&date2=%s&metrics=ym:pv:pageviews&dimensions=ym:pv:URL&limit=%d&sort=-ym:pv:pageviews',
            intval($counter_id),
            sanitize_text_field($date1),
            sanitize_text_field($date2),
            intval($limit)
        );
        
        $result = $this->make_request($endpoint);
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Кэшируем на 6 часов
        set_transient($cache_key, $result, 6 * HOUR_IN_SECONDS);
        
        return $result;
    }
    
    /**
     * Получить данные по дням для графика
     */
    public function get_daily_statistics($counter_id, $date1, $date2) {
        $cache_key = 'wp_yametrika_daily_' . md5($counter_id . $date1 . $date2);
        
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }
        
        $endpoint = sprintf(
            '/stat/v1/data?id=%d&date1=%s&date2=%s&metrics=ym:s:visits,ym:s:users&dimensions=ym:s:date&group=day',
            intval($counter_id),
            sanitize_text_field($date1),
            sanitize_text_field($date2)
        );
        
        $result = $this->make_request($endpoint);
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        // Кэшируем на 12 часов
        set_transient($cache_key, $result, 12 * HOUR_IN_SECONDS);
        
        return $result;
    }
    
    /**
     * Очистить весь кэш статистики
     */
    public function clear_cache() {
        global $wpdb;
        
        // Удаляем все transients связанные с плагином
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE '_transient_wp_yametrika_%' 
             OR option_name LIKE '_transient_timeout_wp_yametrika_%'"
        );
    }
}
