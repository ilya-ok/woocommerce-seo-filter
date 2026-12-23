jQuery(document).ready(function($) {

    // Сворачивание/разворачивание списка фильтров
    $(document).on('click', '.wsf-filter-toggle', function() {
        $(this).closest('.wsf-filter-collapsible').toggleClass('wsf-filter-collapsed');

        // После завершения CSS-перехода (300ms) пересчитываем sticky-сайдбар,
        // т.к. высота сайдбара изменилась
        setTimeout(function() {
            if (typeof StickySidebar !== 'undefined' && StickySidebar.recalculate) {
                StickySidebar.recalculate();
                StickySidebar.update();
            }
        }, 320);
    });

    $('.wsf-filter-dropdown').on('change', function() {
        const url = $(this).val();
        if (url) {
            window.location.href = url;
        }
    });

    // При снятии активного фильтра — убираем из URL другие активные значения с count=0
    // той же группы, чтобы не попадать на страницы без результатов
    $(document).on('click', '.wsf-filter-item.active > a, .wsf-badge.active', function(e) {
        // Определяем контейнер группы и кликнутый элемент в зависимости от типа виджета
        var $isBadge = $(this).hasClass('wsf-badge');
        var $section = $isBadge
            ? $(this).closest('.wsf-badge-group')
            : $(this).closest('.wsf-filter-collapsible');
        var $clickedItem = $isBadge ? $(this) : $(this).closest('.wsf-filter-item');

        // Собираем slugи других активных значений с count=0
        var zeroSlugsToRemove = [];
        var activeSelector = $isBadge ? '.wsf-badge.active' : '.wsf-filter-item.active';
        $section.find(activeSelector).each(function() {
            if ($(this).is($clickedItem)) return; // пропускаем кликнутый
            if (parseInt($(this).data('count'), 10) === 0) {
                zeroSlugsToRemove.push($(this).data('slug'));
            }
        });

        if (zeroSlugsToRemove.length === 0) return; // ничего корректировать не нужно

        e.preventDefault();

        var attr = $section.data('attribute');
        var filterKey = 'filter_' + attr;
        var qtKey = 'query_type_' + attr;
        var destUrl = $(this).attr('href'); // URL после снятия кликнутого значения

        // Убираем нулевые slugи из destUrl.
        // Разбиваем URL на путь + query string, манипулируем парами key=value вручную
        // чтобы не трогать кодировку запятых (избегаем URLSearchParams).
        var qPos = destUrl.indexOf('?');
        var basePart = qPos === -1 ? destUrl : destUrl.substring(0, qPos);
        var queryStr = qPos === -1 ? '' : destUrl.substring(qPos + 1);

        var pairs = queryStr ? queryStr.split('&') : [];
        var resultPairs = [];
        var filterKeyRemoved = false;

        pairs.forEach(function(pair) {
            var eqPos = pair.indexOf('=');
            var k = eqPos === -1 ? pair : pair.substring(0, eqPos);
            var v = eqPos === -1 ? '' : pair.substring(eqPos + 1);

            if (k === filterKey) {
                // Убираем нулевые slugи из значения
                var parts = v.split(',').filter(function(s) {
                    return zeroSlugsToRemove.indexOf(decodeURIComponent(s)) === -1 && s !== '';
                });
                if (parts.length === 0) {
                    filterKeyRemoved = true;
                    return; // пропускаем весь параметр
                }
                resultPairs.push(k + '=' + parts.join(','));
            } else if (k === qtKey && filterKeyRemoved) {
                return; // убираем query_type_ если сам параметр удалён
            } else {
                resultPairs.push(pair);
            }
        });

        var finalUrl = basePart + (resultPairs.length ? '?' + resultPairs.join('&') : '');
        window.location.href = finalUrl;
    });

    // Обработчик для виджета активных фильтров (.wsf-active-filter-item)
    // Та же логика: при снятии значения убираем из URL другие активные значения с count=0
    // того же атрибута (ищем их count в сайдбарных виджетах на странице)
    $(document).on('click', '.wsf-active-filter-item', function(e) {
        var attr = $(this).data('attribute');
        if (!attr) return;

        var filterKey = 'filter_' + attr;
        var qtKey = 'query_type_' + attr;

        // Ищем нулевые активные значения этого атрибута в filter-list или badge-group
        var zeroSlugsToRemove = [];
        var $filterSection = $('.wsf-filter-collapsible[data-attribute="' + attr + '"]');
        var $badgeSection  = $('.wsf-badge-group[data-attribute="' + attr + '"]');

        function collectZeros(activeSelector) {
            return function() {
                if (parseInt($(this).data('count'), 10) === 0) {
                    var slug = $(this).data('slug');
                    if (slug && zeroSlugsToRemove.indexOf(slug) === -1) {
                        zeroSlugsToRemove.push(slug);
                    }
                }
            };
        }

        $filterSection.find('.wsf-filter-item.active').each(collectZeros());
        $badgeSection.find('.wsf-badge.active').each(collectZeros());

        if (zeroSlugsToRemove.length === 0) return;

        e.preventDefault();

        var destUrl = $(this).attr('href');
        var qPos = destUrl.indexOf('?');
        var basePart = qPos === -1 ? destUrl : destUrl.substring(0, qPos);
        var queryStr = qPos === -1 ? '' : destUrl.substring(qPos + 1);

        var pairs = queryStr ? queryStr.split('&') : [];
        var resultPairs = [];
        var filterKeyRemoved = false;

        pairs.forEach(function(pair) {
            var eqPos = pair.indexOf('=');
            var k = eqPos === -1 ? pair : pair.substring(0, eqPos);
            var v = eqPos === -1 ? '' : pair.substring(eqPos + 1);

            if (k === filterKey) {
                var parts = v.split(',').filter(function(s) {
                    return zeroSlugsToRemove.indexOf(decodeURIComponent(s)) === -1 && s !== '';
                });
                if (parts.length === 0) {
                    filterKeyRemoved = true;
                    return;
                }
                resultPairs.push(k + '=' + parts.join(','));
            } else if (k === qtKey && filterKeyRemoved) {
                return;
            } else {
                resultPairs.push(pair);
            }
        });

        var finalUrl = basePart + (resultPairs.length ? '?' + resultPairs.join('&') : '');
        window.location.href = finalUrl;
    });

    // ====================================================================
    // Показать еще / Свернуть для меток (badges)
    // ====================================================================

    function setBadgeExpanded($wrapper, $items, $toggle, expanded) {
        $wrapper.toggleClass('expanded', expanded);
        $items.toggleClass('collapsed', !expanded);
        $toggle.attr('aria-expanded', String(expanded))
            .html(expanded ? 'Свернуть <i class="fas fa-chevron-up"></i>' : 'Показать еще <i class="fas fa-chevron-down"></i>');
    }

    function measureBadgeRows(items) {
        var badges = items.querySelectorAll('.wsf-badge');
        if (!badges.length || !items.getClientRects().length) {
            return { wraps: false, height: 0 };
        }

        var top = badges[0].getBoundingClientRect().top;
        var bottom = top;
        for (var i = 0; i < badges.length; i++) {
            var rect = badges[i].getBoundingClientRect();
            if (rect.top > top + 1) {
                return { wraps: true, height: Math.ceil(bottom - items.getBoundingClientRect().top) };
            }
            bottom = Math.max(bottom, rect.bottom);
        }
        return { wraps: false, height: 0 };
    }

    function initBadgeToggle() {
        $('.wsf-badge-group').each(function() {
            var $group = $(this);
            var $wrapper = $group.find('.wsf-badge-items-wrapper');
            var $items = $group.find('.wsf-badge-items');
            var $toggle = $wrapper.find('.wsf-badge-toggle');

            if (!$items.length || !$toggle.length) {
                return;
            }

            var expanded = $wrapper.hasClass('expanded');
            $wrapper.removeClass('expanded');
            $items.removeClass('collapsed');
            $toggle.hide();

            // Сначала проверяем всю доступную ширину, не резервируя место для кнопки.
            if (!measureBadgeRows($items[0]).wraps) {
                $toggle.attr('aria-expanded', 'false');
                return;
            }

            $toggle.show();
            var firstRow = measureBadgeRows($items[0]);
            $items[0].style.setProperty('--wsf-badge-row-height', firstRow.height + 'px');
            setBadgeExpanded($wrapper, $items, $toggle, expanded);
        });
    }

    // Инициализация при загрузке страницы
    initBadgeToggle();
    if (document.fonts) {
        document.fonts.ready.then(initBadgeToggle);
    }

    // Переинициализация при изменении размера окна
    $(window).on('resize', function() {
        initBadgeToggle();
    });

    // Обработка клика по кнопке "Показать еще" / "Свернуть"
    $(document).on('click', '.wsf-badge-toggle', function(e) {
        e.preventDefault();

        var $toggle = $(this);
        var $wrapper = $toggle.closest('.wsf-badge-items-wrapper');
        var $items = $wrapper.find('.wsf-badge-items');
        setBadgeExpanded($wrapper, $items, $toggle, !$wrapper.hasClass('expanded'));
    });
});


