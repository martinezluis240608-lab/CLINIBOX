const profilePublicBase = new URL('../../', document.currentScript.src);

class CliniboxProfileMenu extends HTMLElement {
    connectedCallback() {
        if (this.firstElementChild) return;

        this.innerHTML = `
            <details class="profile-menu">
                <summary>
                    <span class="profile-menu-mark" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none"><path d="M16 5v22M5 16h22" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>
                    </span>
                    <span class="profile-menu-name"><strong>CliniBox</strong><small></small></span>
                    <span class="profile-menu-chevron" aria-hidden="true"></span>
                </summary>
                <div class="profile-menu-options">
                    <a data-home>Ir al inicio</a>
                    <a data-profile>Mi perfil</a>
                    <form method="post"><button type="submit">Cerrar sesión</button></form>
                </div>
            </details>`;

        const menu = this.querySelector('details');
        const summary = this.querySelector('summary');
        const form = this.querySelector('form');
        const csrf = document.createElement('input');
        csrf.type = 'hidden';
        csrf.name = 'csrf_token';
        csrf.value = this.dataset.csrfToken || '';
        form.append(csrf);
        form.addEventListener('submit', async (event) => {
            if (csrf.value) return;
            event.preventDefault();
            try {
                const endpoint = new URL('api/clinica?resource=csrf', profilePublicBase);
                const response = await fetch(endpoint, { credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok) return;
                const payload = await response.json();
                if (typeof payload.token !== 'string' || payload.token === '') return;
                csrf.value = payload.token;
                form.requestSubmit();
            } catch (_) {
                // Keep the form closed if the CSRF token cannot be loaded.
            }
        });
        summary.setAttribute('aria-label', 'CliniBox, mi cuenta');
        this.querySelector('small').textContent = this.dataset.label;
        this.querySelector('[data-home]').href = new URL('../', profilePublicBase);
        const profile = this.querySelector('[data-profile]');
        if (this.dataset.profile) {
            profile.href = new URL(this.dataset.profile, profilePublicBase);
        } else {
            profile.hidden = true;
        }
        form.action = new URL('logout', profilePublicBase);
        if (this.hasAttribute('data-guest')) {
            form.hidden = true;
            profile.hidden = false;
            profile.href = new URL('login', profilePublicBase);
            profile.textContent = 'Iniciar sesión';
        }

        document.addEventListener('click', (event) => {
            if (!this.contains(event.target)) menu.open = false;
        });
        menu.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !menu.open) return;
            menu.open = false;
            summary.focus();
        });
    }
}

customElements.define('clinibox-profile-menu', CliniboxProfileMenu);
