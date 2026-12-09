# 🏗️ Face Recognition System Architecture

## System Overview

```
┌─────────────────────────────────────────────────────────────┐
│                     Web Browser (Client)                     │
│  ┌──────────────────┐              ┌──────────────────────┐  │
│  │ Register Face UI │              │ Check-in Face UI     │  │
│  │ (employee)       │              │ (kitchen staff)      │  │
│  └────────┬─────────┘              └──────────┬───────────┘  │
└───────────┼────────────────────────────────────┼──────────────┘
            │                                    │
            │ JavaScript (face-api.js)          │
            │ Capture images / Detect faces     │
            │                                    │
            ├────── HTTPS/HTTP ────────────────┤
            │                                    │
┌───────────▼────────────────────────────────────▼──────────────┐
│                    PHP Backend (Apache)                        │
│                    c:\xampp\htdocs\QLBA\                      │
│  ┌──────────────────────────────────────────────────────────┐ │
│  │ API Layer                                                │ │
│  │ ├─ register_face.php    (Register 5+ images)           │ │
│  │ ├─ recognize_face.php   (Find matching user)           │ │
│  │ ├─ face_checkin.php     (Check-in employee)           │ │
│  │ ├─ manage_face.php      (Manage face data)            │ │
│  │ └─ auth.php             (Authentication)              │ │
│  └──────────────┬───────────────────────────┬─────────────┘ │
└─────────────────┼───────────────────────────┼────────────────┘
                  │                           │
                  │ PHP cURL                  │ MySQL
                  │ localhost:8001/embed      │
                  │                           │
        ┌─────────▼─────────┐      ┌─────────▼─────────┐
        │  Python Service   │      │   MySQL Database  │
        │  (FastAPI)        │      │   (meal_db)       │
        │  Port: 8001       │      │                   │
        │                   │      │  user_face_data   │
        │ ┌───────────────┐ │      │  - id             │
        │ │ /health       │ │      │  - user_id        │
        │ │ /embed        │ │      │  - face_encodings │
        │ └───────────────┘ │      │  - sample_images  │
        │                   │      │  - timestamps     │
        │ face_recognition  │      └───────────────────┘
        │ dlib + OpenCV     │
        │ (dlib 19.24)      │
        └───────────────────┘

File Storage:
assets/uploads/faces/
├── u123/
│   ├── reg_20240511_103015_a1b2c3d4.jpg
│   ├── reg_20240511_103025_e5f6g7h8.jpg
│   └── ... (more images)
└── u124/
    └── ... (more users)
```

---

## Data Flow

### 1️⃣ Face Registration Flow

```
Employee
  │
  ├─→ [Capture 5+ images via webcam]
  │   OR [Upload image files]
  │
  ├─→ JavaScript validates each image
  │   - Face detection (face-api.js)
  │   - Quality checks
  │
  ├─→ POST /api/register_face.php
  │   {faces: [{image: "data:image/..."}, ...]}
  │
  ├─→ PHP Backend:
  │   ├─ Save watermarked images to disk
  │   ├─ For each image:
  │   │  ├─ Send to Python service
  │   │  └─ Get embedding (128D vector)
  │   ├─ Store embeddings in user_face_data
  │   └─ Return success
  │
  ├─→ Python Service:
  │   ├─ Receive data:image base64
  │   ├─ Decode and load with PIL
  │   ├─ Preprocess (resize, enhance contrast)
  │   ├─ Detect faces with face_recognition
  │   ├─ Extract 128D embedding
  │   └─ Return JSON embedding
  │
  └─→ Employee sees: "✓ Đăng ký thành công!"
```

### 2️⃣ Face Recognition Flow

```
Kitchen Staff
  │
  ├─→ [Click "Bắt Đầu Nhận Diện"]
  │
  ├─→ JavaScript:
  │   ├─ Access webcam via getUserMedia
  │   ├─ Display video stream
  │   ├─ Detect faces in real-time (face-api.js)
  │   └─ When face detected → Capture frame
  │
  ├─→ POST /api/recognize_face.php
  │   {snapshot_data_url: "data:image/jpeg;base64,..."}
  │
  ├─→ PHP Backend:
  │   ├─ Send image to Python service → Get embedding
  │   ├─ Query all registered faces from MySQL
  │   ├─ For each user:
  │   │  └─ Calculate Euclidean distance
  │   │     distance = sqrt(sum((emb1 - emb2)²))
  │   │
  │   ├─ Find minimum distance
  │   ├─ If distance < THRESHOLD (0.52):
  │   │  └─ Return matched user info
  │   └─ Else:
  │      └─ Return "Face not recognized"
  │
  ├─→ Python Service:
  │   └─ (Same as registration)
  │
  ├─→ If Match:
  │   ├─ Display user card with name/photo
  │   ├─ Select meal shift (Lunch/Dinner)
  │   ├─ Confirm check-in
  │   │
  │   └─→ POST /api/face_checkin.php
  │       {
  │         employee_id: "EMP001",
  │         meal_date: "2024-05-11",
  │         shift: "lunch"
  │       }
  │
  └─→ Kitchen Staff sees: "✓ Nguyen Van A check-in thành công!"
```

