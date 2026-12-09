# 🧪 Face Recognition - Testing & API Documentation

## 📡 API Endpoints

### 1. Health Check
**Endpoint:** `GET /health` (Python Service)  
**Port:** 8001

```bash
curl http://127.0.0.1:8001/health
```

**Response:**
```json
{"status":"ok"}
```

---

### 2. Face Embedding Extraction
**Endpoint:** `POST /embed` (Python Service)  
**Port:** 8001

Extract embedding from an image (server-side).

```bash
curl -X POST http://127.0.0.1:8001/embed \
  -H "Content-Type: application/json" \
  -d '{"image_base64":"data:image/jpeg;base64,...base64_data..."}'
```

**Parameters:**
- `image_base64` (string, required): Data URL format image

**Response (Success):**
```json
{
  "status": "success",
  "embedding": [0.123, -0.456, ...], 
  "face_count": 1
}
```

**Response (Error):**
```json
{
  "status": "error",
  "message": "No face detected"
}
```

**Status Codes:**
- `200`: Success
- `400`: Invalid image format
- `422`: No face or embedding error
- `500`: Server error

---

### 3. Register Face (PHP API)
**Endpoint:** `POST /api/register_face.php`

Register face embeddings for a user.

**Authentication:** Required (user must be logged in)

**Request Body:**
```json
{
  "faces": [
    {
      "image": "data:image/jpeg;base64,...",
      "snapshot_data_url": "data:image/jpeg;base64,..."
    },
    ...
  ]
}
```

**Parameters:**
- `faces` (array, required): Array of face objects
  - `image` or `snapshot_data_url`: Data URL of image

**Response (Success):**
```json
{
  "status": "success",
  "message": "Dang ky khuon mat thanh cong...",
  "face_count": 5,
  "images_saved": 5
}
```

**Response (Error):**
```json
{
  "status": "error",
  "message": "Can it nhat 5 anh khuon mat de dang ky."
}
```

**Status Codes:**
- `200`: Success
- `400`: Invalid input
- `422`: Insufficient embeddings
- `500`: Server error

**Notes:**
- Minimum 5 images required
- Face service (Python) must be running
- Images are saved to `assets/uploads/faces/`

---

### 4. Recognize Face (PHP API)
**Endpoint:** `POST /api/recognize_face.php`

Recognize a face and find matching user.

**Authentication:** Required (user must have 'kitchen', 'admin', 'employee' role)

**Request Body:**
```json
{
  "snapshot_data_url": "data:image/jpeg;base64,...",
  "image": "data:image/jpeg;base64,..."
}
```

**Parameters:**
- `snapshot_data_url` or `image`: Data URL of image to recognize

**Response (Success):**
```json
{
  "status": "success",
  "matched_user": {
    "user_id": 123,
    "name": "Nguyen Van A",
    "email": "a@example.com",
    "avatar": "path/to/photo.jpg"
  },
  "distance": 0.45,
  "confidence": 0.89
}
```

**Response (Error):**
```json
{
  "status": "error",
  "message": "Khong nhan dien duoc khuon mat.",
  "distance": 0.62
}
```

**Status Codes:**
- `200`: Success (face matched)
- `400`: Missing image
- `422`: No face detected or no match
- `500`: Server error

**Distance Threshold:** Default 0.52 (configurable)

---

### 5. Face Check-in (PHP API)
**Endpoint:** `POST /api/face_checkin.php`

Check in using recognized face.

**Authentication:** Required (kitchen_staff, admin)

**Request Body:**
```json
{
  "employee_id": "EMP001",
  "meal_date": "2024-05-11",
  "shift": "lunch",
  "is_manual": false
}
```

**Parameters:**
- `employee_id` (string, required): Employee ID
- `meal_date` (string, required): Date (YYYY-MM-DD)
- `shift` (string, required): 'lunch' or 'dinner'
- `is_manual` (boolean): Manual override

**Response (Success):**
```json
{
  "status": "success",
  "message": "Check-in thanh cong",
  "user_id": 123,
  "name": "Nguyen Van A"
}
```

**Response (Error):**
```json
{
  "status": "error",
  "message": "Already checked in"
}
```

---

### 6. Get Face Embeddings (PHP API)
**Endpoint:** `GET /api/get_face_embeddings.php`

Get registered face data for a user.

**Authentication:** Required

**Query Parameters:**
- `user_id` (integer): User ID
- `action` (string): 'check', 'list', etc.

**Response (Check):**
```json
{
  "status": "success",
  "data": {
    "id": 1,
    "registered_date": "2024-05-11 10:30:00",
    "updated_date": "2024-05-11 10:30:00"
  }
}
```

---

### 7. Manage Face (PHP API)
**Endpoint:** `POST/GET /api/manage_face.php`

Manage (view, delete, verify) face data.

**Actions:**
- `get`: Get face registration status
- `delete`: Delete face data
- `verify`: Check if user has face registered

---

## 🧪 Testing Workflow

### Test 1: Check Python Service Health

```bash
# 1. Start face service
call start_face_service.bat

# 2. In another terminal, test health
curl http://127.0.0.1:8001/health

# Expected: {"status":"ok"}
```

