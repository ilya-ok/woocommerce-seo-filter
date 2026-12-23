<?php

if (!defined('ABSPATH')) {
    exit;
}

class WSF_Universal_Filters_Widget extends WP_Widget {
    
    public function __construct() {
        parent::__construct(
            'wsf_universal_filters_widget',
            'SEO Universal Filters',
            ['description' => 'Универсальный виджет фильтров - автоматически показывает все фильтры для текущей категории']
        );
    }
    
    public function widget($args, $instance) {
        $context = $this->get_context();
        if (!$context) {
            return;
        }

        [$current_category_slug, $current_params, $available_attributes] = $context;
        $display_type = !empty($instance['display_type']) ? $instance['display_type'] : 'list';

        echo $args['before_widget'];
        foreach ($available_attributes as $attribute_slug) {
            $this->render_single_filter($attribute_slug, $current_category_slug, $current_params, $display_type);
        }
        echo $args['after_widget'];
    }

    private function get_context() {
        if (!is_shop() && !is_product_category()) {
            return [];
        }

        $current_category_slug = '';
        $current_params = $_GET;
        
        if (is_product_category()) {
            $current_term = get_queried_object();
            $current_category_slug = $current_term->slug;
        }
        
        // Получаем доступные атрибуты для текущей категории
        $category_helper = WSF_Category_Helper::get_instance();
        $available_attributes = $category_helper->get_available_attributes_for_category($current_category_slug);
        $is_product_search = WSF_Filter_Data::get_search_ids() !== null;
        if ($is_product_search) {
            $automatic_attributes = WSF_Filter_Data::get_instance()->get_search_attributes();
            $available_attributes = apply_filters('wsf_search_available_attributes', array_unique(array_merge($available_attributes, $automatic_attributes)), $automatic_attributes);
        }
        
        if (empty($available_attributes)) {
            return [];
        }
        
        // Проверяем, нужно ли показывать фильтры
        if (!$is_product_search && !$category_helper->should_display_filters($current_category_slug)) {
            return [];
        }
        
        return [$current_category_slug, $current_params, $available_attributes];
    }