### 3️⃣ Matching Algorithm

```
When recognizing a face:

1. Extract embedding from capture (E_new)
   E_new = [0.123, -0.456, 0.789, ...]  // 128 dimensions

2. Load all registered users embeddings
   User 1: E1_1 = [0.120, -0.460, 0.785, ...]
           E1_2 = [0.125, -0.455, 0.792, ...]
           E1_3 = [0.122, -0.458, 0.788, ...]
   User 2: E2_1 = [0.501, -0.123, 0.456, ...]
           ...

3. Calculate Euclidean distance
   distance(A, B) = sqrt(sum((A[i] - B[i])²))
   
   For User 1:
   - d(E_new, E1_1) = 0.025  ← Best match!
   - d(E_new, E1_2) = 0.031
   - d(E_new, E1_3) = 0.028
   
   For User 2:
   - d(E_new, E2_1) = 0.891
   - ...

4. Find minimum distance
   min_distance = 0.025 (User 1)

5. Compare with threshold
   if min_distance < THRESHOLD (0.52):
       ✓ MATCH → Return User 1
   else:
       ✗ NO MATCH → Face not recognized

6. Calculate confidence
   confidence = 1.0 - (min_distance / THRESHOLD)
   confidence = 1.0 - (0.025 / 0.52) = 0.95 (95%)
```

---

## Component Details

### 1. Client Layer (JavaScript + HTML)

**Files:**
- `employee_face_register.html` - Registration UI
- `kitchen_face_checkin.html` - Check-in UI

**Libraries:**
- **face-api.js** (v0.22.2)
  - Real-time face detection
  - Face landmarks detection
  - Client-side validation
  - Does NOT extract embeddings (security)

**Functionality:**
- Enumerate available cameras
- Stream video from webcam
- Detect faces in real-time
- Capture frames to canvas
- Convert to base64 data URL
- Send to backend APIs

### 2. Backend Layer (PHP + XAMPP)

**Files:**
- `api/register_face.php` - Face registration endpoint
- `api/recognize_face.php` - Face recognition endpoint
- `api/face_checkin.php` - Check-in confirmation
- `api/manage_face.php` - Face data management
- `api/config.php` - Database configuration
- `api/auth.php` - Authentication & authorization

**Functions:**
- Request embedding from Python service
- Save images to disk
- Store/retrieve face data from MySQL
- Calculate distances
- Manage authentication
- Log activities

**Key Constants:**
```php
FACE_SERVICE_URL = 'http://127.0.0.1:8001/embed'
FACE_DISTANCE_THRESHOLD = 0.52
FACE_MIN_IMAGES = 5
FACE_SERVICE_TIMEOUT = 10 seconds
```

### 3. Python Service Layer

**File:** `scripts/face_service.py`

**Framework:** FastAPI + Uvicorn

**Port:** 8001 (configurable)

**Endpoints:**
- `GET /health` - Health check
- `POST /embed` - Extract face embedding

**Libraries:**
- **face_recognition** (1.3.5)
  - Based on dlib's deep learning
  - Extracts 128D embeddings
  - Pre-trained ResNet model
- **dlib** (19.24)
  - Face detection
  - Landmark detection
  - Embedding extraction
- **OpenCV** (4.8.1)
  - Image preprocessing
  - CLAHE contrast enhancement
  - Image resizing
- **Pillow** (10.1.0)
  - Image loading/encoding

**Processing Steps:**
```python
1. Decode base64 image
2. Load with PIL.Image
3. Convert RGB color space
4. Preprocess:
   - Resize to MAX_WIDTH
   - CLAHE contrast enhancement
   - Color space conversion
5. Face detection (face_recognition.face_locations)
6. Extract embedding (face_recognition.face_encodings)
7. Return 128D float vector
```

### 4. Database Layer (MySQL)

**Database:** `meal_db`

**Table:** `user_face_data`

