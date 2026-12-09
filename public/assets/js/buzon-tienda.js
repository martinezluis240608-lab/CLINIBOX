(function () {
    const dialog = document.getElementById('storeMailbox');
    const form = document.querySelector('[data-mailbox-form]');
    if (!dialog || !form) return;

    const feedback = form.querySelector('[data-mailbox-feedback]');
    document.querySelectorAll('[data-open-mailbox]').forEach(button => button.addEventListener('click', () => dialog.showModal()));
    form.querySelector('[data-close-mailbox]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        feedback.textContent = 'Enviando mensaje…';
        feedback.dataset.state = 'pending';
        try {
            const payload = Object.fromEntries(new FormData(form).entries());
            payload.action = 'mailbox_message';
            const response = await fetch('/CLINIBOX/public/api/farmacia', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'No se pudo enviar el mensaje.');
            form.reset();
            feedback.textContent = result.message || 'Recibimos tu mensaje. Gracias por escribirnos.';
            feedback.dataset.state = 'success';
        } catch (error) {
            feedback.textContent = error.message || 'Ocurrió un error al enviar tu mensaje.';
            feedback.dataset.state = 'error';
        } finally {
            submit.disabled = false;
        }
    });
})();
