(() => {
    const API = '/CLINIBOX/public/api/farmacia';
    const state = { products: [], categories: [], orders: [], sales: [], invoices: [], comments: [], cart: new Map(), report: null, saleCategory: '' };
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const money = value => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);
    const labels = { recibido: 'Recibido', preparando: 'Preparando', listo: 'Empaquetado y listo', enviado: 'Enviado', en_transito: 'En tránsito', entregado: 'Entregado', verificado: 'Verificado', cancelado: 'Cancelado' };
    const storeCategories = ['Medicamentos', 'Higiene personal', 'Cuidado de la piel', 'Vitaminas y suplementos', 'Primeros auxilios', 'Equipos médicos', 'Accesorios'];
    const normaliseCategory = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLocaleLowerCase('es-MX');

    async function api(resource, payload) {
        const query = typeof resource === 'string' ? { resource } : resource;
        const response = await fetch(payload ? API : `${API}?${new URLSearchParams(query)}`, {
            method: payload ? 'POST' : 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json', ...(payload ? { 'Content-Type': 'application/json' } : {}) },
            ...(payload ? { body: JSON.stringify(payload) } : {})
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.error || 'No se pudo completar la operación.');
        return data;
    }

    function notice(message, kind = 'success') {
        const element = $('[data-notice]');
        element.textContent = message;
        element.dataset.kind = kind;
        element.hidden = false;
        clearTimeout(notice.timer);
        notice.timer = setTimeout(() => { element.hidden = true; }, 5000);
        element.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function showSection(name) {
        const section = $('[data-panel="' + CSS.escape(name) + '"]');
        if (!section) return;
        $$('[data-panel]').forEach(panel => panel.classList.toggle('active', panel === section));
        $$('[data-section]').forEach(link => link.classList.toggle('active', link.dataset.section === name));
        const titles = { resumen: 'Punto de venta CliniBox', caja: 'Caja y cobro', facturacion: 'Facturación', reportes: 'Reportes', productos: 'Productos', pedidos: 'Empaque y guías', comentarios: 'Dudas y comentarios' };
        $('[data-page-title]').textContent = titles[name] || titles.resumen;
        $('[data-breadcrumb]').textContent = titles[name] || titles.resumen;
        if (name === 'facturacion') renderInvoiceSales();
        if (name === 'reportes' && $('[data-report-from]').value) loadReport();
        if (location.hash !== '#' + name) history.replaceState(null, '', '#' + name);
    }

    function productById(id) { return state.products.find(product => String(product.id) === String(id)); }
    function renderPosCatalog() {
        const query = $('[data-sale-search]').value.trim().toLocaleLowerCase('es-MX');
        const categories = [...new Map([...state.categories, ...state.products.map(product => String(product.category || '').trim()), ...storeCategories]
            .filter(Boolean).map(category => [normaliseCategory(category), category])).values()]
            .sort((a, b) => a.localeCompare(b, 'es-MX'));
        if (state.saleCategory && !categories.includes(state.saleCategory)) state.saleCategory = '';
        $('[data-category-current]').textContent = state.saleCategory || 'Todas las categorías';
        $('[data-category-menu]').innerHTML = categories.map(category =>
            `<button type="button" role="menuitemradio" aria-checked="${state.saleCategory === category}" data-pos-category="${escapeHtml(category)}">${escapeHtml(category)}</button>`
        ).join('') || '<span class="physical-pos-category-empty">No hay categorías disponibles.</span>';
        const available = state.products.filter(product => Number(product.active ?? 1) === 1 && Number(product.stock) > 0 &&
            (!state.saleCategory || normaliseCategory(product.category) === normaliseCategory(state.saleCategory)) &&
            (!query || `${product.name} ${product.barcode} ${product.category} ${product.description || ''}`.toLocaleLowerCase('es-MX').includes(query)));
        $('[data-pos-products]').innerHTML = available.length ? available.map(product => `<article class="physical-pos-product-card">
            <img class="physical-pos-product-photo" src="${escapeHtml(product.image_url || '')}" alt="${escapeHtml(product.name)}" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'product-photo-placeholder',textContent:'Foto no disponible'}))">
            <span class="physical-pos-product-category">${escapeHtml(product.category || 'Sin categoría')}</span>
            <strong>${escapeHtml(product.name)}</strong>
            <small>${escapeHtml(product.barcode || 'Sin código de barras')} · ${Number(product.stock)} disponibles</small>
            <div><b>${money(product.price)}</b><button type="button" data-add-pos-product="${product.id}" aria-label="Agregar ${escapeHtml(product.name)}">+</button></div>
        </article>`).join('') : '<div class="physical-pos-empty">No hay productos disponibles con este filtro.</div>';
    }

    function renderProducts() {
        const query = ($('[data-product-search]').value || '').trim().toLocaleLowerCase('es-MX');
        const products = state.products.filter(product => !query || `${product.name} ${product.barcode} ${product.category}`.toLocaleLowerCase('es-MX').includes(query));
        $('[data-products]').innerHTML = products.length ? products.map(product => `<tr>
            <td><strong class="admin-product-name">${escapeHtml(product.name)}</strong><br><small>${escapeHtml(product.category)}</small></td>
            <td><span class="admin-code">${escapeHtml(product.barcode || 'Sin código')}</span></td><td>${money(product.price)}</td>
            <td>${product.stock}</td><td>${product.min_stock}</td><td><button type="button" class="admin-button admin-button-light" data-edit-product="${product.id}">Editar</button></td></tr>`).join('') : `<tr><td colspan="6"><div class="admin-empty-inline"><strong>No hay productos registrados.</strong><span>${query ? 'Prueba con otra búsqueda.' : 'Registra el primer producto para comenzar.'}</span></div></td></tr>`;
        renderPosCatalog();
    }

    function renderProductCategories(selected = '') {
        const select = $('[data-product-category]');
        const categories = [...new Map([...state.categories, ...storeCategories]
            .map(category => [normaliseCategory(category), category])).values()];
        select.innerHTML = '<option value="">Selecciona categoría</option>' + categories.map(category =>
            `<option value="${escapeHtml(category)}">${escapeHtml(category)}</option>`
        ).join('');
        select.value = selected;
    }

    function updateSalePrice(form) {
        const cost = form.elements.cost.value;
        const margin = form.elements.margin.value;
        const price = form.elements.price;
        const help = $('[data-price-help]');
        if (cost !== '' && margin !== '' && Number.isFinite(Number(cost)) && Number.isFinite(Number(margin))) {
            price.value = (Number(cost) * (1 + Number(margin) / 100)).toFixed(2);
            price.readOnly = true;
            help.textContent = 'Calculado automáticamente con costo y margen.';
        } else {
            price.readOnly = false;
            help.textContent = (cost === '') !== (margin === '')
                ? 'Completa costo y margen, o deja ambos vacíos para capturar el precio.'
                : 'Captura un precio o indica costo y margen.';
        }
    }

    function renderCart() {
        const lines = [...state.cart.entries()].map(([id, quantity]) => ({ product: productById(id), quantity })).filter(line => line.product);
        const subtotal = lines.reduce((sum, line) => sum + Number(line.product.price) * line.quantity, 0);
        const discountField = $('[data-sale-discount]');
        const enteredDiscount = Math.max(0, Number(discountField.value) || 0);
        const discount = Math.min(subtotal, enteredDiscount);
        discountField.max = subtotal.toFixed(2);
        if (enteredDiscount !== discount) discountField.value = discount.toFixed(2);
        $('[data-sale-subtotal]').textContent = money(subtotal);
        $('[data-sale-discount-total]').textContent = `−${money(discount)}`;
        $('[data-sale-total]').textContent = money(Math.max(0, subtotal - discount));
        $('[data-charge]').disabled = lines.length === 0;
        $('[data-cart-count]').textContent = lines.reduce((sum, line) => sum + line.quantity, 0);
        $('[data-sale-lines]').innerHTML = lines.length ? lines.map(({ product, quantity }) => `<article class="physical-pos-ticket-item">
            <div class="physical-pos-ticket-item-heading"><strong>${escapeHtml(product.name)}</strong><b>${money(product.price * quantity)}</b></div>
            <small>${money(product.price)} por unidad</small>
            <div class="physical-pos-ticket-item-actions"><div class="physical-quantity-controls"><button type="button" data-cart="minus" data-id="${product.id}" aria-label="Restar">−</button><strong>${quantity}</strong><button type="button" data-cart="plus" data-id="${product.id}" aria-label="Sumar">＋</button></div><button type="button" data-cart="remove" data-id="${product.id}">Quitar</button></div>
        </article>`).join('') : '<div class="physical-pos-empty">Aún no agregas productos al ticket.</div>';
    }

    function renderStats() {
        const pending = state.orders.filter(order => !['verificado', 'cancelado'].includes(order.status)).length;
        const newQuestions = state.comments.filter(comment => comment.status === 'nueva').length;
        $('[data-stat="products"]').textContent = state.products.length;
        $('[data-stat="stock"]').textContent = state.products.reduce((sum, product) => sum + Number(product.stock), 0);
        $('[data-stat="orders"]').textContent = pending;
        $('[data-stat="questions"]').textContent = newQuestions;
        $('[data-order-count]').textContent = pending;
        $('[data-question-count]').textContent = newQuestions;
    }

    function renderRecentOrders() {
        const recent = state.orders.slice(0, 8);
        $('[data-recent-orders]').innerHTML = recent.length ? recent.map(order => `<tr><td><strong>${escapeHtml(order.id)}</strong></td><td>${escapeHtml(order.customer_name)}</td>
            <td>${order.delivery_type === 'recoger' ? 'Recoger en tienda' : 'Domicilio'}</td><td><span class="admin-badge ${order.status === 'cancelado' ? 'badge-warning' : order.status === 'verificado' ? 'badge-success' : 'badge-neutral'}">${escapeHtml(labels[order.status] || order.status)}</span></td><td>${money(order.total)}</td></tr>`).join('') : '<tr><td colspan="5">No hay pedidos registrados.</td></tr>';
    }

    function renderSales() {
        const rows = state.sales.length ? state.sales.map(sale => `<tr><td><strong>${escapeHtml(sale.id)}</strong></td>
            <td>${new Date(sale.created_at).toLocaleString('es-MX')}</td><td>${escapeHtml(sale.cashier || 'Personal de tienda')}</td><td>${escapeHtml(sale.payment_method)}</td>
            <td><strong>${money(sale.total)}</strong></td><td><button class="admin-text-link" type="button" data-reprint-sale="${escapeHtml(sale.id)}">Ver ticket</button></td></tr>`).join('') : '';
        $('[data-sales]').innerHTML = rows || '<tr><td colspan="6">No hay ventas registradas.</td></tr>';
    }

    function renderInvoiceSales() {
        const invoiced = new Set(state.invoices.map(invoice => invoice.sale_folio));
        const available = state.sales.filter(sale => !invoiced.has(sale.id));
        $('[data-invoice-sale]').innerHTML = '<option value="">Selecciona una venta sin facturar</option>' + available.map(sale =>
            `<option value="${escapeHtml(sale.id)}">${escapeHtml(sale.id)} · ${new Date(sale.created_at).toLocaleDateString('es-MX')} · ${money(sale.total)}</option>`
        ).join('');
    }

    function renderInvoices() {
        renderInvoiceSales();
        $('[data-invoices]').innerHTML = state.invoices.length ? state.invoices.map(invoice => `<tr>
            <td><strong>${escapeHtml(invoice.folio)}</strong></td><td>${escapeHtml(invoice.sale_folio)}</td><td>${new Date(invoice.created_at).toLocaleString('es-MX')}</td>
            <td>${escapeHtml(invoice.customer_name)}<br><small>${escapeHtml(invoice.rfc)}</small></td><td><strong>${money(invoice.total)}</strong></td>
            <td><button class="admin-text-link" type="button" data-print-invoice="${escapeHtml(invoice.folio)}">Ver documento</button></td></tr>`).join('') : '<tr><td colspan="6">No hay facturas registradas.</td></tr>';
    }

    function renderOrders() {
        const filter = $('[data-order-filter]').value;
        const orders = state.orders.filter(order => {
            if (filter === 'pendientes') return !['verificado', 'cancelado'].includes(order.status);
            if (filter === 'envio' || filter === 'recoger') return order.delivery_type === filter;
            return true;
        });
        $('[data-orders]').innerHTML = orders.length ? orders.map(order => {
            const lines = (order.items || []).map(item => `${escapeHtml(item.name)} × ${Number(item.quantity)} · ${money(item.total)}`).join('<br>');
            const closed = ['verificado', 'cancelado'].includes(order.status);
            return `<article class="physical-order-card" data-order-card="${escapeHtml(order.id)}">
                <div class="physical-order-heading"><div><strong>${escapeHtml(order.id)} <span class="admin-badge ${order.status === 'cancelado' ? 'badge-warning' : order.status === 'verificado' ? 'badge-success' : 'badge-neutral'}">${escapeHtml(labels[order.status] || order.status)}</span></strong>
                    <span class="physical-order-meta">${new Date(order.created_at).toLocaleString('es-MX')} · ${order.delivery_type === 'recoger' ? 'Recoger en tienda' : 'Envío a domicilio'} · ${money(order.total)}</span></div></div>
                <div class="physical-order-contact"><strong>${escapeHtml(order.customer_name)}</strong> · ${escapeHtml(order.customer_email)}${order.customer_phone ? ' · ' + escapeHtml(order.customer_phone) : ''}<br><strong>Destino:</strong> ${escapeHtml(order.destination || 'Mostrador de tienda')}</div>
                <div class="physical-order-lines"><strong>Contenido del paquete</strong><br>${lines || 'Sin productos'}${order.carrier || order.tracking_number ? `<br><strong>Guía:</strong> ${escapeHtml(order.carrier)} · ${escapeHtml(order.tracking_number)}` : ''}</div>
                ${closed ? '' : `<div class="physical-order-fields">
                    <label class="admin-field"><span>Estado / empaque</span><select data-status>${Object.entries(labels).map(([value,label]) => `<option value="${value}" ${value === order.status ? 'selected' : ''}>${escapeHtml(label)}</option>`).join('')}</select></label>
                    <label class="admin-field"><span>Paquetería</span><input data-carrier maxlength="80" value="${escapeHtml(order.carrier || '')}" placeholder="Ej. Estafeta"></label>
                    <label class="admin-field"><span>Número de guía</span><input data-tracking maxlength="80" value="${escapeHtml(order.tracking_number || '')}" placeholder="Captura la guía"></label>
                    <label class="admin-field"><span>Nota de entrega</span><input data-note maxlength="300" value="${escapeHtml(order.delivery_note || '')}" placeholder="Instrucciones / confirmación"></label>
                </div>`}<div class="physical-order-actions">${closed ? '' : `<button class="admin-button" type="button" data-save-order="${escapeHtml(order.id)}">Guardar avance</button>`}<button class="admin-button admin-button-light" type="button" data-print-label="${escapeHtml(order.id)}">Imprimir etiqueta / paquete</button></div>
            </article>`;
        }).join('') : '<div class="admin-empty-state"><div><strong>No hay pedidos registrados en esta vista.</strong><p>Los pedidos de la tienda en línea aparecerán aquí.</p></div></div>';
    }

    function renderComments() {
        $('[data-comments]').innerHTML = state.comments.length ? state.comments.map(comment => `<article class="physical-question-card">
            <div class="physical-question-heading"><div><strong>${escapeHtml(comment.product_id ? comment.product_name : (comment.subject || 'Mensaje del buzón'))}</strong><span class="physical-question-meta">${escapeHtml(comment.category === 'producto' ? 'Pregunta de producto' : comment.category)} · ${escapeHtml(comment.name)} · ${escapeHtml(comment.email)} · ${new Date(comment.created_at).toLocaleString('es-MX')}</span></div>
                <span class="admin-badge ${comment.status === 'respondida' ? 'badge-success' : 'badge-warning'}">${comment.status === 'respondida' ? 'Respondida' : 'Nueva'}</span></div>
            <p>${escapeHtml(comment.question)}</p>${comment.answer ? `<div class="physical-question-answer"><strong>Respuesta publicada</strong><br>${escapeHtml(comment.answer)}</div>` : ''}
            ${comment.product_id ? `<form class="physical-answer-form" data-answer-form="${comment.id}"><label class="admin-field"><span>${comment.answer ? 'Editar respuesta pública' : 'Respuesta para el cliente'}</span><textarea name="answer" maxlength="2000" required placeholder="Escribe una respuesta clara">${escapeHtml(comment.answer)}</textarea></label><button class="admin-button" type="submit">${comment.answer ? 'Actualizar respuesta' : 'Responder'}</button></form>` : ''}
        </article>`).join('') : '<div class="admin-empty-state"><div><strong>No hay dudas ni comentarios registrados.</strong><p>Los mensajes enviados desde la tienda en línea aparecerán aquí.</p></div></div>';
    }

    async function refresh() {
        try {
            const results = await Promise.allSettled([
                api('staff_products'), api('orders'), api('sales'), api('comments'), api('invoices')
            ]);
            const failures = [];
            const [products, orders, sales, comments, invoices] = results.map((result, index) => {
                if (result.status === 'fulfilled') return result.value;
                failures.push(['productos', 'pedidos', 'ventas', 'dudas', 'facturas'][index]);
                return {};
            });
            state.products = products.products || [];
            state.categories = products.categories || [];
            renderProductCategories($('[data-product-category]').value);
            state.orders = orders.orders || [];
            state.sales = sales.sales || [];
            state.comments = comments.comments || [];
            state.invoices = invoices.invoices || [];
            renderProducts(); renderCart(); renderStats(); renderRecentOrders(); renderSales(); renderInvoices(); renderOrders(); renderComments();
            if (failures.length) notice(`No se pudieron consultar ${failures.join(', ')}. Revisa la conexión y actualiza los datos.`, 'error');
        } catch (error) { notice(error.message, 'error'); }
    }

    function addToCart(product, quantity) {
        if (!product) { notice('Selecciona un producto del inventario.', 'error'); return; }
        const current = state.cart.get(String(product.id)) || 0;
        if (quantity < 1 || current + quantity > Number(product.stock)) { notice('La cantidad supera las existencias disponibles.', 'error'); return; }
        state.cart.set(String(product.id), current + quantity);
        renderCart();
    }

    function showReceipt(sale) {
        const content = $('[data-receipt-content]');
        $('[data-print-receipt]').textContent = 'Imprimir ticket';
        content.innerHTML = `<div class="physical-receipt-head"><strong>Punto de venta CliniBox</strong><span>Ticket / comprobante interno</span><span>${escapeHtml(sale.id)} · ${new Date(sale.created_at).toLocaleString('es-MX')}</span><span>Atendió: ${escapeHtml(sale.cashier || 'Personal de tienda')}</span></div>
            <div class="physical-receipt-lines">${(sale.items || []).map(item => `<div class="physical-receipt-line"><span>${escapeHtml(item.name)} × ${Number(item.quantity)}</span><strong>${money(item.total)}</strong></div>`).join('')}<div class="physical-receipt-line"><span>Subtotal</span><strong>${money(sale.subtotal)}</strong></div><div class="physical-receipt-line"><span>Descuento</span><strong>−${money(sale.discount)}</strong></div><div class="physical-receipt-line"><span>Forma de pago</span><strong>${escapeHtml(sale.payment_method)}</strong></div></div>
            <div class="physical-receipt-total"><span>Total</span><span>${money(sale.total)}</span></div><p class="admin-page-description">Comprobante interno de caja. No es un CFDI.</p>`;
        $('[data-receipt]').showModal();
    }

    function showInvoice(invoice) {
        const content = $('[data-receipt-content]');
        $('[data-print-receipt]').textContent = 'Imprimir factura interna';
        const subtotal = (invoice.items || []).reduce((sum, item) => sum + Number(item.total), 0);
        content.innerHTML = `<div class="physical-receipt-head"><strong>Punto de venta CliniBox</strong><span>Factura interna · Sin timbrado CFDI</span>
            <span>Folio ${escapeHtml(invoice.folio)} · ${new Date(invoice.created_at).toLocaleString('es-MX')}</span><span>Venta relacionada: ${escapeHtml(invoice.sale_folio)}</span></div>
            <div class="physical-invoice-recipient"><strong>Receptor</strong><br>${escapeHtml(invoice.customer_name)} · RFC ${escapeHtml(invoice.rfc)}<br>${escapeHtml(invoice.email)} · C.P. ${escapeHtml(invoice.postal_code)}<br>Régimen ${escapeHtml(invoice.tax_regime)} · Uso ${escapeHtml(invoice.cfdi_use)}</div>
            <div class="physical-receipt-lines">${(invoice.items || []).map(item => `<div class="physical-receipt-line"><span>${escapeHtml(item.name)} × ${Number(item.quantity)}</span><strong>${money(item.total)}</strong></div>`).join('')}<div class="physical-receipt-line"><span>Forma de pago</span><strong>${escapeHtml(invoice.payment_method)}</strong></div></div>
            <div class="physical-receipt-line"><span>Subtotal</span><strong>${money(subtotal)}</strong></div><div class="physical-receipt-line"><span>Descuento</span><strong>−${money(invoice.discount || 0)}</strong></div><div class="physical-receipt-total"><span>Total</span><span>${money(invoice.total)}</span></div>
            <p class="admin-page-description">Registro interno para control de facturación. No es un comprobante fiscal digital timbrado.</p>`;
        $('[data-receipt]').showModal();
    }

    async function createInvoice(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = $('button[type="submit"]', form);
        button.disabled = true;
        const payload = Object.fromEntries(new FormData(form).entries());
        payload.action = 'create_invoice';
        try {
            const result = await api('', payload);
            form.reset();
            await refresh();
            const invoice = state.invoices.find(item => item.folio === result.invoice?.folio);
            if (invoice) showInvoice(invoice);
            notice(`Factura interna ${result.invoice?.folio || ''} guardada en el historial.`);
        } catch (error) { notice(error.message, 'error'); }
        finally { button.disabled = false; }
    }

    function localDateInput(date) {
        const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
        return local.toISOString().slice(0, 10);
    }

    async function loadReport() {
        const from = $('[data-report-from]').value;
        const to = $('[data-report-to]').value;
        if (!from || !to) return;
        const button = $('[data-report-form] button[type="submit"]');
        button.disabled = true;
        try {
            const result = await api({ resource: 'reports', from, to });
            state.report = result.report;
            const report = state.report;
            $('[data-report-sales-count]').textContent = report.sales_count;
            $('[data-report-sales-total]').textContent = money(report.sales_total);
            $('[data-report-invoice-count]').textContent = report.invoice_count;
            $('[data-report-days]').innerHTML = report.by_day.length ? report.by_day.map(day => `<tr><td>${new Date(`${day.date}T00:00:00`).toLocaleDateString('es-MX')}</td><td>${day.count}</td><td><strong>${money(day.amount)}</strong></td></tr>`).join('') : '<tr><td colspan="3">No hay ventas en el periodo seleccionado.</td></tr>';
            $('[data-report-payments]').innerHTML = report.by_payment.length ? report.by_payment.map(row => `<tr><td>${escapeHtml(row.method)}</td><td>${row.count}</td><td><strong>${money(row.amount)}</strong></td></tr>`).join('') : '<tr><td colspan="3">No hay ventas en el periodo seleccionado.</td></tr>';
            $('[data-export-report]').disabled = false;
        } catch (error) { notice(error.message, 'error'); }
        finally { button.disabled = false; }
    }

    function exportReport() {
        if (!state.report) return;
        const rows = [
            ['Tipo', 'Periodo', 'Cantidad', 'Importe'],
            ['Resumen', `${state.report.from} a ${state.report.to}`, state.report.sales_count, state.report.sales_total],
            ...state.report.by_day.map(row => ['Día', row.date, row.count, row.amount]),
            ...state.report.by_payment.map(row => [`Pago: ${row.method}`, `${state.report.from} a ${state.report.to}`, row.count, row.amount]),
            ['Facturas internas', `${state.report.from} a ${state.report.to}`, state.report.invoice_count, '']
        ];
        const csv = '\uFEFF' + rows.map(row => row.map(value => `"${String(value ?? '').replaceAll('"', '""')}"`).join(',')).join('\r\n');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        link.download = `reporte-punto-venta-${state.report.from}-${state.report.to}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
    }

    async function charge() {
        const lines = [...state.cart.entries()].map(([id, quantity]) => ({ product: productById(id), quantity })).filter(line => line.product);
        if (!lines.length) return;
        $('[data-charge]').disabled = true;
        try {
            const result = await api('', { action: 'sale', payment_method: $('[data-payment]').value, discount: Number($('[data-sale-discount]').value) || 0, items: lines.map(line => ({ barcode: line.product.barcode, quantity: line.quantity })) });
            state.cart.clear(); $('[data-sale-discount]').value = '0'; renderCart(); await refresh(); showReceipt(result.sale);
        } catch (error) { notice(error.message, 'error'); await refresh(); }
        finally { $('[data-charge]').disabled = state.cart.size === 0; }
    }

    async function saveProduct(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const data = Object.fromEntries(new FormData(form).entries());
        data.id = Number(data.id) || 0;
        data.action = 'save_product';
        try {
            const result = await api('', data);
            form.reset(); form.elements.id.value = ''; form.elements.price.readOnly = false; $('[data-product-heading]').textContent = 'Dar de alta producto'; $('[data-reset-product]').hidden = true;
            $('[data-price-help]').textContent = 'Captura un precio o indica costo y margen.';
            await refresh(); notice(`Producto guardado: ${result.product.name}. Ya está disponible en la tienda en línea.`);
        } catch (error) { notice(error.message, 'error'); }
    }

    function editProduct(id) {
        const product = productById(id); if (!product) return;
        const form = $('[data-product-form]');
        Object.entries({ id: product.id, name: product.name, sku: product.sku, category: product.category, barcode: product.barcode, cost: product.cost, margin: product.margin, price: product.price, stock: product.stock, min_stock: product.min_stock, description: product.description, image_url: product.image_url, active: product.active }).forEach(([key,value]) => {
            if (key === 'active') form.elements.active.checked = Number(value) === 1;
            else if (key === 'category') renderProductCategories(value);
            else form.elements[key].value = value ?? '';
        });
        updateSalePrice(form);
        $('[data-product-heading]').textContent = 'Editar producto'; $('[data-reset-product]').hidden = false;
        showSection('productos'); form.elements.name.focus();
    }

    async function saveOrder(button) {
        const card = button.closest('[data-order-card]'); button.disabled = true;
        try {
            await api('', { action: 'update_order', id: button.dataset.saveOrder, status: $('[data-status]', card).value,
                carrier: $('[data-carrier]', card).value, tracking_number: $('[data-tracking]', card).value, delivery_note: $('[data-note]', card).value });
            await refresh(); notice('Pedido actualizado. Su avance ya está disponible en el seguimiento de cliente.');
        } catch (error) { notice(error.message, 'error'); }
        finally { button.disabled = false; }
    }

    function printLabel(id) {
        const order = state.orders.find(item => item.id === id); if (!order) return;
        const popup = window.open('', '_blank', 'width=760,height=680');
        if (!popup) { notice('Permite las ventanas emergentes para imprimir la etiqueta.', 'error'); return; }
        popup.document.write(`<!doctype html><html lang="es"><meta charset="utf-8"><title>Etiqueta ${escapeHtml(order.id)}</title><style>body{font:16px Arial,sans-serif;color:#172f42;margin:24px}.label{max-width:680px;margin:auto;border:2px solid #203e50;padding:24px}.brand{font-size:22px;font-weight:bold}.folio{margin:18px 0;font-size:24px;font-weight:bold}.name{font-size:21px;font-weight:bold}.address{margin:12px 0;white-space:pre-wrap;line-height:1.5}.guide{margin-top:18px;padding:16px;border:1px dashed #607b8b;font-size:18px}table{width:100%;border-collapse:collapse;margin-top:15px}td{padding:7px 0;border-bottom:1px solid #ddd}@media print{body{margin:0}.label{border:0}}</style><div class="label"><div class="brand">Punto de venta CliniBox</div><div class="folio">${escapeHtml(order.id)}</div><div class="name">${escapeHtml(order.customer_name)}</div><div>${escapeHtml(order.customer_phone || '')} · ${escapeHtml(order.customer_email)}</div><div class="address">${escapeHtml(order.destination || 'Recoger en tienda')}</div><div class="guide"><strong>${escapeHtml(order.carrier || (order.delivery_type === 'recoger' ? 'Recolección en tienda' : 'Paquetería pendiente'))}</strong><br>Guía: ${escapeHtml(order.tracking_number || 'Pendiente de captura')}</div><table>${(order.items || []).map(item => `<tr><td>${escapeHtml(item.name)}</td><td>${Number(item.quantity)} pza.</td></tr>`).join('')}</table></div><script>window.onload=()=>window.print()<\/script></html>`);
        popup.document.close();
    }

    async function answerQuestion(event) {
        event.preventDefault(); const form = event.currentTarget; const button = $('button[type="submit"]', form); button.disabled = true;
        try { await api('', { action: 'answer_question', id: form.dataset.answerForm, answer: form.elements.answer.value }); await refresh(); notice('La respuesta quedó publicada en la ficha del producto.'); }
        catch (error) { notice(error.message, 'error'); }
        finally { button.disabled = false; }
    }

    const today = localDateInput(new Date());
    $('[data-report-to]').value = today;
    $('[data-report-from]').value = today.slice(0, 8) + '01';
    $$('[data-section]').forEach(link => link.addEventListener('click', event => { event.preventDefault(); showSection(link.dataset.section); }));
    const initialSection = location.hash.slice(1); showSection($('[data-panel="' + CSS.escape(initialSection) + '"]') ? initialSection : 'resumen');
    $('[data-current-date]').textContent = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium' }).format(new Date());
    $('[data-refresh]').addEventListener('click', refresh);
    $('[data-refresh-comments]').addEventListener('click', async () => { try { const result = await api('comments'); state.comments = result.comments || []; renderComments(); renderStats(); } catch (error) { notice(error.message, 'error'); } });
    renderProductCategories();
    $('[data-product-form]').addEventListener('input', event => {
        if (['cost', 'margin'].includes(event.target.name)) updateSalePrice(event.currentTarget);
    });
    $('[data-product-form]').addEventListener('reset', () => setTimeout(() => {
        $('[data-product-form]').elements.price.readOnly = false;
        $('[data-price-help]').textContent = 'Captura un precio o indica costo y margen.';
        renderProductCategories();
    }, 0));
    $('[data-sale-search]').addEventListener('input', renderPosCatalog);
    $('[data-sale-categories]').addEventListener('click', event => {
        const current = event.target.closest('[data-category-current]');
        if (current) {
            state.saleCategory = '';
            $('[data-category-menu]').hidden = true;
            $('[data-category-toggle]').setAttribute('aria-expanded', 'false');
            renderPosCatalog();
            return;
        }
        const toggle = event.target.closest('[data-category-toggle]');
        if (toggle) {
            const menu = $('[data-category-menu]');
            menu.hidden = !menu.hidden;
            toggle.setAttribute('aria-expanded', String(!menu.hidden));
            return;
        }
        const button = event.target.closest('[data-pos-category]');
        if (!button) return;
        state.saleCategory = button.dataset.posCategory;
        $('[data-category-menu]').hidden = true;
        $('[data-category-toggle]').setAttribute('aria-expanded', 'false');
        renderPosCatalog();
    });
    document.addEventListener('click', event => {
        if (event.target.closest('[data-sale-categories]')) return;
        $('[data-category-menu]').hidden = true;
        $('[data-category-toggle]').setAttribute('aria-expanded', 'false');
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || $('[data-category-menu]').hidden) return;
        $('[data-category-menu]').hidden = true;
        $('[data-category-toggle]').setAttribute('aria-expanded', 'false');
        $('[data-category-toggle]').focus();
    });
    $('[data-pos-products]').addEventListener('click', event => {
        const button = event.target.closest('[data-add-pos-product]');
        if (button) addToCart(productById(button.dataset.addPosProduct), 1);
    });
    $('[data-sale-discount]').addEventListener('input', renderCart);
    $('[data-sale-barcode]').addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const code = event.currentTarget.value.trim().toLocaleLowerCase('es-MX');
        const product = state.products.find(item => String(item.barcode).toLocaleLowerCase('es-MX') === code);
        if (!product) { notice('Ese código no está registrado en el catálogo.', 'error'); return; }
        addToCart(product, 1); event.currentTarget.value = '';
    });
    $('[data-sale-lines]').addEventListener('click', event => {
        const button = event.target.closest('[data-cart]'); if (!button) return;
        const id = button.dataset.id; const current = state.cart.get(id) || 0;
        if (button.dataset.cart === 'remove' || (button.dataset.cart === 'minus' && current <= 1)) state.cart.delete(id);
        else if (button.dataset.cart === 'minus') state.cart.set(id, current - 1);
        else { const product = productById(id); if (product && current < product.stock) state.cart.set(id, current + 1); else notice('No hay más existencias disponibles.', 'error'); }
        renderCart();
    });
    $('[data-charge]').addEventListener('click', charge);
    $('[data-product-form]').addEventListener('submit', saveProduct);
    $('[data-product-form]').addEventListener('reset', () => setTimeout(() => { $('[data-product-heading]').textContent = 'Dar de alta producto'; $('[data-reset-product]').hidden = true; }, 0));
    $('[data-reset-product]').addEventListener('click', () => $('[data-product-form]').reset());
    $('[data-product-search]').addEventListener('input', renderProducts);
    $('[data-products]').addEventListener('click', event => { const button = event.target.closest('[data-edit-product]'); if (button) editProduct(button.dataset.editProduct); });
    $('[data-orders]').addEventListener('click', event => { const save = event.target.closest('[data-save-order]'); const label = event.target.closest('[data-print-label]'); if (save) saveOrder(save); if (label) printLabel(label.dataset.printLabel); });
    $('[data-order-filter]').addEventListener('change', renderOrders);
    $('[data-comments]').addEventListener('submit', event => { if (event.target.matches('[data-answer-form]')) answerQuestion(event); });
    ['[data-sales]', '[data-invoices]'].forEach(selector => $(selector).addEventListener('click', event => {
        const button = event.target.closest('[data-reprint-sale]');
        if (button) { const sale = state.sales.find(item => item.id === button.dataset.reprintSale); if (sale) showReceipt(sale); }
    }));
    $('[data-close-receipt]').addEventListener('click', () => $('[data-receipt]').close());
    $('[data-print-receipt]').addEventListener('click', () => window.print());
    $('[data-invoice-form]').addEventListener('submit', createInvoice);
    $('[data-invoices]').addEventListener('click', event => {
        const button = event.target.closest('[data-print-invoice]');
        if (button) { const invoice = state.invoices.find(item => item.folio === button.dataset.printInvoice); if (invoice) showInvoice(invoice); }
    });
    $('[data-report-form]').addEventListener('submit', event => { event.preventDefault(); loadReport(); });
    $('[data-export-report]').addEventListener('click', exportReport);
    refresh();
    setInterval(() => { if (['#pedidos', '#comentarios', '#facturacion'].includes(location.hash)) refresh(); }, 45000);
})();
