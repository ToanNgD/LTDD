import QRCode from 'qrcode';
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

document.querySelectorAll('[data-meal-qr]').forEach((panel) => {
    const render = async () => {
        if (panel.dataset.rendered === 'true') return;
        try {
            await QRCode.toCanvas(panel.querySelector('canvas'), panel.dataset.token, {
                width: 240, margin: 4, errorCorrectionLevel: 'M',
            });
            panel.dataset.rendered = 'true';
        } catch {
            panel.querySelector('[data-qr-message]').textContent = 'Không tạo được ảnh QR. Bạn có thể xuất trình mã bên dưới để Bếp nhập.';
        }
    };
    panel.addEventListener('shown.bs.collapse', render);
    // Mã QR nằm trong hộp thoại: vẽ khi hộp thoại mở.
    panel.closest('.modal')?.addEventListener('shown.bs.modal', render);
    if (panel.classList.contains('show') || panel.closest('.modal.show')) render();
});

const root = document.querySelector('[data-qr-scanner]');
if (root) {
    const form = root.querySelector('[data-qr-checkin-form]');
    const tokenInput = form.querySelector('[name="qr_token"]');
    const start = root.querySelector('[data-camera-start]');
    const stop = root.querySelector('[data-camera-stop]');
    const next = root.querySelector('[data-camera-next]');
    const select = root.querySelector('[data-camera-select]');
    const result = root.querySelector('[data-scan-result]');
    const scanner = new Html5Qrcode('meal-qr-reader', {
        formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE], verbose: false,
    });
    let running = false;
    let paused = false;
    let busy = false;
    let starting = false;
    let wanted = false;

    const show = (message, kind = 'light') => {
        result.className = `scan-status scan-status--${kind} mt-3`;
        result.textContent = message;
        if (kind === 'success' || kind === 'danger' || kind === 'warning') {
            window.AppToast?.show(message, kind === 'danger' ? 'error' : kind);
        }
    };
    const controls = () => {
        start.disabled = starting || running || busy;
        stop.disabled = !running && !starting;
        next.disabled = !running || !paused || busy;
        select.disabled = running || starting || busy || !select.options.length;
        form.querySelector('button[type="submit"]').disabled = busy;
    };
    const stopCamera = async () => {
        wanted = false;
        if (!running) return;
        try {
            await scanner.stop();
            running = false;
            paused = false;
            scanner.clear();
        } catch {
            show('Không thể tắt camera. Hãy tải lại trang để đóng camera.', 'warning');
        }
        controls();
    };
    const identity = root.querySelector('[data-scan-identity]');
    const previewUrl = root.dataset.previewUrl;
    const storeUrl = root.dataset.storeUrl;
    let pendingToken = null;
    const hideIdentity = () => {
        pendingToken = null;
        identity?.classList.add('d-none');
    };
    const showIdentity = (meal) => {
        if (!identity) return;
        identity.querySelector('[data-identity-name]').textContent = meal.employee_name || '';
        identity.querySelector('[data-identity-meta]').textContent = `${meal.employee_code || ''} · ${meal.department || 'Chưa phân công phòng ban'} · Ngày ${meal.serve_date}`;
        const photo = identity.querySelector('[data-identity-photo]');
        if (meal.photo_url) {
            photo.src = meal.photo_url;
            photo.classList.remove('d-none');
        } else {
            photo.removeAttribute('src');
            photo.classList.add('d-none');
        }
        identity.classList.remove('d-none');
    };
    const post = async (url, fields) => {
        const data = new FormData(form);
        Object.entries(fields).forEach(([key, value]) => data.set(key, value));
        const response = await fetch(url, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (response.redirected || response.status === 401 || response.status === 419) {
            return { expired: true };
        }
        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('unknown');
        return { ok: response.ok, payload: await response.json() };
    };
    const errorOf = (payload, fallback) => Object.values(payload.errors || {}).flat()[0] || payload.message || fallback;

    // Bước 1: tra cứu mã, hiển thị danh tính để Bếp đối chiếu (chưa ghi nhận nhận khay).
    const submit = async (token) => {
        if (busy) return;
        token = token.trim();
        if (running && !paused) {
            scanner.pause(true);
            paused = true;
        }
        hideIdentity();
        if (!token || token.length > 100) {
            show('Mã QR không hợp lệ. Hãy quét mã suất ăn trong tài khoản nhân viên.', 'warning');
            controls();
            return;
        }
        busy = true;
        controls();
        tokenInput.value = token;
        show('Đang kiểm tra mã với hệ thống…');
        try {
            const result = await post(previewUrl, { qr_token: token, method: 'qr' });
            if (result.expired) {
                show('Phiên đăng nhập đã hết hạn. Hãy tải lại trang và đăng nhập để tiếp tục.', 'warning');
                await stopCamera();
                return;
            }
            if (!result.ok) {
                show(errorOf(result.payload, 'Không thể kiểm tra mã.'), 'danger');
                return;
            }
            pendingToken = token;
            showIdentity(result.payload.meal);
            show('Đối chiếu danh tính rồi bấm "Xác nhận phát suất". Chưa phát khay ở bước này.');
        } catch {
            show('Mất kết nối hoặc lỗi máy chủ. Chưa ghi nhận nhận suất; không phát khay. Thử lại khi có kết nối.', 'warning');
        } finally {
            busy = false;
            controls();
        }
    };

    // Bước 2: xác nhận phát suất; hệ thống kiểm tra lại điều kiện và lưu một lần nhận.
    const confirmCheckin = async () => {
        if (busy || !pendingToken) return;
        busy = true;
        controls();
        show('Đang lưu kết quả nhận suất…');
        try {
            const result = await post(storeUrl, { qr_token: pendingToken, method: 'qr', confirmed: '1' });
            if (result.expired) {
                show('Phiên đăng nhập đã hết hạn. Hãy tải lại trang và đăng nhập để tiếp tục.', 'warning');
                await stopCamera();
                return;
            }
            if (!result.ok) {
                show(errorOf(result.payload, 'Không thể xác nhận suất ăn.'), 'danger');
                hideIdentity();
                return;
            }
            const meal = result.payload.meal;
            if (!meal) throw new Error('unknown');
            show(`Đã lưu: ${meal.employee_name || ''} · ${meal.employee_code || ''} · ${meal.department || 'Chưa phân công phòng ban'} · ${meal.serve_date} lúc ${meal.checked_at}. Có thể phát khay.`, 'success');
            hideIdentity();
            tokenInput.value = '';
        } catch {
            show('Chưa xác định được kết quả do mất kết nối hoặc lỗi máy chủ. Không phát khay; kiểm tra lại mã khi kết nối để xem đã lưu chưa.', 'warning');
        } finally {
            busy = false;
            controls();
        }
    };
    identity?.querySelector('[data-identity-confirm]')?.addEventListener('click', () => void confirmCheckin());
    identity?.querySelector('[data-identity-cancel]')?.addEventListener('click', () => {
        hideIdentity();
        show('Đã hủy. Không ghi nhận nhận suất cho mã này.', 'warning');
    });
    start.addEventListener('click', async () => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            show('Camera cần HTTPS hoặc localhost. Trên điện thoại, hãy mở đường dẫn HTTPS của website.', 'warning');
            return;
        }
        starting = true;
        wanted = true;
        controls();
        show('Đang mở camera. Hãy cho phép truy cập camera khi trình duyệt yêu cầu.');
        try {
            const cameras = await Html5Qrcode.getCameras();
            if (!wanted) return;
            if (!cameras.length) throw new Error('no-camera');
            const previous = select.value;
            select.replaceChildren(...cameras.map((camera, index) => new Option(camera.label || `Camera ${index + 1}`, camera.id)));
            if (cameras.some((camera) => camera.id === previous)) select.value = previous;
            else select.value = cameras.find((camera) => /back|rear|environment|sau/i.test(camera.label))?.id || cameras[0].id;
            await scanner.start(select.value, { fps: 8, qrbox: { width: 220, height: 220 } }, (decoded) => {
                if (!busy && !paused && wanted) void submit(decoded);
            }, () => {});
            running = true;
            if (!wanted || document.hidden) await stopCamera();
            else show('Đưa QR vào khung hình. Camera sẽ dừng quét khi đọc được mã.');
        } catch {
            show('Không mở được camera. Kiểm tra quyền camera, thiết bị đang sử dụng camera và thử lại; có thể nhập mã hoặc check-in thủ công.', 'warning');
        } finally {
            starting = false;
            controls();
        }
    });
    stop.addEventListener('click', () => void stopCamera());
    next.addEventListener('click', () => {
        if (running && paused && !busy) {
            scanner.resume();
            paused = false;
            show('Sẵn sàng quét suất tiếp theo.');
            controls();
        }
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        void submit(tokenInput.value);
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) void stopCamera();
    });
    window.addEventListener('pagehide', () => void stopCamera());
    controls();
}