    public function render_mobile_dialog() {
        $context = $this->get_context();
        if (!$context) {
            return;
        }

        [$category_slug, $params, $attributes] = $context;
        $data = WSF_Filter_Data::get_instance();
        $manager = WSF_Filter_Manager::get_instance();
        $groups = [];
        $tags = [];

        // The modal and the desktop widget use the same attribute/value source.
        foreach ($attributes as $attribute) {
            $values = $data->get_attribute_values($attribute, $category_slug, $params);
            if (!$values) {
                continue;
            }

            $active = $data->get_active_values($attribute, $category_slug, $params);
            $groups[] = [
                'attribute' => $attribute,
                'label' => $data->get_attribute_label($attribute),
                'values' => $values,
                'active' => $active,
            ];

            foreach ($values as $value) {
                $bound_category = $value['category_slug'];
                if (!$category_slug && !$bound_category) {
                    $binding = WSF_Binding_Manager::get_instance()->get_binding_by_attributes([
                        ['attribute' => $attribute, 'value' => $value['slug']],
                    ]);
                    $bound_category = $binding['category_slug'] ?? null;
                }

                if (!$bound_category || isset($tags[$bound_category]) || $value['count'] <= 0) {
                    continue;
                }

                $term = get_term_by('slug', $bound_category, 'product_cat');
                if (!$term instanceof WP_Term) {
                    continue;
                }

                $tags[$bound_category] = [
                    'name' => $value['name'],
                    'url' => $manager->get_filter_url($attribute, $value['slug'], $category_slug, $params),
                    'active' => in_array($value['slug'], $active, true),
                    'attribute' => $attribute,
                ];
            }
        }

        if (!$groups) {
            return;
        }

        $active_count = count($data->get_active_filters($category_slug, $params));
        ?>
        <dialog class="wsf-mobile-dialog" id="wsf-mobile-filters" aria-labelledby="wsf-mobile-title">
            <header class="wsf-mobile-header">
                <h2 id="wsf-mobile-title">Фильтры<?php echo $active_count ? ' (' . intval($active_count) . ')' : ''; ?></h2>
                <button type="button" class="wsf-mobile-close" aria-label="Закрыть фильтры" autofocus>×</button>
            </header>
            <?php if ($tags): ?>
                <nav class="wsf-mobile-tags" aria-label="Подкатегории">
                    <?php foreach ($tags as $tag): ?>
                        <a class="wsf-mobile-tag<?php echo $tag['active'] ? ' active' : ''; ?>" href="<?php echo esc_url($tag['url']); ?>" data-attribute="<?php echo esc_attr($tag['attribute']); ?>"><?php echo esc_html($tag['name']); ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <div class="wsf-mobile-columns">
                <div class="wsf-mobile-tabs" role="tablist" aria-label="Фильтры" aria-orientation="vertical">
                    <?php foreach ($groups as $index => $group): ?>
                        <button type="button" class="wsf-mobile-tab" role="tab" id="wsf-mobile-tab-<?php echo intval($index); ?>" aria-controls="wsf-mobile-panel-<?php echo intval($index); ?>" aria-selected="<?php echo $index === 0 ? 'true' : 'false'; ?>" tabindex="<?php echo $index === 0 ? '0' : '-1'; ?>" data-attribute="<?php echo esc_attr($group['attribute']); ?>">
                            <?php echo esc_html($group['label']); ?>
                            <?php if ($group['active']): ?><span class="wsf-mobile-tab-count"><?php echo count($group['active']); ?></span><?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="wsf-mobile-values">
                    <?php foreach ($groups as $index => $group): ?>
                        <section class="wsf-mobile-panel wsf-filter-collapsible" role="tabpanel" id="wsf-mobile-panel-<?php echo intval($index); ?>" aria-labelledby="wsf-mobile-tab-<?php echo intval($index); ?>" data-attribute="<?php echo esc_attr($group['attribute']); ?>" <?php echo $index === 0 ? '' : 'hidden'; ?>>
                            <h3><?php echo esc_html($group['label']); ?></h3>
                            <?php $this->render_list($group['attribute'], $group['values'], $category_slug, $params, $group['active']); ?>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>
            <footer class="wsf-mobile-footer">
                <?php if ($active_count): ?>
                    <a class="wsf-mobile-reset" href="<?php echo esc_url(WSF_Active_Filters_Widget::get_reset_url($category_slug)); ?>">Сбросить</a>
                <?php endif; ?>
                <button type="button" class="wsf-mobile-results">Показать товары</button>
            </footer>
        </dialog>
        <?php
    }

    private function render_single_filter($attribute, $current_category_slug, $current_params, $display_type) {
        $filter_data = WSF_Filter_Data::get_instance();
        $attribute_values = $filter_data->get_attribute_values(
            $attribute,
            $current_category_slug,
            $current_params
        );
        
        if (empty($attribute_values)) {
            return;
        }
        
        // Получаем название атрибута
        $attribute_label = $filter_data->get_attribute_label($attribute);
        
        $collapsed_attributes = get_option('wsf_collapsed_attributes', []);
        $is_collapsed = in_array($attribute, $collapsed_attributes, true) ? ' wsf-filter-collapsed' : '';

        echo '<div class="wsf-filter-section wsf-filter-collapsible' . esc_attr($is_collapsed) . '" data-attribute="' . esc_attr($attribute) . '">';
        echo '<button type="button" class="wsf-filter-toggle">';
        echo '<span class="wsf-filter-toggle-title">' . esc_html($attribute_label) . '</span>';
        echo '<span class="wsf-filter-toggle-icon"></span>';
        echo '</button>';
        echo '<div class="wsf-filter-collapsible-body">';

        $this->render_filter($attribute, $attribute_values, $current_category_slug, $current_params, $display_type);

        echo '</div>';
        echo '</div>';
    }
    
    private function render_filter($attribute, $values, $current_category_slug, $current_params, $display_type) {
        $active_filters = WSF_Filter_Data::get_instance()->get_active_values(
            $attribute,
            $current_category_slug,
            $current_params
        );
        
        if ($display_type === 'dropdown') {
            $this->render_dropdown($attribute, $values, $current_category_slug, $current_params, $active_filters);
        } else {
            $this->render_list($attribute, $values, $current_category_slug, $current_params, $active_filters);
        }
    }
    
