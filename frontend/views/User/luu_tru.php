<?php
$title = 'Khai báo lưu trú của tôi';
require_once 'frontend/views/Layouts/header.php';
?>

<div class="page-header">
  <div class="page-title">
    <h1>📋 Khai báo lưu trú (Bạn qua chơi 1–2 hôm)</h1>
    <p>Chụp ảnh CCCD và điền thông tin bạn / người thân qua phòng chơi 1–2 hôm để gửi Admin xác nhận</p>
  </div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <a href="index.php?controller=user&action=index" class="btn btn-outline">← Quay lại</a>
  </div>
</div>

<?php if(!empty($error)): ?>
  <div class="msg-alert msg-error" style="margin-bottom:18px;">⚠️ <?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if(!empty($success)): ?>
  <div class="msg-alert msg-success" style="margin-bottom:18px;">✅ <?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<!-- FORM KHAI BÁO BẠN / NGƯỜI THÂN QUA CHƠI 1-2 HÔM KÈM CHỤP ẢNH CCCD -->
<div class="card" id="userLuuTruFormCard" style="margin-bottom:22px;display:block;border:1px solid rgba(247,169,79,.35);">
  <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
    <div>
      <div class="card-title" id="ltFormTitle">🌙 Tờ khai báo bạn / người thân qua chơi 1–2 hôm (Kèm chụp CCCD)</div>
      <div style="font-size:12px;color:var(--text3);margin-top:2px;">
        <?php if(!empty($nguoi_thue['so_phong'])): ?>
          Phòng đang ở: <strong style="color:var(--accent);">Phòng <?= htmlspecialchars($nguoi_thue['so_phong']) ?></strong>
          <?= !empty($nguoi_thue['ten_khu']) ? ' (' . htmlspecialchars($nguoi_thue['ten_khu']) . ')' : '' ?>
        <?php else: ?>
          Chụp ảnh CCCD của bạn qua chơi và điền thông tin bên dưới để gửi Admin duyệt
        <?php endif; ?>
      </div>
    </div>
    <span class="badge" style="background:rgba(247,169,79,.15);color:var(--amber);font-size:12px;padding:6px 12px;">
      ⏳ Gửi Admin xác nhận lưu trú
    </span>
  </div>
  <div class="card-body">
    <form method="POST" action="index.php?controller=user&action=luuTru" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <input type="hidden" name="_action" value="create_luu_tru">
      <input type="hidden" name="loai_luu_tru" id="lt_loai_luu_tru" value="khach_qua_dem">

      <!-- CHỌN NHANH SỐ ĐÊM BẠN Ở LẠI CHƠI -->
      <div id="guest_duration_box" style="margin-bottom:16px;padding:12px 14px;border-radius:10px;background:rgba(247,169,79,.08);border:1px solid rgba(247,169,79,.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
          <span style="font-size:13px;font-weight:700;color:var(--amber);">⏱ Chọn nhanh thời gian bạn qua chơi:</span>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-outline" style="padding:5px 12px;font-size:12px;border-color:rgba(247,169,79,.45);color:var(--amber);" onclick="setStayDays(1)">Ở lại 1 hôm (1 đêm)</button>
            <button type="button" class="btn btn-outline" style="padding:5px 12px;font-size:12px;border-color:rgba(247,169,79,.45);color:var(--amber);" onclick="setStayDays(2)">Ở lại 2 hôm (2 đêm)</button>
            <button type="button" class="btn btn-outline" style="padding:5px 12px;font-size:12px;border-color:rgba(247,169,79,.45);color:var(--amber);" onclick="setStayDays(3)">Ở lại 3 hôm</button>
          </div>
        </div>
      </div>

      <?php if(empty($nguoi_thue['phong_id'])): ?>
      <div class="form-group">
        <label class="form-label">🏠 Chọn phòng trọ bạn đang ở <span style="color:var(--red)">*</span></label>
        <select name="phong_id" class="form-control" required>
          <option value="">— Chọn phòng —</option>
          <?php foreach($phongs ?? [] as $p): ?>
          <option value="<?= $p['id'] ?>" <?= ($_POST['phong_id']??'')==$p['id']?'selected':'' ?>>
            Phòng <?= htmlspecialchars($p['so_phong']) ?> <?= !empty($p['ten_khu']) ? '(' . htmlspecialchars($p['ten_khu']) . ')' : '' ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <!-- KHỐI CHỤP / TẢI ẢNH CCCD CỦA BẠN QUA CHƠI (MẶT TRƯỚC & MẶT SAU) -->
      <div style="background:var(--bg3);border:1px dashed rgba(247,169,79,.45);border-radius:12px;padding:16px;margin-bottom:16px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:6px;">
          <div style="font-size:13px;font-weight:700;color:var(--amber);">
            📷 Chụp / Tải ảnh CCCD của bạn qua chơi <span style="color:var(--red);">* (Bắt buộc)</span>
          </div>
          <span style="font-size:11px;color:var(--text3);">Chụp trực tiếp bằng camera hoặc chọn ảnh rõ nét (JPG, PNG, WEBP)</span>
        </div>
        <div class="form-grid" style="gap:12px;">
          <div>
            <input type="file" name="anh_cccd_truoc" id="file_cccd_truoc" accept="image/*" capture="environment" style="display:none;" onchange="previewCccdImg(this, 'prev_cccd_truoc', 'box_cccd_truoc')">
            <button type="button" class="btn btn-outline" style="width:100%;justify-content:center;padding:10px;background:rgba(247,169,79,.1);border-color:rgba(247,169,79,.35);color:var(--amber);font-weight:600;" onclick="document.getElementById('file_cccd_truoc').click()">
              🪪 Chụp / Chọn CCCD Mặt trước *
            </button>
            <div id="box_cccd_truoc" style="display:none;margin-top:8px;text-align:center;">
              <img id="prev_cccd_truoc" src="" alt="CCCD Mặt trước" style="max-height:140px;max-width:100%;border-radius:8px;border:1px solid var(--border);">
              <div style="font-size:11px;color:var(--green);margin-top:3px;">✓ Đã đính kèm ảnh CCCD mặt trước</div>
            </div>
          </div>
          <div>
            <input type="file" name="anh_cccd_sau" id="file_cccd_sau" accept="image/*" capture="environment" style="display:none;" onchange="previewCccdImg(this, 'prev_cccd_sau', 'box_cccd_sau')">
            <button type="button" class="btn btn-outline" style="width:100%;justify-content:center;padding:10px;background:rgba(79,142,247,.08);border-color:rgba(79,142,247,.3);color:var(--accent);font-weight:600;" onclick="document.getElementById('file_cccd_sau').click()">
              🪪 Chụp / Chọn CCCD Mặt sau
            </button>
            <div id="box_cccd_sau" style="display:none;margin-top:8px;text-align:center;">
              <img id="prev_cccd_sau" src="" alt="CCCD Mặt sau" style="max-height:140px;max-width:100%;border-radius:8px;border:1px solid var(--border);">
              <div style="font-size:11px;color:var(--green);margin-top:3px;">✓ Đã đính kèm ảnh CCCD mặt sau</div>
            </div>
          </div>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Họ và tên bạn / khách qua chơi <span style="color:var(--red)">*</span></label>
          <input type="text" name="ho_ten" id="lt_ho_ten" class="form-control" required
                 placeholder="Nhập họ tên của bạn qua chơi"
                 value="<?= htmlspecialchars($_POST['ho_ten'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Số CCCD của bạn qua chơi <span style="color:var(--red)">*</span></label>
          <input type="text" name="cccd" id="lt_cccd" class="form-control" required
                 placeholder="Nhập 12 chữ số CCCD trên thẻ"
                 value="<?= htmlspecialchars($_POST['cccd'] ?? '') ?>">
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Ngày sinh</label>
          <input type="date" name="ngay_sinh" id="lt_ngay_sinh" class="form-control"
                 value="<?= htmlspecialchars($_POST['ngay_sinh'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Giới tính</label>
          <?php $gtInit = $_POST['gioi_tinh'] ?? 'nam'; ?>
          <select name="gioi_tinh" id="lt_gioi_tinh" class="form-control">
            <option value="nam" <?= $gtInit==='nam'?'selected':'' ?>>Nam</option>
            <option value="nu" <?= $gtInit==='nu'?'selected':'' ?>>Nữ</option>
            <option value="khac" <?= $gtInit==='khac'?'selected':'' ?>>Khác</option>
          </select>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Số điện thoại liên hệ</label>
          <input type="text" name="sdt" id="lt_sdt" class="form-control"
                 placeholder="09xxxxxxxx"
                 value="<?= htmlspecialchars($_POST['sdt'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Mối quan hệ / Nghề nghiệp</label>
          <input type="text" name="nghe_nghiep" id="lt_nghe_nghiep" class="form-control"
                 placeholder="Bạn học / Anh chị em / Người thân qua chơi..."
                 value="<?= htmlspecialchars($_POST['nghe_nghiep'] ?? 'Bạn / Người thân qua chơi') ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Địa chỉ thường trú (theo CCCD của bạn qua chơi)</label>
        <input type="text" name="thuong_tru" id="lt_thuong_tru" class="form-control"
               placeholder="Số nhà, đường, xã/phường, quận/huyện, tỉnh/thành phố"
               value="<?= htmlspecialchars($_POST['thuong_tru'] ?? '') ?>">
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Từ ngày (Ngày đến) <span style="color:var(--red)">*</span></label>
          <input type="date" name="ngay_den" id="lt_ngay_den" class="form-control" required
                 value="<?= htmlspecialchars($_POST['ngay_den'] ?? date('Y-m-d')) ?>">
        </div>
        <div class="form-group">
          <label class="form-label" id="lbl_ngay_di">Đến ngày (Ngày về dự kiến) <span style="color:var(--red)">*</span></label>
          <input type="date" name="ngay_di" id="lt_ngay_di" class="form-control" required
                 value="<?= htmlspecialchars($_POST['ngay_di'] ?? date('Y-m-d', strtotime('+2 days'))) ?>">
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Lý do lưu trú</label>
          <input type="text" name="ly_do" id="lt_ly_do" class="form-control"
                 value="<?= htmlspecialchars($_POST['ly_do'] ?? 'Bạn / Người thân qua chơi, ở lại 1-2 hôm') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Ghi chú gửi Admin</label>
          <input type="text" name="ghi_chu" id="lt_ghi_chu" class="form-control"
                 placeholder="VD: Bạn cùng lớp qua làm đồ án 2 hôm..."
                 value="<?= htmlspecialchars($_POST['ghi_chu'] ?? '') ?>">
        </div>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px;">
        <button type="submit" class="btn btn-primary" style="padding:10px 20px;font-weight:700;">
          🚀 Gửi khai báo lưu trú cho Admin xác nhận
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function previewCccdImg(input, imgId, boxId) {
  if (!input.files || !input.files[0]) return;
  const img = document.getElementById(imgId);
  const box = document.getElementById(boxId);
  img.src = URL.createObjectURL(input.files[0]);
  box.style.display = 'block';
}

