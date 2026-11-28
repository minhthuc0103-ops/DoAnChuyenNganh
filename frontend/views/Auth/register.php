<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Đăng ký — RoomManager</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="frontend/assets/css/auth-register.css">
<?php require 'frontend/views/Layouts/pwa_head.php'; ?>
</head>
<body>
<div class="page-wrap">
  <div class="logo-row">
    <div class="logo-icon">🏠</div>
    <span class="logo-text">RoomManager</span>
  </div>
  <div class="steps-bar">
    <div class="step-item"><div class="step-circle done" id="sc1">✓</div><div class="step-lbl">Cơ bản</div></div>
    <div class="step-line done" id="sl1"></div>
    <div class="step-item"><div class="step-circle active" id="sc2">2</div><div class="step-lbl">Bảo mật</div></div>
    <div class="step-line" id="sl2"></div>
    <div class="step-item"><div class="step-circle" id="sc3">3</div><div class="step-lbl">Hoàn tất</div></div>
  </div>
  <div class="form-heading">Tạo tài khoản mới</div>
  <div class="form-sub">Điền thông tin để bắt đầu sử dụng</div>
  <?php if (!empty($error)): ?>
  <div class="alert alert-error">⚠ <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>
  <?php if (!empty($success)): ?>
  <div class="alert alert-success">✓ <?= htmlspecialchars($success) ?></div>
  <?php endif; ?>
  <form method="POST" action="index.php?controller=auth&action=register" id="regForm">
            <?= Csrf::field() ?>
    <div class="field-row">
      <div class="field">
        <label>Họ và tên</label>
        <div class="input-wrap"><input type="text" name="ho_ten" placeholder="Nguyễn Văn A" required value="<?= htmlspecialchars($_POST['ho_ten'] ?? '') ?>"/></div>
      </div>
      <div class="field">
        <label>Số điện thoại</label>
        <div class="input-wrap"><input type="tel" name="sdt" placeholder="0901234567" required value="<?= htmlspecialchars($_POST['sdt'] ?? '') ?>"/></div>
      </div>
    </div>
    <div class="field">
      <label>Email</label>
      <div class="input-wrap"><input type="email" name="email" placeholder="example@email.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"/></div>
    </div>
    <div class="field">
      <label>Tên đăng nhập</label>
      <div class="input-wrap"><input type="text" name="username" placeholder="Tối thiểu 4 ký tự" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" oninput="checkUsername(this.value)"/></div>
      <div class="fb" id="userFb"></div>
    </div>
    <div class="field-row">
      <div class="field">
        <label>Mật khẩu</label>
        <div class="input-wrap">
          <input type="password" name="password" id="pw1" placeholder="Tối thiểu 8 ký tự" required oninput="checkStrength(this.value)"/>
          <button type="button" class="toggle-pw" onclick="togglePw('pw1',this)">👁</button>
        </div>
        <div class="strength-wrap">
          <div class="strength-bar"><div class="strength-fill" id="strFill"></div></div>
          <div class="strength-lbl" id="strLbl">Nhập mật khẩu</div>
        </div>
      </div>
      <div class="field">
        <label>Xác nhận</label>
        <div class="input-wrap">
          <input type="password" name="confirm_password" id="pw2" placeholder="Nhập lại..." required oninput="checkMatch()"/>
          <button type="button" class="toggle-pw" onclick="togglePw('pw2',this)">👁</button>
        </div>
        <div class="fb" id="matchFb"></div>
      </div>
    </div>
    <div class="terms-row">
      <input type="checkbox" id="terms" name="terms" required/>
      <div class="terms-txt">Tôi đồng ý với <a href="index.php?controller=auth&action=terms" target="_blank" rel="noopener">Điều khoản dịch vụ</a> và <a href="index.php?controller=auth&action=privacy" target="_blank" rel="noopener">Chính sách bảo mật</a></div>
    </div>
    <button type="submit" class="btn-primary" id="regBtn">Tạo tài khoản →</button>
  </form>

  <?php if (class_exists('GoogleAuth') && GoogleAuth::sanSang()): ?>
  <div style="display:flex;align-items:center;text-align:center;margin:16px 0;color:var(--text2);font-size:13px;">
    <span style="flex:1;border-bottom:1px solid var(--border);"></span>
    <span style="padding:0 10px;">hoặc</span>
    <span style="flex:1;border-bottom:1px solid var(--border);"></span>
  </div>
  <a href="index.php?controller=auth&action=googleStart"
     style="display:flex;align-items:center;justify-content:center;gap:10px;width:100%;box-sizing:border-box;padding:12px 16px;margin-bottom:16px;border-radius:11px;background:#fff;color:#1f2937;font-weight:700;font-size:14px;text-decoration:none;border:1px solid rgba(0,0,0,.1);transition:background .2s;"
     onmouseover="this.style.background='#f3f4f6'" onmouseout="this.style.background='#fff'">
    <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4.1 7.1-10.1 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.7A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.2.8-4.7l-7.9-6.1A24 24 0 0 0 0 24c0 3.9.9 7.5 2.6 10.8l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.3 0 11.6-2.1 15.5-5.7l-7.5-5.8c-2.1 1.4-4.8 2.3-8 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>
    Đăng ký nhanh bằng Google
  </a>
  <?php endif; ?>
  <div class="alt-link">Đã có tài khoản? <a href="index.php?controller=auth&action=login">Đăng nhập ngay</a></div>
</div>
<script src="frontend/assets/js/auth-register.js"></script>
</body>
</html>
