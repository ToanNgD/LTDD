function renderNavbar(role, activePage = '') {
    const navContainer = document.getElementById('navbar-container');
    let links = '';
    let brandLink = (window.AppRouter && window.AppRouter.routes && window.AppRouter.routes.home) ? window.AppRouter.routes.home : 'index.html';
    let brandName = 'Hệ thống quản lý bếp ăn CPC1';
    const apiPrefix = window.location.pathname.includes('/auth/') ? '../' : '';

    const roleLabel = (inputRole) => {
        const normalized = String(inputRole || '').toLowerCase();
        if (normalized === 'admin') return 'Quản trị';
        if (normalized === 'kitchen_staff' || normalized === 'kitchen') return 'Nhân viên bếp';
        return 'Nhân viên';
    };

    const accountDropdown = `
        <li class="nav-item dropdown me-2" id="accountMenuWrapper">
            <button class="btn btn-link nav-link d-flex align-items-center gap-2 position-relative text-dark" id="accountMenuButton" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle fs-5"></i>
                <span class="d-none d-md-inline">Tài khoản</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0 shadow-sm" style="width: 320px;" aria-labelledby="accountMenuButton">
                <div class="px-3 py-2 border-bottom fw-bold d-flex align-items-center gap-2">
                    <i class="bi bi-person-badge-fill text-primary"></i>
                    <span>Tài khoản cá nhân</span>
                </div>
                <div class="px-3 py-3" id="accountDropdownContent">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center" id="accountAvatar" style="width:48px;height:48px;font-size:18px;">?</div>
                        <div class="min-w-0">
                            <div class="fw-semibold text-truncate" id="accountFullName">Đang tải...</div>
                            <div class="small text-muted text-truncate" id="accountEmail">...</div>
                        </div>
                    </div>
                    <div class="small">
                        <div class="d-flex justify-content-between py-1 border-top"><span class="text-muted">Vai trò</span><span class="fw-semibold" id="accountRole">...</span></div>
                        <div class="d-flex justify-content-between py-1 border-top"><span class="text-muted">Mã hồ sơ</span><span class="fw-semibold" id="accountCode">...</span></div>
                        <div class="d-flex justify-content-between py-1 border-top"><span class="text-muted">Phòng ban</span><span class="fw-semibold text-end" id="accountDepartment">...</span></div>
                    </div>
                    <div class="mt-3 pt-2 border-top">
                        <a id="changePasswordLink" href="#" class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                            <i class="bi bi-key me-1"></i>Đổi mật khẩu
                        </a>
                    </div>
                </div>
            </div>
        </li>`;

    const noticeBell = `
        <li class="nav-item dropdown me-2" id="noticeBellWrapper">
            <button class="btn btn-link nav-link position-relative text-dark" id="noticeBellButton" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-bell-fill fs-5"></i>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none" id="noticeBellBadge" style="font-size: 10px; min-width:18px;">0</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="width: 380px; border-radius:12px; overflow:hidden;" aria-labelledby="noticeBellButton">
                <div class="px-3 py-2 border-bottom d-flex align-items-center justify-content-between" style="background:#f8fafc;">
                    <div class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-bell-fill text-primary"></i>
                        <span>Thông báo</span>
                    </div>
                    <span class="badge rounded-pill bg-primary d-none" id="noticeBellCountLabel" style="font-size:11px;">0</span>
                </div>
                <div id="noticeDropdownEmpty" class="px-3 py-4 text-muted small text-center">
                    <i class="bi bi-bell-slash d-block mb-2 fs-4 opacity-40"></i>Không có thông báo mới
                </div>
                <div class="list-group list-group-flush" id="noticeDropdownList" style="max-height: 360px; overflow-y: auto;"></div>
            </div>
        </li>`;

    const noticeBellWithLabel = `
        <li class="nav-item dropdown me-2" id="noticeBellWrapper">
            <button class="btn btn-link nav-link d-flex align-items-center gap-2 position-relative text-dark" id="noticeBellButton" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="position-relative">
                    <i class="bi bi-bell-fill fs-5"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none" id="noticeBellBadge" style="font-size: 10px; min-width:18px;">0</span>
                </span>
                <span>Thông báo</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="width: 380px; border-radius:12px; overflow:hidden;" aria-labelledby="noticeBellButton">
                <div class="px-3 py-2 border-bottom d-flex align-items-center justify-content-between" style="background:#f8fafc;">
                    <div class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-bell-fill text-primary"></i>
                        <span>Thông báo</span>
                    </div>
                    <span class="badge rounded-pill bg-primary d-none" id="noticeBellCountLabel" style="font-size:11px;">0</span>
                </div>
                <div id="noticeDropdownEmpty" class="px-3 py-4 text-muted small text-center">
                    <i class="bi bi-bell-slash d-block mb-2 fs-4 opacity-40"></i>Không có thông báo mới
                </div>
                <div class="list-group list-group-flush" id="noticeDropdownList" style="max-height: 360px; overflow-y: auto;"></div>
            </div>
        </li>`;

    const isActive = (page) => page === activePage ? 'active fw-bold text-primary' : 'text-dark';

    const logoutBtn = `<li class="nav-item"><button class="btn btn-sm btn-outline-primary ms-2 fw-bold" onclick="logout()">Đăng xuất</button></li>`;

    if (role === 'employee' || role === 'student') {
        links = `
            ${noticeBell}
            ${accountDropdown}
            ${logoutBtn}
        `;
        brandLink = (window.AppRouter && window.AppRouter.getDashboardByRole)
            ? window.AppRouter.getDashboardByRole('employee')
            : 'employee_dashboard.html';
    } 
    else if (role === 'admin') {
        links = `
            ${noticeBellWithLabel}
            ${accountDropdown}
            ${logoutBtn}
        `;
        brandLink = (window.AppRouter && window.AppRouter.getDashboardByRole)
            ? window.AppRouter.getDashboardByRole('admin')
            : 'admin_dashboard.html';
    } 
    else if (role === 'kitchen_staff' || role === 'kitchen') {
        links = `
            ${noticeBell}
            ${accountDropdown}
            ${logoutBtn}
        `;
        brandLink = (window.AppRouter && window.AppRouter.getDashboardByRole)
            ? window.AppRouter.getDashboardByRole('kitchen_staff')
            : 'kitchen_staff_dashboard.html';
    } 
    else {
        links = `
            <li class="nav-item"><a class="nav-link ${isActive('home')}" href="index.html">Trang chủ</a></li>
            <li class="nav-item"><a class="nav-link ${isActive('features')}" href="index.html#features">Tính năng</a></li>
            <li class="nav-item"><a class="nav-link ${isActive('login')}" href="auth/login.html">Đăng nhập</a></li>
        `;
    }

    const pathPrefix = window.location.pathname.includes('/auth/') ? '../' : '';

    navContainer.innerHTML = `
    <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom fixed-top shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold text-secondary d-flex align-items-center" href="${brandLink}">
                <img src="${pathPrefix}assets/duet-logo.png" alt="Logo" width="32" height="32" class="me-2">
                ${brandName}
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav ms-auto align-items-center" id="navLinks">
                    ${links}
                </ul>
            </div>
        </div>
    </nav>
    `;

    const changePwdLink = document.getElementById('changePasswordLink');
    if (changePwdLink) {
        changePwdLink.href = pathPrefix + 'auth/forgot_password.html';
    }

    hydrateAccountMenu(role, apiPrefix);
}

