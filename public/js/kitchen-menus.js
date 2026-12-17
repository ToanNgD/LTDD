// UC-3.4 Gửi duyệt thực đơn: chọn một hoặc nhiều ngày, hộp thoại xác nhận có ngày áp dụng, món ăn của từng thực đơn,
// cảnh báo cam khi gửi lần đầu sau 17:00 thứ Năm; "Hủy" giữ nguyên trạng thái Nháp.
(() => {
    const modalElement = document.querySelector('[data-submit-confirm]');
    if (!modalElement) return;
    const list = modalElement.querySelector('[data-submit-list]');
    const confirmButton = modalElement.querySelector('[data-submit-confirm-button]');
    const softLateMessage = modalElement.dataset.softLateMessage;
    const modal = () => window.bootstrap?.Modal.getOrCreateInstance(modalElement);

    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const open = (items) => {
        list.replaceChildren();
        let eligible = 0;
        items.forEach((item) => {
            const card = element('div', `menu-confirm-item${item.block ? ' is-blocked' : ''}`);
            card.append(element('strong', 'd-block', item.label));
            const dishes = element('div', 'pre-line small mt-1', item.dishes || 'Chưa có món ăn');
            card.append(dishes);
            if (item.block) {
                card.append(element('div', 'small text-danger fw-semibold mt-1', `Không gửi được: ${item.block}`));
            } else {
                eligible += 1;
                if (item.late) card.append(element('div', 'small menu-warning-orange mt-1', softLateMessage));
                const input = element('input');
                input.type = 'hidden';
                input.name = 'dates[]';
                input.value = item.date;
                card.append(input);
            }
            list.append(card);
        });
        confirmButton.disabled = eligible === 0;
        confirmButton.textContent = eligible > 1 ? `Xác nhận gửi duyệt ${eligible} ngày` : 'Xác nhận gửi duyệt';
        modal()?.show();
    };

    const checkboxes = [...document.querySelectorAll('[data-submit-checkbox]')];
    const selectAll = document.querySelector('[data-select-all-submit]');
    const selectedButton = document.querySelector('[data-submit-selected]');
    const selectedCount = document.querySelector('[data-selected-count]');
    const itemOf = (checkbox) => JSON.parse(checkbox.dataset.submitItem);
    const refreshSelection = () => {
        const count = checkboxes.filter((box) => box.checked).length;
        if (selectedCount) selectedCount.textContent = String(count);
        if (selectedButton) selectedButton.disabled = count === 0;
        if (selectAll) {
            selectAll.checked = count > 0 && count === checkboxes.length;
            selectAll.indeterminate = count > 0 && count < checkboxes.length;
            selectAll.disabled = checkboxes.length === 0;
        }
    };
    checkboxes.forEach((box) => box.addEventListener('change', refreshSelection));
    selectAll?.addEventListener('change', () => {
        checkboxes.forEach((box) => { box.checked = selectAll.checked; });
        refreshSelection();
    });
    selectedButton?.addEventListener('click', () => open(checkboxes.filter((box) => box.checked).map(itemOf)));
    document.querySelectorAll('[data-submit-one]').forEach((button) => {
        button.addEventListener('click', () => {
            const box = checkboxes.find((candidate) => itemOf(candidate).date === button.dataset.submitOne);
            if (box) open([itemOf(box)]);
        });
    });
    refreshSelection();

    // Vừa lưu bằng "Lưu và gửi duyệt" hoặc "Gửi duyệt" khi sửa: mở sẵn hộp thoại xác nhận cho các ngày vừa lưu.
    const initial = JSON.parse(modalElement.dataset.initialItems || '[]');
    if (initial.length) open(initial);
})();

// UC-3.3 Chỉnh sửa thực đơn: mở biểu mẫu theo đường dẫn, đóng thì quay lại danh sách; ngày nháp đã chốt bị khóa gửi duyệt
// cho đến khi chọn ngày khác.
(() => {
    const modalElement = document.querySelector('[data-edit-menu-modal]');
    if (!modalElement || !window.bootstrap?.Modal) return;
    const form = modalElement.querySelector('[data-edit-menu-form]');
    const dateInput = form.querySelector('[name="menu_date"]');
    const submitButton = form.querySelector('[data-edit-submit]');
    // Giữ nguyên ngày cũ thì luôn hợp lệ (kể cả ngày đã qua hạn chốt); chỉ ngày MỚI mới phải thuộc tuần được phép lập.
    if (dateInput) {
        const checkDate = () => {
            const value = dateInput.value;
            const outside = value && value !== form.dataset.originalDate
                && (value < dateInput.dataset.weekStart || value > dateInput.dataset.weekEnd);
            dateInput.setCustomValidity(outside ? dateInput.dataset.outsideMessage : '');
        };
        dateInput.addEventListener('input', checkDate);
        dateInput.addEventListener('change', checkDate);
        checkDate();
    }
    if (dateInput && form.dataset.dayLocked === '1') {
        dateInput.addEventListener('change', () => {
            const changed = dateInput.value !== form.dataset.originalDate;
            submitButton.disabled = !changed;
            form.querySelector('[data-day-locked-message]')?.classList.toggle('d-none', changed);
            dateInput.classList.toggle('is-invalid', !changed);
        });
    }
    modalElement.addEventListener('hidden.bs.modal', () => {
        const url = new URL(window.location.href);
        url.searchParams.delete('edit_date');
        window.history.replaceState(null, '', url);
    });
    window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
})();
