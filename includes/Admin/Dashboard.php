<?php
/**
 * Dashboard Widget - Виджет статистики в админ-панели
 */

namespace WP_Yametrika\Admin;

use WP_Yametrika\API\API_Manager;
use WP_Yametrika\API\Counter_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Dashboard {
    
    private $api_manager;
    private $counter_manager;
    
    public function __construct() {
        $this->api_manager = new API_Manager();
        $this->counter_manager = new Counter_Manager();
        
        // Добавляем виджет в дашборд
        add_action('wp_dashboard_setup', [$this, 'add_dashboard_widget']);
        
        // Подключаем стили для виджета
        add_action('admin_enqueue_scripts', [$this, 'enqueue_dashboard_assets']);
    }
    
    /**
     * Добавить виджет в дашборд
     */
    public function add_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        wp_add_dashboard_widget(
            'wp_yametrika_dashboard_widget',
            __('Статистика Яндекс.Метрика', 'wp-yametrika'),
            [$this, 'render_dashboard_widget']
        );
    }
    
    /**
     * Рендер виджета
     */
    public function render_dashboard_widget() {
        // Проверяем, настроен ли счетчик
        if (!$this->counter_manager->is_counter_configured()) {
            $this->render_not_configured();
            return;
        }
        
        $counter_id = $this->counter_manager->get_selected_counter();
        
        // Получаем статистику за последние 7 дней
        $date2 = date('Y-m-d');
        $date1 = date('Y-m-d', strtotime('-7 days'));
        
        $statistics = $this->api_manager->get_statistics($counter_id, $date1, $date2);
        
        if (is_wp_error($statistics)) {
            $this->render_error($statistics);
            return;
        }
        
        // Отображаем статистику
        $this->render_statistics($statistics, $counter_id);
    }
    
    /**
     * Рендер сообщения о ненастроенном плагине
     */
    private function render_not_configured() {
        ?>
        <div class="wp-yametrika-not-configured">
            <p><?php _e('Яндекс.Метрика не настроена.', 'wp-yametrika'); ?></p>
            <a href="<?php echo admin_url('admin.php?page=wp-yametrika-settings'); ?>" class="button button-primary">
                <?php _e('Настроить', 'wp-yametrika'); ?>
            </a>
        </div>
        <?php
    }
    
    /**
     * Рендер ошибки
     */
    private function render_error($error) {
        ?>
        <div class="wp-yametrika-error">
            <p><strong><?php _e('Ошибка при получении статистики:', 'wp-yametrika'); ?></strong></p>
            <p><?php echo esc_html($error->get_error_message()); ?></p>
            <a href="<?php echo admin_url('admin.php?page=wp-yametrika-settings'); ?>" class="button">
                <?php _e('Перейти к настройкам', 'wp-yametrika'); ?>
            </a>
        </div>
        <?php
    }
    
    /**
     * Рендер статистики
     */
    private function render_statistics($statistics, $counter_id) {
        // Извлекаем метрики
        $totals = isset($statistics['totals']) ? $statistics['totals'] : [];
        
        // По умолчанию метрики в порядке: visits, pageviews, users, bounceRate
        $visits = isset($totals[0]) ? intval($totals[0]) : 0;
        $pageviews = isset($totals[1]) ? intval($totals[1]) : 0;
        $users = isset($totals[2]) ? intval($totals[2]) : 0;
        $bounce_rate = isset($totals[3]) ? round(floatval($totals[3]), 2) : 0;
        
        ?>
        <div class="wp-yametrika-dashboard-stats">
            <div class="wp-yametrika-stats-period">
                <p><em><?php _e('Статистика за последние 7 дней', 'wp-yametrika'); ?></em></p>
            </div>
            
            <div class="wp-yametrika-stats-grid">
                <div class="wp-yametrika-stat-box">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-groups"></span>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo number_format($visits, 0, ',', ' '); ?></div>
                        <div class="stat-label"><?php _e('Визиты', 'wp-yametrika'); ?></div>
                    </div>
                </div>
                
                <div class="wp-yametrika-stat-box">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-admin-users"></span>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo number_format($users, 0, ',', ' '); ?></div>
                        <div class="stat-label"><?php _e('Посетители', 'wp-yametrika'); ?></div>
                    </div>
                </div>
                
                <div class="wp-yametrika-stat-box">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-media-document"></span>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo number_format($pageviews, 0, ',', ' '); ?></div>
                        <div class="stat-label"><?php _e('Просмотры', 'wp-yametrika'); ?></div>
                    </div>
                </div>
                
                <div class="wp-yametrika-stat-box">
                    <div class="stat-icon">
                        <span class="dashicons dashicons-chart-line"></span>
                    </div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $bounce_rate; ?>%</div>
                        <div class="stat-label"><?php _e('Отказы', 'wp-yametrika'); ?></div>
                    </div>
                </div>
            </div>
            
            <?php
            // Получаем популярные страницы
            $popular_pages = $this->get_popular_pages($counter_id);
            if (!empty($popular_pages)) {
                $this->render_popular_pages($popular_pages);
            }
            ?>
            
            <div class="wp-yametrika-footer">
                <a href="https://metrika.yandex.ru/dashboard?id=<?php echo esc_attr($counter_id); ?>" target="_blank" class="button">
                    <?php _e('Открыть полную статистику', 'wp-yametrika'); ?>
                    <span class="dashicons dashicons-external" style="vertical-align: middle; margin-left: 5px;"></span>
                </a>
            </div>
        </div>
        <?php
    }
    
    /**
     * Получить популярные страницы
     */
    private function get_popular_pages($counter_id) {
        $date2 = date('Y-m-d');
        $date1 = date('Y-m-d', strtotime('-7 days'));
        
        $result = $this->api_manager->get_popular_pages($counter_id, $date1, $date2, 5);
        
        if (is_wp_error($result)) {
            return [];
        }
        
        return isset($result['data']) ? $result['data'] : [];
    }
    
    /**
     * Рендер популярных страниц
     */
    private function render_popular_pages($pages) {
        ?>
        <div class="wp-yametrika-popular-pages">
            <h4><?php _e('Популярные страницы', 'wp-yametrika'); ?></h4>
            <table class="widefat">
                <thead>
                    <tr>
                        <th><?php _e('Страница', 'wp-yametrika'); ?></th>
                        <th style="width: 100px; text-align: right;"><?php _e('Просмотры', 'wp-yametrika'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pages as $page): ?>
                        <?php
                        $url = isset($page['dimensions'][0]['name']) ? $page['dimensions'][0]['name'] : '';
                        $pageviews = isset($page['metrics'][0]) ? intval($page['metrics'][0]) : 0;
                        
                        // Сокращаем URL для отображения
                        $display_url = strlen($url) > 50 ? substr($url, 0, 47) . '...' : $url;
                        ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url($url); ?>" target="_blank" title="<?php echo esc_attr($url); ?>">
                                    <?php echo esc_html($display_url); ?>
                                </a>
                            </td>
                            <td style="text-align: right;">
                                <strong><?php echo number_format($pageviews, 0, ',', ' '); ?></strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * Подключение стилей для виджета
     */
    public function enqueue_dashboard_assets($hook) {
        // Подключаем только на главной странице дашборда
        if ($hook !== 'index.php') {
            return;
        }
        
        wp_enqueue_style(
            'wp-yametrika-dashboard',
            WP_YAMETRIKA_PLUGIN_URL . 'assets/css/dashboard.css',
            [],
            WP_YAMETRIKA_VERSION
        );
    }
}
