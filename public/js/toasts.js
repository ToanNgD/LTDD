(() => {
    const container = document.querySelector('[data-toast-container]');
    if (!container) return;
    const titles = { success: 'Thành công', error: 'Không thể thực hiện', warning: 'Lưu ý', info: 'Thông tin' };
    const initialize = (element) => {
        const type = element.dataset.type;
        if (window.bootstrap?.Toast) {
            const toast = bootstrap.Toast.getOrCreateInstance(element, {
                autohide: type === 'success' || type === 'info', delay: 5000,
            });
            element.addEventListener('hidden.bs.toast', () => { toast.dispose(); element.remove(); }, { once: true });
            toast.show();
        } else {
            element.classList.add('show');
            element.querySelector('.btn-close')?.addEventListener('click', () => element.remove());
        }
        return element;
    };
    window.AppToast = {
        show(message, type = 'info') {
            if (!Object.hasOwn(titles, type)) type = 'info';
            message = String(message ?? '').trim();
            if (!message) return;
            const duplicate = [...container.children].find((element) => element.dataset.type === type && element.querySelector('.toast-body')?.textContent === message);
            if (duplicate) return duplicate;
            while (container.children.length >= 5) {
                const oldest = container.firstElementChild;
                window.bootstrap?.Toast?.getInstance(oldest)?.dispose();
                oldest.remove();
            }
            const toast = document.createElement('div');
            toast.className = `toast app-toast app-toast--${type}`;
            toast.dataset.type = type;
            toast.setAttribute('role', type === 'error' || type === 'warning' ? 'alert' : 'status');
            toast.setAttribute('aria-live', type === 'error' || type === 'warning' ? 'assertive' : 'polite');
            toast.setAttribute('aria-atomic', 'true');
            const header = document.createElement('div');
            header.className = 'toast-header';
            const title = document.createElement('strong');
            title.className = 'me-auto';
            title.textContent = titles[type];
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'btn-close';
            close.dataset.bsDismiss = 'toast';
            close.setAttribute('aria-label', 'Đóng thông báo');
            header.append(title, close);
            const body = document.createElement('div');
            body.className = 'toast-body';
            body.textContent = message;
            toast.append(header, body);
            container.append(toast);
            return initialize(toast);
        },
    };
    container.querySelectorAll('[data-app-toast]').forEach(initialize);

    const errorData = document.querySelector('[data-validation-errors]');
    if (!errorData) return;
    const errors = JSON.parse(errorData.dataset.validationErrors);
    let firstInput = null;
    let index = 0;
    Object.entries(errors).forEach(([key, messages]) => {
        const name = key.replace(/\.([^\.]+)/g, '[$1]');
        document.getElementsByName(name).forEach((input) => {
            if (input.type === 'hidden') return;
            firstInput ??= input;
            input.classList.add('is-invalid');
            input.setAttribute('aria-invalid', 'true');
            const feedback = document.createElement('div');
            feedback.id = `validation-feedback-${index++}`;
            feedback.className = 'invalid-feedback d-block';
            feedback.textContent = messages.join(' ');
            const previousDescription = input.getAttribute('aria-describedby') || '';
            input.setAttribute('aria-describedby', `${previousDescription} ${feedback.id}`.trim());
            (input.closest('.input-group') || input).after(feedback);
            input.addEventListener('input', () => {
                input.classList.remove('is-invalid');
                input.removeAttribute('aria-invalid');
                if (previousDescription) input.setAttribute('aria-describedby', previousDescription);
                else input.removeAttribute('aria-describedby');
                feedback.remove();
            }, { once: true });
        });
    });
    if (firstInput) {
        const details = firstInput.closest('details');
        if (details) details.open = true;
        const modal = firstInput.closest('.modal');
        if (modal && window.bootstrap?.Modal) bootstrap.Modal.getOrCreateInstance(modal).show();
        const collapse = firstInput.closest('.collapse');
        if (collapse && window.bootstrap?.Collapse) bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).show();
    }
})();
