// Hỗ trợ chung cho mọi biểu mẫu:
// - Dấu sao đỏ (*) cạnh nhãn của trường bắt buộc.
// - Kiểm tra toàn bộ biểu mẫu khi bấm gửi và báo lỗi tiếng Việt dưới từng trường cùng lúc
//   (thay cho bong bóng mặc định của trình duyệt chỉ báo một lỗi, có khi bằng tiếng Anh).
// - Nút con mắt để xem hoặc ẩn mật khẩu đang nhập.
(() => {
    const textTypes = ['text', 'search', 'email', 'tel', 'url', 'password', 'number', 'textarea'];
    const chooseTypes = ['select-one', 'select-multiple', 'date', 'month', 'week', 'time', 'datetime-local', 'radio', 'checkbox', 'file'];

    const labelOf = (field) => {
        if (field.dataset.label) return field.dataset.label;
        const label = field.id ? document.querySelector(`label[for="${CSS.escape(field.id)}"]`) : field.closest('label');
        const text = label?.dataset.labelText || label?.textContent || field.getAttribute('aria-label') || field.placeholder || 'thông tin này';
        return text.replace(/\(.*?\)/g, '').replace(/\*/g, '').replace(/\s+/g, ' ').trim();
    };
    const lower = (text) => text.charAt(0).toLocaleLowerCase('vi') + text.slice(1);
    const upper = (text) => text.charAt(0).toLocaleUpperCase('vi') + text.slice(1);
    const formatDate = (value) => (/^\d{4}-\d{2}-\d{2}$/.test(value) ? value.split('-').reverse().join('/') : value);

    const messageFor = (field) => {
        const label = labelOf(field);
        const validity = field.validity;
        const isChoose = chooseTypes.includes(field.type);
        if (field.required && textTypes.includes(field.type) && field.value.trim() === '' && field.value !== '') {
            return field.dataset.requiredMessage || `Vui lòng nhập ${lower(label)}.`;
        }
        if (field.dataset.match && field.value !== '') {
            const other = document.querySelector(field.dataset.match);
            if (other && other.value !== field.value) return field.dataset.matchMessage || 'Mật khẩu nhập lại không khớp với mật khẩu mới.';
        }
        if (field.dataset.notDomain && field.value.trim().toLowerCase().endsWith(`@${field.dataset.notDomain.toLowerCase()}`)) {
            return `Email cá nhân phải khác email doanh nghiệp. Vui lòng dùng email không có đuôi @${field.dataset.notDomain}.`;
        }
        if (validity.valid) return '';
        if (validity.customError) return field.validationMessage;
        if (validity.valueMissing) return field.dataset.requiredMessage || `Vui lòng ${isChoose ? 'chọn' : 'nhập'} ${lower(label)}.`;
        if (validity.typeMismatch) return field.type === 'email' ? `${upper(label)} không đúng định dạng email.` : `${upper(label)} không hợp lệ.`;
        if (validity.patternMismatch) return field.dataset.patternMessage || field.title || `${upper(label)} không đúng định dạng.`;
        if (validity.tooShort) return `${upper(label)} phải có ít nhất ${field.minLength} ký tự.`;
        if (validity.tooLong) return `${upper(label)} không được vượt quá ${field.maxLength} ký tự.`;
        if (validity.rangeUnderflow) return field.dataset.minMessage || `${upper(label)} không được nhỏ hơn ${formatDate(field.min)}.`;
        if (validity.rangeOverflow) return field.dataset.maxMessage || `${upper(label)} không được lớn hơn ${formatDate(field.max)}.`;
        if (validity.badInput || validity.stepMismatch) return `${upper(label)} không hợp lệ.`;

        return field.validationMessage;
    };

    const anchorOf = (field) => field.closest('.input-group, .password-field') || field;

    const showError = (field, message) => {
        clearError(field);
        if (!message) return;
        field.classList.add('is-invalid');
        field.setAttribute('aria-invalid', 'true');
        const feedback = document.createElement('div');
        feedback.className = 'invalid-feedback d-block';
        feedback.dataset.clientFeedback = '';
        feedback.id = `client-feedback-${Math.random().toString(36).slice(2)}`;
        feedback.textContent = message;
        field.setAttribute('aria-describedby', `${field.getAttribute('aria-describedby') || ''} ${feedback.id}`.trim());
        anchorOf(field).after(feedback);
    };

    const clearError = (field) => {
        const anchor = anchorOf(field);
        let next = anchor.nextElementSibling;
        while (next && next.matches('.invalid-feedback[data-client-feedback], .invalid-feedback[data-server-feedback]')) {
            const current = next;
            next = next.nextElementSibling;
            current.remove();
        }
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
    };

    const fieldsOf = (form) => [...form.elements].filter((field) => field.willValidate && !field.disabled && field.type !== 'hidden'
        && !(field.type === 'radio' && field !== form.querySelector(`input[type="radio"][name="${CSS.escape(field.name)}"]`)));

    window.AppForms = { messageFor, showError, clearError };

    const markRequired = (root = document) => {
        root.querySelectorAll('input[required], select[required], textarea[required], [data-required-label]').forEach((field) => {
            if (field.type === 'hidden' || field.type === 'checkbox') return;
            const label = field.id ? document.querySelector(`label[for="${CSS.escape(field.id)}"]`) : null;
            if (label && !label.querySelector('.required-mark')) {
                const mark = document.createElement('span');
                mark.className = 'required-mark';
                mark.setAttribute('aria-hidden', 'true');
                mark.textContent = ' *';
                label.append(mark);
            }
        });
    };

    const addPasswordToggles = (root = document) => {
        root.querySelectorAll('input[type="password"]').forEach((input) => {
            if (input.closest('.password-field')) return;
            const wrapper = document.createElement('div');
            wrapper.className = 'password-field';
            input.classList.forEach((name) => { if (/^mb-\d$/.test(name)) { wrapper.classList.add(name); input.classList.remove(name); } });
            input.before(wrapper);
            wrapper.append(input);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'password-toggle';
            button.setAttribute('aria-label', 'Hiện mật khẩu');
            button.title = 'Hiện mật khẩu';
            button.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i>';
            button.addEventListener('click', () => {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
                button.title = show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu';
                button.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                input.focus();
            });
            wrapper.append(button);
        });
    };

    const prepare = (root = document) => {
        root.querySelectorAll('form').forEach((form) => {
            if (!form.hasAttribute('data-native-validation')) form.noValidate = true;
        });
        markRequired(root);
        addPasswordToggles(root);
    };
    prepare();
    window.AppForms.prepare = prepare;

    // Kiểm tra trước mọi xử lý gửi khác (ví dụ hộp xác nhận), báo tất cả lỗi cùng lúc.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-native-validation')) return;
        let firstInvalid = null;
        fieldsOf(form).forEach((field) => {
            const message = messageFor(field);
            if (message) {
                showError(field, message);
                firstInvalid ??= field;
            } else if (field.matches('.is-invalid') && field.dataset.serverError === undefined) {
                clearError(field);
            }
        });
        if (firstInvalid) {
            event.preventDefault();
            event.stopImmediatePropagation();
            firstInvalid.focus({ preventScroll: false });
            firstInvalid.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    }, true);

    // Người dùng sửa trường đang báo lỗi: kiểm tra lại ngay trường đó.
    const recheck = (event) => {
        const field = event.target;
        if (!(field instanceof HTMLElement) || !field.matches('.is-invalid')) return;
        delete field.dataset.serverError;
        const message = messageFor(field);
        if (message) showError(field, message); else clearError(field);
    };
    document.addEventListener('input', recheck);
    document.addEventListener('change', recheck);
})();
