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
    if (panel.classList.contains('show')) render();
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
    const submit = async (token) => {
        if (busy) return;
        token = token.trim();
        if (running && !paused) {
            scanner.pause(true);
            paused = true;
        }
        if (!token || token.length > 100) {
            show('Mã QR không hợp lệ. Hãy quét mã suất ăn trong tài khoản nhân viên.', 'warning');
            controls();
            return;
        }
        busy = true;
        controls();
        tokenInput.value = token;
        show('Đang xác nhận với hệ thống…');
        try {
            const data = new FormData(form);
            data.set('qr_token', token);
            const response = await fetch(form.action, {
                method: 'POST', body: data, credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (response.redirected || response.status === 401 || response.status === 419) {
                show('Phiên đăng nhập đã hết hạn. Hãy tải lại trang và đăng nhập để tiếp tục.', 'warning');
                await stopCamera();
                return;
            }
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('unknown');
            const payload = await response.json();
            if (!response.ok) {
                show(Object.values(payload.errors || {}).flat()[0] || payload.message || 'Không thể xác nhận suất ăn.', 'danger');
                return;
            }
            const meal = payload.meal;
            if (!meal) throw new Error('unknown');
            show(`Đã nhận suất: ${meal.employee_name || ''} · ${meal.employee_code || ''} · ${meal.department || 'Chưa phân công phòng ban'} · ${meal.serve_date} lúc ${meal.checked_at}.`, 'success');
            tokenInput.value = '';
        } catch {
            show('Chưa xác định được kết quả do mất kết nối hoặc lỗi máy chủ. Kiểm tra danh sách đã check-in trước khi phát suất hoặc thử lại.', 'warning');
        } finally {
            busy = false;
            controls();
        }
    };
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
