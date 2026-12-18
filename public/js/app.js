(() => {
        const normalizeText = (value) => String(value ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/gi, 'd')
            .toLocaleLowerCase('vi')
            .trim();

        // Phân trang phía trình duyệt: tối đa 20 dòng mỗi trang (đổi bằng data-page-size), nút trang ở góc phải dưới bảng.
        const createPager = (items, anchor, pageSize) => {
            const pager = document.createElement('div');
            pager.className = 'table-pagination';
            pager.innerHTML = '<span class="text-muted small" data-pager-summary></span><nav aria-label="Phân trang"><ul class="pagination pagination-sm mb-0"></ul></nav>';
            anchor.after(pager);
            const summary = pager.querySelector('[data-pager-summary]');
            const list = pager.querySelector('.pagination');
            let page = 1;
            let matched = items;
            const button = (label, target, { disabled = false, active = false, aria = '' } = {}) => {
                const li = document.createElement('li');
                li.className = `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`;
                const link = document.createElement('button');
                link.type = 'button';
                link.className = 'page-link';
                link.textContent = label;
                if (aria) link.setAttribute('aria-label', aria);
                if (active) link.setAttribute('aria-current', 'page');
                link.disabled = disabled;
                link.addEventListener('click', () => { page = target; render(); });
                li.append(link);
                return li;
            };
            const render = () => {
                const pages = Math.max(1, Math.ceil(matched.length / pageSize));
                page = Math.min(Math.max(1, page), pages);
                items.forEach((item) => { item.hidden = true; item.classList.add('d-none'); });
                matched.slice((page - 1) * pageSize, page * pageSize).forEach((item) => { item.hidden = false; item.classList.remove('d-none'); });
                const first = matched.length ? (page - 1) * pageSize + 1 : 0;
                summary.textContent = `${first}–${Math.min(page * pageSize, matched.length)} / ${matched.length} dòng`;
                list.replaceChildren();
                list.append(button('‹', page - 1, { disabled: page === 1, aria: 'Trang trước' }));
                for (let number = 1; number <= pages; number += 1) {
                    if (pages > 7 && number !== 1 && number !== pages && Math.abs(number - page) > 1) {
                        if (!list.lastElementChild?.classList.contains('page-gap')) {
                            const gap = document.createElement('li');
                            gap.className = 'page-item disabled page-gap';
                            gap.innerHTML = '<span class="page-link">…</span>';
                            list.append(gap);
                        }
                        continue;
                    }
                    list.append(button(String(number), number, { active: number === page }));
                }
                list.append(button('›', page + 1, { disabled: page === pages, aria: 'Trang sau' }));
                pager.hidden = matched.length <= pageSize;
            };
            return {
                update(nextMatched, resetPage = true) {
                    matched = nextMatched;
                    if (resetPage) page = 1;
                    render();
                },
            };
        };
        window.AppPager = { create: createPager };
        const pagerAnchor = (items, fallback) => items[0]?.closest('.table-responsive') || items[0]?.closest('table') || fallback;

        document.querySelectorAll('[data-list-filter]').forEach((list) => {
            const items = [...list.querySelectorAll('[data-filter-item]')]
                .filter((item) => item.closest('[data-list-filter]') === list);
            const controls = [...list.querySelectorAll('[data-filter-control]')]
                .filter((control) => control.closest('[data-list-filter]') === list);
            if (!items.length) {
                return;
            }
            const pageSize = Number(list.dataset.pageSize || 20);
            const anchor = pagerAnchor(items, items[items.length - 1]);
            const pager = list.dataset.noPaginate === undefined ? createPager(items, anchor, pageSize) : null;
            if (!controls.length) {
                pager?.update(items);
                return;
            }

            let emptyState = list.querySelector('.list-filter-empty');
            if (!emptyState) {
                emptyState = document.createElement('div');
                emptyState.className = 'list-filter-empty';
                emptyState.textContent = 'Không tìm thấy kết quả phù hợp.';
                anchor.after(emptyState);
            }

            const applyFilters = () => {
                const values = Object.fromEntries(controls.map((control) => [
                    control.dataset.filterControl,
                    normalizeText(control.value),
                ]));
                const matched = [];

                items.forEach((item) => {
                    const searchableText = normalizeText(item.dataset.search || item.textContent);
                    const matches = controls.every((control) => {
                        const key = control.dataset.filterControl;
                        const value = values[key];
                        if (!value || value === 'all') {
                            return true;
                        }

                        if (key === 'search') {
                            return searchableText.includes(value);
                        }

                        if (key === 'date_from') {
                            return (item.dataset.filterDate || '') >= value;
                        }

                        if (key === 'date_to') {
                            return (item.dataset.filterDate || '') <= value;
                        }

                        return normalizeText(item.dataset[`filter${key[0].toUpperCase()}${key.slice(1)}`]) === value;
                    });

                    item.hidden = !matches;
                    item.classList.toggle('d-none', !matches);
                    if (matches) {
                        matched.push(item);
                    }
                });

                emptyState.style.display = matched.length ? 'none' : 'block';
                pager?.update(matched);
            };

            controls.forEach((control) => control.addEventListener('input', applyFilters));
            controls.forEach((control) => control.addEventListener('change', applyFilters));
            applyFilters();
        });

        // Bảng không có bộ lọc nhưng có nhiều dòng: thêm data-paginate vào <table> để phân trang 20 dòng.
        document.querySelectorAll('table[data-paginate]').forEach((table) => {
            const rows = [...table.tBodies[0]?.rows ?? []].filter((row) => !row.querySelector('.portal-empty-state, .admin-empty-cell') && !row.classList.contains('admin-empty-cell'));
            if (!rows.length) return;
            createPager(rows, table.closest('.table-responsive') || table, Number(table.dataset.paginate || 20)).update(rows);
        });
    })();

