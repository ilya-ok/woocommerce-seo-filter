<?php

if (!defined('ABSPATH')) {
    exit;
}

class WSF_Active_Filters_Widget extends WP_Widget {

    public function __construct() {
        parent::__construct(
            'wsf_active_filters_widget',
            'SEO Active Filters',
            ['description' => 'Виджет активных SEO фильтров']
        );
    }

    public function widget($args, $instance) {
        if (!is_shop() && !is_product_category()) {
            return;
        }

        $title = !empty($instance['title']) ? $instance['title'] : 'Активные фильтры';
        $current_category_slug = '';
        $current_params = $_GET;

        if (is_product_category()) {
            $current_term = get_queried_object();
            $current_category_slug = $current_term->slug;
        }

        $active_filters = $this->get_all_active_filters($current_category_slug, $current_params);

        if (empty($active_filters)) {
            return;
        }

        echo $args['before_widget'];
        echo '<div class="wsf-badge-group wsf-active-filters-group">';

        if ($title) {
            echo '<span class="wsf-badge-label">' . esc_html(rtrim($title, ' :')) . ':</span>';
        }

        $this->render_active_filters($active_filters, $current_category_slug);

        echo '</div>';
        echo $args['after_widget'];
    }

    private function get_all_active_filters($current_category_slug, $current_params) {
        $active_filters = [];
        $filter_data = WSF_Filter_Data::get_instance();
        $filter_manager = WSF_Filter_Manager::get_instance();

        foreach ($filter_data->get_active_filters($current_category_slug, $current_params) as $filter) {
            $term = get_term_by(
                'slug',
                $filter['value'],
                'pa_' . $filter['attribute']
            );

            if (!$term) {
                continue;
            }

            $active_filters[] = [
                'type' => $filter['from_category'] ? 'category' : 'query',
                'attribute' => $filter['attribute'],
                'attribute_label' => $filter_data->get_attribute_label($filter['attribute']),
                'value' => $filter['value'],
                'value_name' => $term->name,
                'category_slug' => $filter['from_category'] ? $current_category_slug : null,
                'remove_url' => $filter_manager->get_remove_filter_url(
                    $filter['attribute'],
                    $filter['value'],
                    $current_category_slug,
                    $current_params,
                    $filter['from_category'] ? 'category' : 'query'
                ),
            ];
        }

        return $active_filters;
    }

    private function render_active_filters($active_filters, $current_category_slug) {
        echo '<div class="wsf-active-filters">';
        echo '<div class="wsf-active-filters-list">';

        foreach ($active_filters as $filter) {
            echo '<a href="' . esc_url($filter['remove_url']) . '" class="wsf-active-filter-item" data-attribute="' . esc_attr($filter['attribute']) . '" data-slug="' . esc_attr($filter['value']) . '" title="Удалить фильтр">';
            echo '<span class="wsf-filter-label">' . esc_html($filter['attribute_label']) . ':</span> ';
            echo '<span class="wsf-filter-value">' . esc_html($filter['value_name']) . '</span>';
            echo ' <span class="wsf-remove-icon">×</span>';
            echo '</a>';
        }

        echo '</div>';

        $reset_url = self::get_reset_url($current_category_slug);
        echo '<a href="' . esc_url($reset_url) . '" class="wsf-reset-filters button">Сбросить все фильтры</a>';

        echo '</div>';
    }

    public static function get_reset_url($current_category_slug) {
        if (WSF_Filter_Data::get_search_ids() !== null) {
            return add_query_arg(['post_type' => 'product', 's' => get_search_query(false)], home_url('/'));
        }
        $binding_manager = WSF_Binding_Manager::get_instance();

        if ($current_category_slug) {
            $binding = $binding_manager->get_binding_by_slug($current_category_slug);

            if ($binding) {
                $parent_slug = $binding['parent_slug'] ?? '';

                while ($parent_slug && $parent_slug !== 'woocommerce') {
                    $parent_binding = $binding_manager->get_binding_by_slug($parent_slug);

                    if (!$parent_binding) {
                        break;
                    }

                    if (empty($parent_binding['attributes'])) {
                        return $binding_manager->get_category_url($parent_slug);
                    }

                    $parent_slug = $parent_binding['parent_slug'] ?? '';
                }
            }
        }

        return wc_get_page_permalink('shop');
    }

    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : 'Активные фильтры';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">Заголовок:</label>
            <input class="widefat"
                   id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('title')); ?>"
                   type="text"
                   value="<?php echo esc_attr($title); ?>">
        </p>
        <?php
    }

    public function update($new_instance, $old_instance) {
        $instance = [];
        $instance['title'] = !empty($new_instance['title'])
            ? sanitize_text_field($new_instance['title'])
            : 'Активные фильтры';

        return $instance;
    }
}
