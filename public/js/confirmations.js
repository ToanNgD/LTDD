(() => {
    const dialog = document.createElement('dialog');
    dialog.setAttribute('aria-labelledby', 'action-confirm-title');
    dialog.className = 'border-0 rounded-3 shadow p-4';
    dialog.style.cssText = 'width:min(440px,calc(100% - 32px));';
    dialog.innerHTML = '<h2 id="action-confirm-title" class="h5">Xác nhận thao tác</h2><p data-confirm-message class="text-break" style="white-space:pre-line"></p><div class="d-flex gap-2 justify-content-end"><button type="button" class="btn btn-outline-secondary" data-confirm-cancel>Hủy</button><button type="button" class="btn btn-primary" data-confirm-accept>Xác nhận</button></div>';
    document.body.append(dialog);
    let pending = null;
    let approved = null;
    dialog.querySelector('[data-confirm-cancel]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { pending = null; });
    dialog.querySelector('[data-confirm-accept]').addEventListener('click', () => {
        if (!pending) return;
        const { form, submitter } = pending;
        pending = null;
        approved = form;
        dialog.close();
        try { form.requestSubmit(submitter || undefined); }
        finally { approved = null; }
    });
    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (approved === form) return;
        const message = event.submitter?.dataset.confirm || form.dataset.confirm;
        if (!message) return;
        event.preventDefault();
        if (dialog.open) return;
        pending = { form, submitter: event.submitter };
        dialog.querySelector('[data-confirm-message]').textContent = message;
        dialog.showModal();
        dialog.querySelector('[data-confirm-cancel]').focus();
    });
})();
