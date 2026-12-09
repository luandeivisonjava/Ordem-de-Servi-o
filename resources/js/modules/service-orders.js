export function initializeServiceOrders() {
    const create = document.querySelector('[data-order-create]');
    if (create) {
        const customer = create.querySelector('[name="customer_id"]');
        const equipment = create.querySelector('[data-order-equipment]');
        const feedback = create.querySelector('[data-equipment-feedback]');
        let controller;
        customer?.addEventListener('change', async () => {
            controller?.abort();
            controller = new AbortController();
            equipment.replaceChildren(new Option('Selecione o equipamento', ''));
            if (!customer.value) return;
            feedback.textContent = 'Carregando equipamentos do cliente…';
            try {
                const url = new URL(create.dataset.equipmentUrl, window.location.origin);
                url.searchParams.set('customer_id', customer.value);
                const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error('equipment');
                const payload = await response.json();
                payload.options.forEach((item) => equipment.add(new Option(item.name + (item.serial_number ? ` · ${item.serial_number}` : ''), item.id)));
                feedback.textContent = payload.options.length ? 'Selecione um dos equipamentos ativos deste cliente. Para outros resultados, use a pesquisa acima.' : 'Nenhum equipamento ativo encontrado para este cliente.';
            } catch (error) {
                if (error.name !== 'AbortError') feedback.textContent = 'Não foi possível carregar. Use a pesquisa acima para atualizar as opções.';
            }
        });
    }

    const receipt = document.querySelector('[data-order-receipt]');
    if (receipt && typeof DataTransfer !== 'undefined') {
        const input = receipt.querySelector('[data-photo-files]');
        const camera = receipt.querySelector('[data-photo-camera]');
        const preview = receipt.querySelector('[data-photo-previews]');
        const count = receipt.querySelector('[data-photo-count]');
        let photos = [];
        let urls = [];
        receipt.querySelector('[data-camera-control]').classList.remove('hidden');
        const render = () => {
            urls.forEach((url) => URL.revokeObjectURL(url));
            urls = [];
            preview.replaceChildren();
            const transfer = new DataTransfer();
            photos.forEach(({ file, description }, index) => {
                transfer.items.add(file);
                const card = document.createElement('div');
                card.className = 'rounded-xl border border-secondary p-3 space-y-3 min-w-0';
                const image = document.createElement('img');
                const url = URL.createObjectURL(file);
                urls.push(url);
                image.src = url;
                image.alt = `Prévia da fotografia ${index + 1}`;
                image.className = 'aspect-[4/3] w-full object-contain';
                const title = document.createElement('p');
                title.className = 'truncate text-xs text-muted';
                title.textContent = file.name;
                const label = document.createElement('label');
                label.htmlFor = `photo-description-${index}`;
                label.className = 'block text-sm';
                label.textContent = `Descrição da fotografia ${index + 1}`;
                const descriptionInput = document.createElement('textarea');
                descriptionInput.id = label.htmlFor;
                descriptionInput.name = `photo_descriptions[${index}]`;
                descriptionInput.maxLength = 1000;
                descriptionInput.className = 'form-control';
                descriptionInput.value = description;
                descriptionInput.addEventListener('input', () => { photos[index].description = descriptionInput.value; });
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'text-sm text-red-200';
                remove.textContent = 'Remover antes do envio';
                remove.addEventListener('click', () => { photos.splice(index, 1); render(); });
                card.append(image, title, label, descriptionInput, remove);
                preview.append(card);
            });
            input.files = transfer.files;
            count.textContent = `${photos.length} de no mínimo 5 fotografias selecionadas (máximo 20).`;
            count.classList.toggle('text-red-200', photos.length < 5);
        };
        const add = (files) => {
            const valid = Array.from(files).filter((file) => ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= 10 * 1024 * 1024);
            const rejected = valid.length !== files.length || photos.length + valid.length > 20;
            photos.push(...valid.slice(0, 20 - photos.length).map((file) => ({ file, description: '' })));
            render();
            if (rejected) count.textContent += ' Alguns arquivos foram recusados: use JPEG, PNG ou WebP até 10 MB e no máximo 20 fotos.';
        };
        input.addEventListener('change', () => add(input.files));
        camera.addEventListener('change', () => { add(camera.files); camera.value = ''; });
        receipt.addEventListener('submit', (event) => {
            if (photos.length < 5) { event.preventDefault(); count.textContent = 'Selecione pelo menos cinco fotografias válidas para confirmar.'; }
        });
        window.addEventListener('pagehide', () => urls.forEach((url) => URL.revokeObjectURL(url)), { once: true });
    }

    document.querySelectorAll('[data-quote-form]').forEach((form) => {
        const rows = form.querySelector('[data-quote-rows]');
        const add = form.querySelector('[data-add-quote-item]');
        const template = rows.firstElementChild?.cloneNode(true);
        if (!template) return;
        const renumber = () => {
            Array.from(rows.children).forEach((row, index) => {
                row.querySelectorAll('[name]').forEach((input) => {
                    input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`);
                    const previous = input.id;
                    input.id = `quote-${index}-${input.name.match(/\[([^\]]+)\]$/)?.[1]}`;
                    row.querySelectorAll('label').forEach((label) => { if (label.htmlFor === previous) label.htmlFor = input.id; });
                });
                const remove = row.querySelector('[data-remove-quote-item]');
                remove.classList.remove('hidden');
                remove.disabled = rows.children.length <= 1;
                remove.onclick = () => { row.remove(); renumber(); };
            });
            add.disabled = rows.children.length >= 30;
        };
        add.classList.remove('hidden');
        add.addEventListener('click', () => {
            if (rows.children.length >= 30) return;
            const row = template.cloneNode(true);
            row.querySelectorAll('input, select').forEach((input) => { input.value = input.name.includes('quantity') ? '1' : input.name.includes('unit_price') ? '0.00' : input.hasAttribute('data-catalog-kind') ? 'custom' : input.hasAttribute('data-catalog-results') ? '' : input.tagName === 'SELECT' ? 'service' : ''; });
            row.querySelectorAll('[readonly]').forEach((input) => { input.readOnly = false; });
            rows.append(row);
            renumber();
            row.dispatchEvent(new CustomEvent('catalog-row-added', { bubbles: true }));
        });
        renumber();
    });
}
