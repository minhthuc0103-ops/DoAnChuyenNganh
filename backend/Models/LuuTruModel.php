<?php
class LuuTruModel {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->ensureColumns();
    }

    /**
     * Tự động bổ sung cột loại lưu trú (loai_luu_tru) và ảnh CCCD mặt trước/sau cho khách qua chơi / người lưu trú
     */
    private function ensureColumns(): void {
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM khai_bao_luu_tru")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('loai_luu_tru', $cols, true)) {
                $this->db->exec("ALTER TABLE khai_bao_luu_tru ADD COLUMN loai_luu_tru VARCHAR(30) DEFAULT 'thuong_xuyen' AFTER phong_id");
            }
            if (!in_array('anh_cccd_truoc', $cols, true)) {
                $this->db->exec("ALTER TABLE khai_bao_luu_tru ADD COLUMN anh_cccd_truoc VARCHAR(255) NULL AFTER noi_cap_cccd");
            }
            if (!in_array('anh_cccd_sau', $cols, true)) {
                $this->db->exec("ALTER TABLE khai_bao_luu_tru ADD COLUMN anh_cccd_sau VARCHAR(255) NULL AFTER anh_cccd_truoc");
            }
        } catch (\Throwable $e) {}
    }

    public function getAll(array $filter = []): array {
        $sql = "
            SELECT lt.*, p.so_phong, k.ten_khu, nt.avatar, nt.cccd_truoc, nt.cccd_sau
            FROM khai_bao_luu_tru lt
            JOIN phong p ON lt.phong_id = p.id
            LEFT JOIN khu_tro k ON p.khu_id = k.id
            LEFT JOIN nguoi_thue nt ON lt.nguoi_thue_id = nt.id
            WHERE 1=1
        ";
        $params = [];

        if (!empty($filter['khu_id'])) {
            $sql .= " AND p.khu_id = ?";
            $params[] = (int)$filter['khu_id'];
        }
        if (!empty($filter['phong_id'])) {
            $sql .= " AND lt.phong_id = ?";
            $params[] = (int)$filter['phong_id'];
        }
        if (!empty($filter['trang_thai'])) {
            $sql .= " AND lt.trang_thai = ?";
            $params[] = $filter['trang_thai'];
        }
        if (!empty($filter['chi_hieu_luc'])) {
            // Mặc định trang quản trị: chỉ người lưu trú của hợp đồng đang hiệu lực (đến từ ngày hợp đồng bắt đầu)
            $sql .= " AND " . LocHopDong::theoPhongVaNgay('lt.phong_id', 'lt.ngay_den');
        }
        if (!empty($filter['keyword'])) {
            $sql .= " AND (lt.ho_ten LIKE ? OR lt.cccd LIKE ? OR lt.sdt LIKE ? OR p.so_phong LIKE ?)";
            $kw = '%' . trim($filter['keyword']) . '%';
            $params[] = $kw;
            $params[] = $kw;
            $params[] = $kw;
            $params[] = $kw;
        }

        $sql .= " ORDER BY lt.trang_thai ASC, lt.id DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getById(int $id) {
        $stmt = $this->db->prepare("
            SELECT lt.*, p.so_phong, p.gia, k.ten_khu, k.dia_chi AS dia_chi_khu,
                   nt.avatar, nt.cccd_truoc, nt.cccd_sau, nt.email
            FROM khai_bao_luu_tru lt
            JOIN phong p ON lt.phong_id = p.id
            LEFT JOIN khu_tro k ON p.khu_id = k.id
            LEFT JOIN nguoi_thue nt ON lt.nguoi_thue_id = nt.id
            WHERE lt.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function create(array $data): bool {
        $sql = "INSERT INTO khai_bao_luu_tru 
                (phong_id, loai_luu_tru, nguoi_thue_id, ho_ten, ngay_sinh, gioi_tinh, cccd, ngay_cap_cccd, noi_cap_cccd, anh_cccd_truoc, anh_cccd_sau, sdt, thuong_tru, nghe_nghiep, ngay_den, ngay_di, ly_do, ma_dvc, trang_thai, ghi_chu)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            $data['phong_id'],
            $data['loai_luu_tru'] ?? 'thuong_xuyen',
            $data['nguoi_thue_id'],
            $data['ho_ten'],
            $data['ngay_sinh'] ?: null,
            $data['gioi_tinh'] ?? 'nam',
            $data['cccd'],
            $data['ngay_cap_cccd'] ?: null,
            $data['noi_cap_cccd'] ?? '',
            $data['anh_cccd_truoc'] ?? null,
            $data['anh_cccd_sau'] ?? null,
            $data['sdt'] ?? '',
            $data['thuong_tru'] ?? '',
            $data['nghe_nghiep'] ?? '',
            $data['ngay_den'],
            $data['ngay_di'] ?: null,
            $data['ly_do'] ?? 'Thuê trọ để sinh sống, học tập và làm việc',
            $data['ma_dvc'] ?? null,
            $data['trang_thai'] ?? 'cho_khai_bao',
            $data['ghi_chu'] ?? ''
        ]);
    }

    public function update(int $id, array $data): bool {
        $sql = "UPDATE khai_bao_luu_tru SET 
                phong_id = ?, loai_luu_tru = ?, ho_ten = ?, ngay_sinh = ?, gioi_tinh = ?, cccd = ?, 
                ngay_cap_cccd = ?, noi_cap_cccd = ?,
                anh_cccd_truoc = COALESCE(?, anh_cccd_truoc),
                anh_cccd_sau = COALESCE(?, anh_cccd_sau),
                sdt = ?, thuong_tru = ?, nghe_nghiep = ?, 
                ngay_den = ?, ngay_di = ?, ly_do = ?, ma_dvc = ?, trang_thai = ?, ghi_chu = ?
                WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            $data['phong_id'],
            $data['loai_luu_tru'] ?? 'thuong_xuyen',
            $data['ho_ten'],
            $data['ngay_sinh'] ?: null,
            $data['gioi_tinh'] ?? 'nam',
            $data['cccd'],
            $data['ngay_cap_cccd'] ?: null,
            $data['noi_cap_cccd'] ?? '',
            !empty($data['anh_cccd_truoc']) ? $data['anh_cccd_truoc'] : null,
            !empty($data['anh_cccd_sau']) ? $data['anh_cccd_sau'] : null,
            $data['sdt'] ?? '',
            $data['thuong_tru'] ?? '',
            $data['nghe_nghiep'] ?? '',
            $data['ngay_den'],
            $data['ngay_di'] ?: null,
            $data['ly_do'] ?? 'Thuê trọ để sinh sống, học tập và làm việc',
            $data['ma_dvc'] ?? null,
            $data['trang_thai'] ?? 'cho_khai_bao',
            $data['ghi_chu'] ?? '',
            $id
        ]);
    }

    public function delete(int $id): bool {
        $stmt = $this->db->prepare("DELETE FROM khai_bao_luu_tru WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function updateStatus(int $id, string $status, ?string $ma_dvc = null): bool {
        if ($ma_dvc !== null) {
            $stmt = $this->db->prepare("UPDATE khai_bao_luu_tru SET trang_thai = ?, ma_dvc = ? WHERE id = ?");
            return $stmt->execute([$status, $ma_dvc, $id]);
        }
        $stmt = $this->db->prepare("UPDATE khai_bao_luu_tru SET trang_thai = ? WHERE id = ?");
        return $stmt->execute([$status, $id]);
    }

    public function getStats(): array {
        $total = (int)$this->db->query("SELECT COUNT(*) FROM khai_bao_luu_tru")->fetchColumn();
        $choKhaiBao = (int)$this->db->query("SELECT COUNT(*) FROM khai_bao_luu_tru WHERE trang_thai='cho_khai_bao'")->fetchColumn();
        $daGui = (int)$this->db->query("SELECT COUNT(*) FROM khai_bao_luu_tru WHERE trang_thai='da_gui_dvc'")->fetchColumn();
        $daTiepNhan = (int)$this->db->query("SELECT COUNT(*) FROM khai_bao_luu_tru WHERE trang_thai='da_tiep_nhan'")->fetchColumn();

        return [
            'total'         => $total,
            'cho_khai_bao'  => $choKhaiBao,
            'da_gui_dvc'    => $daGui,
            'da_tiep_nhan'  => $daTiepNhan
        ];
    }

    /**
     * Tự động đồng bộ người đang ở trong các hợp đồng hiệu lực vào bảng khai báo lưu trú
     */
    public function syncFromContracts(): int {
        // 1. Quét chủ hợp đồng
        $sql = "
            SELECT hd.phong_id, hd.ngay_bat_dau, hd.ngay_ket_thuc,
                   nt.id AS nguoi_thue_id, nt.ho_ten, nt.ngay_sinh, nt.gioi_tinh,
                   nt.cccd, nt.ngay_cap_cccd, nt.noi_cap_cccd, nt.sdt, nt.dia_chi, nt.nghe_nghiep
            FROM hop_dong hd
            JOIN nguoi_thue nt ON hd.nguoi_thue_id = nt.id
            WHERE hd.trang_thai = 'hieu_luc'
        ";
        $list = $this->db->query($sql)->fetchAll();
        $added = 0;

        foreach ($list as $r) {
            if (empty($r['cccd'])) continue;
            // Kiểm tra xem người này với CCCD này trong phòng này đã có bản ghi chưa
            $check = $this->db->prepare("SELECT id FROM khai_bao_luu_tru WHERE cccd = ? AND phong_id = ?");
            $check->execute([$r['cccd'], $r['phong_id']]);
            if (!$check->fetch()) {
                $this->create([
                    'phong_id'        => $r['phong_id'],
                    'nguoi_thue_id'   => $r['nguoi_thue_id'],
                    'ho_ten'          => $r['ho_ten'],
                    'ngay_sinh'       => $r['ngay_sinh'],
                    'gioi_tinh'       => $r['gioi_tinh'] ?: 'nam',
                    'cccd'            => $r['cccd'],
                    'ngay_cap_cccd'   => $r['ngay_cap_cccd'],
                    'noi_cap_cccd'    => $r['noi_cap_cccd'] ?: 'Cục Cảnh sát QLHC về TTXH',
                    'sdt'             => $r['sdt'],
                    'thuong_tru'      => $r['dia_chi'],
                    'nghe_nghiep'     => $r['nghe_nghiep'] ?: 'Lao động / Sinh viên',
                    'ngay_den'        => $r['ngay_bat_dau'],
                    'ngay_di'         => $r['ngay_ket_thuc'],
                    'ly_do'           => 'Thuê trọ sinh sống và làm việc',
                    'trang_thai'      => 'cho_khai_bao'
                ]);
                $added++;
            }
        }

        // 2. Quét người ở cùng trong nguoi_thue_phong
        $sqlO = "
            SELECT ntp.*, hd.ngay_bat_dau, hd.ngay_ket_thuc, hd.nguoi_thue_id AS chu_hd_id
            FROM nguoi_thue_phong ntp
            JOIN hop_dong hd ON ntp.hop_dong_id = hd.id
            WHERE hd.trang_thai = 'hieu_luc'
        ";
        $listO = $this->db->query($sqlO)->fetchAll();
        foreach ($listO as $r) {
            if (empty($r['cccd'])) continue;
            $check = $this->db->prepare("SELECT id FROM khai_bao_luu_tru WHERE cccd = ? AND phong_id = ?");
            $check->execute([$r['cccd'], $r['phong_id']]);
            if (!$check->fetch()) {
                $this->create([
                    'phong_id'        => $r['phong_id'],
                    'nguoi_thue_id'   => $r['chu_hd_id'],
                    'ho_ten'          => $r['ho_ten'],
                    'ngay_sinh'       => $r['ngay_sinh'],
                    'gioi_tinh'       => $r['gioi_tinh'] ?: 'nam',
                    'cccd'            => $r['cccd'],
                    'ngay_cap_cccd'   => null,
                    'noi_cap_cccd'    => 'Cục Cảnh sát QLHC về TTXH',
                    'sdt'             => $r['sdt'],
                    'thuong_tru'      => $r['que_quan'],
                    'nghe_nghiep'     => 'Người ở cùng',
                    'ngay_den'        => $r['ngay_bat_dau'],
                    'ngay_di'         => $r['ngay_ket_thuc'],
                    'ly_do'           => 'Ở cùng phòng trọ',
                    'trang_thai'      => 'cho_khai_bao'
                ]);
                $added++;
            }
        }

        return $added;
    }

    /**
     * Điều kiện phạm vi của NGƯỜI DÙNG (người thuê): chỉ thấy các bản ghi lưu trú
     *  - thuộc phòng mà họ đang có hợp đồng hiệu lực (gồm cả người ở tạm/ở cùng do họ đăng ký), hoặc
     *  - do chính hồ sơ người thuê của họ đứng tên.
     * Trả về [đoạn SQL, tham số], dùng với alias bảng `lt` = khai_bao_luu_tru.
     */
    private function userScope(int $account_id): array {
        // Cùng phòng: chỉ bản ghi có ngày đến TỪ ngày bắt đầu hợp đồng hiện tại của người này
        // (trước đây lấy mọi bản ghi của phòng, nên người thuê mới thấy CCCD/SĐT của người thuê trước).
        $sql = "(EXISTS (
                    SELECT 1 FROM hop_dong hd
                    JOIN nguoi_thue n ON hd.nguoi_thue_id = n.id
                    WHERE n.account_id = ? AND hd.trang_thai = 'hieu_luc'
                      AND hd.phong_id = lt.phong_id AND lt.ngay_den >= hd.ngay_bat_dau)
                 OR lt.nguoi_thue_id IN (SELECT id FROM nguoi_thue WHERE account_id = ?))";
        return [$sql, [$account_id, $account_id]];
    }

    /** Danh sách lưu trú người dùng được phép xem (cả phòng của họ). */
    public function getByAccountId(int $account_id): array {
        [$scope, $params] = $this->userScope($account_id);
        $stmt = $this->db->prepare("
            SELECT lt.*, p.so_phong, k.ten_khu, k.dia_chi AS dia_chi_khu
            FROM khai_bao_luu_tru lt
            JOIN phong p ON lt.phong_id = p.id
            LEFT JOIN khu_tro k ON p.khu_id = k.id
            WHERE $scope
            ORDER BY p.so_phong ASC, lt.id DESC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Người dùng này có được xem bản ghi lưu trú $id không (dùng cho Mẫu CT01). */
    public function userCanView(int $account_id, int $id): bool {
        [$scope, $params] = $this->userScope($account_id);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM khai_bao_luu_tru lt WHERE lt.id = ? AND $scope");
        $stmt->execute(array_merge([$id], $params));
        return (int)$stmt->fetchColumn() > 0;
    }

    /** Gợi ý tìm kiếm nhanh cho quản trị: theo tên / SĐT / CCCD. */
    public function search(string $keyword, int $limit = 8): array {
        $kw = '%' . addcslashes(trim($keyword), '\\%_') . '%';
        $limit = max(1, min(20, $limit));
        $stmt = $this->db->prepare("
            SELECT lt.id, lt.ho_ten, lt.cccd, lt.sdt, lt.trang_thai, p.so_phong, k.ten_khu
            FROM khai_bao_luu_tru lt
            JOIN phong p ON lt.phong_id = p.id
            LEFT JOIN khu_tro k ON p.khu_id = k.id
            WHERE lt.ho_ten LIKE ? OR lt.cccd LIKE ? OR lt.sdt LIKE ?
            ORDER BY lt.ho_ten ASC, lt.id DESC
            LIMIT $limit
        ");
        $stmt->execute([$kw, $kw, $kw]);
        return $stmt->fetchAll();
    }

    /** Toàn bộ lịch sử lưu trú của một CCCD (các phòng/đợt khác nhau). */
    public function getHistoryByCccd(string $cccd): array {
        $stmt = $this->db->prepare("
            SELECT lt.id, lt.ngay_den, lt.ngay_di, lt.trang_thai, p.so_phong, k.ten_khu
            FROM khai_bao_luu_tru lt
            JOIN phong p ON lt.phong_id = p.id
            LEFT JOIN khu_tro k ON p.khu_id = k.id
            WHERE lt.cccd = ?
            ORDER BY lt.ngay_den DESC, lt.id DESC
        ");
        $stmt->execute([$cccd]);
        return $stmt->fetchAll();
    }
}

