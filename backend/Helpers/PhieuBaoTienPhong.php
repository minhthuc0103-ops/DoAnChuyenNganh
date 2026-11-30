<?php
require_once __DIR__ . '/../config/payment.php';

/**
 * "PHIẾU BÁO TIỀN PHÒNG" dạng PDF cho một hóa đơn (bố cục theo mẫu phiếu báo tiền phòng giấy của nhà trọ).
 *  - duLieu(): gom số liệu từ hóa đơn + hợp đồng của kỳ đó + khu trọ + đơn giá
 *  - html():   dựng phiếu (bảng HTML đơn giản, dompdf hỗ trợ tốt)
 *  - pdf():    xuất PDF bằng thư viện dompdf (backend/Libs/dompdf), trả [nội dung, tên file]
 * Dùng cho file đính kèm email hóa đơn / biên nhận (không có nút tải riêng trên giao diện).
 */
class PhieuBaoTienPhong
{
    private const LIB = __DIR__ . '/../Libs/dompdf/autoload.inc.php';

    private const PHUONG_THUC = [
        'tien_mat' => 'Tiền mặt', 'chuyen_khoan' => 'Chuyển khoản', 'momo' => 'MoMo',
        'vnpay' => 'VNPay', 'zalopay' => 'ZaloPay', 'khac' => 'Khác',
    ];

    /** Đã có thư viện tạo PDF chưa (máy chưa có thì các nút PDF / đính kèm email tự bỏ qua, không lỗi). */
    public static function sanSang(): bool
    {
        return is_file(self::LIB);
    }

    public static function duLieu(int $hoaDonId): array|false
    {
        $db = Database::getInstance();
        $s = $db->prepare(
            "SELECT hd.*, p.so_phong, p.khu_id, k.ten_khu, k.dia_chi AS dia_chi_khu, k.quan_ly_id
             FROM hoa_don hd
             JOIN phong p ON p.id = hd.phong_id
             LEFT JOIN khu_tro k ON k.id = p.khu_id
             WHERE hd.id = ?"
        );
        $s->execute([$hoaDonId]);
        $hd = $s->fetch();
        if (!$hd) return false;

        // Hợp đồng của kỳ hóa đơn: cùng phòng, kỳ nằm trong thời hạn hợp đồng (ưu tiên hợp đồng còn hiệu lực)
        $ky = (int)$hd['nam'] * 12 + (int)$hd['thang'];
        $s = $db->prepare(
            "SELECT h.*, nt.ho_ten
             FROM hop_dong h JOIN nguoi_thue nt ON nt.id = h.nguoi_thue_id
             WHERE h.phong_id = ?
               AND ? BETWEEN YEAR(h.ngay_bat_dau) * 12 + MONTH(h.ngay_bat_dau)
                         AND YEAR(h.ngay_ket_thuc) * 12 + MONTH(h.ngay_ket_thuc)
             ORDER BY h.trang_thai = 'hieu_luc' DESC, h.id DESC LIMIT 1"
        );
        $s->execute([(int)$hd['phong_id'], $ky]);
        $hopDong = $s->fetch() ?: null;

        $soNguoi = 0;
        if ($hopDong) {
            $s = $db->prepare("SELECT COUNT(*) FROM nguoi_thue_phong WHERE hop_dong_id = ?");
            $s->execute([(int)$hopDong['id']]);
            $soNguoi = max(1, (int)$s->fetchColumn());
        }

        // Chủ trọ: quản lý của khu, không có thì quản lý đầu tiên
        $s = $db->prepare(
            "SELECT ho_ten, sdt FROM account
             WHERE vai_tro IN ('quan_ly','chu_tro')
             ORDER BY id = ? DESC, id ASC LIMIT 1"
        );
        $s->execute([(int)($hd['quan_ly_id'] ?? 0)]);
        $chuTro = $s->fetch() ?: ['ho_ten' => '', 'sdt' => ''];

        $donGia = (new DonGiaModel())->getCurrent();
        $han = HanThanhToan::cua((int)$hd['thang'], (int)$hd['nam'], (string)$hd['created_at']);

        return [
            'hd'       => $hd,
            'hop_dong' => $hopDong,
            'so_nguoi' => $soNguoi,
            'chu_tro'  => $chuTro,
            'don_gia'  => $donGia,
            'tu_ngay'  => $han->modify('first day of this month'),
            'han'      => $han,
            'noi_dung_ck' => 'TT phong ' . $hd['so_phong'] . ' T' . $hd['thang'] . '/' . $hd['nam'],   // giống mã QR
        ];
    }

    public static function tenFile(array $d): string
    {
        $phong = preg_replace('/[^A-Za-z0-9]+/', '', (string)$d['hd']['so_phong']) ?: 'Phong';
        return 'PhieuBaoTienPhong_' . $phong . '_T' . sprintf('%02d', (int)$d['hd']['thang']) . '-' . (int)$d['hd']['nam'] . '.pdf';
    }

