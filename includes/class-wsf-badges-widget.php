<?php

if (!defined('ABSPATH')) {
    exit;
}

class WSF_Badges_Widget extends WP_Widget {
    
    public function __construct() {
        parent::__construct(
            'wsf_badges_widget',
            'SEO Filter Badges',
            ['description' => 'Виджет меток фильтров - компактное отображение активных атрибутов']
        );
    }
    
    public function widget($args, $instance) {
        if (!is_shop() && !is_product_category()) {
            return;
        }
        
        $title = !empty($instance['title']) ? $instance['title'] : '';
        $display_type = !empty($instance['display_type']) ? $instance['display_type'] : 'inline';
        
        $current_category_slug = '';
        $current_params = $_GET;
        
        if (is_product_category()) {
            $current_term = get_queried_object();
            $current_category_slug = $current_term->slug;
        }
        
        // Получаем атрибуты для меток
        $badge_attributes = $this->get_badge_attributes($current_category_slug);
        if (WSF_Filter_Data::get_search_ids() !== null) {
            $badge_attributes = apply_filters('wsf_search_badge_attributes', $badge_attributes, WSF_Filter_Data::get_instance()->get_search_attributes());
        }
        
        if (empty($badge_attributes)) {
            return;
        }
        
        echo $args['before_widget'];
        
        if ($title) {
            echo $args['before_title'] . esc_html($title) . $args['after_title'];
        }
        
        $this->render_badges($badge_attributes, $current_category_slug, $current_params, $display_type);
        
        echo $args['after_widget'];
    }
    
    private function get_badge_attributes($current_category_slug) {
        $category_badge_attrs = get_option('wsf_category_badge_attributes', []);

        // Если это главная страница магазина
        if (empty($current_category_slug)) {
            $badge_attrs = isset($category_badge_attrs['shop']) ? $category_badge_attrs['shop'] : [];

            // Если пусто, используем атрибуты для фильтров
            if (empty($badge_attrs)) {
                $category_helper = WSF_Category_Helper::get_instance();
                $badge_attrs = $category_helper->get_available_attributes_for_category('');
            }

            return $badge_attrs;
        }

        // Проверяем атрибуты для текущей категории
        $badge_attrs = isset($category_badge_attrs[$current_category_slug])
            ? $category_badge_attrs[$current_category_slug]
            : [];

        // Если пусто, проверяем родительскую категорию
        if (empty($badge_attrs)) {
            $category_attributes = get_option('wsf_category_attributes', []);
            $attr_source = isset($category_attributes[$current_category_slug])
                ? $category_attributes[$current_category_slug]
                : 'parent';

            if ($attr_source === 'parent') {
                $category = get_term_by('slug', $current_category_slug, 'product_cat');
                if ($category && $category->parent) {
                    $parent_category = get_term($category->parent, 'product_cat');
                    if ($parent_category && !is_wp_error($parent_category)) {
                        // Рекурсивно получаем атрибуты родителя
                        $badge_attrs = $this->get_badge_attributes($parent_category->slug);
                    }
                }
            }
        }

        // Если всё ещё пусто, используем атрибуты для фильтров
        if (empty($badge_attrs)) {
            $category_helper = WSF_Category_Helper::get_instance();
            $badge_attrs = $category_helper->get_available_attributes_for_category($current_category_slug);
        }

        return array_unique($badge_attrs);
    }
    
    private function render_badges($badge_attributes, $current_category_slug, $current_params, $display_type) {
        $class = $display_type === 'vertical' ? 'wsf-badges-vertical' : 'wsf-badges-inline';
        
        echo '<div class="wsf-badges-container ' . esc_attr($class) . '">';
        
        foreach ($badge_attributes as $attribute) {
            $this->render_single_badge($attribute, $current_category_slug, $current_params);
        }
        
        echo '</div>';
    }
    
