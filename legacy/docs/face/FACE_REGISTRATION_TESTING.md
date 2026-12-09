# 🧪 Face Registration - Step-by-Step Testing Guide

## 🎬 Before You Start

Ensure:
- ✅ XAMPP (Apache + MySQL) running
- ✅ Browser with camera access (Chrome/Firefox/Edge)
- ✅ Well-lit area for face capture
- ✅ Admin access to terminal

---

## 📝 Test Case 1: Start Face Service

### **Objective**: Verify face service runs and responds

**Steps**:
1. Open PowerShell/CMD
2. Navigate to project:
   ```bash
   cd c:\xampp\htdocs\QLBA
   ```

3. Start face service:
   ```bash
   python face_pipeline\face_service.py
   ```

4. **Expected Output**:
   ```
   INFO:     Uvicorn running on http://127.0.0.1:8001 (Press CTRL+C to quit)
   INFO:     Started server process [xxxx]
   INFO:     Waiting for application startup.
   INFO:     Application startup complete.
   ```

**Verify Success** ✅
```bash
# In another terminal/PowerShell:
curl http://localhost:8001/health
# Should return: {"status": "ok"}
```

**If Failed** ❌
```
→ Check Python: python --version (need 3.7+)
→ Check MediaPipe: pip list | grep mediapipe
→ Check port: netstat -an | findstr 8001
→ Check logs for Python errors
```

---

## 📝 Test Case 2: Access Modern Face Registration Page

### **Objective**: Ensure page loads without errors

**Steps**:
1. Open browser (Chrome recommended)
2. Go to:
   ```
   http://localhost/QLBA/employee_face_register_modern.html
   ```

3. **Expected**:
   - Page loads with gradient purple header
   - "📷 Đăng ký Khuôn Mặt" title visible
   - Two tabs: "📷 Camera" (active) and "📁 Upload"
   - Camera feed area visible (black rectangle)

**Verify Success** ✅
```
→ No browser console errors (F12)
→ Page responsive on resize
→ All UI elements visible
```

**If Failed** ❌
```
→ Check console (F12) for JS errors
→ Check Network tab for failed requests
→ Verify XAMPP serving files correctly
```

---

## 📝 Test Case 3: Camera Permission & Face Detection

### **Objective**: Verify camera access and real-time face detection

**Steps**:
1. On the modern registration page
2. Click "📷 Camera" tab (should be active)
3. Browser should prompt: "Allow access to camera?" → **Click "Allow"**
4. **Position your face** in the video area

**Expected Observable**:
- ✅ Live video feed showing your face
- ✅ Circular guide with "📸 Đưa mặt vào vòng tròn" text
- ✅ Distance meter bar appears (shows your distance)
- ✅ Quality checklist items update (✓ or ○)
- ✅ Guidance text changes as you move face
- ✅ Status grid shows Position (Chính giữa/Lệch) and Clarity (%)

**Test Distance Meter**:
1. Move face **far from camera** → meter bar RED, text "📏 Quá xa"
2. Move **closer slowly** → bar color changes ORANGE then GREEN
3. Move **too close** → bar RED again, text "❌ Quá gần"

**Test Guidance Text** (should update each frame):
```
Face far away       → "📏 Mặt còn xa, tiến gần hơn"
Face not centered   → "⬇️ Đưa vào giữa"
Face good position  → "✓ Hoàn hảo! Giữ yên..."
```

**Verify Success** ✅
```
→ Video feed shows real-time
→ Distance meter updates smoothly
→ Guidance text changes as you move
→ Quality checklist items check/uncheck
→ Status grid updates (shows % clarity)
```

**If Failed** ❌
```
PROBLEM: "No video feed / black screen"
→ Check browser console (F12): any errors?
→ Check camera permission: Settings → Camera
→ Try different browser
→ Restart browser

PROBLEM: "Face not detected / distance meter stuck"
→ Improve lighting (face service needs good light)
→ Move closer to camera (face must be >4.5% of screen)
→ Check if face service running: curl http://localhost:8001/health
→ Restart face service

PROBLEM: "Guidance text not updating"
→ Check browser console for errors
→ Check network request to localhost:8001 in Network tab
```

---

## 📝 Test Case 4: Auto-Capture

### **Objective**: Verify images auto-capture after stable positioning

**Steps**:
1. Position face in optimal position (green distance meter, ✓ all quality checks)
2. Keep face **steady** for ~2 seconds
3. Watch face counter at top

**Expected Observable**:
- ✅ After 5 frames of stable position → BEEP (if sound enabled) or message
- ✅ Message appears: "✓ Chụp ảnh 1/5"
- ✅ Counter increases: "1 / 5"
- ✅ Image appears in gallery at bottom
- ✅ Guidance text changes: "Hãy đổi góc mặt"
- ✅ Auto-capture locks for ~500ms (prevent double-capture)

**Test with Different Angles**:
1. Straight on (0°) → capture image 1
2. Turn slightly left (~20°) → capture image 2
3. Turn slightly right (~20°) → capture image 3
4. Tilt chin down slightly → capture image 4
5. Tilt chin up slightly → capture image 5

