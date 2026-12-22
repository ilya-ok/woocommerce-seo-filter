<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Единый источник данных для всех вариантов отображения SEO-фильтра.
 */
class WSF_Filter_Data {

    private static $instance = null;

    private function __construct() {}

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function get_search_ids() {
        global $wp_the_query;
        $ids = $wp_the_query ? $wp_the_query->get('ss_search_ids') : null;
        return is_array($ids) ? $ids : null;
    }

    public function get_search_attributes() {
        $ids = self::get_search_ids();
        if (!$ids) {
            return [];
        }
        $terms = wp_get_object_terms($ids, wc_get_attribute_taxonomy_names(), ['fields' => 'all']);
        if (is_wp_error($terms)) {
            return [];
        }
        $values = [];
        foreach ($terms as $term) {
            $values[$term->taxonomy][$term->term_id] = true;
        }
        $attributes = array_map(static fn($taxonomy) => substr($taxonomy, 3), array_keys(array_filter($values, static fn($items) => count($items) > 1)));
        $preferred = ['vysota-vorsa', 'linejka', 'naznachenie', 'sertifikatsiya', 'tip-volokna', 'tolshhina-volokna'];
        return array_merge(array_intersect($preferred, $attributes), array_diff($attributes, $preferred));
    }

    public function get_attribute_values($attribute, $current_category_slug = '', $current_params = []) {
        $binding_manager = WSF_Binding_Manager::get_instance();
        $category_slugs = [];

        if ($current_category_slug) {
            foreach ($binding_manager->get_child_bindings($current_category_slug) as $child) {
                foreach ($child['attributes'] as $binding_attribute) {
                    if ($binding_attribute['attribute'] === $attribute && !isset($category_slugs[$binding_attribute['value']])) {
                        $category_slugs[$binding_attribute['value']] = $child['category_slug'];
                    }
                }
            }
        }

        $search_ids = self::get_search_ids();
        if ($search_ids === []) {
            return [];
        }
        $term_args = [
            'taxonomy' => 'pa_' . $attribute,
            'hide_empty' => false,
        ];
        if ($search_ids !== null) {
            $term_args['object_ids'] = $search_ids;
        }
        $terms = get_terms($term_args);

        if (is_wp_error($terms)) {
            return [];
        }

        $visibility_category_slug = $binding_manager->get_hide_empty_values_source($current_category_slug);
        $active_values = $visibility_category_slug
            ? $this->get_active_values($attribute, $current_category_slug, $current_params)
            : [];
        $values = [];
        $order_map = [];

        foreach ($terms as $term) {
            $visibility_count = null;

            if ($visibility_category_slug) {
                $visibility_count = $this->get_filter_product_count(
                    $attribute,
                    $term->slug,
                    $visibility_category_slug,
                    []
                );

                if ($visibility_count <= 0 && !in_array($term->slug, $active_values, true)) {
                    continue;
                }
            }

            $count = $visibility_category_slug && $visibility_category_slug === $current_category_slug && empty($current_params)
                ? $visibility_count
                : $this->get_filter_product_count(
                    $attribute,
                    $term->slug,
                    $current_category_slug,
                    $current_params
                );

            $values[] = [
                'slug' => $term->slug,
                'name' => $term->name,
                'category_slug' => $category_slugs[$term->slug] ?? null,
                'count' => $count,
            ];
            $order_map[$term->slug] = (int) get_term_meta($term->term_id, 'order', true);
        }

        usort($values, function ($first, $second) use ($order_map) {
            $first_order = $order_map[$first['slug']] ?? PHP_INT_MAX;
            $second_order = $order_map[$second['slug']] ?? PHP_INT_MAX;

            return $first_order - $second_order;
        });

        return $values;
    }

