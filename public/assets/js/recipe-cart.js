(function () {
  'use strict';

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[character]);
  }

  function quantityOf(item) {
    return Math.max(1, Number.parseInt(item.quantity, 10) || 1);
  }

  function purchaseIssue(prescription) {
    if (prescription.status !== 'activa') return 'Solo puedes comprar los medicamentos de una receta activa.';
    if (!Array.isArray(prescription.items) || !prescription.items.length) return 'Esta receta no tiene productos enlazados al catálogo de farmacia. Pide al médico que seleccione los productos al emitirla.';
    const unavailable = prescription.items.find(item => !item.active || Number(item.productId) < 1 || Number(item.stock) < quantityOf(item));
    if (unavailable) {
      const reason = !unavailable.active || Number(unavailable.productId) < 1
        ? 'ya no está disponible en el catálogo'
        : `solo tiene ${Number(unavailable.stock)} en existencia y la receta indica ${quantityOf(unavailable)}`;
      return `${unavailable.productName} ${reason}. Contacta a farmacia para revisar disponibilidad.`;
    }
    return '';
  }

  function addPrescription(prescription) {
    const issue = purchaseIssue(prescription);
    if (issue) throw new Error(issue);
    if (!window.cliniboxCart || typeof window.cliniboxCart.add !== 'function') {
      throw new Error('No se pudo abrir la canasta. Recarga la página e inténtalo de nuevo.');
    }
    prescription.items.forEach(item => {
      window.cliniboxCart.add({
        id: Number(item.productId),
        product_id: Number(item.productId),
        barcode: item.barcode || '',
        name: item.productName,
        category: item.category || 'Medicamentos',
        price: Number(item.price),
        emoji: item.emoji || '💊',
        quantity: quantityOf(item)
      });
    });
    return prescription.items.length;
  }

  async function patientPrescriptionData() {
    if (typeof window.clinicApi !== 'function') return null;
    const profileResponse = await window.clinicApi('profile');
    const profile = profileResponse.profile || {};
    if (!Object.prototype.hasOwnProperty.call(profile, 'address')) return null;
    const prescriptionsResponse = await window.clinicApi('prescriptions');
    return {
      profile,
      prescriptions: (prescriptionsResponse.prescriptions || []).filter(item => item.status === 'activa')
    };
  }

  async function initializeBasketPrescription() {
    const section = document.getElementById('basketPrescription');
    if (!section) return;
    const select = document.getElementById('basketPrescriptionSelect');
    const preview = document.getElementById('basketPrescriptionPreview');
    const feedback = document.getElementById('basketPrescriptionFeedback');
    const buyButton = document.getElementById('basketBuyPrescription');
    let prescriptions = [];

    try {
      const data = await patientPrescriptionData();
      if (!data) return;
      prescriptions = data.prescriptions;
      section.hidden = false;
      if (!prescriptions.length) {
        select.innerHTML = '<option value="">No tienes recetas activas</option>';
        select.disabled = true;
        buyButton.disabled = true;
        preview.textContent = 'Cuando tu médico emita una receta activa, podrás agregar sus productos aquí.';
        return;
      }
      select.innerHTML = prescriptions.map(item => `<option value="${Number(item.id)}">Receta #RX-${String(item.id).padStart(6, '0')} · ${escapeHtml(item.doctor || 'Médico')} · ${escapeHtml(item.date || '')}</option>`).join('');

      const renderPreview = () => {
        const prescription = prescriptions.find(item => Number(item.id) === Number(select.value));
        if (!prescription) return;
        preview.innerHTML = (prescription.items || []).length
          ? `<ul>${prescription.items.map(item => `<li><strong>${escapeHtml(item.productName)}</strong> · ${escapeHtml(item.dose)} · Cantidad: ${quantityOf(item)} · Existencias: ${Number(item.stock)}</li>`).join('')}</ul>`
          : '<p>Esta receta no tiene productos vinculados al catálogo. Pide al médico que los seleccione al emitirla.</p>';
        const issue = purchaseIssue(prescription);
        buyButton.disabled = Boolean(issue);
        feedback.textContent = issue;
      };
      select.addEventListener('change', renderPreview);
      buyButton.addEventListener('click', () => {
        const prescription = prescriptions.find(item => Number(item.id) === Number(select.value));
        try {
          const count = addPrescription(prescription);
          feedback.textContent = `${count} producto${count === 1 ? '' : 's'} de la receta agregado${count === 1 ? '' : 's'} a la canasta.`;
          window.location.href = '/CLINIBOX/public/carrito';
        } catch (error) {
          feedback.textContent = error.message;
        }
      });
      const requestedPrescriptionId = Number(new URLSearchParams(window.location.search).get('receta_id') || 0);
      if (requestedPrescriptionId && prescriptions.some(item => Number(item.id) === requestedPrescriptionId)) {
        select.value = String(requestedPrescriptionId);
      }
      renderPreview();
      if (requestedPrescriptionId) section.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } catch (_) {
      // Visitors and non-patient accounts do not see prescription data.
    }
  }

  window.cliniboxRecipeCart = Object.freeze({
    addPrescription,
    purchaseIssue,
    patientPrescriptionData
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeBasketPrescription, { once: true });
  } else {
    initializeBasketPrescription();
  }
})();
