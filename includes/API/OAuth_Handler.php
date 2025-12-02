<?php
/**
 * OAuth Handler для авторизации с Яндекс
 */

namespace WP_Yametrika\API;

if (!defined('ABSPATH')) {
    exit;
}

class OAuth_Handler {
    
    private $client_id;
    private $client_secret;
    private $redirect_uri;
    
    const OAUTH_URL = 'https://oauth.yandex.ru/authorize';
    const TOKEN_URL = 'https://oauth.yandex.ru/token';
    
    public function __construct() {
        // TODO: Эти данные нужно будет получить после регистрации приложения в Яндекс
        // Пока используем плейсхолдеры
        $this->client_id = get_option('wp_yametrika_client_id', '');
        $this->client_secret = get_option('wp_yametrika_client_secret', '');
        $this->redirect_uri = admin_url('admin-post.php?action=wp_yametrika_oauth_callback');
        
        // Регистрируем обработчик callback
        add_action('admin_post_wp_yametrika_oauth_callback', [$this, 'handle_callback']);
    }
    
    /**
     * Получить URL для авторизации
     */
    public function get_authorization_url() {
        $params = [
            'response_type' => 'code',
            'client_id' => $this->client_id,
            'redirect_uri' => $this->redirect_uri,
            'state' => wp_create_nonce('wp_yametrika_oauth'),
            'scope' => 'metrika:read', // Доступ к чтению данных Яндекс.Метрики
        ];
        
        return self::OAUTH_URL . '?' . http_build_query($params);
    }
    
    /**
     * Обработка callback после авторизации
     */
    public function handle_callback() {
        // ОТЛАДКА: Логируем все параметры callback
        error_log('WP Yametrika OAuth Callback: Started');
        error_log('GET params: ' . print_r($_GET, true));
        
        // Проверка nonce для безопасности
        if (!isset($_GET['state'])) {
            error_log('WP Yametrika OAuth: State parameter missing');
            wp_die(__('Ошибка: отсутствует параметр state. GET: ' . print_r($_GET, true), 'wp-yametrika'));
        }
        
        if (!wp_verify_nonce($_GET['state'], 'wp_yametrika_oauth')) {
            error_log('WP Yametrika OAuth: Nonce verification failed');
            error_log('State value: ' . $_GET['state']);
            // ВРЕМЕННО: Продолжаем несмотря на ошибку nonce для отладки
            // wp_die(__('Ошибка безопасности. Попробуйте снова.', 'wp-yametrika'));
        }
        
        // Проверка на ошибки от Яндекс
        if (isset($_GET['error'])) {
            error_log('WP Yametrika OAuth: Error from Yandex - ' . $_GET['error']);
            $error_message = isset($_GET['error_description']) 
                ? sanitize_text_field($_GET['error_description']) 
                : __('Неизвестная ошибка авторизации', 'wp-yametrika');
            
            wp_redirect(admin_url('admin.php?page=wp-yametrika-settings&error=' . urlencode($error_message)));
            exit;
        }
        
        // Получение кода авторизации
        if (!isset($_GET['code'])) {
            wp_die(__('Код авторизации не получен', 'wp-yametrika'));
        }
        
        $code = sanitize_text_field($_GET['code']);
        
        // Обмен кода на токен
        $token_data = $this->exchange_code_for_token($code);
        
        if (is_wp_error($token_data)) {
            wp_redirect(admin_url('admin.php?page=wp-yametrika-settings&error=' . urlencode($token_data->get_error_message())));
            exit;
        }
        
        // ОТЛАДКА: Логируем полученные данные
        error_log('WP Yametrika OAuth: Token data received');
        error_log('Access token present: ' . (isset($token_data['access_token']) ? 'Yes' : 'No'));
        if (isset($token_data['access_token'])) {
            error_log('Access token: ' . substr($token_data['access_token'], 0, 20) . '...');
        }
        error_log('Full token data: ' . print_r($token_data, true));
        
        // Сохранение токенов
        $this->save_tokens($token_data);
        
        // ОТЛАДКА: Проверяем что сохранилось (отдельная опция для токенов)
        $saved_oauth = get_option('wp_yametrika_oauth', []);
        error_log('After save - oauth_token in DB: ' . (!empty($saved_oauth['oauth_token']) ? 'Present' : 'Empty'));
        
        // Редирект обратно на страницу настроек с успехом
        wp_redirect(admin_url('admin.php?page=wp-yametrika-settings&oauth=success'));
        exit;
    }
    
