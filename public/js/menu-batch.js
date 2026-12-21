// UC-3.2 Lập thực đơn nhiều ngày: chỉ chọn ngày phục vụ còn trống của tuần được phép lập,
// báo lý do ngay dưới ngày không hợp lệ; "Thêm ngày" và "Tạo cả tuần" chỉ sinh ngày hợp lệ.
document.querySelectorAll('[data-menu-batch]').forEach((form) => {
    const rows = form.querySelector('[data-batch-rows]');
    const sample = rows.querySelector('tr').cloneNode(true);
    sample.querySelectorAll('.invalid-feedback').forEach((element) => element.remove());
    sample.querySelectorAll('.is-invalid').forEach((element) => element.classList.remove('is-invalid'));
    const days = JSON.parse(form.dataset.weekDays || '[]');
    const weekStart = form.dataset.weekStart;
    const weekEnd = form.dataset.weekEnd;
    const outsideMessage = form.dataset.outsideMessage;
    const toast = (message, type = 'warning') => (window.AppToast ? window.AppToast.show(message, type) : window.alert(message));

    const dateInputs = () => [...rows.querySelectorAll('[data-date-input]')];
    const usedDates = () => dateInputs().map((input) => input.value).filter(Boolean);
    const nextAvailable = () => days.find((day) => day.status === 'available' && !usedDates().includes(day.date));

    const dateError = (input) => {
        const value = input.value;
        if (!value) return '';
        if (value < weekStart || value > weekEnd) return outsideMessage;
        const info = days.find((day) => day.date === value);
        if (info && info.status !== 'available') return info.message;
        if (usedDates().filter((date) => date === value).length > 1) return 'Ngày được chọn bị lặp trong danh sách.';
        return '';
    };

    const validateDates = () => {
        dateInputs().forEach((input) => {
            input.setCustomValidity(dateError(input));
            if (input.value && window.AppForms) {
                const message = window.AppForms.messageFor(input);
                if (message) window.AppForms.showError(input, message);
                else if (input.dataset.serverError === undefined) window.AppForms.clearError(input);
            }
        });
    };

    const reindex = () => {
        [...rows.children].forEach((row, index) => {
            row.querySelector('[data-row-number]').textContent = index + 1;
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/menus\[\d+\]/, `menus[${index}]`);
            });
            const dateInput = row.querySelector('[data-date-input]');
            if (dateInput) dateInput.id = `menu-row-date-${index}`;
        });
        form.querySelector('[data-batch-count]').textContent = `${rows.children.length} ngày`;
    };

    const append = (date) => {
        if (rows.children.length >= 31) { toast('Tối đa 31 ngày mỗi lần lưu.'); return null; }
        const row = sample.cloneNode(true);
        row.querySelectorAll('input, textarea').forEach((input) => { input.value = input.type === 'date' ? date : ''; });
        rows.append(row);
        reindex();
        return row;
    };

    form.querySelector('[data-batch-add]').addEventListener('click', () => {
        const day = nextAvailable();
        if (!day) {
            toast('Tuần được phép lập không còn ngày phục vụ nào chưa có thực đơn.');
            return;
        }
        const row = append(day.date);
        if (!row) return;
        validateDates();
        row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        row.querySelector('textarea')?.focus({ preventScroll: true });
    });

    form.querySelectorAll('[data-week-day]').forEach((button) => {
        button.addEventListener('click', () => {
            const date = button.dataset.weekDay;
            if (usedDates().includes(date)) {
                toast('Ngày này đã có trong danh sách đang lập.', 'info');
                return;
            }
            const empty = dateInputs().find((input) => !input.value);
            const row = empty ? empty.closest('tr') : append(date);
            if (!row) return;
            if (empty) empty.value = date;
            validateDates();
            row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            row.querySelector('textarea')?.focus({ preventScroll: true });
        });
    });

    rows.addEventListener('click', (event) => {
        if (!event.target.closest('[data-batch-remove]')) return;
        if (rows.children.length === 1) { toast('Cần giữ ít nhất một ngày.'); return; }
        event.target.closest('tr').remove();
        reindex();
        validateDates();
    });

    rows.addEventListener('change', (event) => {
        if (event.target.matches('[data-date-input]')) validateDates();
    });

    form.querySelector('[data-batch-week-fill]').addEventListener('click', () => {
        const available = days.filter((day) => day.status === 'available');
        if (!available.length) {
            toast('Tuần được phép lập không còn ngày phục vụ nào chưa có thực đơn.');
            return;
        }
        const hasContent = [...rows.querySelectorAll('textarea')].some((input) => input.value.trim());
        if (hasContent && !window.confirm('Thay nội dung đang nhập bằng các ngày phục vụ còn trống của tuần?')) return;
        rows.replaceChildren();
        available.forEach((day) => append(day.date));
        validateDates();
    });

    form.addEventListener('submit', validateDates, true);
    validateDates();
});

document.querySelectorAll('[data-menu-import]').forEach((form) => {
    const input = form.querySelector('[type="file"]');
    const filename = form.querySelector('[data-import-filename]');
    input.addEventListener('change', () => {
        filename.textContent = input.files[0]?.name || 'Chọn hoặc kéo thả tệp vào đây';
        form.querySelector('.menu-import-picker').classList.toggle('has-file', input.files.length > 0);
    });
});