    public static function html(array $d): string
    {
        $e   = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $t   = fn($x) => number_format((float)$x, 0, ',', '.');
        $so  = fn($x) => rtrim(rtrim(number_format((float)$x, 1, ',', '.'), '0'), ',');
        $ngay = fn($x) => $x ? date('d/m/Y', strtotime((string)$x)) : '';
        $hd  = $d['hd'];
        $hdg = $d['hop_dong'];
        $dg  = $d['don_gia'];

        // Dòng chi tiết: [nội dung, CSM, CSC, SL, đơn giá, thành tiền]
        $slDien = max(0, (float)$hd['chi_so_dien_moi'] - (float)$hd['chi_so_dien_cu']);
        $slNuoc = max(0, (float)$hd['chi_so_nuoc_moi'] - (float)$hd['chi_so_nuoc_cu']);
        $giaDien = $slDien > 0 ? (float)$hd['tien_dien'] / $slDien : (float)($dg['gia_dien'] ?? 0);
        $giaNuoc = $slNuoc > 0 ? (float)$hd['tien_nuoc'] / $slNuoc : (float)($dg['gia_nuoc'] ?? 0);
        $soXe   = (int)($hd['so_xe'] ?? 0);
        $phiXe  = (float)($hd['phi_xe'] ?? 0);
        $dong = [
            ['Tiền phòng', '', '', '', $t($hd['tien_phong']), $t($hd['tien_phong'])],
            ['Điện', $so($hd['chi_so_dien_moi']), $so($hd['chi_so_dien_cu']), $so($slDien), $t($giaDien), $t($hd['tien_dien'])],
            ['Nước', $so($hd['chi_so_nuoc_moi']), $so($hd['chi_so_nuoc_cu']), $so($slNuoc), $t($giaNuoc), $t($hd['tien_nuoc'])],
            ['Gửi xe', '', '', (string)$soXe, $soXe > 0 ? $t($phiXe / $soXe) : '0', $t($phiXe)],
            ['DV (Rác, WiFi)', '', '', '', $t($hd['phi_dich_vu'] ?? 0), $t($hd['phi_dich_vu'] ?? 0)],
        ];
        $hangChiTiet = '';
        foreach ($dong as $r) {
            $hangChiTiet .= '<tr><td class="nd">' . $e($r[0]) . '</td><td class="so">' . $e($r[1]) . '</td><td class="so">' . $e($r[2])
                          . '</td><td class="so">' . $e($r[3]) . '</td><td class="so">' . $e($r[4]) . '</td><td class="so">' . $e($r[5]) . '</td></tr>';
        }

        $daTT = ($hd['trang_thai'] ?? '') === 'da_tt';
        $pt   = self::PHUONG_THUC[$hd['phuong_thuc_tt'] ?? ''] ?? '';
        $ttHopDong = $hdg ? (['hieu_luc' => 'Đang hiệu lực', 'het_han' => 'Đã hết hạn', 'da_huy' => 'Đã hủy'][$hdg['trang_thai']] ?? '') : '';

        $thongTin = fn(string $nhan, string $giaTri) =>
            '<tr><td class="nhan">' . $e($nhan) . '</td><td class="gt">' . ($giaTri !== '' ? $giaTri : '<span class="mo">—</span>') . '</td></tr>';

        return '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>
            @page { size: A4 landscape; margin: 12mm 14mm; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; color: #111; }
            .vang { background: #ffc000; padding: 1px 6px; }
            table { border-collapse: collapse; }
            .dau td { vertical-align: top; }
            .ten-tro { font-weight: bold; font-size: 12pt; }
            .tieu-de { text-align: center; color: #d69e00; font-weight: bold; font-size: 20pt; margin: 6px 0 2px; }
            .phu { text-align: center; font-style: italic; color: #1f3fbf; font-size: 9.5pt; margin-bottom: 8px; }
            .khung { width: 100%; }
            .khung > tbody > tr > td { vertical-align: top; }
            .trai { width: 38%; background: #eeeeee; padding: 6px 8px; }
            .trai td { padding: 3px 2px; font-size: 9.5pt; }
            .nhan { font-style: italic; width: 46%; }
            .gt { font-weight: bold; }
            .mo { color: #999; font-weight: normal; }
            .ct { width: 100%; margin-left: 10px; }
            .ct th { font-size: 9pt; text-align: right; border-bottom: 1.5px solid #e06666; padding: 4px 6px; }
            .ct th.nd { text-align: left; }
            .ct td { padding: 4px 6px; border-bottom: 1px solid #f0f0f0; }
            .ct td.nd { text-align: left; }
            .ct td.so { text-align: right; }
            .tong td { border-top: 1.5px solid #e06666; border-bottom: none; font-weight: bold; font-size: 12pt; padding-top: 6px; }
            .luu-y { margin-top: 12px; font-size: 10pt; }
            .luu-y b { color: #1f3fbf; }
            .ck { margin-top: 6px; font-size: 10pt; }
            .trang-thai { margin-top: 8px; font-weight: bold; color: #0a7d32; }
            .cuoi { margin-top: 14px; font-size: 8.5pt; color: #666; }
        </style></head><body>

        <table class="khung dau"><tr>
          <td style="width:62%">
            <div class="ten-tro"><span class="vang">' . $e(mb_strtoupper((string)($hd['ten_khu'] ?? 'NHÀ TRỌ'), 'UTF-8')) . '</span></div>
            <div style="font-style:italic;margin-top:3px">' . $e($hd['dia_chi_khu'] ?? '') . '</div>
            <div style="font-style:italic">SĐT: ' . $e($d['chu_tro']['sdt'] ?? '') . ' ' . $e($d['chu_tro']['ho_ten'] ?? '') . '</div>
          </td>
          <td style="text-align:right">
            <div><b>PHÒNG SỐ:</b> <span style="background:#e8eefc;color:#1f3fbf;font-weight:bold;padding:2px 8px">' . $e($hd['so_phong']) . '</span></div>
            <div style="margin-top:4px;font-style:italic">Tiền mặt: ' . ($daTT && ($hd['phuong_thuc_tt'] ?? '') === 'tien_mat' ? '<b>✓</b>' : '') . '</div>
            <div style="font-style:italic">Chuyển khoản: ' . ($daTT && ($hd['phuong_thuc_tt'] ?? '') !== 'tien_mat' ? '<b>✓</b>' : '') . '</div>
          </td>
        </tr></table>

        <div class="tieu-de">PHIẾU BÁO TIỀN PHÒNG</div>
        <div class="phu">Tháng ' . sprintf('%02d', (int)$hd['thang']) . '/' . (int)$hd['nam']
          . ' &nbsp;·&nbsp; Ngày lập: <span class="vang" style="color:#111;font-style:normal">' . $e($ngay($hd['created_at'])) . '</span></div>

        <table class="khung"><tr>
          <td class="trai"><table style="width:100%">'
            . $thongTin('Người đại diện:', $e($hdg['ho_ten'] ?? ''))
            . $thongTin('Thời hạn hợp đồng:', $hdg ? $e($ngay($hdg['ngay_bat_dau']) . ' – ' . $ngay($hdg['ngay_ket_thuc'])) : '')
            . $thongTin('Tình trạng hợp đồng:', $e($ttHopDong))
            . $thongTin('Tiền đặt cọc:', $hdg ? $e($t($hdg['tien_coc'] ?? 0)) : '')
            . $thongTin('Số người ở:', $d['so_nguoi'] ? (string)(int)$d['so_nguoi'] : '')
            . $thongTin('Số lượng xe đăng ký:', (string)$soXe)
            . $thongTin('Ghi chú:', $e($hdg['ghi_chu'] ?? ''))
            . $thongTin('Thu tiền phòng từ ngày:', '<span class="vang">' . $e($d['tu_ngay']->format('d/m/Y')) . '</span> đến <span class="vang">' . $e($d['han']->format('d/m/Y')) . '</span>')
          . '</table></td>
          <td>
            <table class="ct">
              <tr><th class="nd">NỘI DUNG</th><th>CSM</th><th>CSC</th><th>SL</th><th>ĐƠN GIÁ</th><th>THÀNH TIỀN</th></tr>
              ' . $hangChiTiet . '
              <tr class="tong"><td class="nd" colspan="5">TỔNG TIỀN</td><td class="so">' . $e($t($hd['tong_tien'])) . 'đ</td></tr>
            </table>
          </td>
        </tr></table>

        <div class="luu-y">*** Lưu ý nội dung chuyển khoản: <b>' . $e($d['noi_dung_ck']) . '</b></div>
        <div class="ck">Chuyển khoản: <b>' . $e(BANK_DISPLAY) . ' · ' . $e(BANK_ACCOUNT) . ' · ' . $e(BANK_NAME) . '</b></div>'
        . ($daTT
            ? '<div class="trang-thai">✓ ĐÃ THANH TOÁN' . (!empty($hd['ngay_thanh_toan']) ? ' ngày ' . $e($ngay($hd['ngay_thanh_toan'])) : '') . ($pt !== '' ? ' · ' . $e($pt) : '') . '</div>'
            : '')
        . '<div class="cuoi">(CSM: chỉ số mới · CSC: chỉ số cũ · SL: số lượng tiêu thụ) — Phiếu tạo tự động từ RoomManager.</div>
        </body></html>';
    }

    /** @return array{0:string,1:string}|null [nội dung PDF, tên file] hoặc null nếu không tạo được */
    public static function pdf(int $hoaDonId): ?array
    {
        if (!self::sanSang()) return null;
        $d = self::duLieu($hoaDonId);
        if (!$d) return null;
        try {
            require_once self::LIB;
            $o = new \Dompdf\Options();
            $o->set('defaultFont', 'DejaVu Sans');
            $o->set('isRemoteEnabled', false);   // phiếu không tải gì từ mạng
            $pdf = new \Dompdf\Dompdf($o);
            $pdf->loadHtml(self::html($d), 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();
            return [$pdf->output(), self::tenFile($d)];
        } catch (\Throwable $e) {
            error_log('PhieuBaoTienPhong: khong tao duoc PDF: ' . $e->getMessage());
            return null;
        }
    }
}
