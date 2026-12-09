# 🔍 Face Registration - Diagnostic & Fix Guide

## 🚨 Critical Issues Found

### Issue 1: Face Service (localhost:8001) Not Running ❌
**Impact**: Face detection completely fails. User can't see face in camera or upload images.

**Check if running:**
```bash
curl http://localhost:8001/health
```

**If NOT running:**
```bash
cd c:\xampp\htdocs\QLBA
python face_pipeline/face_service.py
```

---

### Issue 2: Modern HTML Fixed - API Data Format ✅
**Status**: FIXED
- Changed from FormData to JSON payload
- Now sends `{ "faces": [base64_image_1, base64_image_2, ...] }`
- Matches API endpoint expectations

**File**: `employee_face_register_modern.html` (line 1130-1154)

---

## 📋 Complete Setup Checklist

### Step 1: Start Face Service
```bash
# Terminal 1 - Start Face Service
cd c:\xampp\htdocs\QLBA
python face_pipeline\face_service.py
```

**Expected output:**
```
Uvicorn running on http://127.0.0.1:8001
```

### Step 2: Verify Face Service Running
```bash
# Terminal 2 - Test health endpoint
curl http://localhost:8001/health

# Expected response:
{"status": "ok"}
```

### Step 3: Start XAMPP (if not running)
```bash
# Start Apache & MySQL via XAMPP Control Panel
# Or terminal:
xampp-control.exe
```

### Step 4: Open Modern Face Registration Page
```
http://localhost/QLBA/employee_face_register_modern.html
```

### Step 5: Test Face Capture Flow
1. **Click "📷 Camera" tab**
2. **Allow camera permission** when prompted
3. **Position face** in circular guide
4. **Observe feedback:**
   - ✓ Distance meter updates in real-time
   - ✓ Guidance text changes dynamically
   - ✓ Quality checklist updates colors
   - ✓ Status grid shows position & clarity
   - ✓ After 5 stable frames → auto-capture

5. **Repeat until 5 images captured** (number shows in counter)

6. **Click "✓ Đăng ký Khuôn Mặt"** to submit

### Step 6: Verify Database Save
```bash
# Terminal - Check if images saved
ls -la c:\xampp\htdocs\QLBA\assets\uploads\faces\u{YOUR_USER_ID}\

# MySQL - Check if embedding saved
mysql> SELECT user_id, face_count FROM user_face_data WHERE user_id = {YOUR_USER_ID};
```

---

## 🐛 Troubleshooting

### **Problem: "Không thể kết nối Face Service"**
```
❌ Solution: 
1. Check Python installed: python --version
2. Check MediaPipe installed: pip list | grep mediapipe
3. Check port 8001 free: netstat -an | findstr 8001
4. Restart face service
```

### **Problem: Face not detected (camera blank)**
```
❌ Causes:
- Camera permission denied → Allow in browser
- Face service down → Start service (see Step 1)
- Poor lighting → Improve lighting
- Face too far → Move closer
- Face service not responding → Check port 8001

✓ Solution:
1. Verify face service running: curl http://localhost:8001/health
2. Check browser console (F12) for JS errors
3. Check PHP error logs: tail c:\xampp\apache\logs\error.log
4. Try upload tab instead (no real-time detection needed)
```

### **Problem: Images captured but not saved to database**
```
❌ Causes:
- Session/auth issue (not logged in)
- API endpoint failing (check PHP error logs)
- Face embeddings extraction failed
- Database connection issue

✓ Solution:
1. Verify logged in: Open employee_dashboard.html
2. Check PHP errors: cat c:\xampp\apache\logs\error.log
3. Check browser Network tab (F12):
   - POST to /QLBA/api/register_face.php
   - Check response status & message
4. Check MySQL:
   - Table exists: SHOW TABLES LIKE 'user_face_data';
   - Has data: SELECT COUNT(*) FROM user_face_data;
```

### **Problem: "Cần đủ 5 ảnh để đăng ký"**
```
✓ Solution:
1. Capture 5 images from camera (watch face counter)
2. Or upload 5 pre-taken photos
3. Images must be valid (face detected by service)
4. Check browser console for per-image errors
```

