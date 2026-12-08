export function initializeEquipmentForms() {
    const feedback = (root, message) => {
        const target = root.querySelector('[data-lookup-feedback]');
        if (target) target.textContent = message;
    };
    const controllers = new Map();
    async function loadOptions(root, kind, search) {
        const select = document.querySelector(`select[data-lookup-kind="${kind}"]`);
        if (!select || select.disabled) return 0;
        controllers.get(kind)?.abort();
        const controller = new AbortController();
        controllers.set(kind, controller);
        const url = new URL(kind === 'customers' ? root.dataset.customerUrl : root.dataset.categoryUrl, window.location.origin);
        url.searchParams.set('search', search);
        const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('lookup');
        const payload = await response.json();
        const selected = select.selectedOptions[0]?.cloneNode(true);
        const selectedId = select.value;
        select.replaceChildren(new Option(kind === 'customers' ? 'Selecione um cliente' : 'Selecione uma categoria', ''));
        payload.options.forEach((item) => {
            const option = new Option(item.label, String(item.id));
            if (item.unit) option.dataset.capacityUnit = item.unit;
            select.add(option);
        });
        if (selectedId && !Array.from(select.options).some((option) => option.value === selectedId) && selected) select.add(selected);
        select.value = selectedId;
        select.dispatchEvent(new Event('change'));
        return payload.options.length;
    }
    const searchForm = document.querySelector('[data-equipment-search]');
    if (searchForm) {
        searchForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            feedback(searchForm, 'Pesquisando opções…');
            try {
                const counts = await Promise.all([
                    loadOptions(searchForm, 'customers', searchForm.elements.customer_search.value),
                    loadOptions(searchForm, 'categories', searchForm.elements.category_search.value),
                ]);
                feedback(searchForm, `${counts[0]} cliente(s) e ${counts[1]} categoria(s) na pesquisa. Selecione abaixo. Até 20 de cada.`);
            } catch (error) {
                if (error.name !== 'AbortError') feedback(searchForm, 'Não foi possível pesquisar. Tente novamente ou recarregue a página.');
            }
        });
    }
    document.querySelectorAll('[data-equipment-filters] [data-filter-search]').forEach((input) => {
        let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const root = input.closest('[data-equipment-filters]');
                try {
                    const count = await loadOptions(root, input.dataset.filterSearch, input.value);
                    feedback(root, `${count} opção(ões) disponível(is). Selecione e aplique o filtro.`);
                } catch (error) {
                    if (error.name !== 'AbortError') feedback(root, 'Não foi possível pesquisar. Use o botão Filtrar para recarregar as opções.');
                }
            }, 300);
        });
    });
    const category = document.querySelector('[data-equipment-form] [data-lookup-kind="categories"]');
    const hint = document.querySelector('[data-category-hint]');
    function updateHint() {
        if (!hint || !category) return;
        const units = { kg: 'quilogramas (kg)', l: 'litros', btu: 'BTU', other: 'outra unidade, detalhada nas especificações' };
        const unit = category.selectedOptions[0]?.dataset.capacityUnit;
        hint.textContent = unit && units[unit]
            ? `Unidade sugerida para a categoria: ${units[unit]}. Preencha apenas as características que se aplicam ao equipamento.`
            : 'Todos os campos técnicos são opcionais. Para telas, informe polegadas; para outros detalhes, utilize as especificações adicionais.';
    }
    category?.addEventListener('change', updateHint);
    updateHint();
    document.querySelectorAll('[data-specifications]').forEach((root) => {
        const button = root.querySelector('[data-add-specification]');
        const container = root.querySelector('[data-specification-rows]');
        if (!button || !container) return;
        button.classList.remove('hidden');
        button.disabled = container.children.length >= 20;
        button.addEventListener('click', () => {
            const index = container.children.length;
            if (index >= 20) return;
            const row = document.createElement('div');
            row.className = 'grid gap-3 sm:grid-cols-2';
            ['name', 'value'].forEach((key) => {
                const wrapper = document.createElement('div');
                wrapper.className = 'space-y-2';
                const label = document.createElement('label');
                label.className = 'block text-sm font-medium';
                label.htmlFor = `spec-${index}-${key}`;
                label.textContent = `${key === 'name' ? 'Característica' : 'Valor'} ${index + 1}`;
                const input = document.createElement('input');
                input.id = label.htmlFor;
                input.name = `technical_specifications[${index}][${key}]`;
                input.className = 'form-control';
                input.maxLength = key === 'name' ? 80 : 255;
                wrapper.append(label, input);
                row.append(wrapper);
            });
            container.append(row);
            row.querySelector('input')?.focus();
            button.disabled = container.children.length >= 20;
        });
    });
}
