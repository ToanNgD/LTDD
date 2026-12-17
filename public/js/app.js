(() => {
        const normalizeText = (value) => String(value ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/gi, 'd')
            .toLocaleLowerCase('vi')
            .trim();

        document.querySelectorAll('[data-list-filter]').forEach((list) => {
            const items = [...list.querySelectorAll('[data-filter-item]')]
                .filter((item) => item.closest('[data-list-filter]') === list);
            const controls = [...list.querySelectorAll('[data-filter-control]')]
                .filter((control) => control.closest('[data-list-filter]') === list);
            if (!items.length || !controls.length) {
                return;
            }

            let emptyState = list.querySelector('.list-filter-empty');
            if (!emptyState) {
                emptyState = document.createElement('div');
                emptyState.className = 'list-filter-empty';
                emptyState.textContent = 'Không tìm thấy kết quả phù hợp.';
                list.append(emptyState);
            }

            const applyFilters = () => {
                const values = Object.fromEntries(controls.map((control) => [
                    control.dataset.filterControl,
                    normalizeText(control.value),
                ]));
                let visibleCount = 0;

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
                        visibleCount += 1;
                    }
                });

                emptyState.style.display = visibleCount ? 'none' : 'block';
            };

            controls.forEach((control) => control.addEventListener('input', applyFilters));
            controls.forEach((control) => control.addEventListener('change', applyFilters));
            applyFilters();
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