**After 5 Captures**:
- ✅ Counter shows "5 / 5"
- ✅ Gallery shows 5 thumbnail images
- ✅ "✓ Đăng ký Khuôn Mặt" button becomes **enabled** (was disabled before)
- ✅ Message: "✓ Đủ ảnh! Có thể đăng ký."

**Verify Success** ✅
```
→ 5 images captured automatically
→ Each image different angle
→ Register button enabled after 5
→ Images visible in gallery
```

**If Failed** ❌
```
PROBLEM: "Images not capturing even with good position"
→ Check that all 4 quality criteria are ✓ (green):
  - Khuôn mặt rõ ràng (confidence ≥ 10%)
  - Khoảng cách tốt (area_ratio ≥ 4.5%)
  - Căn giữa (dx, dy ≤ 18%)
  - Ánh sáng tốt (confidence ≥ 15%)
→ If brightness low: "⚠️ Hình ảnh hơi mờ" → improve lighting
→ If still failing: manually click "Chụp Ảnh" button (if visible)

PROBLEM: "Only 1-2 images capture then stops"
→ Check autoCaptureStreak counter in console
→ Face detection may be inconsistent
→ Try slower movements
```

---

## 📝 Test Case 5: Manual Capture (Fallback)

### **Objective**: If auto-capture doesn't work, can user manually capture?

**Steps**:
1. Position face with all green checkmarks
2. Look for "Chụp Ảnh" or "Capture" button
3. Click it

**Expected**:
- ✅ Image captured immediately
- ✅ Added to gallery
- ✅ Counter increments

**If No Manual Button**:
→ Use upload tab instead (Test Case 8)

---

## 📝 Test Case 6: Image Gallery & Download

### **Objective**: Verify captured images show in gallery and can download

**Steps**:
1. Capture 5 images (see Test Case 4)
2. Scroll down to gallery section
3. **Hover over** an image thumbnail
4. Click **"💾" download button**

**Expected**:
- ✅ Thumbnail shows image clearly
- ✅ Download button appears on hover
- ✅ Clicking downloads file as `face_1_{timestamp}.jpg`
- ✅ Image can open in image viewer

**Verify Success** ✅
```
→ 5 thumbnails visible in grid
→ Each thumbnail is clickable
→ Download button visible on hover
→ Downloaded files have correct names
→ Images are valid JPEGs
```

---

## 📝 Test Case 7: Register Face (Camera Mode)

### **Objective**: Submit 5 captured images to API

**Steps**:
1. Capture 5 images (auto-captured or manual)
2. Click blue "✓ Đăng ký Khuôn Mặt" button
3. Watch browser console for API request (F12 → Network tab)

**Expected Network Request**:
```
POST /QLBA/api/register_face.php
Content-Type: application/json
Body: { "faces": [base64_image_1, base64_image_2, ...] }

Response: {
  "status": "success",
  "message": "Đăng ký khuôn mặt thành công",
  "face_count": 5,
  "images_saved": 5,
  "per_image": [...]
}
```

**Expected UI**:
- ✅ Message shows: "⏳ Đang đăng ký khuôn mặt..."
- ✅ Button becomes disabled
- ✅ After 2-3 seconds: "✓ Đăng ký thành công!"
- ✅ Page redirects to `employee_dashboard.html`

**Verify Success** ✅
```
→ HTTP 200 response from API
→ Response status = "success"
→ Page redirects to dashboard
→ No 404/500 errors
```

**If Failed** ❌
```
PROBLEM: "API returns 400/422"
→ Check response message for detail
→ Usually means embeddings failed
→ Try different lighting or angles

PROBLEM: "API returns 500"
→ Check PHP error logs
→ May be face service not responding
→ Check face service still running

PROBLEM: "Connection timeout"
→ Check XAMPP running
→ Check API endpoint correct
→ Check firewall allowing localhost
```

---

## 📝 Test Case 8: Upload Mode (Backup)

### **Objective**: If camera doesn't work, test file upload

**Steps**:
1. Click "📁 Upload" tab
2. Prepare 5+ face photos on disk
3. **Option A**: Click "📂 Chọn Ảnh" button
4. **Option B**: Drag-drop images onto upload zone

**Expected**:
- ✅ File picker opens (Option A)
- ✅ Upload zone highlights on drag (Option B)
- ✅ Images appear as thumbnails
- ✅ Images start with "..." badge (loading)
- ✅ After ~1 second: "✓" (accepted) or "✗" (rejected)

**Test Drag-Drop**:
1. Hover images over upload zone → zone highlights
2. Drop images → auto-processes

**Status Badges**:
- `#1, #2, ...` = Image number (loading)
- `...` = Checking with face service
- `✓` = Good image, ready to submit
- `✗` = Bad image, rejected
- `⏳` = Checking (face service slow)

**Expected After Upload**:
- ✅ 5+ images uploaded
- ✅ At least 5 with "✓" badge
- ✅ "✓ Đăng ký Khuôn Mặt" button enabled
- ✅ Shows count: "✓ Đăng ký Khuôn Mặt (5/5)"

