# WooCommerce SEO Filter Claude (WSF) — карта компонента

Проверено по локальным файлам 18.12.2026 (прежде всего рабочий дубль sportshop-gazon); версия иной установки может отличаться. Пути ниже относительно папки компонента. Перед изменением открыть только относящийся к задаче справочник, затем код.

Точный каталог с пробелами: WooCommerce SEO Filter claude. WooCommerce + taxonomy product_cat / pa_*. SEO-связки используют slug, родительская ветка определяется связкой плагина, не стандартным term->parent как единственным источником.
- woo-seo-filter.php, includes/class-wsf-plugin.php, class-wsf-binding-manager.php — запуск/связки; class-wsf-category-helper.php — контекст категорий.
- includes/class-wsf-filter-manager.php: get_filter_url(), get_remove_filter_url(); class-wsf-redirect-handler.php: handle_redirect(); class-wsf-query-handler.php — запрос товара.
- includes/class-wsf-filter-data.php: get_attribute_values(), get_filter_product_count(), get_active_filters(), get_active_values() — общая логика; class-wsf-badges-widget.php, class-wsf-universal-filters-widget.php, class-wsf-active-filters-widget.php — вывод; assets/js/frontend.js — раскрытие тегов.
- includes/class-wsf-admin.php, templates/admin/settings.php, binding-item.php — page=wsf-settings; class-wsf-multisite-sync.php, class-wsf-multisite-product-sync.php и assets/js/*sync.js — сеть.
Читать DOCS/ARCHITECTURE.md, CONCEPTS.md, DECISIONS.md, STATUS.md, BUGS.md; EXAMPLES.md. Проверить снятие SEO-фильтра с остаточным GET, условия ветки/нулевые значения, счётчики, URL, изменение размера окна. При пропавшем товаре сверять WC lookup с term_relationships. Не дублировать построение URL и не возвращать удалённый shortcode без задачи. DOCS/CHANGELOG.md.

21.12: в поисковом архиве WSF получает полный набор `ss_search_ids`, ограничивает значения и счётчики, сохраняет поисковый URL. Универсальный виджет принимает выбранный порядок и автоподбор через `wsf_search_available_attributes` из настроек Sportshop Search. Подробности — DOCS/ARCHITECTURE.md и [план](../../../docs/SEARCH-REDESIGN.md).
