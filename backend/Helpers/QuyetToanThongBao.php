<?php
require_once __DIR__ . '/../config/notify.php';

/**
 * Gửi "Phiếu quyết toán trả phòng" (thanh lý hợp đồng) cho người thuê qua email, kèm file PDF.
 * Dùng khi chủ trọ bấm "Xác nhận hóa đơn": người thuê nhận email + PDF, rồi tự bấm xác nhận đã nhận tiền để hoàn tất.
 * Không ném lỗi: gửi thất bại chỉ trả về thông báo, không làm hỏng việc xác nhận.
 */
class QuyetToanThongBao
{
    private const LIB = __DIR__ . '/../Libs/dompdf/autoload.inc.php';

    /** @return array{0:bool,1:string} [gửi thành công, nội dung để hiện cho chủ trọ] */
    public static function gui(int $ycId): array
    {
        if (!Mailer::sanSang()) {
            return [false, 'Chưa bật gửi email nên chưa gửi phiếu quyết toán. Cấu hình Gmail trong backend/config/notify.local.php.'];
        }
        $d = self::duLieu($ycId);
        if (!$d) {
            return [false, 'Không tìm thấy dữ liệu quyết toán để gửi.'];
        }
        if ($d['email'] === '') {
            return [false, 'Người thuê chưa có email nên chưa gửi phiếu quyết toán.'];
        }

        $dinhKem = [];
        try {
            $pdf = self::pdf($d);
            if ($pdf) {
                $dinhKem[] = ['noi_dung' => $pdf[0], 'ten' => $pdf[1], 'loai' => 'application/pdf'];
            }
        } catch (\Throwable $e) {
            error_log('Khong dinh kem duoc PDF quyet toan ' . $ycId . ': ' . $e->getMessage());
        }

        [$ok, $loi] = Mailer::gui(
            $d['email'], $d['ten'],
            'Hóa đơn quyết toán trả phòng – Phòng ' . $d['phong'],
            self::htmlEmail($d), self::textEmail($d), $dinhKem
        );
        return $ok
            ? [true, 'Đã gửi phiếu quyết toán tới ' . $d['email'] . '.']
            : [false, 'Gửi email phiếu quyết toán thất bại: ' . (string)$loi];
    }

    // ───────────────────────── Dữ liệu ─────────────────────────