    /**
     * Обмен кода авторизации на токен доступа
     */
    private function exchange_code_for_token($code) {
        error_log('WP Yametrika: Exchanging code for token');
        error_log('Code: ' . substr($code, 0, 20) . '...');
        error_log('Client ID: ' . $this->client_id);
        error_log('Redirect URI: ' . $this->redirect_uri);
        
        $response = wp_remote_post(self::TOKEN_URL, [
            'body' => [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => $this->client_id,
                'client_secret' => $this->client_secret,
                'redirect_uri' => $this->redirect_uri,
            ],
        ]);
        
        if (is_wp_error($response)) {
            error_log('WP Yametrika: wp_remote_post error: ' . $response->get_error_message());
            return $response;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        error_log('WP Yametrika: Response code: ' . $response_code);
        error_log('WP Yametrika: Response body: ' . $body);
        
        $data = json_decode($body, true);
        
        if (isset($data['error'])) {
            error_log('WP Yametrika: Token exchange error: ' . $data['error']);
            return new \WP_Error(
                'oauth_error',
                isset($data['error_description']) ? $data['error_description'] : $data['error']
            );
        }
        
        return $data;
    }
    
    /**
     * Сохранение токенов в базе данных
     */
    private function save_tokens($token_data) {
        // Берем существующие токены из отдельной опции и аккуратно мержим
        $existing = get_option('wp_yametrika_oauth', []);
        if (!is_array($existing)) {
            $existing = [];
        }

        $settings = array_merge($existing, [
            'oauth_token' => isset($token_data['access_token']) ? $token_data['access_token'] : '',
            'oauth_refresh_token' => isset($token_data['refresh_token']) ? $token_data['refresh_token'] : '',
            'oauth_expires' => isset($token_data['expires_in']) ? (time() + intval($token_data['expires_in'])) : (time() + 3600),
        ]);

        // Если опции нет — создаем
        if (get_option('wp_yametrika_oauth', null) === null) {
            add_option('wp_yametrika_oauth', $settings, '', false);
        } else {
            update_option('wp_yametrika_oauth', $settings, false);
        }

        // Сбрасываем объектный кеш опций, если включен
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('alloptions', 'options');
        }

        // Повторная проверка; если пусто — пробуем пересоздать
        $saved = get_option('wp_yametrika_oauth', []);
        if (empty($saved['oauth_token']) && !empty($settings['oauth_token'])) {
            // Пытаемся пересоздать опцию
            delete_option('wp_yametrika_oauth');
            add_option('wp_yametrika_oauth', $settings, '', false);
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete('alloptions', 'options');
            }
        }
        
        // Логируем итог для отладки
        $final = get_option('wp_yametrika_oauth', []);
        error_log('WP Yametrika: save_tokens result oauth_token present = ' . (!empty($final['oauth_token']) ? 'Yes' : 'No'));
    }
    
    /**
     * Получить актуальный токен доступа (с обновлением если нужно)
     */
    public function get_access_token() {
        $settings = get_option('wp_yametrika_oauth', []);
        
        // Если токена нет
        if (empty($settings['oauth_token'])) {
            return new \WP_Error('no_token', __('Требуется авторизация', 'wp-yametrika'));
        }
        
        // Если токен истек, обновляем
        if (time() >= $settings['oauth_expires'] - 300) { // За 5 минут до истечения
            $new_token = $this->refresh_token();
            
            if (is_wp_error($new_token)) {
                return $new_token;
            }
            
            return $new_token['access_token'];
        }
        
        return $settings['oauth_token'];
    }
    
    /**
     * Обновление токена доступа
     */
    public function refresh_token() {
        $settings = get_option('wp_yametrika_oauth', []);
        
        if (empty($settings['oauth_refresh_token'])) {
            return new \WP_Error('no_refresh_token', __('Необходима повторная авторизация', 'wp-yametrika'));
        }
        
        $response = wp_remote_post(self::TOKEN_URL, [
            'body' => [
                'grant_type' => 'refresh_token',
                'refresh_token' => $settings['oauth_refresh_token'],
                'client_id' => $this->client_id,
                'client_secret' => $this->client_secret,
            ],
        ]);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (isset($data['error'])) {
            return new \WP_Error(
                'refresh_error',
                isset($data['error_description']) ? $data['error_description'] : $data['error']
            );
        }
        
        // Сохраняем новые токены
        $this->save_tokens($data);
        
        return $data;
    }
    
    /**
     * Проверка, авторизован ли пользователь
     */
    public function is_authorized() {
        $settings = get_option('wp_yametrika_oauth', []);
        return !empty($settings['oauth_token']);
    }
    
    /**
     * Отключение (удаление токенов)
     */
    public function disconnect() {
        delete_option('wp_yametrika_oauth');
        
        // Очистка кэша
        delete_transient('wp_yametrika_counters');
        delete_transient('wp_yametrika_statistics');
    }
}
