<?php
/**
 * Reports Page - Подробная статистика в отдельной админ-странице
 */

namespace WP_Yametrika\Admin;

use WP_Yametrika\API\API_Manager;
use WP_Yametrika\API\Counter_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Reports {
    private $api_manager;
    private $counter_manager;

    public function __construct() {
        $this->api_manager = new API_Manager();
        $this->counter_manager = new Counter_Manager();

        add_action('admin_menu', [$this, 'register_reports_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function register_reports_page() {
        add_submenu_page(
            'wp-yametrika-settings',
            __('Подробная статистика', 'wp-yametrika'),
            __('Подробная статистика', 'wp-yametrika'),
            'manage_options',
            'wp-yametrika-reports',
            [$this, 'render_reports_page']
        );
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'settings_page_wp-yametrika-reports') {
            return;
        }
        // Chart.js с CDN для графиков
        wp_enqueue_script(
            'chartjs',
            'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
            [],
            '4.4.1',
            true
        );
        // Небольшие стили
        wp_add_inline_style(
            'wp-admin',
            '.wp-yametrika-reports .grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px}' .
            '.wp-yametrika-card{background:#fff;border:1px solid #e5e5e5;border-radius:6px;padding:16px}' .
            '.wp-yametrika-card h3{margin-top:0}'
        );
    }

    public function render_reports_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap wp-yametrika-reports">';
        echo '<h1>' . esc_html__('Подробная статистика Яндекс.Метрика', 'wp-yametrika') . '</h1>';

        if (!$this->counter_manager->is_counter_configured()) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('Счётчик не выбран. Перейдите в настройки и выполните авторизацию/выбор счётчика.', 'wp-yametrika') . '</p></div>';
            echo '</div>';
            return;
        }

        $counter_id = $this->counter_manager->get_selected_counter();
        $date2 = date('Y-m-d');
        $date1 = date('Y-m-d', strtotime('-7 days'));

        // Общие метрики за неделю (для карточек и графика)
        $daily = $this->api_manager->get_daily_statistics($counter_id, $date1, $date2);
        $totals = $this->api_manager->get_statistics($counter_id, $date1, $date2);
        // Ежедневные просмотры для третьей линии графика
        $daily_pageviews = $this->fetch_daily_metric($counter_id, $date1, $date2, 'ym:s:pageviews');

        if (is_wp_error($daily)) {
            $this->render_error($daily);
            echo '</div>';
            return;
        }
        if (is_wp_error($totals)) {
            $this->render_error($totals);
            echo '</div>';
            return;
        }

        $labels = [];
        $series_visits = [];
        $series_users = [];
        $series_pageviews = [];

        if (!empty($daily['data'])) {
            foreach ($daily['data'] as $row) {
                $labels[] = isset($row['dimensions'][0]['name']) ? $row['dimensions'][0]['name'] : '';
                $series_visits[] = isset($row['metrics'][0]) ? intval($row['metrics'][0]) : 0;
                $series_users[] = isset($row['metrics'][1]) ? intval($row['metrics'][1]) : 0;
                $series_pageviews[] = $this->match_daily_metric($daily_pageviews, $row);
            }
        }

        // Карточки с суммарными значениями
        $visits_total = isset($totals['totals'][0]) ? intval($totals['totals'][0]) : 0;
        $pageviews_total = isset($totals['totals'][1]) ? intval($totals['totals'][1]) : 0;
        $users_total = isset($totals['totals'][2]) ? intval($totals['totals'][2]) : 0;

        echo '<div class="grid">';
        echo '<div class="wp-yametrika-card"><h3>' . esc_html__('Итоги за 7 дней', 'wp-yametrika') . '</h3>';
        echo '<ul>';
        echo '<li>' . esc_html__('Визиты', 'wp-yametrika') . ': <strong>' . number_format($visits_total, 0, ',', ' ') . '</strong></li>';
        echo '<li>' . esc_html__('Посетители', 'wp-yametrika') . ': <strong>' . number_format($users_total, 0, ',', ' ') . '</strong></li>';
        echo '<li>' . esc_html__('Просмотры', 'wp-yametrika') . ': <strong>' . number_format($pageviews_total, 0, ',', ' ') . '</strong></li>';
        echo '</ul></div>';

        echo '<div class="wp-yametrika-card"><h3>' . esc_html__('Недельная динамика', 'wp-yametrika') . '</h3>';
        echo '<canvas id="ymWeeklyChart" height="120"></canvas>';
        echo '</div>';
        echo '</div>'; // grid

        // Страны: dimensions=ym:s:regionCountry, metrics=ym:s:users
        $countries = $this->fetch_dimension_metric($counter_id, $date1, $date2, 'ym:s:users', 'ym:s:regionCountry', 10, '-ym:s:users');
        // Устройства: dimensions=ym:s:deviceCategory, metrics=ym:s:users
        $devices = $this->fetch_dimension_metric($counter_id, $date1, $date2, 'ym:s:users', 'ym:s:deviceCategory', 5, '-ym:s:users');

        echo '<div class="grid">';
        $this->render_table_block(__('Посетители по странам', 'wp-yametrika'), $countries, __('Страна', 'wp-yametrika'));
        $this->render_table_block(__('Посетители по устройствам', 'wp-yametrika'), $devices, __('Тип устройства', 'wp-yametrika'));
        echo '</div>';

        // Скрипт для графика
        $labels_json = wp_json_encode($labels);
        $visits_json = wp_json_encode($series_visits);
        $users_json = wp_json_encode($series_users);
        $pageviews_json = wp_json_encode($series_pageviews);
        echo '<script>document.addEventListener("DOMContentLoaded",function(){
            if(!window.Chart) return;
            const ctx=document.getElementById("ymWeeklyChart");
            new Chart(ctx,{type:"line",data:{labels:' . $labels_json . ',datasets:[
                {label:"Визиты",data:' . $visits_json . ',borderColor:"#0073aa",backgroundColor:"rgba(0,115,170,0.1)",fill:true,tension:0.25},
                {label:"Посетители",data:' . $users_json . ',borderColor:"#46b450",backgroundColor:"rgba(70,180,80,0.1)",fill:true,tension:0.25},
                {label:"Просмотры",data:' . $pageviews_json . ',borderColor:"#d94f00",backgroundColor:"rgba(217,79,0,0.1)",fill:true,tension:0.25}
            ]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:"bottom"},tooltip:{mode:"index",intersect:false}},scales:{x:{ticks:{autoSkip:true,maxTicksLimit:8}},y:{beginAtZero:true}}}});
        });</script>';

        echo '</div>'; // wrap
    }

    private function render_error($error) {
        echo '<div class="notice notice-error"><p><strong>' . esc_html__('Ошибка:', 'wp-yametrika') . '</strong> ' . esc_html($error->get_error_message()) . '</p></div>';
    }

    private function fetch_daily_metric($counter_id, $date1, $date2, $metric) {
        $endpoint = sprintf(
            '/stat/v1/data?id=%d&date1=%s&date2=%s&metrics=%s&dimensions=ym:s:date&group=day',
            intval($counter_id),
            sanitize_text_field($date1),
            sanitize_text_field($date2),
            urlencode($metric)
        );
        $ref = new \ReflectionClass(API_Manager::class);
        $method = $ref->getMethod('make_request');
        $method->setAccessible(true);
        $result = $method->invoke($this->api_manager, $endpoint, 'GET');
        return is_wp_error($result) ? [] : (isset($result['data']) ? $result['data'] : []);
    }

    private function match_daily_metric($daily_metric_rows, $row_by_date) {
        $date = isset($row_by_date['dimensions'][0]['name']) ? $row_by_date['dimensions'][0]['name'] : '';
        foreach ($daily_metric_rows as $mr) {
            $mr_date = isset($mr['dimensions'][0]['name']) ? $mr['dimensions'][0]['name'] : '';
            if ($mr_date === $date) {
                return isset($mr['metrics'][0]) ? intval($mr['metrics'][0]) : 0;
            }
        }
        return 0;
    }

    private function fetch_dimension_metric($counter_id, $date1, $date2, $metrics, $dimensions, $limit = 10, $sort = '-ym:s:users') {
        $endpoint = sprintf(
            '/stat/v1/data?id=%d&date1=%s&date2=%s&metrics=%s&dimensions=%s&limit=%d&sort=%s',
            intval($counter_id),
            sanitize_text_field($date1),
            sanitize_text_field($date2),
            urlencode($metrics),
            urlencode($dimensions),
            intval($limit),
            urlencode($sort)
        );
        // Используем приватный метод через API_Manager
        $ref = new \ReflectionClass(API_Manager::class);
        $method = $ref->getMethod('make_request');
        $method->setAccessible(true);
        $result = $method->invoke($this->api_manager, $endpoint, 'GET');
        return is_wp_error($result) ? [] : (isset($result['data']) ? $result['data'] : []);
    }

    private function render_table_block($title, $rows, $firstColTitle) {
        echo '<div class="wp-yametrika-card">';
        echo '<h3>' . esc_html($title) . '</h3>';
        if (empty($rows)) {
            echo '<p>' . esc_html__('Нет данных за период', 'wp-yametrika') . '</p>';
        } else {
            echo '<table class="widefat">';
            echo '<thead><tr><th>' . esc_html($firstColTitle) . '</th><th style="width:120px;text-align:right">' . esc_html__('Пользователи', 'wp-yametrika') . '</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                $name = isset($row['dimensions'][0]['name']) ? $row['dimensions'][0]['name'] : '';
                $val = isset($row['metrics'][0]) ? intval($row['metrics'][0]) : 0;
                echo '<tr><td>' . esc_html($name) . '</td><td style="text-align:right"><strong>' . number_format($val, 0, ',', ' ') . '</strong></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
}