    private static function duLieu(int $ycId): ?array
    {
        $db = Database::getInstance();
        $s = $db->prepare(
            "SELECT yc.*, p.so_phong, kt.ten_khu, kt.dia_chi AS dia_chi_khu,
                    nt.ho_ten AS ten_nguoi_thue,
                    COALESCE(NULLIF(acc.email, ''), NULLIF(acc_nt.email, ''), NULLIF(nt.email, '')) AS email,
                    hd.ngay_bat_dau, hd.ngay_ket_thuc
             FROM yeu_cau_tra_phong yc
             JOIN phong p ON p.id = yc.phong_id
             LEFT JOIN khu_tro kt ON kt.id = p.khu_id
             JOIN nguoi_thue nt ON nt.id = yc.nguoi_thue_id
             JOIN hop_dong hd ON hd.id = yc.hop_dong_id
             LEFT JOIN account acc ON acc.id = yc.user_id
             LEFT JOIN account acc_nt ON acc_nt.id = nt.account_id
             WHERE yc.id = ? LIMIT 1"
        );
        $s->execute([$ycId]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;

        $soDien = max(0, (int)$r['chi_so_dien_cuoi'] - (int)$r['chi_so_dien_dau']);
        $soNuoc = max(0, (int)$r['chi_so_nuoc_cuoi'] - (int)$r['chi_so_nuoc_dau']);
        $khauTru = (float)$r['tien_dien'] + (float)$r['tien_nuoc'] + (float)$r['chi_phi_hu_hong'] + (float)$r['phi_ve_sinh'] + (float)$r['chi_phi_khac'];

        return [
            'id'        => (int)$r['id'],
            'ten'       => (string)$r['ten_nguoi_thue'],
            'email'     => trim((string)($r['email'] ?? '')),
            'phong'     => (string)$r['so_phong'],
            'khu'       => (string)($r['ten_khu'] ?? ''),
            'dia_chi'   => (string)($r['dia_chi_khu'] ?? ''),
            'ngay'      => !empty($r['ngay_thanh_ly']) ? (string)$r['ngay_thanh_ly'] : date('Y-m-d'),
            'bat_dau'   => (string)$r['ngay_bat_dau'],
            'ket_thuc'  => (string)$r['ngay_ket_thuc'],
            'dien_dau'  => (int)$r['chi_so_dien_dau'], 'dien_cuoi' => (int)$r['chi_so_dien_cuoi'], 'so_dien' => $soDien,
            'gia_dien'  => (float)$r['don_gia_dien'],  'tien_dien' => (float)$r['tien_dien'],
            'nuoc_dau'  => (int)$r['chi_so_nuoc_dau'], 'nuoc_cuoi' => (int)$r['chi_so_nuoc_cuoi'], 'so_nuoc' => $soNuoc,
            'gia_nuoc'  => (float)$r['don_gia_nuoc'],  'tien_nuoc' => (float)$r['tien_nuoc'],
            'coc'       => (float)$r['tien_coc_goc'],
            'hu_hong'   => (float)$r['chi_phi_hu_hong'], 'chi_tiet_hu_hong' => (string)($r['chi_tiet_hu_hong'] ?? ''),
            've_sinh'   => (float)$r['phi_ve_sinh'],
            'khac'      => (float)$r['chi_phi_khac'], 'ghi_chu_khac' => (string)($r['ghi_chu_khac'] ?? ''),
            'khau_tru'  => $khauTru,
            'hoan_lai'  => (float)$r['tien_hoan_lai'],
            'mat_coc'   => (int)($r['du_dieu_kien_hoan_coc'] ?? 1) === 0,   // khai báo ngoài ngày 1–5 tháng cuối
            'ghi_chu_ql'=> (string)($r['ghi_chu_ql'] ?? ''),
            'ngan_hang' => (string)($r['ngan_hang'] ?? ''),
            'so_tk'     => (string)($r['so_tai_khoan'] ?? ''),
            'chu_tk'    => (string)(($r['ten_chu_tk'] ?? '') !== '' ? $r['ten_chu_tk'] : $r['ten_nguoi_thue']),
        ];
    }

    private static function t($x): string
    {
        return number_format((float)$x, 0, ',', '.') . 'đ';
    }

    private static function ngay(string $d): string
    {
        return $d !== '' ? date('d/m/Y', strtotime($d)) : '';
    }

    /** Các dòng chi tiết: [nội dung, số tiền]. Chỉ hiện dòng có phát sinh (điện nước luôn hiện). */
    private static function dong(array $d): array
    {
        $dong = [
            ['Điện (' . $d['dien_dau'] . ' → ' . $d['dien_cuoi'] . ' = ' . $d['so_dien'] . ' kWh × ' . self::t($d['gia_dien']) . ')', $d['tien_dien']],
            ['Nước (' . $d['nuoc_dau'] . ' → ' . $d['nuoc_cuoi'] . ' = ' . $d['so_nuoc'] . ' m³ × ' . self::t($d['gia_nuoc']) . ')', $d['tien_nuoc']],
        ];
        if ($d['hu_hong'] > 0) $dong[] = ['Hư hỏng / mất đồ' . ($d['chi_tiet_hu_hong'] !== '' ? ': ' . $d['chi_tiet_hu_hong'] : ''), $d['hu_hong']];
        if ($d['ve_sinh'] > 0) $dong[] = ['Phí vệ sinh phòng', $d['ve_sinh']];
        if ($d['khac'] > 0)    $dong[] = ['Chi phí khác' . ($d['ghi_chu_khac'] !== '' ? ': ' . $d['ghi_chu_khac'] : ''), $d['khac']];
        return $dong;
    }

    // ───────────────────────── Email ─────────────────────────

    private static function textEmail(array $d): string
    {
        $t = 'Chào ' . ($d['ten'] ?: 'bạn') . ",\n\nQuản lý đã xác nhận hóa đơn quyết toán trả phòng – Phòng {$d['phong']} (ngày " . self::ngay($d['ngay']) . "):\n"
           . '- Tiền cọc: ' . self::t($d['coc']) . "\n";
        foreach (self::dong($d) as $r) {
            $t .= '- ' . $r[0] . ': -' . self::t($r[1]) . "\n";
        }
        $t .= 'TỔNG KHẤU TRỪ: ' . self::t($d['khau_tru']) . "\n"
            . 'SỐ TIỀN HOÀN LẠI: ' . self::t($d['hoan_lai']) . "\n";
        if ($d['mat_coc']) {
            $t .= "Lưu ý: bạn khai báo trả phòng ngoài ngày 1–5 của tháng cuối hợp đồng nên tiền cọc không được hoàn.\n";
        } elseif ($d['hoan_lai'] > 0 && $d['so_tk'] !== '') {
            $t .= 'Hoàn về: ' . $d['ngan_hang'] . ' ' . $d['so_tk'] . ' - ' . $d['chu_tk'] . "\n";
        }
        $t .= "\nKhi " . ($d['hoan_lai'] > 0 ? 'đã nhận đủ tiền hoàn cọc' : 'đã xem xong hóa đơn')
            . ', vào RoomManager > Bàn giao & Trả phòng và bấm "Xác nhận" để hoàn tất.' . "\n";
        return $t . "Phiếu PDF chi tiết đính kèm. Email tự động từ RoomManager.\n";
    }

    private static function htmlEmail(array $d): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $hang = fn(string $nhan, string $giaTri, bool $dam = false, string $mau = '#222') =>
            '<tr><td style="padding:8px 12px;border-bottom:1px solid #eee;color:#555">' . $e($nhan) . '</td>'
          . '<td style="padding:8px 12px;border-bottom:1px solid #eee;text-align:right;white-space:nowrap;color:' . $mau . ($dam ? ';font-weight:700;font-size:16px' : '') . '">' . $e($giaTri) . '</td></tr>';

        $bang = $hang('Tiền cọc đã giữ', self::t($d['coc']), true);
        foreach (self::dong($d) as $r) {
            $bang .= $hang($r[0], '-' . self::t($r[1]), false, '#c0392b');
        }
        $bang .= $hang('Tổng khấu trừ', '-' . self::t($d['khau_tru']), true, '#c0392b')
               . $hang('SỐ TIỀN HOÀN LẠI CHO BẠN', self::t($d['hoan_lai']), true, '#0a7d32');

        $nganHang = ($d['hoan_lai'] > 0 && $d['so_tk'] !== '')
            ? '<div style="margin-top:16px;padding:12px 14px;background:#f5f8ff;border:1px solid #d6e2ff;border-radius:8px;color:#333;font-size:14px;line-height:1.7">'
              . '<b>Tiền cọc hoàn về tài khoản</b><br>' . $e($d['ngan_hang']) . ' · <b>' . $e($d['so_tk']) . '</b> · ' . $e($d['chu_tk']) . '</div>'
            : '';
        $ghiChu = $d['ghi_chu_ql'] !== ''
            ? '<p style="margin:14px 0 0;color:#444;font-size:14px"><b>Ghi chú của quản lý:</b> ' . $e($d['ghi_chu_ql']) . '</p>' : '';

        return '<!DOCTYPE html><html lang="vi"><body style="margin:0;padding:20px;background:#f3f4f8;font-family:Arial,Helvetica,sans-serif">'
            . '<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;border:1px solid #e3e5ec">'
            . '<div style="background:#4f8ef7;color:#fff;padding:18px 22px"><div style="font-size:12px;opacity:.85">RoomManager</div>'
            . '<div style="font-size:20px;font-weight:700">Phiếu quyết toán trả phòng</div></div>'
            . '<div style="padding:22px">'
            . '<p style="margin:0 0 6px;color:#222">Chào <b>' . $e($d['ten'] ?: 'bạn') . '</b>,</p>'
            . '<p style="margin:0 0 16px;color:#444;line-height:1.6">Quản lý đã <b>xác nhận hóa đơn quyết toán trả phòng</b> ngày <b>' . $e(self::ngay($d['ngay'])) . '</b>. Dưới đây là bảng quyết toán tiền cọc.</p>'
            . '<div style="margin-bottom:10px;color:#666;font-size:13px">Phòng <b>' . $e($d['phong']) . '</b>' . ($d['khu'] !== '' ? ' · ' . $e($d['khu']) : '') . '</div>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px">' . $bang . '</table>'
            . $nganHang . $ghiChu
            . ($d['mat_coc']
                ? '<div style="margin-top:14px;padding:12px 14px;background:#fff4f4;border:1px solid #f0b4b4;border-radius:8px;color:#8a1f1f;font-size:14px;line-height:1.6"><b>Không hoàn tiền cọc:</b> bạn khai báo trả phòng ngoài ngày 1–5 của tháng cuối hợp đồng.</div>'
                : '')
            . '<div style="margin-top:14px;padding:12px 14px;background:#f1faf4;border:1px solid #b7e0c5;border-radius:8px;color:#1f5a35;font-size:14px;line-height:1.6">'
            . 'Khi ' . ($d['hoan_lai'] > 0 ? '<b>đã nhận đủ tiền hoàn cọc</b>' : '<b>đã xem xong hóa đơn</b>')
            . ', vui lòng vào RoomManager → Bàn giao &amp; Trả phòng và bấm <b>Xác nhận</b> để hoàn tất trả phòng.</div>'
            . '<p style="margin:16px 0 0;color:#666;font-size:13px">Phiếu quyết toán chi tiết (PDF) được đính kèm email này.</p>'
            . '</div><div style="padding:12px 22px;background:#fafbfc;color:#888;font-size:12px">Email tự động, vui lòng không trả lời thư này.</div>'
            . '</div></body></html>';
    }

