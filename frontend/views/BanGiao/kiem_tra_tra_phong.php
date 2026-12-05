<?php
$title = 'Kiểm tra & Quyết toán trả phòng #' . $yc['id'];
require_once 'frontend/views/Layouts/header.php';

$tienCocGoc = (float)($yc['tien_coc_goc'] > 0 ? $yc['tien_coc_goc'] : $yc['tien_coc']);
$giaDien = (float)($yc['don_gia_dien'] > 0 ? $yc['don_gia_dien'] : $donGia['gia_dien']);
$giaNuoc = (float)($yc['don_gia_nuoc'] > 0 ? $yc['don_gia_nuoc'] : $donGia['gia_nuoc']);
$traPhongImages = $traPhongImages ?? BanGiaoModel::getTraPhongImages($yc);
$anhTruocList = array_values(array_filter($traPhongImages['truoc'] ?? [], fn($p) => is_string($p) && file_exists($p)));
$anhSauList   = array_values(array_filter($traPhongImages['sau'] ?? [], fn($p) => is_string($p) && file_exists($p)));
$npTruoc = array_values(array_filter($nhanPhongImages['truoc'] ?? [], fn($p) => is_string($p) && file_exists($p)));
$npSau   = array_values(array_filter($nhanPhongImages['sau'] ?? [], fn($p) => is_string($p) && file_exists($p)));
?>

