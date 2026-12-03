<?php
$title = 'Chi tiết biên bản ' . htmlspecialchars($bb['ma_bien_ban']);
require_once 'frontend/views/Layouts/header.php';
$isAdmin = in_array($_SESSION['vai_tro'] ?? '', ['quan_ly', 'chu_tro'], true);
$hinhAnh = $hinhAnh ?? BanGiaoModel::getBienBanImages($bb);
$anhTruocList = array_values(array_filter($hinhAnh['truoc'] ?? [], fn($p) => is_string($p) && file_exists($p)));
$anhSauList   = array_values(array_filter($hinhAnh['sau'] ?? [], fn($p) => is_string($p) && file_exists($p)));
?>

<div class="page-header">
  <div class="page-title">
    <h1>📦 Biên bản <?= $bb['loai'] === 'tra_phong' ? 'bàn giao trả phòng' : 'bàn giao nhận phòng' ?></h1>
    <p>Mã biên bản: <strong style="color:var(--accent);"><?= htmlspecialchars($bb['ma_bien_ban']) ?></strong> · Lập ngày <?= date('d/m/Y', strtotime($bb['ngay_lap'])) ?></p>
  </div>
  <div class="header-actions">
    <a href="index.php?controller=bangiao&action=inBienBan&id=<?=$bb['id']?>" target="_blank" class="btn btn-primary">
      🖨 In biên bản A4
    </a>
    <a href="index.php?controller=bangiao&action=index<?= $isAdmin ? '&tab=ban_giao' : '' ?>" class="btn btn-outline">
      ← Danh sách
    </a>
  </div>
</div>

<?php if (!empty($_GET['msg'])): ?>
<div class="msg-alert msg-success" style="max-width:850px;margin:0 auto 14px auto;">
  <?php
    if ($_GET['msg'] === 'created') echo '✓ Đã tạo biên bản bàn giao thành công.';
    elseif ($_GET['msg'] === 'photos_updated') echo '✓ Đã cập nhật hình ảnh bàn giao trước và sau thành công.';
    else echo '✓ Thao tác thành công.';
  ?>
</div>
<?php endif; ?>