    // ───────────────────────── PDF ─────────────────────────

    /** @return array{0:string,1:string}|null [nội dung PDF, tên file] */
    private static function pdf(array $d): ?array
    {
        if (!is_file(self::LIB)) return null;
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

        $hang = '';
        foreach (self::dong($d) as $r) {
            $hang .= '<tr><td>' . $e($r[0]) . '</td><td class="so" style="color:#c0392b">-' . $e(self::t($r[1])) . '</td></tr>';
        }
        $nganHang = ($d['hoan_lai'] > 0 && $d['so_tk'] !== '')
            ? '<div class="box">Tiền cọc hoàn về tài khoản: <b>' . $e($d['ngan_hang']) . ' · ' . $e($d['so_tk']) . ' · ' . $e($d['chu_tk']) . '</b></div>' : '';

        $html = '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><style>
            @page { size: A4 portrait; margin: 16mm 16mm; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; color: #111; }
            h1 { text-align: center; color: #1f3fbf; font-size: 17pt; margin: 8px 0 2px; }
            .phu { text-align: center; font-style: italic; color: #555; margin-bottom: 14px; }
            table { width: 100%; border-collapse: collapse; }
            .ct th { text-align: left; border-bottom: 1.5px solid #e06666; padding: 5px 6px; font-size: 9.5pt; }
            .ct th.so, .ct td.so { text-align: right; white-space: nowrap; }
            .ct td { padding: 5px 6px; border-bottom: 1px solid #eee; }
            .ct tr.tong td { border-top: 1.5px solid #e06666; font-weight: bold; }
            .hoan td { font-size: 13pt; font-weight: bold; color: #0a7d32; padding-top: 8px; }
            .box { margin-top: 14px; padding: 8px 10px; background: #f5f8ff; border: 1px solid #d6e2ff; }
            .cuoi { margin-top: 20px; font-size: 8.5pt; color: #777; }
        </style></head><body>
        <div style="font-weight:bold;font-size:12pt">' . $e(mb_strtoupper($d['khu'] !== '' ? $d['khu'] : 'NHÀ TRỌ', 'UTF-8')) . '</div>
        <div style="font-style:italic">' . $e($d['dia_chi']) . '</div>
        <h1>PHIẾU QUYẾT TOÁN TRẢ PHÒNG</h1>
        <div class="phu">Phòng ' . $e($d['phong']) . ' · Ngày lập ' . $e(self::ngay($d['ngay'])) . ' · Mã #' . (int)$d['id'] . '</div>
        <table style="margin-bottom:12px"><tr>
          <td><b>Người thuê:</b> ' . $e($d['ten']) . '</td>
          <td style="text-align:right"><b>Thời hạn hợp đồng:</b> ' . $e(self::ngay($d['bat_dau']) . ' – ' . self::ngay($d['ket_thuc'])) . '</td>
        </tr></table>
        <table class="ct">
          <tr><th>NỘI DUNG</th><th class="so">SỐ TIỀN</th></tr>
          <tr><td><b>Tiền cọc giữ phòng</b></td><td class="so"><b>' . $e(self::t($d['coc'])) . '</b></td></tr>
          ' . $hang . '
          <tr class="tong"><td>TỔNG KHẤU TRỪ</td><td class="so" style="color:#c0392b">-' . $e(self::t($d['khau_tru'])) . '</td></tr>
          <tr class="hoan"><td>SỐ TIỀN HOÀN LẠI CHO KHÁCH</td><td class="so">' . $e(self::t($d['hoan_lai'])) . '</td></tr>
        </table>
        ' . $nganHang
        . ($d['ghi_chu_ql'] !== '' ? '<div class="box"><b>Ghi chú của quản lý:</b> ' . $e($d['ghi_chu_ql']) . '</div>' : '')
        . ($d['mat_coc'] ? '<div class="box" style="background:#fff4f4;border-color:#f0b4b4;color:#8a1f1f"><b>Không hoàn tiền cọc:</b> khai báo trả phòng ngoài ngày 1–5 của tháng cuối hợp đồng.</div>' : '')
        . '<div class="cuoi">Phiếu tạo tự động từ RoomManager khi chủ trọ xác nhận hóa đơn quyết toán.</div>
        </body></html>';

        require_once self::LIB;
        $o = new \Dompdf\Options();
        $o->set('defaultFont', 'DejaVu Sans');
        $o->set('isRemoteEnabled', false);
        $pdf = new \Dompdf\Dompdf($o);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        $phong = preg_replace('/[^A-Za-z0-9]+/', '', $d['phong']) ?: 'Phong';
        return [$pdf->output(), 'PhieuQuyetToan_' . $phong . '_' . date('Y-m-d', strtotime($d['ngay'])) . '.pdf'];
    }
}
