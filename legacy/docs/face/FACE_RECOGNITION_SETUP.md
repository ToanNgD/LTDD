# 🎯 Hướng Dẫn Thiết Lập Hệ Thống Nhận Diện Khuôn Mặt (Face Recognition)

## 📋 Yêu Cầu Hệ Thống

- **Python 3.7+** (khuyến nghị 3.9, 3.10)
- **pip** (Python package manager)
- **XAMPP** chạy MySQL & Apache
- **Webcam** hoặc camera để chụp/nhận diện
- **4GB RAM tối thiểu** (dlib yêu cầu tài nguyên)
- **Windows 10+** (hoặc Linux/macOS tương thích)

---

## 🚀 Cài Đặt Chi Tiết

### Bước 1: Cài Đặt Python Dependencies

```bash
# Mở Command Prompt (cmd.exe) hoặc PowerShell
# Cd vào thư mục scripts
cd c:\xampp\htdocs\QLBA\scripts

# Cài đặt tất cả dependencies
pip install -r requirements.txt
```

**⚠️ Lưu ý:** 
- Quá trình cài `dlib` có thể mất 5-10 phút (compile C++)
- Đảm bảo có kết nối internet tốt
- Nếu gặp lỗi, thử cài `Microsoft C++ Build Tools`

### Bước 2: Kiểm Tra Cài Đặt Python

```bash
python --version
# Kết quả: Python 3.x.x

pip list | findstr face-recognition
# Kết quả: face-recognition 1.3.5
```

### Bước 3: Khởi Động Face Service

**Cách A: Chạy trực tiếp**
```bash
python c:\xampp\htdocs\QLBA\scripts\face_service.py
# Hoặc đặt biến môi trường trước:
set FACE_SERVICE_PORT=8001
python c:\xampp\htdocs\QLBA\scripts\face_service.py
```

**Cách B: Chạy với PowerShell (Window mới)**
```powershell
# Tạo file start_face_service.bat
# Nội dung:
@echo off
title Face Recognition Service
cd c:\xampp\htdocs\QLBA\scripts
python face_service.py
pause
```

**Cách C: Chạy với Batch File (khuyến nghị)**

Tạo file `start_face_service.bat` trong thư mục `QLBA`:

```batch
@echo off
chcp 65001 > nul
title Face Recognition Service - QLBA
color 0A
echo.
echo ╔═══════════════════════════════════════╗
echo ║  QLBA Face Recognition Service       ║
echo ║  Starting on http://127.0.0.1:8001  ║
echo ╚═══════════════════════════════════════╝
echo.

cd /d "%~dp0scripts"

REM Kiểm tra Python
where python >nul 2>nul
if errorlevel 1 (
    echo ❌ Python không được tìm thấy!
    echo Cài đặt Python từ https://www.python.org/
    pause
    exit /b 1
)

echo ✓ Python đã được tìm thấy
python --version
echo.

REM Cài đặt dependencies nếu cần
echo Đang kiểm tra dependencies...
pip show face-recognition >nul 2>nul
if errorlevel 1 (
    echo ⚠️  Dependencies chưa cài. Đang cài...
    pip install -r requirements.txt
)

echo.
echo ✓ Khởi động Face Service...
echo Mở browser: http://127.0.0.1:8001/health
echo.

REM Thiết lập biến môi trường nếu cần
if "%FACE_SERVICE_PORT%"=="" set FACE_SERVICE_PORT=8001

python face_service.py

if errorlevel 1 (
    echo.
    echo ❌ Lỗi khởi động service!
    pause
    exit /b 1
)

pause
```

### Bước 4: Kiểm Tra Service Chạy

Mở browser và truy cập:
```
http://127.0.0.1:8001/health
```

Kết quả mong đợi:
```json
{"status":"ok"}
```

---

## 🗄️ Thiết Lập Database

### 1. Tạo Database MySQL

Mở phpMyAdmin hoặc dùng command:

```sql
-- Tạo database
CREATE DATABASE IF NOT EXISTS meal_db 
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Tạo table cho face data (được tạo tự động qua PHP)
CREATE TABLE IF NOT EXISTS user_face_data (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    face_encodings LONGTEXT NOT NULL COMMENT 'JSON array of face descriptors',
    sample_images LONGTEXT NULL COMMENT 'JSON array of sample image paths',
    registered_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 2. Tạo Uploads Folder

```bash
# Tạo thư mục lưu ảnh khuôn mặt
mkdir c:\xampp\htdocs\QLBA\assets\uploads\faces
```

---

## 🔧 Cấu Hình Môi Trường

### .env hoặc biến môi trường hệ thống

```bash
# Database
DB_HOST=localhost
DB_NAME=meal_db
DB_USER=root
DB_PASS=

