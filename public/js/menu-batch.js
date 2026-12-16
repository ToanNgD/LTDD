document.querySelectorAll('[data-menu-batch]').forEach((form) => {
    const rows = form.querySelector('[data-batch-rows]');
    const sample = rows.querySelector('tr').cloneNode(true);
    const reindex = () => {
        [...rows.children].forEach((row, index) => {
            row.querySelector('[data-row-number]').textContent = index + 1;
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/menus\[\d+\]/, `menus[${index}]`);
            });
        });
        form.querySelector('[data-batch-count]').textContent = `${rows.children.length} ngày`;
    };
    const append = (date = '') => {
        if (rows.children.length >= 31) { window.AppToast?.show('Tối đa 31 ngày mỗi lần lưu.', 'warning'); return; }
        const row = sample.cloneNode(true);
        row.querySelectorAll('input, textarea').forEach((input) => { input.value = input.type === 'date' ? date : ''; });
        rows.append(row);
        reindex();
    };
    form.querySelector('[data-batch-add]').addEventListener('click', () => append());
    rows.addEventListener('click', (event) => {
        if (event.target.closest('[data-batch-remove]')) {
            if (rows.children.length === 1) { window.AppToast?.show('Cần giữ ít nhất một ngày.', 'warning'); return; }
            event.target.closest('tr').remove();
            reindex();
        }
    });
    form.querySelector('[data-batch-week-fill]').addEventListener('click', () => {
        const value = form.querySelector('[data-batch-week]').value;
        if (!value) { window.AppToast?.show('Hãy chọn tuần áp dụng.', 'warning'); return; }
        if ([...rows.querySelectorAll('textarea')].some((input) => input.value.trim()) && !window.confirm('Thay nội dung đang nhập bằng 7 dòng của tuần đã chọn?')) return;
        const date = new Date(`${value}T00:00:00Z`);
        date.setUTCDate(date.getUTCDate() - (date.getUTCDay() + 6) % 7);
        rows.replaceChildren();
        for (let day = 0; day < 7; day++) {
            append(date.toISOString().slice(0, 10));
            date.setUTCDate(date.getUTCDate() + 1);
        }
    });
});

document.querySelectorAll('[data-menu-import]').forEach((form) => {
    const input = form.querySelector('[type="file"]');
    const filename = form.querySelector('[data-import-filename]');
    input.addEventListener('change', () => {
        filename.textContent = input.files[0]?.name || 'Chọn hoặc kéo thả tệp vào đây';
        form.querySelector('.menu-import-picker').classList.toggle('has-file', input.files.length > 0);
    });
});
