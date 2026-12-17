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

    // S09: lỗi của thao tác cũ không được mang sang thao tác mới. Xóa toast lỗi/lưu ý và lỗi dưới trường khi
    // đóng hoặc mở hộp thoại, hoặc khi gửi một biểu mẫu khác.
    let autoOpening = false;
    const clearErrors = (scope = document) => {
        container.querySelectorAll('[data-type="error"], [data-type="warning"]').forEach((element) => {
            window.bootstrap?.Toast?.getInstance(element)?.dispose();
            element.remove();
        });
        scope.querySelectorAll('[data-server-feedback]').forEach((feedback) => feedback.remove());
        scope.querySelectorAll('[data-server-error]').forEach((input) => {
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
            delete input.dataset.serverError;
        });
    };
    window.AppToast.clearErrors = clearErrors;
    document.addEventListener('hidden.bs.modal', (event) => clearErrors(event.target));
    document.addEventListener('show.bs.modal', (event) => { if (!autoOpening) clearErrors(event.target); });
    document.addEventListener('submit', () => clearErrors(document), true);

    const errorData = document.querySelector('[data-validation-errors]');
    if (!errorData) return;
    const errors = JSON.parse(errorData.dataset.validationErrors);
    // Nhiều biểu mẫu cùng tên trường (ví dụ hộp thoại từ chối của từng ngày): chỉ gắn lỗi vào biểu mẫu vừa gửi.
    const formKey = errorData.dataset.errorForm;
    const scope = (formKey && document.querySelector(`input[name="_form"][value="${CSS.escape(formKey)}"]`)?.form) || document;
    const errorToast = container.querySelector('[data-app-toast][data-type="error"]');
    let firstInput = null;
    let index = 0;
    Object.entries(errors).forEach(([key, messages]) => {
        const name = key.replace(/\.([^\.]+)/g, '[$1]');
        const inputs = [...scope.querySelectorAll(`[name="${CSS.escape(name)}"]`)].filter((input) => input.type !== 'hidden');
        inputs.slice(0, inputs[0]?.type === 'radio' ? inputs.length : 1).forEach((input) => {
            firstInput ??= input;
            input.classList.add('is-invalid');
            input.setAttribute('aria-invalid', 'true');
            input.dataset.serverError = '';
            const anchor = input.closest('.input-group, .password-field') || input;
            const existing = anchor.nextElementSibling;
            let feedback = null;
            if (!(existing?.classList.contains('invalid-feedback') && existing.textContent.trim() === messages.join(' '))) {
                feedback = document.createElement('div');
                feedback.id = `validation-feedback-${index++}`;
                feedback.className = 'invalid-feedback d-block';
                feedback.dataset.serverFeedback = '';
                feedback.textContent = messages.join(' ');
                input.setAttribute('aria-describedby', `${input.getAttribute('aria-describedby') || ''} ${feedback.id}`.trim());
                anchor.after(feedback);
            }
            // Khi người dùng sửa trường, bỏ lỗi cũ ở trường và ở thông báo để không gây hiểu nhầm.
            input.addEventListener('input', () => {
                input.classList.remove('is-invalid');
                input.removeAttribute('aria-invalid');
                feedback?.remove();
                errorToast?.querySelectorAll(`[data-error-key="${CSS.escape(key)}"]`).forEach((item) => item.remove());
                if (errorToast && !errorToast.querySelector('[data-error-key]')) {
                    window.bootstrap?.Toast?.getInstance(errorToast)?.hide();
                    errorToast.remove();
                }
            }, { once: true });
        });
    });
    if (firstInput) {
        const details = firstInput.closest('details');
        if (details) details.open = true;
        const modal = firstInput.closest('.modal');
        if (modal && window.bootstrap?.Modal) {
            autoOpening = true;
            bootstrap.Modal.getOrCreateInstance(modal).show();
            autoOpening = false;
        }
        const collapse = firstInput.closest('.collapse');
        if (collapse && window.bootstrap?.Collapse) bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).show();
    }
})();