# Face Service
FACE_SERVICE_URL=http://127.0.0.1:8001/embed
FACE_SERVICE_PORT=8001

# Face Recognition
FACE_MODEL=hog          # hoặc 'cnn' (chậm hơn nhưng chính xác hơn)
FACE_MAX_WIDTH=640      # Chiều rộng max để xử lý
FACE_DISTANCE_THRESHOLD=0.52  # Ngưỡng nhận diện (0.5-0.6 là tốt)
```

---

## 🎬 Quy Trình Hoàn Chỉnh

### Khởi Động Hệ Thống (Mỗi lần sử dụng):

1. **Khởi động XAMPP**
   - Mở XAMPP Control Panel
   - Nhấp `Start` cho Apache & MySQL

2. **Khởi động Face Service**
   - Chạy `start_face_service.bat`
   - Hoặc chạy: `python c:\xampp\htdocs\QLBA\scripts\face_service.py`
   - Chờ thấy: `Uvicorn running on http://0.0.0.0:8001`

3. **Truy cập Hệ Thống**
   - Nhân viên đăng ký khuôn mặt: `http://localhost/QLBA/employee_face_register.html`
   - Nhân viên check-in bằng khuôn mặt: `http://localhost/QLBA/kitchen_face_checkin.html`

---

## 📸 Hướng Dẫn Sử Dụng

### Đăng Ký Khuôn Mặt (Employee)

1. Đăng nhập vào `employee_face_register.html`
2. Chọn Camera (webcam)
3. **Chụp 5-10 ảnh** từ các góc độ khác nhau:
   - Nhìn thẳng vào camera (giữa)
   - Quay mặt sang trái
   - Quay mặt sang phải
   - Nhìn lên một chút
   - Nhìn xuống một chút
4. Hệ thống sẽ kiểm tra chất lượng ảnh (phải rõ, đủ sáng)
5. Nhấp **"Đăng Ký"** khi có 5 ảnh xanh ✓
6. Chờ tải lên & xử lý embedding (~10-15 giây)

### Check-in Bằng Khuôn Mặt (Kitchen Staff)

1. Đăng nhập vào `kitchen_face_checkin.html`
2. Nhấp **"Bắt Đầu Nhận Diện"**
3. Nhân viên nhìn vào camera
4. Hệ thống tự động nhận diện (viền xanh = đã phát hiện)
5. Chọn ca ăn (Trưa/Tối)
6. **Tự động check-in** sau khi nhận diện thành công

---

## 🐛 Khắc Phục Sự Cố

### ❌ "Face Service Unreachable"

**Nguyên nhân:** Service không chạy hoặc port sai

**Giải pháp:**
```bash
# 1. Kiểm tra service chạy chưa
netstat -ano | findstr :8001

# 2. Nếu không chạy, khởi động:
python c:\xampp\htdocs\QLBA\scripts\face_service.py

# 3. Kiểm tra health endpoint
curl http://127.0.0.1:8001/health

# 4. Kiểm tra lỗi firewall
# Windows: Thêm Python vào Windows Firewall exceptions
```

### ❌ "No face detected"

**Nguyên nhân:** Ánh sáng không đủ, góc chụp sai, khuôn mặt nhỏ

**Giải pháp:**
- Đảm bảo ánh sáng tốt (tự nhiên hoặc đèn)
- Khuôn mặt chiếm ~40-60% khung hình
- Nhìn thẳng vào camera
- Loại bỏ kính râm, mặt nạ

### ❌ "Face not matched / distance too high"

**Nguyên nhân:** Khuôn mặt chưa được đăng ký, hoặc ảnh kiểm tra khác quá lớn

**Giải pháp:**
- Đăng ký lại với ít nhất 5 ảnh tốt
- Chụp từ các góc độ khác nhau
- Thay đổi ánh sáng, biểu cảm
- Giảm `FACE_DISTANCE_THRESHOLD` (0.48-0.50) nếu quá kỳ kèo

### ❌ "Cannot install dlib"

**Nguyên nhân:** Thiếu C++ compiler

**Giải pháp Windows:**
```bash
# Cài Microsoft C++ Build Tools
# https://visualstudio.microsoft.com/visual-cpp-build-tools/

# Rồi thử cài lại:
pip install dlib
```

**Giải pháp Linux/Mac:**
```bash
# Ubuntu/Debian
sudo apt-get install cmake build-essential

# macOS
brew install cmake
```

### ❌ "Module 'face_recognition' not found"

**Giải pháp:**
```bash
# Cài lại dependencies
pip install --upgrade face-recognition opencv-python

# Hoặc cài tất cả lại
pip install -r requirements.txt
```