function setStayDays(days) {
  const today = new Date();
  const yyyy = today.getFullYear();
  const mm = String(today.getMonth() + 1).padStart(2, '0');
  const dd = String(today.getDate()).padStart(2, '0');
  document.getElementById('lt_ngay_den').value = `${yyyy}-${mm}-${dd}`;

  const end = new Date(today.getTime() + days * 86400000);
  const ey = end.getFullYear();
  const em = String(end.getMonth() + 1).padStart(2, '0');
  const ed = String(end.getDate()).padStart(2, '0');
  document.getElementById('lt_ngay_di').value = `${ey}-${em}-${ed}`;
  document.getElementById('lt_ly_do').value = `Bạn / Người thân qua chơi, ở lại ${days} hôm`;
}
</script>

<?php
  // Chỉ hiển thị lịch sử các lượt người thuê đã gửi khai báo bạn qua chơi (hoặc hồ sơ chờ duyệt), không lặp lại thông tin cá nhân cố định
  $guestList = array_values(array_filter($list ?? [], function($r) use ($nguoi_thue) {
      if (($r['loai_luu_tru'] ?? '') === 'khach_qua_dem') return true;
      // Hoặc những người khác CCCD với chủ hợp đồng
      if (!empty($nguoi_thue['cccd']) && $r['cccd'] !== $nguoi_thue['cccd']) return true;
      return false;
  }));