    private function render_list($attribute, $values, $current_category_slug, $current_params, $active_filters) {
        // Добавляем индекс для сохранения WC-порядка внутри групп
        foreach ($values as $i => &$v) {
            $v['_pos'] = $i;
        }
        unset($v);

        // Сортируем: активные и с товарами вверху; внутри группы — по WC-порядку
        usort($values, function($a, $b) use ($active_filters) {
            $a_is_active = in_array($a['slug'], $active_filters);
            $b_is_active = in_array($b['slug'], $active_filters);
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

        // Если атрибут "заблокирован" в binding текущей категории (напр. vysota-vorsa на /10-mm-gazon/),
        // его другие значения должны быть кликабельны для multi-select, даже если count=0.
        $attr_in_current_binding = false;
        if ($current_category_slug) {
            $bm = WSF_Binding_Manager::get_instance();
            $cur_binding = $bm->get_binding_by_slug($current_category_slug);
            if ($cur_binding && !empty($cur_binding['attributes'])) {
                foreach ($cur_binding['attributes'] as $_ba) {
                    if ($_ba['attribute'] === $attribute) {
                        $attr_in_current_binding = true;
                        break;
                    }
                }
            }
        }

        echo '<ul class="wsf-filter-list">';

        foreach ($values as $value) {
            $is_active = in_array($value['slug'], $active_filters);
            $has_products = $value['count'] > 0;
            $is_clickable = $has_products || $is_active || $attr_in_current_binding;
            $filter_manager = WSF_Filter_Manager::get_instance();

            $url = $filter_manager->get_filter_url(
                $attribute,
                $value['slug'],
                $current_category_slug,
                $current_params
            );

            $class = $is_active ? 'wsf-filter-item active' : 'wsf-filter-item';
            if (!$has_products && !$is_active) {
                $class .= ' disabled';
            }

            echo '<li class="' . esc_attr($class) . '" data-slug="' . esc_attr($value['slug']) . '" data-count="' . intval($value['count']) . '">';

            if ($is_clickable) {
                echo '<a href="' . esc_url($url) . '">';
            } else {
                echo '<span class="wsf-filter-link-disabled">';
            }
            
            if ($is_active) {
                echo '<span class="wsf-checkbox checked">✓</span>';
            } else {
                echo '<span class="wsf-checkbox"></span>';
            }
            
            echo esc_html($value['name']);
            echo ' <span class="wsf-filter-count">(' . $value['count'] . ')</span>';
            
            if ($is_clickable) {
                echo '</a>';
            } else {
                echo '</span>';
            }
            
            echo '</li>';
        }
        
        echo '</ul>';
    }
    
    private function render_dropdown($attribute, $values, $current_category_slug, $current_params, $active_filters) {
        echo '<select class="wsf-filter-dropdown" data-attribute="' . esc_attr($attribute) . '">';
        echo '<option value="">Выберите...</option>';
        
        foreach ($values as $value) {
            $is_active = in_array($value['slug'], $active_filters);
            $has_products = $value['count'] > 0;
            $filter_manager = WSF_Filter_Manager::get_instance();
            
            $url = $filter_manager->get_filter_url(
                $attribute,
                $value['slug'],
                $current_category_slug,
                $current_params
            );
            
            $disabled = (!$has_products && !$is_active) ? 'disabled' : '';
            
            echo '<option value="' . esc_url($url) . '" ' . selected($is_active, true, false) . ' ' . $disabled . '>';
            echo esc_html($value['name']) . ' (' . $value['count'] . ')';
            echo '</option>';
        }
        
        echo '</select>';
    }
    
    public function form($instance) {
        $title = !empty($instance['title']) ? $instance['title'] : 'Фильтры';
        $display_type = !empty($instance['display_type']) ? $instance['display_type'] : 'list';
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
                <option value="list" <?php selected($display_type, 'list'); ?>>Список</option>
                <option value="dropdown" <?php selected($display_type, 'dropdown'); ?>>Выпадающий список</option>
            </select>
        </p>
        
        <p class="description">
            Этот виджет автоматически показывает все фильтры, настроенные для текущей категории в Filter Attributes Settings.
        </p>
        <?php
    }
    
    public function update($new_instance, $old_instance) {
        $instance = [];
        $instance['title'] = !empty($new_instance['title']) ? sanitize_text_field($new_instance['title']) : 'Фильтры';
        $instance['display_type'] = !empty($new_instance['display_type']) ? sanitize_text_field($new_instance['display_type']) : 'list';
        
        return $instance;
    }
}