    public function get_filter_product_count($attribute, $value, $current_category_slug = '', $current_params = []) {
        $search_ids = self::get_search_ids();
        if ($search_ids === []) {
            return 0;
        }
        $cache = WSF_Cache_Manager::get_instance();
        $cache_key = $cache->get_product_count_cache_key(
            $attribute,
            $value,
            $current_category_slug,
            $search_ids === null ? $current_params : array_merge($current_params, ['ss_result_ids' => $search_ids])
        );
        $cached_count = $cache->get($cache_key);

        if (false !== $cached_count) {
            return $cached_count;
        }

        $query_args = [
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => false,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'tax_query' => [
                'relation' => 'AND',
            ],
        ];

        if ($search_ids !== null) {
            $query_args['post__in'] = $search_ids;
            if (!empty($current_params['ss_cat']) && is_string($current_params['ss_cat'])) {
                $query_args['tax_query'][] = [
                    'taxonomy' => 'product_cat',
                    'field' => 'slug',
                    'terms' => sanitize_title(wp_unslash($current_params['ss_cat'])),
                ];
            }
        }

        if ($current_category_slug) {
            $binding_manager = WSF_Binding_Manager::get_instance();
            $binding = $binding_manager->get_binding_by_slug($current_category_slug);
            $binding_has_same_attribute = false;

            if ($binding && !empty($binding['attributes'])) {
                foreach ($binding['attributes'] as $binding_attribute) {
                    if ($binding_attribute['attribute'] === $attribute) {
                        $binding_has_same_attribute = true;
                        break;
                    }
                }
            }

            if (!$binding_has_same_attribute) {
                $category = get_term_by('slug', $current_category_slug, 'product_cat');

                if ($category) {
                    $query_args['tax_query'][] = [
                        'taxonomy' => 'product_cat',
                        'field' => 'term_id',
                        'terms' => $category->term_id,
                    ];
                }

                if ($binding && !empty($binding['attributes'])) {
                    foreach ($binding['attributes'] as $binding_attribute) {
                        $query_args['tax_query'][] = [
                            'taxonomy' => 'pa_' . $binding_attribute['attribute'],
                            'field' => 'slug',
                            'terms' => $binding_attribute['value'],
                        ];
                    }
                }
            }
        }

        foreach ($current_params as $key => $parameter_value) {
            if (strpos($key, 'filter_') !== 0) {
                continue;
            }

            $parameter_attribute = str_replace('filter_', '', $key);

            if ($parameter_attribute === $attribute && ($search_ids === null || strtoupper($current_params['query_type_' . $parameter_attribute] ?? 'or') !== 'AND')) {
                continue;
            }

            $query_args['tax_query'][] = [
                'taxonomy' => 'pa_' . $parameter_attribute,
                'field' => 'slug',
                'terms' => array_map('trim', explode(',', $parameter_value)),
                'operator' => $search_ids !== null && strtoupper($current_params['query_type_' . $parameter_attribute] ?? 'or') === 'AND' ? 'AND' : 'IN',
            ];
        }

        $query_args['tax_query'][] = [
            'taxonomy' => 'pa_' . $attribute,
            'field' => 'slug',
            'terms' => $value,
        ];

        $query = new WP_Query($query_args);
        $count = $query->found_posts;

        $cache->set($cache_key, $count);

        return $count;
    }

    public function get_active_filters($current_category_slug, $current_params) {
        return WSF_Binding_Manager::get_instance()->get_active_filters(
            $current_category_slug,
            $current_params
        );
    }

    public function get_active_values($attribute, $current_category_slug, $current_params) {
        $values = [];

        foreach ($this->get_active_filters($current_category_slug, $current_params) as $filter) {
            if ($filter['attribute'] === $attribute) {
                $values[] = $filter['value'];
            }
        }

        return array_values(array_unique($values));
    }

    public function get_attribute_label($attribute_slug) {
        foreach (wc_get_attribute_taxonomies() as $attribute) {
            if (wc_attribute_taxonomy_slug($attribute->attribute_name) === $attribute_slug) {
                return $attribute->attribute_label;
            }
        }

        return ucfirst(str_replace('-', ' ', $attribute_slug));
    }
}