<div class="page-header">
  <div class="page-title">
    <h1>🔍 Kiểm tra & Quyết toán trả phòng</h1>
    <p>Phòng <strong><?= htmlspecialchars($yc['so_phong']) ?></strong> · Khách thuê: <strong><?= htmlspecialchars($yc['ten_nguoi_thue']) ?></strong> (HĐ #<?= $yc['hop_dong_id'] ?>)</p>
  </div>
  <a href="index.php?controller=bangiao&action=index" class="btn btn-outline">
    ← Quay lại danh sách
  </a>
</div>

<?php if (($_GET['msg'] ?? '') === 'confirmed'): ?>
<div class="msg-alert msg-success" style="margin-bottom:14px;font-weight:700;">
  ✅ Đã xác nhận hóa đơn quyết toán.
  <?php if (!empty($_SESSION['qt_mail'])): $qtMail = $_SESSION['qt_mail']; unset($_SESSION['qt_mail']); ?>
  <div style="font-weight:400;margin-top:4px;"><?= $qtMail['ok'] ? '📧' : '⚠️' ?> <?= htmlspecialchars($qtMail['msg']) ?></div>
  <?php endif; ?>
  <div style="font-weight:400;margin-top:4px;">🔔 Đã gửi thông báo cho người thuê. Đang chờ họ bấm xác nhận đã nhận tiền để hoàn tất.</div>
</div>
<?php elseif (!empty($_GET['msg'])): ?>
<div class="msg-alert msg-success" style="margin-bottom:14px;">
  ✓ Đã lưu kết quả kiểm tra thành công.
</div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 360px;gap:20px;align-items:start;">

  <!-- FORM TÍNH TOÁN QUYẾT TOÁN -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">📝 Bảng kiểm tra chỉ số & Khấu trừ chi phí</div>
      <span class="pill <?= $yc['trang_thai'] === 'da_thanh_ly' ? 'p-green' : 'p-amber' ?>">
        <?= $yc['trang_thai'] === 'da_thanh_ly' ? 'Đã thanh lý'
            : ($yc['trang_thai'] === 'cho_nhan_tien' ? '✅ Đã xác nhận hóa đơn · chờ khách nhận tiền' : 'Đang xử lý quyết toán') ?>
      </span>
    </div>
    <div class="card-body">
      <form method="POST" action="index.php?controller=bangiao&action=kiemTraTraPhong&id=<?=$yc['id']?>" enctype="multipart/form-data" id="formQuyetToan">
        <?= Csrf::field() ?>
        <input type="hidden" name="action_type" id="inputActionType" value="luu_nhap"/>

        <?php if (!$duHoanCoc): ?>
        <div style="background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.4);border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:13px;line-height:1.6;">
          ⚠️ <b style="color:var(--red);">KHÔNG HOÀN CỌC</b> — khách khai báo trả phòng ngày <?= date('d/m/Y', strtotime($yc['ngay_yeu_cau'])) ?>,
          ngoài khung ngày <?= htmlspecialchars($quyTac['khung']) ?> (1–5 tháng cuối hợp đồng). Số tiền hoàn lại luôn là <b>0đ</b>.
        </div>
        <?php else: ?>
        <div style="background:rgba(34,201,147,.07);border:1px solid rgba(34,201,147,.3);border-radius:10px;padding:10px 14px;margin-bottom:16px;font-size:12.5px;">
          ✅ Khách khai báo đúng khung ngày <?= htmlspecialchars($quyTac['khung']) ?> — được hoàn cọc sau khi trừ các khoản phát sinh.
        </div>
        <?php endif; ?>

        <?php if ($daKhoa): ?>
        <div style="background:rgba(79,142,247,.08);border:1px solid rgba(79,142,247,.3);border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:13px;line-height:1.6;">
          🔒 <?= $yc['trang_thai'] === 'da_thanh_ly' ? 'Yêu cầu đã thanh lý, không thể sửa quyết toán.' : 'Hóa đơn đã được xác nhận và gửi cho người thuê, không thể sửa. Đang chờ người thuê xác nhận đã nhận tiền.' ?>
        </div>
        <?php endif; ?>

        <fieldset <?= $daKhoa ? 'disabled' : '' ?> style="border:0;padding:0;margin:0;min-width:0;">

        <!-- 1. TIỀN ĐIỆN PHÁT SINH -->
        <div style="background:var(--bg3);border-radius:10px;padding:16px;margin-bottom:16px;border:1px solid var(--border);">
          <div style="font-size:13px;font-weight:700;color:var(--text);margin-bottom:10px;display:flex;align-items:center;gap:6px;justify-content:space-between;">
            <span>⚡ Quyết toán tiền điện</span>
            <label class="btn btn-outline" style="font-size:12px;padding:5px 10px;cursor:pointer;margin:0;">
              🤖 AI đọc số điện
              <input type="file" accept="image/*" capture="environment" style="display:none;" onchange="quetChiSoQuyetToan(this,'dien')"/>
            </label>
          </div>
          <div id="scanStatusDien" style="display:none;font-size:12px;margin-bottom:10px;"></div>
          <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chỉ số đầu (kWh)</label>
              <input type="number" name="chi_so_dien_dau" id="dienDau" class="form-control"
                     value="<?= (int)$yc['chi_so_dien_dau'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chỉ số cuối (kWh)</label>
              <input type="number" name="chi_so_dien_cuoi" id="dienCuoi" class="form-control"
                     value="<?= (int)$yc['chi_so_dien_cuoi'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Đơn giá điện (đ/kWh)</label>
              <input type="number" name="don_gia_dien" id="giaDien" class="form-control"
                     value="<?= $giaDien ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;font-size:13px;font-weight:600;color:var(--text2);">
            <span>Tiêu thụ: <strong id="lblSoDien">0</strong> kWh</span>
            <span>Thành tiền điện: <strong id="lblTienDien" style="color:var(--red);">0đ</strong></span>
          </div>
        </div>

        <!-- 2. TIỀN NƯỚC PHÁT SINH -->
        <div style="background:var(--bg3);border-radius:10px;padding:16px;margin-bottom:16px;border:1px solid var(--border);">
          <div style="font-size:13px;font-weight:700;color:var(--text);margin-bottom:10px;display:flex;align-items:center;gap:6px;justify-content:space-between;">
            <span>💧 Quyết toán tiền nước</span>
            <label class="btn btn-outline" style="font-size:12px;padding:5px 10px;cursor:pointer;margin:0;">
              🤖 AI đọc số nước
              <input type="file" accept="image/*" capture="environment" style="display:none;" onchange="quetChiSoQuyetToan(this,'nuoc')"/>
            </label>
          </div>
          <div id="scanStatusNuoc" style="display:none;font-size:12px;margin-bottom:10px;"></div>
          <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chỉ số đầu (m³)</label>
              <input type="number" name="chi_so_nuoc_dau" id="nuocDau" class="form-control"
                     value="<?= (int)$yc['chi_so_nuoc_dau'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chỉ số cuối (m³)</label>
              <input type="number" name="chi_so_nuoc_cuoi" id="nuocCuoi" class="form-control"
                     value="<?= (int)$yc['chi_so_nuoc_cuoi'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Đơn giá nước (đ/m³)</label>
              <input type="number" name="don_gia_nuoc" id="giaNuoc" class="form-control"
                     value="<?= $giaNuoc ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;font-size:13px;font-weight:600;color:var(--text2);">
            <span>Tiêu thụ: <strong id="lblSoNuoc">0</strong> m³</span>
            <span>Thành tiền nước: <strong id="lblTienNuoc" style="color:var(--red);">0đ</strong></span>
          </div>
        </div>

        <!-- 3. HƯ HỎNG & KHẤU TRỪ VẬT CHẤT -->
        <div style="background:var(--bg3);border-radius:10px;padding:16px;margin-bottom:16px;border:1px solid var(--border);">
          <div style="font-size:13px;font-weight:700;color:var(--text);margin-bottom:10px;">
            🛠 Khấu trừ hư hỏng thiết bị & Phí vệ sinh
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:10px;">
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chi phí hư hỏng / mất đồ (đ)</label>
              <input type="number" name="chi_phi_hu_hong" id="chiPhiHuHong" class="form-control"
                     value="<?= (float)$yc['chi_phi_hu_hong'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chi tiết đồ hư hỏng (nếu có)</label>
              <input type="text" name="chi_tiet_hu_hong" class="form-control"
                     value="<?= htmlspecialchars($yc['chi_tiet_hu_hong'] ?? '') ?>"
                     placeholder="vd: Vỡ kính cửa sổ, mất remote điều hòa..."/>
            </div>
          </div>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Phí vệ sinh phòng (đ)</label>
              <input type="number" name="phi_ve_sinh" id="phiVeSinh" class="form-control"
                     value="<?= (float)$yc['phi_ve_sinh'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
            <div class="form-group">
              <label class="form-label" style="font-size:11px;">Chi phí khác (nợ cũ / phạt...) (đ)</label>
              <input type="number" name="chi_phi_khac" id="chiPhiKhac" class="form-control"
                     value="<?= (float)$yc['chi_phi_khac'] ?>" min="0" oninput="tinhQuyetToan()"/>
            </div>
          </div>
        </div>

        <!-- 4. HÌNH ẢNH BÀN GIAO PHÒNG TRƯỚC & SAU -->
        <div style="background:var(--bg3);border-radius:10px;padding:16px;margin-bottom:16px;border:1px solid var(--border);">
          <div style="font-size:13px;font-weight:700;color:var(--text);margin-bottom:10px;">
            📷 Hình ảnh bàn giao phòng trước & sau khi trả phòng
          </div>

          <?php if (!empty($npTruoc) || !empty($npSau)): ?>
          <div style="background:rgba(79,142,247,.06);border:1px solid rgba(79,142,247,.2);border-radius:8px;padding:10px 12px;margin-bottom:12px;">
            <div style="font-size:11px;font-weight:700;color:var(--accent);margin-bottom:8px;">
              📥 Đối chiếu ảnh lúc nhận phòng (<?= htmlspecialchars($bbNhanPhong['ma_bien_ban'] ?? '') ?>)
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;">
              <?php foreach ($npTruoc as $imgPath): ?>
              <div style="text-align:center;">
                <img src="<?= htmlspecialchars($imgPath) ?>" onclick="zoomImage(this.src)"
                     style="width:82px;height:62px;object-fit:cover;border-radius:6px;border:1px solid var(--border);cursor:pointer;display:block;"/>
                <span style="font-size:10px;color:var(--text3);">Trước nhận</span>
              </div>
              <?php endforeach; ?>
              <?php foreach ($npSau as $imgPath): ?>
              <div style="text-align:center;">
                <img src="<?= htmlspecialchars($imgPath) ?>" onclick="zoomImage(this.src)"
                     style="width:82px;height:62px;object-fit:cover;border-radius:6px;border:1px solid var(--border);cursor:pointer;display:block;"/>
                <span style="font-size:10px;color:var(--text3);">Sau nhận</span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>

          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div style="border:1px solid var(--border);border-radius:8px;padding:12px;background:var(--bg2);">
              <label class="form-label" style="font-size:12px;color:var(--red);font-weight:700;">
                📷 Ảnh TRƯỚC bàn giao (lúc kiểm tra trả phòng)
              </label>
              <input type="file" name="anh_truoc[]" class="form-control" accept="image/*" multiple
                     onchange="previewMultiple(this, 'previewTpTruoc')"/>
              <div id="previewTpTruoc" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;"></div>
              <?php if (!empty($anhTruocList)): ?>
              <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;">
                <?php foreach ($anhTruocList as $imgPath): ?>
                <label style="display:flex;flex-direction:column;align-items:center;gap:4px;font-size:10px;color:var(--red);cursor:pointer;">
                  <img src="<?= htmlspecialchars($imgPath) ?>" alt="Ảnh trước" onclick="event.preventDefault();zoomImage(this.src)"
                       style="width:74px;height:58px;object-fit:cover;border-radius:6px;border:1px solid var(--border);cursor:pointer;"/>
                  <span><input type="checkbox" name="remove_anh_truoc[]" value="<?= htmlspecialchars($imgPath) ?>"/> Xóa</span>
                </label>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>

            <div style="border:1px solid var(--border);border-radius:8px;padding:12px;background:var(--bg2);">
              <label class="form-label" style="font-size:12px;color:var(--green);font-weight:700;">
                📸 Ảnh SAU bàn giao (sau dọn dẹp / hoàn tất)
              </label>
              <input type="file" name="anh_sau[]" class="form-control" accept="image/*" multiple
                     onchange="previewMultiple(this, 'previewTpSau')"/>
              <div id="previewTpSau" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;"></div>
              <?php if (!empty($anhSauList)): ?>
              <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;">
                <?php foreach ($anhSauList as $imgPath): ?>
                <label style="display:flex;flex-direction:column;align-items:center;gap:4px;font-size:10px;color:var(--red);cursor:pointer;">
                  <img src="<?= htmlspecialchars($imgPath) ?>" alt="Ảnh sau" onclick="event.preventDefault();zoomImage(this.src)"
                       style="width:74px;height:58px;object-fit:cover;border-radius:6px;border:1px solid var(--border);cursor:pointer;"/>
                  <span><input type="checkbox" name="remove_anh_sau[]" value="<?= htmlspecialchars($imgPath) ?>"/> Xóa</span>
                </label>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:20px;">
          <label class="form-label">Ghi chú phản hồi của quản lý</label>
          <textarea class="form-control" name="ghi_chu_ql" rows="2"
                    placeholder="Ghi chú xác nhận về tình trạng phòng và hoàn cọc..."><?= htmlspecialchars($yc['ghi_chu_ql'] ?? '') ?></textarea>
        </div>

        </fieldset>

        <!-- NÚT HÀNH ĐỘNG -->
        <?php if (!$daKhoa): ?>
        <div style="display:flex;justify-content:flex-end;gap:12px;border-top:1px solid var(--border);padding-top:16px;">
          <button type="button" class="btn btn-outline" onclick="submitQuyetToan('luu_nhap')">
            💾 Lưu bản nháp
          </button>
          <button type="button" class="btn btn-primary" onclick="submitQuyetToan('xac_nhan')" style="font-weight:700;">
            ✅ Xác nhận hóa đơn & gửi cho người thuê
          </button>
        </div>
        <?php endif; ?>
      </form>

      <?php if ($yc['trang_thai'] === 'cho_nhan_tien'): ?>
      <div style="display:flex;justify-content:flex-end;gap:12px;flex-wrap:wrap;border-top:1px solid var(--border);padding-top:16px;margin-top:8px;">
        <a href="index.php?controller=bangiao&action=inBienBanTraPhong&id=<?= (int)$yc['id'] ?>" target="_blank" class="btn btn-outline">🖨 In phiếu quyết toán</a>
        <form method="POST" action="index.php?controller=bangiao&action=hoanTatThayNguoiThue" style="margin:0;"
              onsubmit="return confirm('Hoàn tất thay người thuê? Chỉ dùng khi khách đã nhận tiền mà chưa bấm xác nhận. Hợp đồng sẽ kết thúc và phòng chuyển về TRỐNG.')">
          <?= Csrf::field() ?>
          <input type="hidden" name="id" value="<?= (int)$yc['id'] ?>"/>
          <button type="submit" class="btn btn-outline" style="color:var(--amber);">⚡ Hoàn tất thay người thuê</button>
        </form>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- CỘT TỔNG KẾT QUYẾT TOÁN CỌC -->
  <div style="display:flex;flex-direction:column;gap:16px;">
    <div class="card" style="border:1.5px solid var(--accent);background:var(--bg2);">
      <div class="card-header" style="background:rgba(79,142,247,.08);">
        <div class="card-title" style="color:var(--accent);">💰 BẢNG TỔNG KẾT QUYẾT TOÁN</div>
      </div>
      <div class="card-body">
        <div style="display:flex;justify-content:space-between;margin-bottom:10px;font-size:14px;">
          <span>Tiền cọc giữ phòng:</span>
          <strong id="lblTienCoc"><?= number_format($tienCocGoc) ?>đ</strong>
          <input type="hidden" name="tien_coc_goc" id="inputTienCoc" value="<?= $tienCocGoc ?>"/>
        </div>

        <div style="border-top:1px dashed var(--border);padding-top:10px;margin-bottom:10px;">
          <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;color:var(--red);">
            <span>- Tiền điện:</span>
            <span id="summaryTienDien">0đ</span>
          </div>
          <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;color:var(--red);">
            <span>- Tiền nước:</span>
            <span id="summaryTienNuoc">0đ</span>
          </div>
          <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;color:var(--red);">
            <span>- Hư hỏng thiết bị:</span>
            <span id="summaryHuHong">0đ</span>
          </div>
          <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;color:var(--red);">
            <span>- Phí dọn vệ sinh:</span>
            <span id="summaryVeSinh">0đ</span>
          </div>
          <div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;color:var(--red);">
            <span>- Chi phí khác:</span>
            <span id="summaryChiPhiKhac">0đ</span>
          </div>
        </div>

        <div style="border-top:2px solid var(--border);padding-top:12px;display:flex;flex-direction:column;gap:4px;">
          <div style="font-size:12px;color:var(--text3);font-weight:700;text-transform:uppercase;">
            Số tiền thực tế hoàn trả khách:
          </div>
          <div id="lblTienHoanLai" style="font-size:24px;font-weight:800;color:var(--green);">
            0đ
          </div>
        </div>
      </div>
    </div>

    <!-- THÔNG TIN NGÂN HÀNG HOÀN TIỀN -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">🏦 Thông tin nhận hoàn cọc của khách</div>
      </div>
      <div class="card-body" style="font-size:13px;line-height:1.6;">
        <div>Ngân hàng: <strong><?= htmlspecialchars($yc['ngan_hang'] ?: 'Chưa nhập') ?></strong></div>
        <div>Số tài khoản: <strong style="color:var(--accent);"><?= htmlspecialchars($yc['so_tai_khoan'] ?: 'Chưa nhập') ?></strong></div>
        <div>Chủ tài khoản: <strong><?= htmlspecialchars($yc['ten_chu_tk'] ?: $yc['ten_nguoi_thue']) ?></strong></div>
        <div style="margin-top:6px;font-size:11px;color:var(--text3);">
          Lý do xin trả phòng: <em>"<?= htmlspecialchars($yc['ly_do']) ?>"</em>
        </div>
      </div>
    </div>
  </div>

</div>

<script>
const DU_HOAN_COC = <?= $duHoanCoc ? 'true' : 'false' ?>;
function tinhQuyetToan() {
  const cocGoc = parseFloat(document.getElementById('inputTienCoc').value) || 0;

  const dienDau = parseFloat(document.getElementById('dienDau').value) || 0;
  const dienCuoi = parseFloat(document.getElementById('dienCuoi').value) || 0;
  const giaDien = parseFloat(document.getElementById('giaDien').value) || 0;
  const soDien = Math.max(0, dienCuoi - dienDau);
  const tienDien = soDien * giaDien;

  const nuocDau = parseFloat(document.getElementById('nuocDau').value) || 0;
  const nuocCuoi = parseFloat(document.getElementById('nuocCuoi').value) || 0;
  const giaNuoc = parseFloat(document.getElementById('giaNuoc').value) || 0;
  const soNuoc = Math.max(0, nuocCuoi - nuocDau);
  const tienNuoc = soNuoc * giaNuoc;

  const huHong = parseFloat(document.getElementById('chiPhiHuHong').value) || 0;
  const veSinh = parseFloat(document.getElementById('phiVeSinh').value) || 0;
  const chiPhiKhac = parseFloat(document.getElementById('chiPhiKhac').value) || 0;

  const tongKhauTru = tienDien + tienNuoc + huHong + veSinh + chiPhiKhac;
  const tienHoanLai = DU_HOAN_COC ? Math.max(0, cocGoc - tongKhauTru) : 0;   // khai báo sai khung ngày 1–5 tháng cuối: mất cọc

  // Hiển thị
  document.getElementById('lblSoDien').textContent = soDien.toLocaleString();
  document.getElementById('lblTienDien').textContent = tienDien.toLocaleString() + 'đ';
  document.getElementById('lblSoNuoc').textContent = soNuoc.toLocaleString();
  document.getElementById('lblTienNuoc').textContent = tienNuoc.toLocaleString() + 'đ';

  document.getElementById('summaryTienDien').textContent = '-' + tienDien.toLocaleString() + 'đ';
  document.getElementById('summaryTienNuoc').textContent = '-' + tienNuoc.toLocaleString() + 'đ';
  document.getElementById('summaryHuHong').textContent = '-' + huHong.toLocaleString() + 'đ';
  document.getElementById('summaryVeSinh').textContent = '-' + veSinh.toLocaleString() + 'đ';
  document.getElementById('summaryChiPhiKhac').textContent = '-' + chiPhiKhac.toLocaleString() + 'đ';

  document.getElementById('lblTienHoanLai').textContent = tienHoanLai.toLocaleString() + 'đ';
}

// AI đọc số công tơ từ ảnh và điền vào ô "Chỉ số cuối" (chỉ đọc, KHÔNG tự tạo hóa đơn)
async function quetChiSoQuyetToan(input, loai) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  const isDien = loai === 'dien';
  const status = document.getElementById(isDien ? 'scanStatusDien' : 'scanStatusNuoc');
  const dauEl  = document.getElementById(isDien ? 'dienDau' : 'nuocDau');
  const cuoiEl = document.getElementById(isDien ? 'dienCuoi' : 'nuocCuoi');
  const unit   = isDien ? 'kWh' : 'm³';

  status.style.display = 'block';
  status.innerHTML = '<span style="color:var(--accent);">🤖 AI đang đọc số trên ảnh công tơ...</span>';

  const fd = new FormData();
  fd.append('meter_image', file);
  fd.append('type', loai);
  fd.append('phong_id', '<?= (int)($yc['phong_id'] ?? 0) ?>');
  fd.append('chi_so_' + loai + '_cu', dauEl.value || '0');
  fd.append('auto_create_invoice', '0');

  try {
    const res = await fetch('index.php?controller=ai&action=quetChiSoDongHo', { method: 'POST', body: fd });
    const data = await res.json();
    input.value = '';
    if (!data.ok) {
      status.innerHTML = '<span style="color:var(--red);">❌ ' + (data.message || 'Lỗi quét') + '</span>';
      return;
    }
    const so = (data.chi_so_moi !== undefined && data.chi_so_moi !== null) ? data.chi_so_moi : data.reading;
    if (data.doc_duoc === false || so === null || so === undefined || !(so > 0)) {
      status.innerHTML = '<span style="color:var(--amber);font-weight:700;">⚠️ ' + (data.ghi_chu || 'AI chưa đọc được số trên ảnh.') + ' Hãy nhập tay.</span>';
      cuoiEl.focus();
      return;
    }
    cuoiEl.value = so;
    // Chỉ số đầu đang để 0 thì lấy số đã nhớ của phòng (nếu có)
    if ((parseFloat(dauEl.value) || 0) === 0 && data.chi_so_cu > 0) dauEl.value = data.chi_so_cu;
    tinhQuyetToan();
    if (data.can_kiem_tra) {
      status.innerHTML = '<span style="color:var(--amber);font-weight:700;">⚠️ AI đọc được ' + so + ' ' + unit + ' nhưng CHƯA CHẮC CHẮN. Hãy nhìn ảnh, đối chiếu từng chữ số và sửa nếu sai.</span>'
        + (data.ghi_chu ? '<div style="font-size:11px;margin-top:3px;">' + data.ghi_chu + '</div>' : '');
    } else {
      const pct = data.do_tin_cay ? Math.round(data.do_tin_cay * 100) : 0;
      status.innerHTML = '<span style="color:var(--green);font-weight:700;">✅ AI đọc số cuối: ' + so + ' ' + unit + ' (độ tin cậy ' + pct + '%). Vẫn nên liếc lại ảnh trước khi xác nhận.</span>';
    }
  } catch (e) {
    status.innerHTML = '<span style="color:var(--amber);">⚠️ Không gọi được AI. Vui lòng nhập số tay.</span>';
  }
}