?>
<?php if(!empty($guestList)): ?>
<div style="margin-bottom:12px;font-size:15px;font-weight:700;color:var(--text);">
  🕘 Lịch sử bạn / khách đã gửi khai báo lưu trú (<?= count($guestList) ?>)
</div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;">
  <?php foreach($guestList as $r): ?>
  <div class="card" style="padding:20px;">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px;">
      <div>
        <div style="font-size:18px;font-weight:700;color:var(--text);">
          <?= htmlspecialchars($r['ho_ten']) ?>
          <?php if (!empty($nguoi_thue['cccd']) && $nguoi_thue['cccd'] === $r['cccd']): ?>
            <span class="badge" style="background:rgba(79,142,247,.15);color:var(--accent);font-size:11px;vertical-align:middle;">Bạn</span>
          <?php elseif (($r['loai_luu_tru'] ?? '') === 'khach_qua_dem'): ?>
            <span class="badge" style="background:rgba(247,169,79,.15);color:var(--amber);font-size:11px;vertical-align:middle;">🌙 Bạn qua chơi</span>
          <?php endif; ?>
        </div>
        <div style="font-size:13px;color:var(--text3);">
          Phòng <?= htmlspecialchars($r['so_phong']) ?> (<?= htmlspecialchars($r['ten_khu']??'') ?>)
        </div>
      </div>
      <div>
        <?php if($r['trang_thai'] === 'cho_khai_bao'): ?>
          <span class="badge" style="background:rgba(247,169,79,.15);color:var(--amber);">⏳ Chờ khai báo</span>
        <?php elseif($r['trang_thai'] === 'da_gui_dvc'): ?>
          <span class="badge" style="background:rgba(124,92,252,.15);color:var(--accent2);">🌐 Đã nộp DVC</span>
        <?php elseif($r['trang_thai'] === 'da_tiep_nhan'): ?>
          <span class="badge" style="background:rgba(34,201,147,.15);color:var(--green);">✅ Đã tiếp nhận</span>
        <?php else: ?>
          <span class="badge" style="background:rgba(156,163,175,.15);color:#9ca3af;">🚪 Kết thúc</span>
        <?php endif; ?>
      </div>
    </div>

    <div style="background:var(--bg3);border-radius:10px;padding:12px;font-size:13px;margin-bottom:16px;line-height:1.7;">
      <div>🪪 <strong>Số CCCD:</strong> <?= htmlspecialchars($r['cccd']) ?></div>
      <div>🎂 <strong>Ngày sinh:</strong> <?= $r['ngay_sinh'] ? date('d/m/Y', strtotime($r['ngay_sinh'])) : 'Chưa có' ?> (<?= $r['gioi_tinh']==='nu'?'Nữ':'Nam' ?>)</div>
      <div>📞 <strong>Điện thoại:</strong> <?= htmlspecialchars($r['sdt'] ?: 'Chưa có') ?></div>
      <div>📍 <strong>Thường trú:</strong> <?= htmlspecialchars($r['thuong_tru'] ?: 'Theo CCCD') ?></div>
      <div>🗓 <strong>Thời gian lưu trú:</strong> Từ <?= date('d/m/Y', strtotime($r['ngay_den'])) ?> <?= $r['ngay_di'] ? 'đến ' . date('d/m/Y', strtotime($r['ngay_di'])) : '(Dài hạn)' ?></div>
      <div>📌 <strong>Lý do:</strong> <?= htmlspecialchars($r['ly_do'] ?? 'Lưu trú') ?></div>
      <?php if(!empty($r['anh_cccd_truoc']) || !empty($r['anh_cccd_sau'])): ?>
      <div style="margin-top:6px;display:flex;gap:10px;flex-wrap:wrap;">
        <?php if(!empty($r['anh_cccd_truoc'])): ?>
        <a href="<?= htmlspecialchars($r['anh_cccd_truoc']) ?>" target="_blank" style="color:var(--accent);font-size:12px;font-weight:600;text-decoration:none;">🪪 Xem ảnh CCCD mặt trước</a>
        <?php endif; ?>
        <?php if(!empty($r['anh_cccd_sau'])): ?>
        <a href="<?= htmlspecialchars($r['anh_cccd_sau']) ?>" target="_blank" style="color:var(--accent2);font-size:12px;font-weight:600;text-decoration:none;">🪪 Xem ảnh CCCD mặt sau</a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if(!empty($r['ma_dvc'])): ?>
      <div>🌐 <strong>Mã hồ sơ DVC:</strong> <code style="color:var(--accent);"><?= htmlspecialchars($r['ma_dvc']) ?></code></div>
      <?php endif; ?>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
      <?php if($r['trang_thai'] === 'cho_khai_bao'): ?>
      <form method="POST" action="index.php?controller=user&action=luuTru" style="margin:0;" onsubmit="return confirm('Rút lại tờ khai báo lưu trú đang chờ xác nhận này?')">
        <?= Csrf::field() ?>
        <input type="hidden" name="_action" value="cancel_luu_tru">
        <input type="hidden" name="id" value="<?= $r['id'] ?>">
        <button type="submit" class="btn btn-outline" style="padding:7px 12px;font-size:12px;color:var(--red);">
          ✕ Rút tờ khai
        </button>
      </form>
      <?php else: ?>
      <span></span>
      <?php endif; ?>
      <a href="index.php?controller=luutru&action=mauCT01&id=<?= $r['id'] ?>" target="_blank" class="btn btn-primary" style="padding:8px 14px;font-size:13px;">
        📄 Xem & Tải Mẫu CT01 (PDF/In)
      </a>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once 'frontend/views/Layouts/footer.php'; ?>

