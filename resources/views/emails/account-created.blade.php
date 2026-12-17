<p>Xin chào {{ $fullName }},</p>
<p>Bạn đã được cấp tài khoản trên Hệ thống quản lý bếp ăn – Công ty CPC1 Hà Nội.</p>
<ul>
    <li>Vai trò: <strong>{{ $roleLabel }}</strong></li>
    <li>Tên đăng nhập (email doanh nghiệp): <strong>{{ $loginEmail }}</strong></li>
    <li>Mật khẩu ban đầu: <strong>{{ $initialPassword }}</strong></li>
</ul>
<p>Mật khẩu ban đầu chỉ có hiệu lực trong {{ $validHours }} giờ kể từ lúc cấp. Ở lần đăng nhập đầu tiên, hệ thống yêu cầu bạn đổi mật khẩu trước khi sử dụng các chức năng khác.</p>
<p>Nếu quá hạn, hãy chọn "Quên mật khẩu" tại màn hình đăng nhập để nhận mã OTP qua email cá nhân này.</p>