// The mobile filter is independent of the theme's sidebars.
document.addEventListener('DOMContentLoaded', function () {
    const dialog = document.getElementById('wsf-mobile-filters');
    const trigger = document.querySelector('.wsf-mobile-trigger');
    const media = window.matchMedia('(max-width: 767px)');
    const storageKey = 'wsf-mobile-filter-selection';
    let restored = null;
    try {
        restored = JSON.parse(sessionStorage.getItem(storageKey));
        sessionStorage.removeItem(storageKey);
    } catch (error) {
        // Filtering still works if browser storage is unavailable.
    }

    if (!dialog || !trigger || typeof dialog.showModal !== 'function') {
        return;
    }

    document.body.classList.add('wsf-mobile-ready');
    const tabs = Array.from(dialog.querySelectorAll('.wsf-mobile-tab'));
    const ordering = document.querySelector('form.woocommerce-ordering');
    if (ordering) {
        ordering.appendChild(trigger);
        ordering.classList.add('wsf-mobile-ordering');
    }

    function selectTab(tab) {
        tabs.forEach(function (item) {
            const selected = item === tab;
            item.setAttribute('aria-selected', String(selected));
            item.tabIndex = selected ? 0 : -1;
            document.getElementById(item.getAttribute('aria-controls')).hidden = !selected;
        });
        dialog.querySelector('.wsf-mobile-values').scrollTop = 0;
    }

    function openFilters() {
        if (!media.matches || dialog.open) {
            return;
        }
        dialog.showModal();
        document.body.classList.add('wsf-mobile-open');
        trigger.setAttribute('aria-expanded', 'true');
    }

    function closeFilters() {
        if (dialog.open) {
            dialog.close();
        }
    }

    trigger.setAttribute('aria-expanded', 'false');
    trigger.addEventListener('click', openFilters);
    dialog.querySelector('.wsf-mobile-close').addEventListener('click', closeFilters);
    dialog.querySelector('.wsf-mobile-results').addEventListener('click', closeFilters);
    dialog.addEventListener('close', function () {
        document.body.classList.remove('wsf-mobile-open');
        trigger.setAttribute('aria-expanded', 'false');
        if (media.matches) {
            trigger.focus({ preventScroll: true });
        }
    });

    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () {
            selectTab(tab);
        });
        tab.addEventListener('keydown', function (event) {
            const positions = {
                ArrowUp: (index + tabs.length - 1) % tabs.length,
                ArrowDown: (index + 1) % tabs.length,
                Home: 0,
                End: tabs.length - 1
            };
            if (!(event.key in positions)) {
                return;
            }
            event.preventDefault();
            const next = tabs[positions[event.key]];
            selectTab(next);
            next.focus();
        });
    });

    // Keep the modal open after the normal SEO-filter URL navigation.
    dialog.addEventListener('click', function (event) {
        const link = event.target.closest('.wsf-filter-item a, .wsf-mobile-tag, .wsf-mobile-reset');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) {
            return;
        }
        const section = link.closest('[data-attribute]');
        try {
            sessionStorage.setItem(storageKey, JSON.stringify({
                attribute: section ? section.dataset.attribute : '',
                time: Date.now()
            }));
        } catch (error) {
            // The link remains a normal navigation when storage is disabled.
        }
    });

    media.addEventListener('change', function () {
        if (!media.matches) {
            closeFilters();
        }
    });

    if (restored && Date.now() - restored.time < 30000 && media.matches) {
        const tab = tabs.find(function (item) {
            return item.dataset.attribute === restored.attribute;
        });
        if (tab) {
            selectTab(tab);
        }
        openFilters();
    }
});