function submitQuyetToan(type) {
  document.getElementById('inputActionType').value = type;
  if (type === 'xac_nhan') {
    if (!confirm('XÁC NHẬN HÓA ĐƠN QUYẾT TOÁN:\nHóa đơn sẽ được gửi qua email và thông báo cho người thuê.\nHợp đồng chỉ kết thúc và phòng chỉ về TRỐNG sau khi người thuê bấm xác nhận đã nhận tiền.\nBạn có chắc chắn?')) {
      return;
    }
  }
  // Cho người dùng thấy ngay là đang xử lý (tạo phiếu PDF + gửi email mất vài giây), tránh bấm lại nhiều lần
  document.querySelectorAll('#formQuyetToan button').forEach(b => { b.disabled = true; b.style.opacity = '.6'; b.style.cursor = 'wait'; });
  const ov = document.createElement('div');
  ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(10,12,20,.72);display:flex;align-items:center;justify-content:center;';
  ov.innerHTML = '<div style="background:var(--bg2,#1b1e2b);border:1px solid var(--border,#333);border-radius:14px;padding:26px 34px;text-align:center;color:var(--text,#fff);max-width:360px;">'
    + '<div style="font-size:34px;margin-bottom:8px;">⏳</div>'
    + '<div style="font-weight:700;font-size:15px;margin-bottom:6px;">' + (type === 'xac_nhan' ? 'Đang xác nhận hóa đơn & gửi email cho người thuê...' : 'Đang lưu bản nháp...') + '</div>'
    + '<div style="font-size:12px;color:var(--text3,#9aa);">Vui lòng đợi vài giây, đừng đóng hoặc tải lại trang.</div></div>';
  document.body.appendChild(ov);
  setTimeout(() => document.getElementById('formQuyetToan').submit(), 50);   // để trình duyệt kịp vẽ hiệu ứng trước khi gửi
}

document.addEventListener('DOMContentLoaded', () => {
  tinhQuyetToan();
});
</script>

<?php require_once 'frontend/views/BanGiao/_image_lightbox.php'; ?>
<?php require_once 'frontend/views/Layouts/footer.php'; ?>
