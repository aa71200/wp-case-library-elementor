(() => {
    'use strict';

    const selector = '[data-cl-grid]';
    const mounted = new WeakSet();

    function node(tag, className, text) {
        const element = document.createElement(tag);
        element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    }

    function webUrl(value) {
        if (!value) return '';
        try {
            const url = new URL(value, document.baseURI);
            return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
        } catch {
            return '';
        }
    }

    function card(item, rules) {
        const rule = rules.find(({ taxonomy, id }) => item[taxonomy].some(term => term.id === id));
        const article = node('article', 'cl-grid__card');
        if (rule?.highlight) article.classList.add('cl-grid__card--highlight');

        const imageUrl = webUrl(item.image?.url);
        if (imageUrl) {
            const image = node('img', 'cl-grid__image');
            image.src = imageUrl;
            image.alt = item.image.alt;
            image.loading = 'lazy';
            image.decoding = 'async';
            article.append(image);
        }

        const body = node('div', 'cl-grid__card-body');
        if (rule?.text) body.append(node('span', 'cl-grid__badge', rule.text));

        const title = node('h3', 'cl-grid__title');
        const permalink = webUrl(item.permalink);
        if (permalink) {
            const link = document.createElement('a');
            link.href = permalink;
            link.textContent = item.title;
            title.append(link);
        } else {
            title.textContent = item.title;
        }
        body.append(title);

        const metric = [item.meta.metric_value, item.meta.metric_label].join(' ').trim();
        if (item.meta.client_name) body.append(node('p', 'cl-grid__client', item.meta.client_name));
        if (metric) body.append(node('p', 'cl-grid__metric', metric));
        if (item.excerpt) body.append(node('p', 'cl-grid__excerpt', item.excerpt));
        article.append(body);
        return article;
    }

    function mount(root) {
        if (mounted.has(root)) return;
        mounted.add(root);

        const config = JSON.parse(root.dataset.clGrid);
        const form = root.querySelector('.cl-grid__filters');
        const results = root.querySelector('.cl-grid__results');
        const cards = root.querySelector('.cl-grid__cards');
        const status = root.querySelector('.cl-grid__status');
        const empty = root.querySelector('.cl-grid__empty');
        const pagination = root.querySelector('.cl-grid__pagination');
        const pills = root.querySelectorAll('[data-cl-filter]');
        const pageButtons = root.querySelectorAll('[data-cl-page]');
        const pageNumber = root.querySelector('.cl-grid__page-number');
        const number = new Intl.NumberFormat(document.documentElement.lang || undefined);

        let request;
        let totals = config.pagination;
        let committed = { industry: 0, service: 0, search: '', page: 1 };
        let selected = committed;

        function updateControls() {
            for (const pill of pills) {
                const pressed = selected[pill.dataset.clFilter] === Number(pill.dataset.clTerm);
                pill.setAttribute('aria-pressed', String(pressed));
            }
            const { page, total_pages: pages } = totals;
            pagination.hidden = pages < 2;
            pageNumber.textContent = number.format(page) + ' / ' + number.format(pages);
            for (const button of pageButtons) {
                const target = page + Number(button.dataset.clPage);
                button.setAttribute('aria-disabled', String(Boolean(request) || target < 1 || target > pages));
            }
        }

        function endpoint(next) {
            const url = new URL(config.endpoint, document.baseURI);
            for (const taxonomy of ['industry', 'service']) {
                const ids = next[taxonomy] ? [next[taxonomy]] : config.filters[taxonomy];
                for (const id of ids) url.searchParams.append(taxonomy + '[]', id);
            }
            if (next.search) url.searchParams.set('search', next.search);
            url.searchParams.set('page', next.page);
            url.searchParams.set('per_page', totals.per_page);
            url.searchParams.set('orderby', config.filters.orderby);
            url.searchParams.set('order', config.filters.order);
            return url;
        }

        async function load(next) {
            request?.abort();
            const current = new AbortController();
            request = current;
            selected = next;
            results.setAttribute('aria-busy', 'true');
            status.textContent = config.messages.loading;
            updateControls();

            try {
                const response = await fetch(endpoint(next), {
                    signal: current.signal,
                    credentials: 'omit',
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error('Directory request failed');
                const { items, pagination: newTotals } = await response.json();
                if (request !== current || !root.isConnected) return;

                cards.replaceChildren(...items.map(item => card(item, config.badges)));
                empty.hidden = items.length !== 0;
                totals = newTotals;
                committed = next;
                status.textContent = items.length
                    ? config.messages.results.replace(/%(?:1\$)?s/, number.format(totals.total))
                    : config.messages.empty;
            } catch {
                if (request !== current || current.signal.aborted || !root.isConnected) return;
                selected = committed;
                status.textContent = config.messages.error;
            } finally {
                if (request === current) {
                    request = undefined;
                    results.setAttribute('aria-busy', 'false');
                    updateControls();
                }
            }
        }

        form?.addEventListener('submit', event => {
            event.preventDefault();
            load({ ...selected, search: form.elements.search.value.trim(), page: 1 });
        });

        root.addEventListener('click', event => {
            const filter = event.target.closest('[data-cl-filter]');
            if (filter && root.contains(filter)) {
                load({
                    ...selected,
                    [filter.dataset.clFilter]: Number(filter.dataset.clTerm),
                    search: form.elements.search.value.trim(),
                    page: 1,
                });
                return;
            }

            const button = event.target.closest('[data-cl-page]');
            if (button && root.contains(button) && button.getAttribute('aria-disabled') === 'false') {
                load({ ...committed, page: totals.page + Number(button.dataset.clPage) });
            }
        });

        if (form) form.hidden = false;
        updateControls();
    }

    function scan(element) {
        if (element.matches(selector)) mount(element);
        element.querySelectorAll(selector).forEach(mount);
    }

    let hooksBound = false;

    function bindElementorHooks() {
        const addAction = window.elementorFrontend?.hooks?.addAction;
        if (hooksBound || typeof addAction !== 'function') return;
        hooksBound = true;
        for (const widget of ['cl-case-grid', 'cl_case_grid']) {
            addAction(`frontend/element_ready/${widget}.default`, scope => {
                const target = scope?.[0] || scope;
                if (target instanceof Element) scan(target);
            });
        }
    }

    function start() {
        scan(document.body);
        bindElementorHooks();
        window.addEventListener('elementor/frontend/init', bindElementorHooks, { once: true });
        if (typeof window.jQuery === 'function') {
            window.jQuery(window).one('elementor/frontend/init', bindElementorHooks);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
