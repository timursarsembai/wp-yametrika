<?php
/**
 * Admin Settings - Страница настроек плагина
 */

namespace WP_Yametrika\Admin;

use WP_Yametrika\API\OAuth_Handler;
use WP_Yametrika\API\Counter_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Settings {
    
    private $oauth_handler;
    private $counter_manager;
    
    public function __construct() {
        $this->oauth_handler = new OAuth_Handler();
        $this->counter_manager = new Counter_Manager();
        
        // Добавляем меню в админке
        add_action('admin_menu', [$this, 'add_admin_menu']);
        
        // Регистрируем настройки
        add_action('admin_init', [$this, 'register_settings']);
        
        // Обработка действий
        add_action('admin_post_wp_yametrika_disconnect', [$this, 'handle_disconnect']);
        add_action('admin_post_wp_yametrika_select_counter', [$this, 'handle_select_counter']);
        add_action('admin_post_wp_yametrika_refresh_counters', [$this, 'handle_refresh_counters']);
        
        // Подключаем стили
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }
    
    /**
     * Добавить меню в админке
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Яндекс.Метрика', 'wp-yametrika'),
            __('Яндекс.Метрика', 'wp-yametrika'),
            'manage_options',
            'wp-yametrika-settings',
            [$this, 'render_settings_page'],
            'dashicons-chart-area',
            80
        );
    }
    
    /**
     * Регистрация настроек
     */
    public function register_settings() {
        // Регистрируем отдельные опции для Client ID и Secret
        register_setting('wp_yametrika_oauth_group', 'wp_yametrika_client_id', [
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        
        register_setting('wp_yametrika_oauth_group', 'wp_yametrika_client_secret', [
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        
        register_setting('wp_yametrika_settings_group', 'wp_yametrika_settings', [
            'sanitize_callback' => [$this, 'sanitize_settings'],
        ]);
    }
    
    /**
     * Санитизация настроек
     */
    public function sanitize_settings($input) {
        $sanitized = [];
        
        if (isset($input['exclude_admins'])) {
            $sanitized['exclude_admins'] = (bool) $input['exclude_admins'];
        }
        
        // Сохраняем существующие OAuth данные
        $existing = get_option('wp_yametrika_settings', []);
        $sanitized['oauth_token'] = isset($existing['oauth_token']) ? $existing['oauth_token'] : '';
        $sanitized['oauth_refresh_token'] = isset($existing['oauth_refresh_token']) ? $existing['oauth_refresh_token'] : '';
        $sanitized['oauth_expires'] = isset($existing['oauth_expires']) ? $existing['oauth_expires'] : 0;
        $sanitized['selected_counter'] = isset($existing['selected_counter']) ? $existing['selected_counter'] : '';
        
        return $sanitized;
    }
    

    
    /**
     * Рендер страницы настроек
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Обработка сообщений
        $this->display_admin_notices();
        
        ?>
        <div class="wrap wp-yametrika-settings">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php 
            // Отладка: показываем текущий статус
            $is_auth = $this->oauth_handler->is_authorized();
            $oauth = get_option('wp_yametrika_oauth', []);
            ?>
            
            <!-- Временная отладочная информация -->
            <div class="notice notice-info">
                <p><strong>Отладка:</strong></p>
                <ul>
                    <li>Авторизован: <?php echo $is_auth ? 'Да ✓' : 'Нет ✗'; ?></li>
                        <li>OAuth токен: <?php echo !empty($oauth['oauth_token']) ? 'Есть' : 'Отсутствует'; ?></li>
                        <?php $selected = get_option('wp_yametrika_counter_selected', 0); ?>
                        <li>Счётчик выбран: <?php echo $selected ? 'Да (' . intval($selected) . ')' : 'Нет'; ?></li>
                </ul>
            </div>
            
            <?php if ($is_auth): ?>
                <!-- Авторизован -->
                <?php $this->render_authorized_state(); ?>
            <?php else: ?>
                <!-- Не авторизован -->
                <?php $this->render_unauthorized_state(); ?>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Рендер состояния "не авторизован"
     */
    private function render_unauthorized_state() {
        ?>
        <div class="wp-yametrika-oauth-section">
            <h2><?php _e('Подключение к Яндекс.Метрике', 'wp-yametrika'); ?></h2>
            
            <div class="notice notice-info inline">
                <p><?php _e('Для начала работы необходимо авторизоваться через Яндекс и предоставить доступ к вашим счетчикам.', 'wp-yametrika'); ?></p>
            </div>
            
            <div class="wp-yametrika-setup-instructions">
                <h3><?php _e('Инструкция по настройке:', 'wp-yametrika'); ?></h3>
                <ol>
                    <li><?php _e('Перейдите на <a href="https://oauth.yandex.ru/" target="_blank">страницу Яндекс OAuth</a> и нажмите "Создать приложение"', 'wp-yametrika'); ?></li>
                    <li><?php _e('Выберите тип приложения: <strong>"Для авторизации пользователей"</strong>', 'wp-yametrika'); ?></li>
                    <li><?php _e('Укажите название приложения (например, "WordPress Метрика") и загрузите иконку (любое изображение минимум 120×120 px)', 'wp-yametrika'); ?></li>
                    <li><?php _e('В разделе "Платформы" выберите <strong>"Веб-сервисы"</strong>', 'wp-yametrika'); ?></li>
                    <li><?php printf(__('Укажите Redirect URI: <code>%s</code>', 'wp-yametrika'), admin_url('admin-post.php?action=wp_yametrika_oauth_callback')); ?></li>
                    <li><?php _e('В разделе "Права доступа" в строке поиска введите <strong>"metrika"</strong> и выберите: <strong>"Получение статистики, чтение параметров своих и доверенных счётчиков (metrika:read)"</strong>', 'wp-yametrika'); ?></li>
                    <li><?php _e('Сохраните приложение и скопируйте <strong>Client ID</strong> и <strong>Client Secret</strong>', 'wp-yametrika'); ?></li>
                    <li><?php _e('Введите их в поля ниже, сохраните и нажмите кнопку "Подключить Яндекс.Метрику"', 'wp-yametrika'); ?></li>
                </ol>
                <div class="notice notice-info inline" style="margin-top: 15px;">
                    <p><strong><?php _e('Важно:', 'wp-yametrika'); ?></strong> <?php _e('Обязательно найдите и выберите доступ "metrika:read" через поиск в разделе "Права доступа". Без этого доступа плагин не сможет получать статистику из Яндекс.Метрики.', 'wp-yametrika'); ?></p>
                </div>
            </div>
            
            <form method="post" action="options.php">
                <?php settings_fields('wp_yametrika_oauth_group'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="wp_yametrika_client_id"><?php _e('Client ID', 'wp-yametrika'); ?></label>
                        </th>
                        <td>
                            <?php $client_id = get_option('wp_yametrika_client_id', ''); ?>
                            <input type="text" id="wp_yametrika_client_id" name="wp_yametrika_client_id" value="<?php echo esc_attr($client_id); ?>" class="regular-text" required />
                            <p class="description"><?php _e('Получите Client ID после регистрации приложения в Яндекс', 'wp-yametrika'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="wp_yametrika_client_secret"><?php _e('Client Secret', 'wp-yametrika'); ?></label>
                        </th>
                        <td>
                            <?php $client_secret = get_option('wp_yametrika_client_secret', ''); ?>
                            <input type="password" id="wp_yametrika_client_secret" name="wp_yametrika_client_secret" value="<?php echo esc_attr($client_secret); ?>" class="regular-text" required />
                            <p class="description"><?php _e('Client Secret из настроек приложения Яндекс', 'wp-yametrika'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(__('Сохранить и продолжить', 'wp-yametrika')); ?>
            </form>
            
            <?php if (!empty(get_option('wp_yametrika_client_id')) && !empty(get_option('wp_yametrika_client_secret'))): ?>
                <hr />
                <a href="<?php echo esc_url($this->oauth_handler->get_authorization_url()); ?>" class="button button-primary button-hero">
                    <?php _e('Подключить Яндекс.Метрику', 'wp-yametrika'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Рендер состояния "авторизован"
     */
    private function render_authorized_state() {
        ?>
        <div class="notice notice-success inline">
            <p><?php _e('✓ Вы успешно подключены к Яндекс.Метрике', 'wp-yametrika'); ?></p>
        </div>
        
        <?php
        // Проверяем, выбран ли счетчик
        if (!$this->counter_manager->is_counter_configured()) {
            // Пытаемся автоматически подобрать счетчик
            $auto_result = $this->counter_manager->auto_select_counter();
            
            if (isset($auto_result['success']) && $auto_result['success']) {
                // Успешно подобран автоматически
                ?>
                <div class="notice notice-success inline">
                    <p><?php echo esc_html($auto_result['message']); ?></p>
                </div>
                <?php
                $this->render_selected_counter_info();
            } else {
                // Требуется ручной выбор
                $this->render_counter_selection($auto_result['result']);
            }
        } else {
            // Счетчик уже выбран
            $this->render_selected_counter_info();
        }
        ?>
        
        <hr />
        
        <h2><?php _e('Дополнительные настройки', 'wp-yametrika'); ?></h2>
        
        <form method="post" action="options.php">
            <?php settings_fields('wp_yametrika_settings_group'); ?>
            
            <table class="form-table">
                <tr>
                    <th scope="row"><?php _e('Исключить администраторов', 'wp-yametrika'); ?></th>
                    <td>
                        <?php
                        $settings = get_option('wp_yametrika_settings', []);
                        $checked = isset($settings['exclude_admins']) ? $settings['exclude_admins'] : true;
                        ?>
                        <label>
                            <input type="checkbox" name="wp_yametrika_settings[exclude_admins]" value="1" <?php checked($checked, true); ?> />
                            <?php _e('Не отслеживать посещения администраторов', 'wp-yametrika'); ?>
                        </label>
                    </td>
                </tr>
            </table>
            
            <?php submit_button(); ?>
        </form>
        
        <hr />
        
        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
            <input type="hidden" name="action" value="wp_yametrika_disconnect" />
            <?php wp_nonce_field('wp_yametrika_disconnect'); ?>
            <?php submit_button(__('Отключить Яндекс.Метрику', 'wp-yametrika'), 'secondary', 'submit', false); ?>
        </form>
        <?php
    }
    
    /**
     * Рендер информации о выбранном счетчике
     */
    private function render_selected_counter_info() {
        $counter_info = $this->counter_manager->get_selected_counter_info();
        
        if ($counter_info) {
            ?>
            <div class="wp-yametrika-counter-info">
                <h2><?php _e('Активный счетчик', 'wp-yametrika'); ?></h2>
                <table class="widefat">
                    <tr>
                        <th><?php _e('Название:', 'wp-yametrika'); ?></th>
                        <td><?php echo esc_html($counter_info['name']); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('ID счетчика:', 'wp-yametrika'); ?></th>
                        <td><code><?php echo esc_html($counter_info['id']); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php _e('Сайт:', 'wp-yametrika'); ?></th>
                        <td><?php echo esc_html($counter_info['site']); ?></td>
                    </tr>
                </table>
                
                <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="margin-top: 10px;">
                    <input type="hidden" name="action" value="wp_yametrika_refresh_counters" />
                    <?php wp_nonce_field('wp_yametrika_refresh'); ?>
                    <?php submit_button(__('Выбрать другой счетчик', 'wp-yametrika'), 'secondary', 'submit', false); ?>
                </form>
            </div>
            <?php
        }
    }
    
    /**
     * Рендер выбора счетчика
     */
    private function render_counter_selection($result) {
        ?>
        <div class="wp-yametrika-counter-selection">
            <h2><?php _e('Выберите счетчик', 'wp-yametrika'); ?></h2>
            
            <?php if ($result['type'] === 'multiple_matches'): ?>
                <div class="notice notice-info inline">
                    <p><?php _e('Найдено несколько счетчиков для вашего домена. Выберите нужный:', 'wp-yametrika'); ?></p>
                </div>
            <?php elseif ($result['type'] === 'no_match'): ?>
                <div class="notice notice-warning inline">
                    <p><?php printf(__('Не найдено счетчиков для домена <strong>%s</strong>. Выберите счетчик вручную:', 'wp-yametrika'), esc_html($result['current_domain'])); ?></p>
                </div>
            <?php endif; ?>
            
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                <input type="hidden" name="action" value="wp_yametrika_select_counter" />
                <?php wp_nonce_field('wp_yametrika_select_counter'); ?>
                
                <table class="widefat">
                    <thead>
                        <tr>
                            <th style="width: 50px;"><?php _e('Выбрать', 'wp-yametrika'); ?></th>
                            <th><?php _e('Название', 'wp-yametrika'); ?></th>
                            <th><?php _e('ID', 'wp-yametrika'); ?></th>
                            <th><?php _e('Сайт', 'wp-yametrika'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $counters = $result['all_counters'];
                        $matching = isset($result['matching_counters']) ? $result['matching_counters'] : [];
                        $matching_ids = array_column($matching, 'id');
                        
                        foreach ($counters as $counter):
                            $is_match = in_array($counter['id'], $matching_ids);
                        ?>
                            <tr <?php echo $is_match ? 'style="background-color: #f0f8ff;"' : ''; ?>>
                                <td>
                                    <input type="radio" name="counter_id" value="<?php echo esc_attr($counter['id']); ?>" required />
                                </td>
                                <td>
                                    <?php echo esc_html($counter['name']); ?>
                                    <?php if ($is_match): ?>
                                        <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                        <em><?php _e('(Рекомендуется)', 'wp-yametrika'); ?></em>
                                    <?php endif; ?>
                                </td>
                                <td><code><?php echo esc_html($counter['id']); ?></code></td>
                                <td><?php echo esc_html($counter['site']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php submit_button(__('Сохранить выбор', 'wp-yametrika')); ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * Обработка отключения
     */
    public function handle_disconnect() {
        check_admin_referer('wp_yametrika_disconnect');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Недостаточно прав', 'wp-yametrika'));
        }
        
        $this->oauth_handler->disconnect();
        
        wp_redirect(admin_url('admin.php?page=wp-yametrika-settings&message=disconnected'));
        exit;
    }
    
    /**
     * Обработка выбора счетчика
     */
    public function handle_select_counter() {
        check_admin_referer('wp_yametrika_select_counter');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Недостаточно прав', 'wp-yametrika'));
        }
        
        if (!isset($_POST['counter_id'])) {
            wp_die(__('Счетчик не выбран', 'wp-yametrika'));
        }
        
        $counter_id = intval($_POST['counter_id']);
        $this->counter_manager->save_selected_counter($counter_id);
        
        wp_redirect(admin_url('admin.php?page=wp-yametrika-settings&message=counter_saved'));
        exit;
    }
    
    /**
     * Обработка обновления списка счетчиков
     */
    public function handle_refresh_counters() {
        check_admin_referer('wp_yametrika_refresh');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Недостаточно прав', 'wp-yametrika'));
        }
        
        // Очищаем выбранный счетчик
        $settings = get_option('wp_yametrika_settings', []);
        $settings['selected_counter'] = '';
        update_option('wp_yametrika_settings', $settings);
        
        // Обновляем список
        $this->counter_manager->refresh_counters();
        
        wp_redirect(admin_url('admin.php?page=wp-yametrika-settings&message=refreshed'));
        exit;
    }
    
    /**
     * Отображение уведомлений
     */
    private function display_admin_notices() {
        if (isset($_GET['oauth']) && $_GET['oauth'] === 'success') {
            ?>
            <div class="notice notice-success is-dismissible">
                <p><?php _e('Авторизация успешно выполнена!', 'wp-yametrika'); ?></p>
            </div>
            <?php
        }
        
        if (isset($_GET['error'])) {
            ?>
            <div class="notice notice-error is-dismissible">
                <p><?php echo esc_html(urldecode($_GET['error'])); ?></p>
            </div>
            <?php
        }
        
        if (isset($_GET['message'])) {
            $messages = [
                'disconnected' => __('Яндекс.Метрика отключена', 'wp-yametrika'),
                'counter_saved' => __('Счетчик успешно выбран и сохранен', 'wp-yametrika'),
                'refreshed' => __('Список счетчиков обновлен', 'wp-yametrika'),
            ];
            
            $message = isset($messages[$_GET['message']]) ? $messages[$_GET['message']] : '';
            
            if ($message) {
                ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html($message); ?></p>
                </div>
                <?php
            }
        }
    }
    
    /**
     * Подключение стилей и скриптов
     */
    public function enqueue_admin_assets($hook) {
        // Подключаем только на нашей странице настроек
        if ($hook !== 'toplevel_page_wp-yametrika-settings') {
            return;
        }
        
        wp_enqueue_style(
            'wp-yametrika-admin',
            WP_YAMETRIKA_PLUGIN_URL . 'assets/css/admin.css',
            [],
            WP_YAMETRIKA_VERSION
        );
    }
}