(() => {
            const toggle = document.querySelector('[data-sidebar-toggle]');
            if (!toggle) return;

            const storageKey = 'qlba-sidebar-collapsed';
            const setCollapsed = (collapsed) => {
                document.body.classList.toggle('sidebar-collapsed', collapsed);
                toggle.setAttribute('aria-expanded', String(!collapsed));
                toggle.setAttribute('aria-label', collapsed ? 'Mở rộng menu' : 'Thu gọn menu');
                toggle.title = collapsed ? 'Mở rộng menu' : 'Thu gọn menu';
                const icon = toggle.querySelector('i');
                if (icon) {
                    icon.className = collapsed ? 'bi bi-chevron-bar-right' : 'bi bi-chevron-bar-left';
                }
            };

            const initial = window.localStorage.getItem(storageKey) ?? window.localStorage.getItem('qlba-admin-sidebar-collapsed');
            setCollapsed(initial === 'true');
            toggle.addEventListener('click', () => {
                const collapsed = !document.body.classList.contains('sidebar-collapsed');
                setCollapsed(collapsed);
                window.localStorage.setItem(storageKey, String(collapsed));
            });
        })();

// Menu bên trái: mở/đóng từng nhóm và ghi nhớ lựa chọn trên trình duyệt này.
(() => {
    document.querySelectorAll('[data-sidebar-group]').forEach((group) => {
        const toggle = group.querySelector('[data-sidebar-group-toggle]');
        if (!toggle) return;
        const storageKey = `qlba-sidebar-group-${group.dataset.sidebarGroup}`;
        const setOpen = (open) => {
            group.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', String(open));
        };

        // Nhóm chứa trang đang mở luôn mở; nhóm khác theo lựa chọn đã lưu.
        if (group.dataset.hasActive !== '1') {
            try {
                const saved = window.localStorage.getItem(storageKey);
                if (saved !== null) setOpen(saved === '1');
            } catch {
                // Trình duyệt chặn bộ nhớ cục bộ: dùng trạng thái mặc định.
            }
        }

        toggle.addEventListener('click', () => {
            if (document.body.classList.contains('sidebar-collapsed')) return;
            const open = !group.classList.contains('is-open');
            setOpen(open);
            try {
                window.localStorage.setItem(storageKey, open ? '1' : '0');
            } catch {
                // Bỏ qua khi không lưu được.
            }
        });
    });
})();

// Bấm vào một dòng có data-row-modal để mở hộp thoại chi tiết (trừ khi bấm vào nút, liên kết hoặc ô nhập trong dòng).
(() => {
    const interactive = 'a, button, input, select, textarea, label, summary, details, form, [data-bs-toggle]';
    const open = (row) => {
        const modal = document.querySelector(row.dataset.rowModal);
        if (modal && window.bootstrap?.Modal) bootstrap.Modal.getOrCreateInstance(modal).show();
    };
    document.addEventListener('click', (event) => {
        const row = event.target.closest('[data-row-modal]');
        if (!row || event.target.closest(interactive)) return;
        open(row);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const row = event.target.closest?.('[data-row-modal]');
        if (!row || event.target !== row) return;
        event.preventDefault();
        open(row);
    });
})();

document.addEventListener('show.bs.modal', (event) => {
    if (!event.target.matches('[data-feedback-modal]')) return;

    const mealId = event.relatedTarget?.dataset.feedbackMealId;
    if (mealId) event.target.querySelector('[name="meal_registration_id"]').value = mealId;
});

// Form Gửi phản hồi (meals/partials/feedback-modal): xem trước, kiểm tra 4 MB và xóa ảnh trước khi gửi.
// Đặt ở đây để dùng được trên mọi trang có form này.
(() => {
    const imageInput = document.querySelector('[data-feedback-image]');
    const preview = document.querySelector('[data-feedback-preview]');
    if (!imageInput || !preview) return;
    const clear = () => { imageInput.value = ''; preview.classList.add('d-none'); };
    imageInput.addEventListener('change', () => {
        const file = imageInput.files?.[0];
        if (!file) { preview.classList.add('d-none'); return; }
        if (file.size > 4 * 1024 * 1024) { alert('Ảnh tối đa 4 MB.'); clear(); return; }
        preview.querySelector('img').src = URL.createObjectURL(file);
        preview.classList.remove('d-none');
    });
    preview.querySelector('[data-feedback-remove]')?.addEventListener('click', clear);
})();