---

## 🔧 Advanced Diagnostics

### Check Face Service Endpoints

**Test embedding extraction:**
```bash
# This is what the HTML sends to face service
curl -X POST http://localhost:8001/embed \
  -H "Content-Type: application/json" \
  -d '{"image_base64": "data:image/jpeg;base64,..."}'

# Expected response:
{
  "status": "success",
  "embedding": [0.123, 0.456, ...],
  "face": {
    "center": {"x": 0.5, "y": 0.5},
    "area_ratio": 0.08,
    "confidence": 0.95
  }
}
```

### Check API Endpoint

**Test register_face.php:**
```bash
# Send test faces
curl -X POST http://localhost/QLBA/api/register_face.php \
  -H "Content-Type: application/json" \
  -d '{
    "faces": [
      "data:image/jpeg;base64,...",
      "data:image/jpeg;base64,..."
    ]
  }'

# Expected response on success:
{
  "status": "success",
  "message": "Đăng ký khuôn mặt thành công",
  "face_count": 2,
  "images_saved": 2,
  "per_image": [...]
}
```

### Check Database

```bash
# Show tables
mysql> USE {database_name};
mysql> SHOW TABLES;

# Check user_face_data table
mysql> DESCRIBE user_face_data;

# Show saved faces
mysql> SELECT user_id, 
              JSON_LENGTH(face_encodings) as embedding_count,
              JSON_LENGTH(sample_images) as image_count,
              registered_date
       FROM user_face_data;

# Delete test data (if needed)
mysql> DELETE FROM user_face_data WHERE user_id = 123;
```

---

## 📊 Flow Diagram

```
[User allows camera]
    ↓
[HTML captures frame from video]
    ↓
[Send to localhost:8001/embed]
    ↓
[Get embedding + face metadata]
    ↓
[Update distance meter, guidance, quality checklist]
    ↓
[After 5 stable frames → auto-capture]
    ↓
[Store image in memory (capturedFaces array)]
    ↓
[Repeat until 5 images]
    ↓
[Click "Đăng ký Khuôn Mặt"]
    ↓
[Send all 5 images to /QLBA/api/register_face.php]
    ↓
[API validates user session → gets user_id]
    ↓
[For each image:
  - Save watermarked image to assets/uploads/faces/u{user_id}/
  - Send to localhost:8001/embed to get embedding
  - Store embedding + image paths in user_face_data table]
    ↓
[Return success → redirect to dashboard]
```

---

## ✅ Validation Checklist

Before claiming "face registration working", verify:

- [ ] **Face Service** - Running on localhost:8001, responds to /health
- [ ] **Camera** - Detects face, shows distance meter updating
- [ ] **Capture** - Auto-captures 5 images, saves to capturedFaces array
- [ ] **API Call** - HTML sends correct JSON format to /register_face.php
- [ ] **Session** - User logged in (has session cookie with user_id)
- [ ] **Database** - Images saved to assets/uploads/faces/u{user_id}/
- [ ] **Embedding** - Face embeddings extracted & stored in user_face_data table
- [ ] **Redirect** - After success, redirects to employee_dashboard.html

---

## 🎯 Quick Start (30 seconds)

```bash
# Terminal 1 - Start face service
cd c:\xampp\htdocs\QLBA
python face_pipeline\face_service.py

# Terminal 2 - Verify running
curl http://localhost:8001/health

# Then open in browser:
# http://localhost/QLBA/employee_face_register_modern.html
```

---

## 📝 Key Files

| File | Purpose |
|------|---------|
| `employee_face_register_modern.html` | Frontend with distance meter, blur detection, modern UI |
| `api/register_face.php` | Backend API to save faces & embeddings to database |
| `face_pipeline/face_service.py` | Face detection & embedding service (localhost:8001) |
| `assets/uploads/faces/` | Saved face images directory |
| `user_face_data` | MySQL table with embeddings & image paths |

---

**Last Updated**: May 18, 2026  
**Status**: All code fixes applied, ready for testing  
**Next Step**: Start face service and test!