### Test 2: Test Embedding Extraction

```bash
# 1. Prepare a test image (convert to base64)
# 2. Send to /embed endpoint
curl -X POST http://127.0.0.1:8001/embed \
  -H "Content-Type: application/json" \
  -d '{
    "image_base64": "data:image/jpeg;base64,/9j/4AAQSkZJRg..."
  }'

# Expected: Embedding array of ~128 float values
```

### Test 3: Test Face Registration

1. Open browser: `http://localhost/QLBA/employee_face_register.html`
2. Login with employee account
3. Choose camera tab
4. Capture 5+ images from different angles
5. Click "Đăng Ký"
6. Check response in browser console

### Test 4: Test Face Recognition

1. Open browser: `http://localhost/QLBA/kitchen_face_checkin.html`
2. Login with kitchen staff account
3. Click "Bắt Đầu Nhận Diện"
4. Look at camera (should show green border when face detected)
5. System should recognize and show matched user
6. Click "Xác Nhận"

### Test 5: Test Check-in

```bash
# Use recognized face to check in
curl -X POST http://localhost/QLBA/api/face_checkin.php \
  -H "Content-Type: application/json" \
  -d '{
    "employee_id": "EMP001",
    "meal_date": "2024-05-11",
    "shift": "lunch",
    "is_manual": false
  }'
```

---

## 🔧 Debugging Tips

### Enable Verbose Logging

**Python Service:**
```python
# In face_service.py, add:
import logging
logging.basicConfig(level=logging.DEBUG)
```

**PHP API:**
```php
// In recognize_face.php, add:
error_log(json_encode($input)); // Log input
error_log(curl_error($ch)); // Log curl errors
```

### Check Service Connectivity

```bash
# Windows - Check if port 8001 is listening
netstat -ano | findstr :8001

# Linux/Mac
lsof -i :8001
```

### Test Database Connection

```bash
# Create test file: api/test_db.php
<?php
require_once 'config.php';
try {
    $stmt = $conn->query("SELECT * FROM user_face_data LIMIT 1");
    echo "✓ Database connected\n";
    echo "Face records: " . $conn->query("SELECT COUNT(*) FROM user_face_data")->fetchColumn();
} catch (Exception $e) {
    echo "✗ Error: " . $e->getMessage();
}
?>
```

### View Captured Images

Face images are saved to:
```
assets/uploads/faces/u{USER_ID}/
```

Example:
```
assets/uploads/faces/u123/reg_20240511_103015_abcd1234.jpg
```

---

## 📊 Performance Benchmarks

| Operation | Time | Notes |
|-----------|------|-------|
| Load models | 3-5s | First request only |
| Extract embedding | 0.5-1s | Per image |
| Register (5 images) | 5-10s | Including I/O |
| Recognize face | 0.8-1.5s | Per query |
| Database lookup | <100ms | Match distance calc |

---

## 🔐 Security Checks

- [ ] Python service only accessible from localhost
- [ ] Face embeddings encrypted in database (optional)
- [ ] Watermark on saved images (implemented)
- [ ] CSRF tokens on API calls
- [ ] Rate limiting on /embed endpoint
- [ ] Audit logs for face lookups
- [ ] Second factor verification (2FA) for check-in

---

## 📝 Sample cURL Commands

### Register Face (5 images)

```bash
#!/bin/bash
# Generate sample faces (in practice, convert real images)

BASE64_IMAGE="data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEA..."

curl -X POST http://localhost/QLBA/api/register_face.php \
  -H "Content-Type: application/json" \
  -H "Cookie: PHPSESSID=your_session_id" \
  -d "{
    \"faces\": [
      {\"image\": \"$BASE64_IMAGE\"},
      {\"image\": \"$BASE64_IMAGE\"},
      {\"image\": \"$BASE64_IMAGE\"},
      {\"image\": \"$BASE64_IMAGE\"},
      {\"image\": \"$BASE64_IMAGE\"}
    ]
  }"
```

### Recognize Face

```bash
curl -X POST http://localhost/QLBA/api/recognize_face.php \
  -H "Content-Type: application/json" \
  -H "Cookie: PHPSESSID=your_session_id" \
  -d "{
    \"snapshot_data_url\": \"data:image/jpeg;base64,/9j/4AAQSkZJRg...\"
  }"
```

---

## 🐛 Common Issues & Solutions

| Issue | Cause | Solution |
|-------|-------|----------|
| "Face service unreachable" | Service not running | Start `start_face_service.bat` |
| "No face detected" | Poor lighting/angle | Improve lighting, face 40-60% of frame |
| "Face not matched" | Distance threshold | Lower threshold or register more images |
| "Slow response" | Processing overhead | Use HOG model, reduce image size |
| "Module not found" | Dependencies missing | `pip install -r requirements.txt` |
| "CORS error" | Cross-origin issue | Should not happen (same origin) |

---

## 📞 Getting Help

Check:
1. Browser console (F12) for JavaScript errors
2. Network tab for failed API calls
3. Face service terminal for logs
4. PHP error logs in XAMPP
5. MySQL logs for database errors

---

**Version:** 1.0  
**Last Updated:** 2024-05-11
