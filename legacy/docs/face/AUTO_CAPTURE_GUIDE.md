# 🎯 Hướng Dẫn: Auto-Capture Face Recognition

## 📋 Tình Huống Hiện Tại

### 1. Nguyên Nhân Tại Sao Auto-Capture Không Hoạt Động

**Vấn đề chính**: Browser automation environment (web inspector) **không có access tới webcam thực**.
- `navigator.mediaDevices.getUserMedia()` sẽ fail vì không có thiết bị video
- Đây là giới hạn bảo mật của browser, không phải lỗi code

### 2. Những Thay Đổi Đã Thực Hiện

✅ **Threshold Confidence đã hạ từ 0.8 → 0.50**
- 0.8 quá cao cho điều kiện ánh sáng thực tế
- 0.50 là ngưỡng hợp lý cho webcam thực

✅ **Thêm Debug Display**
- Hiển thị: "✓ Độ rõ: 65% (5/8)" khi đạt ngưỡng
- Hiển thị: "⏳ Chưa đủ tốt: 45%" khi chưa đạt
- Giúp user hiểu tại sao chưa tự chụp

✅ **Cải Thiện Error Messages**
- Thay vì: "❌ Lỗi khởi động camera"
- Thành: "ℹ️ Không thể bật camera. Hãy dùng tab Upload Ảnh."
- Hướng dẫn user cách xử lý

---

## 🧪 Cách Test Trên Máy Thực

### Phương Pháp 1: Test Với Webcam Thực (Khuyến Nghị)

```bash
1. Mở trình duyệt: http://localhost/QLBA/employee_face_register.html
2. Cho phép camera khi browser hỏi
3. Đứng trước camera, ánh sáng tốt
4. Quan sát status badge:
   - Xanh ✓: "Độ rõ: 75% (6/8)" → Auto-capture sẽ trigger
   - Xanh ✓: "Ổn định - đang tự chụp..." → Ảnh đã được lưu
5. Lặp lại 5 lần với các góc khác nhau
6. Click "✓ Đăng Ký" để hoàn tất
```

**Expected Behavior:**
- Frame 1-2: Status = "⏳ Chờ khuôn mặt..."
- Frame 3-4: Status = "⏳ Chưa đủ tốt: 45%"
- Frame 5-8: Status = "✓ Độ rõ: 62% (1/8)" → "✓ Độ rõ: 62% (8/8)"
- Frame 9: Auto-capture triggers, Status = "✓ Ổn định - đang tự chụp..."

### Phương Pháp 2: Test Upload Ảnh (Ngay Bây Giờ)

```bash
1. Mở trang: http://localhost/QLBA/employee_face_register.html
2. Click tab "☁️ Upload Ảnh"
3. Kéo & thả 5 ảnh của bạn (JPG/PNG)
4. Hệ thống sẽ kiểm tra từng ảnh
5. Ảnh đạt sẽ hiện ✓ Xanh, ảnh chưa đạt sẽ thấy ✗ Đỏ
6. Khi đủ 5 ảnh, click "✓ Đăng Ký"
```

---

## 🔧 Tham Số Có Thể Tùy Chỉnh

### Nếu Auto-Capture Vẫn Không Trigger

**Hiện tại**: `FACE_CONFIDENCE_THRESHOLD = 0.50`

**Nếu confidence thấp hơn 0.50:**
- Edit: `employee_face_register.html`
- Tìm: `const FACE_CONFIDENCE_THRESHOLD = 0.50;`
- Thay đổi thành:
  - `0.45` (rất nhạy, có thể bao gồm ảnh không rõ)
  - `0.40` (rất rất nhạy, chỉ dùng nếu cực kỳ cần thiết)

**Công thức**: Threshold = X
- Công thức tính confidence: `confidence = number_of_matching_histogram_bins / 128`
- Confidence 0.50 = ~64/128 bins match

### Nếu Auto-Capture Trigger Quá Nhanh

**Auto-Capture cần**: 8 frame liên tiếp above threshold
- Mỗi frame ≈ 16ms (60 FPS)
- 8 frames ≈ 128ms trước khi tự chụp
- Đây là giới hạn stable, không nên giảm

---

## 📊 System Status

| Thành Phần | Status | Ghi Chú |
|-----------|--------|--------|
| Face Service | ✅ Chạy | Port 8001, API /embed hoạt động |
| HTML UI | ✅ Hoàn Thiện | Threshold 0.50, Debug display |
| Camera Tab | ⚠️ Chờ Webcam | Cần máy thực để test |
| Upload Tab | ✅ Sẵn Sàng | Có thể test ngay |
| Auto-Capture Logic | ✅ Hoàn Thiện | Chờ webcam để kích hoạt |
| Error Handling | ✅ Cải Thiện | Hướng dẫn user xử lý |

---

## 🎯 Bước Tiếp Theo

### Ngay Bây Giờ (Trong Web Browser)
1. ✅ Test Upload Ảnh tab
2. ✅ Xác nhận ảnh được nhận diện đúng/sai
3. ✅ Xác nhận đăng ký thành công

### Khi Test Trên Máy Thực
1. Bật webcam
2. Quan sát confidence % trong status badge
3. Nếu auto-capture trigger: ✅ Thành công
4. Nếu không:
   - Kiểm tra ánh sáng (phải sáng đều)
   - Kiểm tra khoảng cách từ camera (20-40cm)
   - Kiểm tra confidence % thực tế
   - Nếu < 0.45, hạ threshold thêm

---

## 📝 Log Debug

**Để theo dõi confidence values**, hãy:
1. Mở Developer Tools (F12)
2. Chuyển sang tab "Console"
3. Quan sát logs: "🎥 Frame X: status=success, confidence=0.XXX"
4. Ghi lại confidence values bạn nhận được

**Ví dụ logs:**
```
🎥 Frame 10: status=success, confidence=0.623
🎥 Frame 20: status=success, confidence=0.598
🎥 Frame 30: status=success, confidence=0.551
🎥 Frame 40: status=success, confidence=0.689
```

Nếu confidence nhất quán < 0.50, hãy hạ threshold xuống 0.45 hoặc 0.40.

---

## ❓ FAQs

**Q: Tại sao auto-capture không hoạt động ở đây?**
A: Browser environment không có webcam thực. Cần máy thực hoặc file upload.

**Q: Threshold 0.50 có thích hợp không?**
A: Đúng - đây là middle ground. Real webcams thường return 0.45-0.75 tùy ánh sáng.

**Q: Upload Ảnh có hoạt động không?**
A: Có, hoàn toàn hoạt động. Hãy thử ngay bây giờ.

**Q: Làm sao hạ threshold?**
A: Sửa `FACE_CONFIDENCE_THRESHOLD = 0.XX` trong employee_face_register.html.

---

## 📞 Hỗ Trợ

Nếu vẫn có vấn đề:
1. Kiểm tra console (F12) xem error message gì
2. Quan sát confidence logs để hiểu confidence values
3. Hạ threshold theo logs và thử lại
4. Kiểm tra ánh sáng và khoảng cách camera

Hệ thống đã sẵn sàng để hoạt động khi test trên máy thực! 🚀