### ❌ "Database table not found"

**Giải pháp:**
- Truy cập `api/register_face.php` hoặc `api/recognize_face.php`
- Hệ thống sẽ tự tạo table `user_face_data`
- Hoặc chạy SQL ở mục **Thiết Lập Database**

### ⚠️ "Slow recognition / High CPU usage"

**Giải pháp:**
- Dùng `FACE_MODEL=hog` (mặc định, nhanh)
- Không dùng `cnn` (chậm, cần GPU)
- Giảm `FACE_MAX_WIDTH=480` hoặc `320`
- Tăng `FACE_DISTANCE_THRESHOLD=0.55-0.60`

---

## 🔍 Testing & Validation

### 1. Test Face Service

```bash
# Kiểm tra health
curl http://127.0.0.1:8001/health

# Test embed endpoint (thay YOUR_IMAGE.jpg)
curl -X POST http://127.0.0.1:8001/embed \
  -H "Content-Type: application/json" \
  -d '{"image_base64":"data:image/jpeg;base64,..."}'
```

### 2. Test PHP APIs

```bash
# Test register_face.php
curl -X POST http://localhost/QLBA/api/register_face.php \
  -H "Content-Type: application/json" \
  -d '{"faces":[...]}'

# Test recognize_face.php
curl -X POST http://localhost/QLBA/api/recognize_face.php \
  -H "Content-Type: application/json" \
  -d '{"image":"data:image/jpeg;base64,..."}'
```

### 3. Test HTML Pages

- Mở: `http://localhost/QLBA/employee_face_register.html`
- Kiểm tra: Camera hoạt động, button hoạt động
- Chụp 1 ảnh, kiểm tra console (F12) có lỗi không

---

## 📊 Performance Tips

| Yếu Tố | Khuyến Nghị | Tác Động |
|--------|------------|---------|
| `FACE_MODEL` | `hog` | Nhanh (không cần GPU) |
| `FACE_MAX_WIDTH` | 480-640 | Cân bằng tốc độ/chất lượng |
| `DISTANCE_THRESHOLD` | 0.50-0.54 | Chặt = chính xác, rộng = dễ nhận |
| Số ảnh đăng ký | 5-10 | Nhiều = chính xác hơn |
| Hệ thống | SSD, 8GB RAM | Nhanh hơn 3-5x |

---

## 🔐 Security Tips

1. **Database:**
   - Bảo vệ password database
   - Không lưu plaintext mật khẩu
   - Backup thường xuyên

2. **Face Data:**
   - Mã hóa embeddings (tuỳ chọn)
   - Chỉ lưu embedding, không lưu ảnh gốc
   - GDPR compliance

3. **Network:**
   - Face service chỉ chạy localhost (127.0.0.1)
   - Chỉ PHP có quyền gọi
   - HTTPS trên production

4. **Verification:**
   - Luôn yêu cầu second factor (PIN/OTP)
   - Không dùng face recognition một mình
   - Log tất cả check-in attempts

---

## 📞 Support & Debugging

### Bật Debug Mode

Chỉnh trong `face_service.py`:
```python
# Thêm dòng sau để log chi tiết
import logging
logging.basicConfig(level=logging.DEBUG)
```

### Xem Logs

```bash
# Python logs
# Xem output của terminal khi chạy face_service.py

# PHP logs
# XAMPP: c:\xampp\apache\logs\error.log
# hoặc c:\xampp\mysql\data\[db_name].log
```

### File Debugging

Tạo file `api/debug_face.php`:
```php
<?php
require_once 'config.php';

// Test database connection
try {
    $stmt = $conn->query("SHOW TABLES LIKE 'user_face_data'");
    if ($stmt->fetchColumn()) {
        echo "✓ user_face_data table exists\n";
    } else {
        echo "✗ user_face_data table missing\n";
    }
} catch (Exception $e) {
    echo "Database error: " . $e->getMessage();
}

// Test Python service
$ch = curl_init('http://127.0.0.1:8001/health');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($status === 200) {
    echo "✓ Face service is running\n";
    echo "Response: " . $response . "\n";
} else {
    echo "✗ Face service is NOT running\n";
    echo "Status: $status\n";
}
?>
```

---

## 🎓 Bước Tiếp Theo

1. **Tùy chỉnh ngưỡng nhận diện** theo yêu cầu
2. **Thêm 2FA** (PIN + Face)
3. **Tích hợp vào dashboard** hiện tại
4. **Training model** riêng cho công ty
5. **Thêm liveness detection** (chống spoofing)

---

**Version:** 1.0  
**Last Updated:** 2024-05-11  
**Hỗ trợ:** Xem console logs và section Troubleshooting
