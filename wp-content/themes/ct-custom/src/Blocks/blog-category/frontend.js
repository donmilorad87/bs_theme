(function () {
    'use strict';

    function toInt(value, fallback) {
        var num = parseInt(value, 10);
        return isNaN(num) ? fallback : num;
    }

    function getSelectedIds(inputs) {
        var ids = [];
        for (var i = 0; i < inputs.length; i++) {
            if (inputs[i].checked) {
                var val = toInt(inputs[i].value, 0);
                if (val > 0) {
                    ids.push(val);
                }
            }
        }
        return ids;
    }

    function initBlock(block) {
        var restUrl = block.getAttribute('data-rest-url') || '';
        if (!restUrl) {
            return;
        }

        var perPage = toInt(block.getAttribute('data-per-page'), 16);
        var lang = block.getAttribute('data-lang') || '';
        var fixedCategory = toInt(block.getAttribute('data-fixed-category'), 0);

        var resultsEl = block.querySelector('[data-results]');
        var paginationEl = block.querySelector('[data-pagination]');
        var clearBtn = block.querySelector('.ct-blog-filter__clear');
        var categoryInputs = block.querySelectorAll('input[data-tax="category"]');
        var tagInputs = block.querySelectorAll('input[data-tax="tag"]');

        var state = {
            page: 1,
            categories: [],
            tags: [],
        };

        function setLoading(isLoading) {
            block.classList.toggle('ct-blog-filter--loading', isLoading);
            if (resultsEl) {
                resultsEl.style.opacity = isLoading ? '0.6' : '';
            }
        }

        function updateContent(payload) {
            if (!payload) {
                return;
            }
            if (resultsEl && typeof payload.html === 'string') {
                resultsEl.innerHTML = payload.html;
            }
            if (paginationEl && typeof payload.pagination === 'string') {
                paginationEl.innerHTML = payload.pagination;
            }
        }

        function fetchPosts(page) {
            state.page = page;
            var params = new URLSearchParams();
            if (state.categories.length > 0) {
                params.set('categories', state.categories.join(','));
            }
            if (state.tags.length > 0) {
                params.set('tags', state.tags.join(','));
            }
            params.set('page', String(state.page));
            params.set('per_page', String(perPage));
            if (lang) {
                params.set('lang', lang);
            }
            if (fixedCategory > 0) {
                params.set('fixed_category', String(fixedCategory));
            }

            setLoading(true);

            fetch(restUrl + '?' + params.toString(), { credentials: 'same-origin' })
                .then(function (response) { return response.json(); })
                .then(function (result) {
                    if (result && result.data) {
                        updateContent(result.data);
                    } else if (resultsEl) {
                        resultsEl.innerHTML = '<div class="ct-blog-filter__empty">Unable to load posts.</div>';
                    }
                })
                .catch(function () {
                    if (resultsEl) {
                        resultsEl.innerHTML = '<div class="ct-blog-filter__empty">Unable to load posts.</div>';
                    }
                })
                .finally(function () {
                    setLoading(false);
                });
        }

        function refreshFilters() {
            state.categories = getSelectedIds(categoryInputs);
            state.tags = getSelectedIds(tagInputs);
            fetchPosts(1);
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                for (var i = 0; i < categoryInputs.length; i++) {
                    categoryInputs[i].checked = false;
                }
                for (var j = 0; j < tagInputs.length; j++) {
                    tagInputs[j].checked = false;
                }
                refreshFilters();
            });
        }

        block.addEventListener('change', function (event) {
            var target = event.target;
            if (!(target instanceof HTMLInputElement)) {
                return;
            }
            if (target.matches('input[data-tax="category"], input[data-tax="tag"]')) {
                refreshFilters();
            }
        });

        block.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }

            var button = target.closest('[data-page]');
            if (!button) {
                return;
            }

            var action = button.getAttribute('data-page');
            var paginationWrap = paginationEl ? paginationEl.querySelector('.ct-blog-pagination') : null;
            var current = paginationWrap ? toInt(paginationWrap.getAttribute('data-current'), state.page) : state.page;
            var total = paginationWrap ? toInt(paginationWrap.getAttribute('data-total'), current) : current;
            var nextPage = current;

            if (action === 'first') {
                nextPage = 1;
            } else if (action === 'prev') {
                nextPage = Math.max(1, current - 1);
            } else if (action === 'next') {
                nextPage = Math.min(total, current + 1);
            } else if (action === 'last') {
                nextPage = total;
            } else if (action === 'jump') {
                var input = paginationWrap ? paginationWrap.querySelector('.ct-blog-page-jump__input') : null;
                if (input) {
                    nextPage = Math.min(total, Math.max(1, toInt(input.value, current)));
                }
            } else {
                nextPage = toInt(action, current);
            }

            if (nextPage === current) {
                return;
            }

            fetchPosts(nextPage);
            block.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        block.addEventListener('keydown', function (event) {
            var target = event.target;
            if (!(target instanceof HTMLInputElement)) {
                return;
            }
            if (target.classList.contains('ct-blog-page-jump__input') && event.key === 'Enter') {
                event.preventDefault();
                var paginationWrap = paginationEl ? paginationEl.querySelector('.ct-blog-pagination') : null;
                var total = paginationWrap ? toInt(paginationWrap.getAttribute('data-total'), 1) : 1;
                var nextPage = Math.min(total, Math.max(1, toInt(target.value, 1)));
                fetchPosts(nextPage);
            }
        });
    }

    function init() {
        var blocks = document.querySelectorAll('.ct-blog-filter');
        for (var i = 0; i < blocks.length; i++) {
            initBlock(blocks[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