<div class="card" style="max-width:850px;margin:0 auto 20px auto;">
  <div class="card-header">
    <div class="card-title">
      🏠 Phòng <?= htmlspecialchars($bb['so_phong']) ?> - <?= htmlspecialchars($bb['ten_khu'] ?? '') ?>
    </div>
    <span class="pill <?= $bb['loai'] === 'tra_phong' ? 'p-orange' : 'p-green' ?>">
      <?= $bb['loai'] === 'tra_phong' ? '📤 Bàn giao trả phòng' : '📥 Bàn giao nhận phòng' ?>
    </span>
  </div>
  <div class="card-body">

    <!-- THÔNG TIN BÊN GIAO & BÊN NHẬN -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;background:var(--bg3);padding:16px;border-radius:10px;">
      <div>
        <div style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;margin-bottom:6px;">Đại diện quản lý / Cho thuê</div>
        <div style="font-size:14px;font-weight:700;color:var(--text);"><?= htmlspecialchars($bb['nguoi_lap_ten'] ?? 'Quản lý phòng trọ') ?></div>
        <div style="font-size:12px;color:var(--text3);margin-top:2px;">Địa chỉ: <?= htmlspecialchars($bb['dia_chi'] ?? 'Khu trọ') ?></div>
      </div>
      <div>
        <div style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;margin-bottom:6px;">Bên thuê / Nhận bàn giao</div>
        <div style="font-size:14px;font-weight:700;color:var(--text);"><?= htmlspecialchars($bb['ten_nguoi_thue']) ?></div>
        <div style="font-size:12px;color:var(--text2);margin-top:2px;">Điện thoại: <?= htmlspecialchars($bb['sdt']) ?> · CCCD: <?= htmlspecialchars($bb['cccd']) ?></div>
      </div>
    </div>

    <!-- CHỈ SỐ ĐỒNG HỒ -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:20px;">
      <div style="border:1px solid var(--border);border-radius:10px;padding:14px;display:flex;align-items:center;gap:12px;">
        <div style="font-size:28px;">⚡</div>
        <div>
          <div style="font-size:11px;color:var(--text3);font-weight:600;">CHỈ SỐ ĐIỆN BÀN GIAO</div>
          <div style="font-size:20px;font-weight:800;color:var(--text);"><?= number_format($bb['chi_so_dien']) ?> <span style="font-size:13px;font-weight:normal;color:var(--text3);">kWh</span></div>
        </div>
      </div>
      <div style="border:1px solid var(--border);border-radius:10px;padding:14px;display:flex;align-items:center;gap:12px;">
        <div style="font-size:28px;">💧</div>
        <div>
          <div style="font-size:11px;color:var(--text3);font-weight:600;">CHỈ SỐ NƯỚC BÀN GIAO</div>
          <div style="font-size:20px;font-weight:800;color:var(--text);"><?= number_format($bb['chi_so_nuoc']) ?> <span style="font-size:13px;font-weight:normal;color:var(--text3);">m³</span></div>
        </div>
      </div>
    </div>

    <!-- DANH SÁCH THIẾT BỊ BÀN GIAO -->
    <div style="margin-bottom:20px;">
      <div style="font-size:14px;font-weight:700;color:var(--text);margin-bottom:10px;">
        🛋 Danh mục trang thiết bị bàn giao (<?= count($danhSachTaiSan) ?> mục)
      </div>
      <table class="table" style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
          <tr style="background:var(--bg3);border-bottom:1.5px solid var(--border);text-align:left;">
            <th style="padding:10px 12px;width:10%;">STT</th>
            <th style="padding:10px 12px;width:45%;">Tên thiết bị / Tài sản</th>
            <th style="padding:10px 12px;width:15%;">Số lượng</th>
            <th style="padding:10px 12px;width:30%;">Tình trạng hiện tại</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($danhSachTaiSan as $idx => $ts): ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:10px 12px;color:var(--text3);"><?= $idx + 1 ?></td>
            <td style="padding:10px 12px;font-weight:600;color:var(--text);"><?= htmlspecialchars($ts['ten']) ?></td>
            <td style="padding:10px 12px;"><?= $ts['so_luong'] ?></td>
            <td style="padding:10px 12px;color:var(--green);font-weight:500;">✓ <?= htmlspecialchars($ts['tinh_trang']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- HÌNH ẢNH BÀN GIAO TRƯỚC & SAU -->
    <div style="margin-bottom:20px;">
      <div style="font-size:14px;font-weight:700;color:var(--text);margin-bottom:10px;">
        📷 Hình ảnh hiện trạng bàn giao phòng (Trước & Sau)
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
        <!-- Ảnh trước bàn giao -->
        <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;background:var(--bg3);">
          <div style="font-size:12px;font-weight:700;padding:8px 12px;background:rgba(239,68,68,.12);color:var(--red);display:flex;justify-content:space-between;align-items:center;">
            <span>📷 Ảnh trước bàn giao</span>
            <span><?= count($anhTruocList) ?> ảnh</span>
          </div>
          <div style="padding:12px;">
            <?php if (!empty($anhTruocList)): ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;">
              <?php foreach ($anhTruocList as $imgPath): ?>
              <img src="<?= htmlspecialchars($imgPath) ?>"
                   alt="Ảnh trước bàn giao"
                   onclick="zoomImage(this.src)"
                   style="width:100%;height:110px;object-fit:cover;border-radius:8px;border:1px solid var(--border);cursor:pointer;display:block;"/>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="padding:22px 10px;text-align:center;font-size:12px;color:var(--text3);border:1px dashed var(--border);border-radius:8px;">
              Chưa có ảnh trước bàn giao
            </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Ảnh sau bàn giao -->
        <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;background:var(--bg3);">
          <div style="font-size:12px;font-weight:700;padding:8px 12px;background:rgba(34,197,94,.12);color:var(--green);display:flex;justify-content:space-between;align-items:center;">
            <span>📸 Ảnh sau bàn giao</span>
            <span><?= count($anhSauList) ?> ảnh</span>
          </div>
          <div style="padding:12px;">
            <?php if (!empty($anhSauList)): ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;">
              <?php foreach ($anhSauList as $imgPath): ?>
              <img src="<?= htmlspecialchars($imgPath) ?>"
                   alt="Ảnh sau bàn giao"
                   onclick="zoomImage(this.src)"
                   style="width:100%;height:110px;object-fit:cover;border-radius:8px;border:1px solid var(--border);cursor:pointer;display:block;"/>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="padding:22px 10px;text-align:center;font-size:12px;color:var(--text3);border:1px dashed var(--border);border-radius:8px;">
              Chưa có ảnh sau bàn giao
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if ($isAdmin): ?>
      <details style="margin-top:12px;background:var(--bg3);border:1px solid var(--border);border-radius:10px;padding:12px 14px;">
        <summary style="cursor:pointer;font-size:13px;font-weight:700;color:var(--accent);">
          🖼 Bổ sung / Chỉnh sửa hình ảnh trước & sau bàn giao
        </summary>
        <form method="POST" action="index.php?controller=bangiao&action=capNhatAnhBienBan" enctype="multipart/form-data" style="margin-top:12px;">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" value="<?= (int)$bb['id'] ?>"/>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:12px;">
            <div>
              <label class="form-label" style="font-size:12px;color:var(--red);font-weight:700;">Thêm ảnh TRƯỚC bàn giao</label>
              <input type="file" name="anh_truoc[]" class="form-control" accept="image/*" multiple
                     onchange="previewMultiple(this, 'previewEditTruoc')"/>
              <div id="previewEditTruoc" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;"></div>
              <?php if (!empty($anhTruocList)): ?>
              <div style="margin-top:8px;font-size:11px;color:var(--text3);">Chọn ảnh muốn xóa (nếu có):</div>
              <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;">
                <?php foreach ($anhTruocList as $imgPath): ?>
                <label style="display:flex;flex-direction:column;align-items:center;gap:4px;cursor:pointer;font-size:10px;color:var(--red);">
                  <img src="<?= htmlspecialchars($imgPath) ?>" style="width:62px;height:50px;object-fit:cover;border-radius:6px;border:1px solid var(--border);"/>
                  <span><input type="checkbox" name="remove_anh_truoc[]" value="<?= htmlspecialchars($imgPath) ?>"/> Xóa</span>
                </label>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>

            <div>
              <label class="form-label" style="font-size:12px;color:var(--green);font-weight:700;">Thêm ảnh SAU bàn giao</label>
              <input type="file" name="anh_sau[]" class="form-control" accept="image/*" multiple
                     onchange="previewMultiple(this, 'previewEditSau')"/>
              <div id="previewEditSau" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;"></div>
              <?php if (!empty($anhSauList)): ?>
              <div style="margin-top:8px;font-size:11px;color:var(--text3);">Chọn ảnh muốn xóa (nếu có):</div>
              <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;">
                <?php foreach ($anhSauList as $imgPath): ?>
                <label style="display:flex;flex-direction:column;align-items:center;gap:4px;cursor:pointer;font-size:10px;color:var(--red);">
                  <img src="<?= htmlspecialchars($imgPath) ?>" style="width:62px;height:50px;object-fit:cover;border-radius:6px;border:1px solid var(--border);"/>
                  <span><input type="checkbox" name="remove_anh_sau[]" value="<?= htmlspecialchars($imgPath) ?>"/> Xóa</span>
                </label>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>
          </div>

          <div style="display:flex;justify-content:flex-end;">
            <button type="submit" class="btn btn-primary" style="font-size:12px;padding:7px 16px;">
              💾 Lưu cập nhật hình ảnh
            </button>
          </div>
        </form>
      </details>
      <?php endif; ?>
    </div>

    <!-- GHI CHÚ -->
    <?php if (!empty($bb['ghi_chu'])): ?>
    <div style="background:rgba(79,142,247,.08);border:1px solid rgba(79,142,247,.2);border-radius:10px;padding:12px 16px;margin-bottom:20px;">
      <div style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;margin-bottom:4px;">Ghi chú bàn giao</div>
      <div style="font-size:13px;color:var(--text2);"><?= nl2br(htmlspecialchars($bb['ghi_chu'])) ?></div>
    </div>
    <?php endif; ?>

  </div>
</div>

<?php require_once 'frontend/views/BanGiao/_image_lightbox.php'; ?>
<?php require_once 'frontend/views/Layouts/footer.php'; ?>
