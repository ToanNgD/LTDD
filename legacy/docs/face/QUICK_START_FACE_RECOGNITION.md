# ⚡ Quick Start Guide - Face Recognition System

## 🚀 60-Second Setup

### Step 1: Install Python (1 min)
```bash
# If not already installed, get from:
# https://www.python.org/downloads/
# Make sure to check "Add Python to PATH"

# Verify:
python --version
```

### Step 2: Install Dependencies (5-10 min)
```bash
cd c:\xampp\htdocs\QLBA\scripts
pip install -r requirements.txt
```

### Step 3: Start Face Service (30 sec)
```bash
# Double-click: start_face_service.bat
# OR
python c:\xampp\htdocs\QLBA\scripts\face_service.py
```

Wait for: `Uvicorn running on http://0.0.0.0:8001`

### Step 4: Test It (20 sec)
Open browser: `http://127.0.0.1:8001/health`

Should see: `{"status":"ok"}`

✅ **You're ready to use face recognition!**

---

## 📱 Where to Use

### Employee: Register Face
```
http://localhost/QLBA/employee_face_register.html
```
- Login as employee
- Capture/upload 5+ face photos
- Click "Đăng Ký"

### Kitchen Staff: Check-in with Face
```
http://localhost/QLBA/kitchen_face_checkin.html
```
- Login as kitchen staff
- Click "Bắt Đầu Nhận Diện"
- Look at camera
- System recognizes automatically

---

## ⚠️ Common First-Time Issues

### "Python not found"
```bash
# Reinstall from https://www.python.org/
# Check: Add Python to PATH
# Restart terminal after install
```

### "Module not found: face_recognition"
```bash
# Reinstall dependencies
pip install --upgrade -r requirements.txt
```

### "Cannot connect to face service"
```bash
# Make sure:
1. start_face_service.bat is running
2. No other app using port 8001
3. Check: http://127.0.0.1:8001/health
```

### "Face not detected"
- Better lighting
- Face larger in frame
- Look straight at camera
- No glasses/mask

### "No matching face"
- Register more images (5-10)
- Different angles & lighting
- Better quality photos

---

## 🎯 Next Steps

1. **Setup**: Follow [FACE_RECOGNITION_SETUP.md](FACE_RECOGNITION_SETUP.md)
2. **Test**: Use [FACE_RECOGNITION_API_TESTING.md](FACE_RECOGNITION_API_TESTING.md)
3. **Troubleshoot**: See sections below

---

## 🔍 Verify Everything Works

### Test 1: Service Running
```bash
curl http://127.0.0.1:8001/health
# Should return: {"status":"ok"}
```

### Test 2: Register Face
1. Go to: `http://localhost/QLBA/employee_face_register.html`
2. Capture 5 images
3. Click "Đăng Ký"
4. Check console (F12) for success

### Test 3: Recognize Face  
1. Go to: `http://localhost/QLBA/kitchen_face_checkin.html`
2. Click "Bắt Đầu Nhận Diện"
3. Look at camera
4. Should show your name

---

## 🎓 Learn More

- **Full Setup**: `FACE_RECOGNITION_SETUP.md` (comprehensive guide)
- **API Docs**: `FACE_RECOGNITION_API_TESTING.md` (endpoints & testing)
- **Config**: `scripts/face_service.py` (Python service)
- **Troubleshoot**: Sections below

---

## 🐛 Troubleshooting

### Face Service Errors

**"Address already in use"**
```bash
# Port 8001 is being used
# Kill process:
netstat -ano | findstr :8001
taskkill /PID <PID> /F
# Or use different port:
set FACE_SERVICE_PORT=8002
python face_service.py
```

**"dlib compilation failed"**
```bash
# Install C++ build tools
# Download: Visual C++ Build Tools
# Then: pip install dlib
```

**Slow processing**
```bash
# Use HOG model (faster):
set FACE_MODEL=hog

# Reduce image size:
set FACE_MAX_WIDTH=480
```

### Registration Issues

**"Can it nhat 5 anh"** (Need 5 images)
- Capture/upload more images
- Make sure images show clear faces

**"Khong trich xuat duoc embedding"** (Can't extract embedding)
- Check image quality
- Face too small or unclear
- No face detected in image

**"Server error"**
- Check MySQL is running
- Check `assets/uploads/faces/` exists
- See `error.log` in XAMPP

### Recognition Issues

**"Khong nhan dien duoc"** (Can't recognize)
- Face wasn't registered properly
- Re-register with better images
- Different lighting/angle from registration

**"Confidence too low"**
- Face is too different from registered
- Adjust `FACE_DISTANCE_THRESHOLD` down
- Register more variation images

---

## 📊 Quick Reference

| Component | Status | Fix |
|-----------|--------|-----|
| Python | ✓ | `python --version` |
| Dependencies | ✓ | `pip install -r requirements.txt` |
| Face Service | ✓ | `start_face_service.bat` |
| MySQL | ✓ | Start XAMPP |
| PHP APIs | ✓ | localhost access |

---

## 🔗 Important Files

```
QLBA/
├── FACE_RECOGNITION_SETUP.md          ← Detailed setup
├── FACE_RECOGNITION_API_TESTING.md    ← API docs & testing
├── start_face_service.bat             ← Start service (Windows)
├── start_face_service.sh              ← Start service (Linux/Mac)
├── scripts/
│   ├── face_service.py                ← Main service
│   └── requirements.txt               ← Dependencies
├── api/
│   ├── register_face.php              ← Register API
│   ├── recognize_face.php             ← Recognize API
│   └── face_checkin.php               ← Check-in API
├── employee_face_register.html        ← Employee UI
└── kitchen_face_checkin.html          ← Check-in UI
```

---

## ✅ Checklist

- [ ] Python 3.7+ installed
- [ ] Dependencies installed (`pip install -r requirements.txt`)
- [ ] Face service running (`start_face_service.bat`)
- [ ] XAMPP running (MySQL + Apache)
- [ ] Database created (`meal_db`)
- [ ] `assets/uploads/faces/` folder exists
- [ ] Can access `http://127.0.0.1:8001/health` = `{"status":"ok"}`
- [ ] Employee registered face
- [ ] Kitchen staff can recognize & check-in

---

**You're all set!** 🎉

Start with: `start_face_service.bat` then access the HTML pages.

Need help? See `FACE_RECOGNITION_SETUP.md` section "Troubleshooting"