    private function render_single_badge($attribute, $current_category_slug, $current_params) {
        $filter_data = WSF_Filter_Data::get_instance();
        $attribute_values = $filter_data->get_attribute_values(
            $attribute,
            $current_category_slug,
            $current_params
        );

        if (empty($attribute_values)) {
            return;
        }

        $attribute_label = $filter_data->get_attribute_label($attribute);
        $active_values = $filter_data->get_active_values(
            $attribute,
            $current_category_slug,
            $current_params
        );

        // Запоминаем WC-порядок до сортировки
        foreach ($attribute_values as $i => &$v) {
            $v['_pos'] = $i;
        }
        unset($v);

        // Сортируем: активные и с товарами вверху; внутри группы — по WC-порядку
        usort($attribute_values, function($a, $b) use ($active_values) {
            $a_is_active = in_array($a['slug'], $active_values);
            $b_is_active = in_array($b['slug'], $active_values);
            $a_has_products = $a['count'] > 0;
            $b_has_products = $b['count'] > 0;

            // Активные всегда выше
            if ($a_is_active && !$b_is_active) return -1;
            if (!$a_is_active && $b_is_active) return 1;

            // Среди неактивных: с товарами выше чем без товаров
            if (!$a_is_active && !$b_is_active) {
                if ($a_has_products && !$b_has_products) return -1;
                if (!$a_has_products && $b_has_products) return 1;
            }

            // Внутри одной группы сохраняем WC-порядок
            return $a['_pos'] - $b['_pos'];
        });

        echo '<div class="wsf-badge-group" data-attribute="' . esc_attr($attribute) . '">';
        echo '<span class="wsf-badge-label">' . esc_html($attribute_label) . ':</span>';
        echo '<div class="wsf-badge-items-wrapper">';
        echo '<div class="wsf-badge-items">';

        foreach ($attribute_values as $value) {
            $is_active = in_array($value['slug'], $active_values);
            $has_products = $value['count'] > 0;

            $filter_manager = WSF_Filter_Manager::get_instance();
            $url = $filter_manager->get_filter_url(
                $attribute,
                $value['slug'],
                $current_category_slug,
                $current_params
            );

            $badge_class = 'wsf-badge';
            if ($is_active) {
                $badge_class .= ' active';
            }
            if (!$has_products && !$is_active) {
                $badge_class .= ' disabled';
            }

            if ($has_products || $is_active) {
                echo '<a href="' . esc_url($url) . '" class="' . esc_attr($badge_class) . '" data-slug="' . esc_attr($value['slug']) . '" data-count="' . intval($value['count']) . '">';
                echo esc_html($value['name']);
                echo ' <span class="wsf-badge-count">(' . $value['count'] . ')</span>';
                echo '</a>';
            } else {
                echo '<span class="' . esc_attr($badge_class) . '">';
                echo esc_html($value['name']);
                echo ' <span class="wsf-badge-count">(' . $value['count'] . ')</span>';
                echo '</span>';
            }
        }

        echo '</div>';
        echo '<button type="button" class="wsf-badge-toggle" aria-expanded="false" style="display: none;">Показать еще <i class="fas fa-chevron-down"></i></button>';
        echo '</div>';
        echo '</div>';
    }
    
    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : '';
        $display_type = !empty($instance['display_type']) ? $instance['display_type'] : 'inline';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">Заголовок:</label>
            <input class="widefat" 
                   id="<?php echo esc_attr($this->get_field_id('title')); ?>" 
                   name="<?php echo esc_attr($this->get_field_name('title')); ?>" 
                   type="text" 
                   value="<?php echo esc_attr($title); ?>">
        </p>
        
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('display_type')); ?>">Тип отображения:</label>
            <select class="widefat" 
                    id="<?php echo esc_attr($this->get_field_id('display_type')); ?>" 
                    name="<?php echo esc_attr($this->get_field_name('display_type')); ?>">
                <option value="inline" <?php selected($display_type, 'inline'); ?>>В линию</option>
                <option value="vertical" <?php selected($display_type, 'vertical'); ?>>Вертикально</option>
            </select>
        </p>
        
        <p class="description">
            Показывает компактные метки с атрибутами, настроенными в Filter Attributes Settings (раздел "Атрибуты для меток").
        </p>
        <?php
    }
    
    public function update($new_instance, $old_instance) {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? sanitize_text_field($new_instance['title']) : '';
        $instance['display_type'] = !empty($new_instance['display_type']) ? sanitize_text_field($new_instance['display_type']) : 'inline';
        
        return $instance;
    }
}