```sql
CREATE TABLE user_face_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    face_encodings LONGTEXT NOT NULL,      -- JSON array of embeddings
    sample_images LONGTEXT,                -- JSON array of image paths
    registered_date TIMESTAMP,
    updated_date TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

**Example Data:**
```json
{
  "id": 1,
  "user_id": 123,
  "face_encodings": [
    [0.123, -0.456, 0.789, ...],  // 128 values × 5 images
    [0.120, -0.460, 0.785, ...],
    ...
  ],
  "sample_images": [
    "assets/uploads/faces/u123/reg_20240511_103015_abcd1234.jpg",
    ...
  ]
}
```

---

## Configuration

### Environment Variables (Optional)

```bash
# Python Service
FACE_SERVICE_PORT=8001
FACE_MODEL=hog              # or 'cnn' (slower, more accurate)
FACE_MAX_WIDTH=640          # Resize for performance

# PHP Service
FACE_SERVICE_URL=http://127.0.0.1:8001/embed
FACE_DISTANCE_THRESHOLD=0.52
FACE_MIN_IMAGES=5
FACE_SERVICE_TIMEOUT=10

# Database
DB_HOST=localhost
DB_NAME=meal_db
DB_USER=root
DB_PASS=
```

---

## Security Considerations

### 1. Face Data Storage
✅ Store embeddings (mathematical vectors), not raw images
✅ Save sample images with watermark
✅ Encrypt embeddings at rest (optional)

### 2. Service Isolation
✅ Python service only listens on localhost (127.0.0.1)
✅ Only PHP can call service (internal network)
✅ No direct browser-to-service calls

### 3. Authentication
✅ All APIs require authentication (login)
✅ Role-based access control (RBAC)
✅ Employee can only register own face
✅ Kitchen staff can check-in

### 4. Data Validation
✅ Validate image format (data URL)
✅ Validate embedding dimensions
✅ Check face count in images
✅ Threshold-based matching

### 5. Audit Trail
✅ Log all registration attempts
✅ Log all recognition/check-in attempts
✅ Store timestamps
✅ Track user ID performing action

---

## Performance Optimization

### 1. Image Preprocessing
```python
if width > 640:
    # Downscale for faster processing
    scale = 640 / width
    image = resize(image, scale)
```

### 2. CLAHE Enhancement
```python
# Increase contrast for better detection
clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
enhanced = clahe.apply(l_channel)
```

### 3. Face Detection Model
- **HOG** (default): Fast, CPU-friendly (~0.5s)
- **CNN**: Accurate but slow, needs GPU (~1-2s)

### 4. Caching
- Load models once on startup
- Reuse embeddings from database
- Pre-process images on demand

---

## Scaling Considerations

### Single Server (Current)
- ~100-200 registered users
- ~1000 check-ins/day
- 4GB RAM, 2-core CPU

### Multi-Server (Future)
```
Load Balancer
├─ PHP Server 1
├─ PHP Server 2
└─ Python Service (dedicated GPU server)

Database (shared MySQL)
```

### Database Optimization
```sql
-- Add indexes
CREATE INDEX idx_user_faces ON user_face_data(user_id);
CREATE INDEX idx_user_status ON users(status);

-- Archive old records
DELETE FROM user_face_data 
WHERE updated_date < DATE_SUB(NOW(), INTERVAL 1 YEAR);
```

---

## Troubleshooting Guide

### Issue: No face detected

**Possible Causes:**
1. Poor lighting
2. Face too small
3. Face angle (side view)
4. Glasses/mask covering face

**Solution:**
- Better lighting (front-facing light)
- Face 40-60% of frame
- Look straight at camera
- Remove obstacles

### Issue: Matching fails (false negatives)

**Causes:**
- Threshold too tight (< 0.50)
- Different lighting/angle at recognition
- Poor quality registration images

**Solution:**
- Register multiple angles/lighting
- Adjust `FACE_DISTANCE_THRESHOLD` up (0.54-0.56)
- Use better images

### Issue: False positives (wrong match)

**Causes:**
- Threshold too loose (> 0.56)
- Similar looking people
- Poor quality images

**Solution:**
- Tighten `FACE_DISTANCE_THRESHOLD` (0.50-0.52)
- Manual verification
- Add second factor (PIN)

---

## References

- **face_recognition library**: https://github.com/ageitgey/face_recognition
- **dlib**: http://dlib.net/ (face detection & embedding)
- **OpenCV**: https://opencv.org/
- **FastAPI**: https://fastapi.tiangolo.com/

---

**Version:** 1.0  
**Last Updated:** 2024-05-11  
**Architecture Diagram:** See above