async function hydrateAccountMenu(role, apiPrefix) {
    const fullNameEl = document.getElementById('accountFullName');
    if (!fullNameEl) {
        return;
    }

    const emailEl = document.getElementById('accountEmail');
    const roleEl = document.getElementById('accountRole');
    const codeEl = document.getElementById('accountCode');
    const deptEl = document.getElementById('accountDepartment');
    const avatarEl = document.getElementById('accountAvatar');

    const roleText = (inputRole) => {
        const normalized = String(inputRole || '').toLowerCase();
        if (normalized === 'admin') return 'Quản trị';
        if (normalized === 'kitchen_staff' || normalized === 'kitchen') return 'Nhân viên bếp';
        return 'Nhân viên';
    };

    const setFallback = () => {
        fullNameEl.textContent = 'Chưa tải được';
        emailEl.textContent = '';
        roleEl.textContent = roleText(role);
        codeEl.textContent = '—';
        deptEl.textContent = roleText(role);
        if (avatarEl) avatarEl.textContent = '?';
    };

    try {
        const res = await fetch(`${apiPrefix}api/profile_widget_data.php`, { credentials: 'include' });
        const data = await res.json();
        if (!res.ok || data.status !== 'success') {
            setFallback();
            return;
        }

        const profile = data.profile || {};
        const email = String(profile.email || '').trim();
        const fullName = String(profile.full_name || '').trim() || (email ? email.split('@')[0] : 'Chưa cập nhật');
        const code = String(profile.student_id_no || profile.registration_no || profile.user_id || '—');
        const department = String(profile.department || roleText(role));
        const initials = fullName
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || (email ? email.charAt(0).toUpperCase() : '?');

        fullNameEl.textContent = fullName;
        emailEl.textContent = email || 'Chưa có email';
        roleEl.textContent = roleText(role);
        codeEl.textContent = code;
        deptEl.textContent = department;
        if (avatarEl) avatarEl.textContent = initials;
    } catch (err) {
        setFallback();
    }
}

