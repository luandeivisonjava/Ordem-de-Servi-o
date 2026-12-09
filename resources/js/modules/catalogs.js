export function initializeCatalogPickers() {
    function initialize(root) {
        const kind = root.querySelector('[data-catalog-kind]');
        if (!kind || root.dataset.initialized === 'true') return;
        root.dataset.initialized = 'true';
        const row = root.closest('[data-quote-row]');
        const form = root.closest('[data-quote-form]');
        const field = (key) => row.querySelector(`[name$="[${key}]"]`);
        const results = root.querySelector('[data-catalog-results]');
        const feedback = root.querySelector('[data-catalog-feedback]');
        let items = new Map();
        let controller;
        const sync = (clear = false) => {
            const custom = kind.value === 'custom';
            root.querySelector('[data-catalog-search-controls]').hidden = custom;
            root.querySelector('[data-catalog-results-label]').hidden = custom;
            if (clear) {
                controller?.abort();
                field('service_id').value = '';
                field('product_id').value = '';
                items.clear();
                results.replaceChildren(new Option('Pesquise e selecione um item', ''));
            }
            const linked = Boolean(field('service_id').value || field('product_id').value);
            results.required = !custom && !linked;
            field('description').readOnly = linked;
            feedback.textContent = custom ? 'Item personalizado, autorizado conforme a permissão de elaboração do orçamento.' : linked ? 'Item vinculado. Quantidade e preço podem ser ajustados; nome, código e unidade serão conferidos no servidor.' : 'Pesquise e selecione um item ativo. Até 20 resultados por pesquisa.';
        };
        kind.addEventListener('change', () => sync(true));
        root.querySelector('[data-catalog-search-button]').addEventListener('click', async () => {
            if (kind.value === 'custom') return;
            controller?.abort(); controller = new AbortController();
            feedback.textContent = 'Pesquisando catálogo…';
            try {
                const url = new URL(form.dataset.catalogUrl, window.location.origin);
                url.searchParams.set('kind', kind.value);
                url.searchParams.set('search', root.querySelector('[data-catalog-search]').value);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) throw new Error('catalog');
                const payload = await response.json();
                items = new Map(payload.options.map((item) => [String(item.id), item]));
                results.replaceChildren(new Option('Selecione um item ativo', ''));
                payload.options.forEach((item) => results.add(new Option(`${item.code} · ${item.name} · R$ ${item.unit_price.replace('.', ',')}`, String(item.id))));
                feedback.textContent = `${items.size} item(ns) ativo(s) encontrado(s).`;
            } catch (error) {
                if (error.name !== 'AbortError') feedback.textContent = 'Não foi possível pesquisar. Tente novamente. Nenhum item foi selecionado automaticamente.';
            }
        });
        results.addEventListener('change', () => {
            const item = items.get(results.value);
            if (!item) return;
            field('service_id').value = kind.value === 'services' ? item.id : '';
            field('product_id').value = kind.value === 'products' ? item.id : '';
            field('item_type').value = item.item_type;
            field('description').value = item.name;
            field('quantity').value = '1';
            field('unit_price').value = item.unit_price;
            field('description').readOnly = true;
            results.required = false;
            feedback.textContent = `${item.name}${item.unit ? ' · Unidade: ' + item.unit : ''}. Quantidade e preço podem ser ajustados. Os dados do catálogo serão conferidos no servidor.`;
        });
        sync();
    }
    document.querySelectorAll('[data-catalog-picker]').forEach(initialize);
    document.addEventListener('catalog-row-added', (event) => {
        event.target.querySelectorAll('[data-catalog-picker]').forEach((root) => { delete root.dataset.initialized; initialize(root); });
    });
}
