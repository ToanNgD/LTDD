(() => {
    const modalElement = document.getElementById('notification-detail-modal');
    if (!modalElement || !window.bootstrap) return;

    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    const openRelatedButton = modalElement.querySelector('[data-notification-open]');
    let relatedForm = null;

    const showDetails = (element) => {
        const title = modalElement.querySelector('[data-notification-title]');
        const message = modalElement.querySelector('[data-notification-message]');
        const date = modalElement.querySelector('[data-notification-date]');

        title.textContent = element.dataset.title || 'Thông báo';
        message.textContent = element.dataset.message || '';
        date.textContent = element.dataset.createdAt || '';
        relatedForm = element.closest('form');
        openRelatedButton.hidden = !relatedForm;
        modal.show();

        if (relatedForm && element.dataset.readUrl) {
            const notificationId = relatedForm.querySelector('[name="notification_id"]')?.value;
            const csrfToken = relatedForm.querySelector('[name="_token"]')?.value;
            if (notificationId && csrfToken) {
                fetch(element.dataset.readUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: new URLSearchParams({ notification_id: notificationId }),
                    credentials: 'same-origin',
                }).catch(() => {});
            }
        }
    };

    document.addEventListener('click', (event) => {
        const element = event.target.closest('[data-notification-detail]');
        if (!element) return;

        event.preventDefault();
        showDetails(element);
    });

    document.addEventListener('keydown', (event) => {
        if (!['Enter', ' '].includes(event.key) || !event.target.matches('[data-notification-detail][role="button"]')) return;

        event.preventDefault();
        showDetails(event.target);
    });

    openRelatedButton.addEventListener('click', () => {
        if (relatedForm) relatedForm.requestSubmit();
    });
})();