**Register from Upload**:
1. Click blue button
2. Same process as camera mode (Test Case 7)
3. Should succeed and redirect

**Verify Success** ✅
```
→ Drag-drop works (zone highlights)
→ File picker works (click button)
→ Images validated by face service
→ ✓ and ✗ badges show correctly
→ Register button works
→ API succeeds and redirects
```

---

## 📝 Test Case 9: Database Verification

### **Objective**: Verify images and embeddings saved to database

**Steps**:
1. After successful registration, check database

**Check Images Saved**:
```bash
# Windows Command Prompt
dir /B c:\xampp\htdocs\QLBA\assets\uploads\faces\u{YOUR_USER_ID}\

# Should list 5 files like: reg_20260518_123456_abc123.jpg
```

**Check Embeddings in MySQL**:
```bash
mysql -u root -p{your_password}
```

```sql
-- Show all users with face data
SELECT user_id, 
       JSON_LENGTH(face_encodings) as embedding_count,
       JSON_LENGTH(sample_images) as image_count,
       registered_date
FROM user_face_data
ORDER BY registered_date DESC;

-- Show specific user
SELECT * FROM user_face_data WHERE user_id = {YOUR_USER_ID}\G

-- Show image paths
SELECT user_id,
       JSON_EXTRACT(sample_images, '$[0]') as image_1,
       JSON_EXTRACT(sample_images, '$[1]') as image_2
FROM user_face_data WHERE user_id = {YOUR_USER_ID};

-- Show embedding vector (first 5 dims)
SELECT user_id,
       JSON_EXTRACT(face_encodings, '$[0][0]') as embedding_dim_1,
       JSON_EXTRACT(face_encodings, '$[0][1]') as embedding_dim_2,
       JSON_LENGTH(face_encodings, '$[0]') as embedding_vector_size
FROM user_face_data WHERE user_id = {YOUR_USER_ID};
```

**Expected**:
- ✅ Table `user_face_data` exists
- ✅ User row with matching user_id
- ✅ `face_encodings` = JSON array with 5 embeddings
- ✅ `sample_images` = JSON array with 5 image paths
- ✅ 5 image files exist in `assets/uploads/faces/u{user_id}/`

**Verify Success** ✅
```
→ 5 JPG files in upload directory
→ Files have watermark timestamp
→ 5 embeddings in database
→ 5 image paths in database
→ Timestamps match registration time
```

---

## 📝 Test Case 10: Multiple Users

### **Objective**: Verify each user's faces isolated (no mix-up)

**Steps**:
1. Log in as User A
2. Register face (5 images) → should save to `u{A_ID}/`
3. Log in as User B (different account)
4. Register face (5 images) → should save to `u{B_ID}/`
5. Verify in database they're separate

**Database Check**:
```sql
SELECT user_id, registered_date FROM user_face_data ORDER BY registered_date;
-- Should show 2 different user_ids
```

**File Check**:
```bash
ls c:\xampp\htdocs\QLBA\assets\uploads\faces\
# Should show: u{A_ID}, u{B_ID}, etc.
```

**Verify Success** ✅
```
→ Each user has separate folder
→ Each user's data in database isolated
→ No mixing of faces between users
```

---

## 📊 Test Results Template

Copy and fill this after testing:

```
# Face Registration Testing - Results

Date: May 18, 2026
Tester: [Your Name]
Browser: [Chrome/Firefox/Edge]

## Test Results

- [ ] Test 1: Face Service Starts ✅/❌
  Notes: ___________

- [ ] Test 2: Page Loads ✅/❌
  Notes: ___________

- [ ] Test 3: Camera & Detection ✅/❌
  Notes: ___________

- [ ] Test 4: Auto-Capture ✅/❌
  Notes: ___________

- [ ] Test 5: Manual Capture ✅/❌
  Notes: ___________

- [ ] Test 6: Gallery & Download ✅/❌
  Notes: ___________

- [ ] Test 7: Register from Camera ✅/❌
  Notes: ___________

- [ ] Test 8: Upload Mode ✅/❌
  Notes: ___________

- [ ] Test 9: Database Saved ✅/❌
  Notes: ___________

- [ ] Test 10: Multiple Users ✅/❌
  Notes: ___________

## Summary
- Total Tests: 10
- Passed: ___/10
- Failed: ___/10
- Overall Status: _____ (READY/NOT READY)

## Issues Found
1. ___________
2. ___________
3. ___________

## Ready for Production? YES/NO
```

---

## ✅ Final Checklist

When all tests pass:
- ✅ Face service running reliably
- ✅ Camera detection working
- ✅ 5 images auto-capture
- ✅ Upload fallback works
- ✅ API saves to database
- ✅ Images on disk
- ✅ Embeddings in database
- ✅ Multiple users isolated
- ✅ No errors in logs

**Then**: System is **READY FOR PRODUCTION** 🎉

---

**Questions?** Check `FACE_REGISTRATION_DIAGNOSTIC.md` for detailed troubleshooting.
