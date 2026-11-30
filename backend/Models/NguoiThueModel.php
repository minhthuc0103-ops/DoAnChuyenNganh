<?php
class NguoiThueModel {
    private PDO $db;
    public function __construct() {
        $this->db = Database::getInstance();
        $this->ensureAccountLifecycleColumns();
        $this->ensureAccountCascade();
        $this->autoCleanupRequestedAccounts();
    }

    /**
     * Tự động dọn dẹp tài khoản cũ "Nguyễn Anh Vũ" & Gmail liên kết một lần duy nhất
     * để giải phóng hoàn toàn email/google_id cho phép đăng ký lại tài khoản mới bằng Gmail đó.
     */
    private function autoCleanupRequestedAccounts(): void {
        $flagFile = __DIR__ . '/../../public/uploads/.cleaned_nguyen_anh_vu_v2';
        if (is_file($flagFile)) {
            return;
        }
        try {
            $cleaned = false;
            $deletedAccountIds = [];

            // 1. Tìm các hồ sơ người thuê có họ tên Nguyễn Anh Vũ / Nguyen Anh Vu hoặc email vunguyen251005@gmail.com
            $stmt = $this->db->query(
                "SELECT id, account_id FROM nguoi_thue
                 WHERE ho_ten LIKE '%Nguyễn Anh Vũ%'
                    OR ho_ten LIKE '%Nguyen Anh Vu%'
                    OR ho_ten LIKE '%Nguyễn Văn Vũ%'
                    OR LOWER(email) = 'vunguyen251005@gmail.com'"
            );
            $ntRows = $stmt ? $stmt->fetchAll() : [];
            foreach ($ntRows as $ntRow) {
                if (!empty($ntRow['account_id'])) {
                    $deletedAccountIds[] = (int)$ntRow['account_id'];
                }
                if ($this->xoaHoSoVaTaiKhoan((int)$ntRow['id'])) {
                    $cleaned = true;
                }
            }

            // 2. Xóa trực tiếp trên bảng account (cả email, username và google_id để giải phóng hoàn toàn Gmail)
            $stmtAcc = $this->db->query(
                "SELECT id FROM account
                 WHERE vai_tro = 'user'
                   AND (ho_ten LIKE '%Nguyễn Anh Vũ%'
                        OR ho_ten LIKE '%Nguyen Anh Vu%'
                        OR ho_ten LIKE '%Nguyễn Văn Vũ%'
                        OR LOWER(email) = 'vunguyen251005@gmail.com'
                        OR username LIKE 'vunguyen251005%')"
            );
            $accIds = $stmtAcc ? $stmtAcc->fetchAll(PDO::FETCH_COLUMN) : [];
            foreach ($accIds as $accId) {
                $deletedAccountIds[] = (int)$accId;
                if ($this->xoaTaiKhoanTrucTiep((int)$accId)) {
                    $cleaned = true;
                }
            }

            // Nếu người dùng đang đăng nhập chính bằng tài khoản vừa xóa thì tự động đăng xuất session luôn
            if (!empty($_SESSION['user_id']) && in_array((int)$_SESSION['user_id'], $deletedAccountIds, true)) {
                $_SESSION = [];
            }

            // Ghi file đánh dấu đã xóa sạch 1 lần để lần sau người dùng đăng ký lại tài khoản mới bằng Gmail đó sẽ KHÔNG bị xóa nữa
            $dir = dirname($flagFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            @file_put_contents($flagFile, date('Y-m-d H:i:s') . ' cleaned=' . ($cleaned ? '1' : '0'));
        } catch (Throwable $e) {
            error_log('autoCleanupRequestedAccounts: ' . $e->getMessage());
        }
    }

    /**
     * Xóa trực tiếp tài khoản account (vai_tro = 'user') và toàn bộ bảng con liên quan
     */
    public function xoaTaiKhoanTrucTiep(int $accountId): bool {
        if ($accountId <= 0) return false;
        try {
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");
            $sNt = $this->db->prepare("SELECT id FROM nguoi_thue WHERE account_id = ?");
            $sNt->execute([$accountId]);
            $ntIds = $sNt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ntIds as $nid) {
                $this->xoaDuLieuConNguoiThue((int)$nid);
            }
            $this->xoaDuLieuConAccount($accountId);
            $del = $this->db->prepare("DELETE FROM account WHERE id = ? AND vai_tro = 'user'");
            $del->execute([$accountId]);
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
            return $del->rowCount() > 0;
        } catch (Throwable $e) {
            try { $this->db->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (Throwable $ex) {}
            error_log('xoaTaiKhoanTrucTiep: ' . $e->getMessage());
            return false;
        }
    }

    private function xoaDuLieuConNguoiThue(int $ntId): void {
        if ($ntId <= 0) return;
        // Tìm các hợp đồng của người thuê này để giải phóng phòng (nếu đang thuê) và xóa dữ liệu con của hợp đồng
        try {
            $sHd = $this->db->prepare("SELECT id, phong_id, trang_thai FROM hop_dong WHERE nguoi_thue_id = ?");
            $sHd->execute([$ntId]);
            $hds = $sHd->fetchAll();
            foreach ($hds as $hd) {
                $hdId = (int)$hd['id'];
                $pId  = (int)$hd['phong_id'];
                foreach (['xe', 'nguoi_thue_phong', 'yeu_cau_nguoi_o_cung', 'bien_ban_ban_giao', 'yeu_cau_tra_phong'] as $tbl) {
                    try {
                        $this->db->prepare("DELETE FROM `$tbl` WHERE hop_dong_id = ?")->execute([$hdId]);
                    } catch (Throwable $e) {}
                }
                if ($hd['trang_thai'] === 'hieu_luc' && $pId > 0) {
                    try {
                        $this->db->prepare("UPDATE phong SET trang_thai = 'trong' WHERE id = ?")->execute([$pId]);
                    } catch (Throwable $e) {}
                }
            }
        } catch (Throwable $e) {}

        // Xóa trên tất cả các bảng có cột nguoi_thue_id
        $childTables = [
            'bao_chi_so_dien_nuoc',
            'khai_bao_luu_tru',
            'yeu_cau_nguoi_o_cung',
            'bien_ban_ban_giao',
            'yeu_cau_tra_phong',
            'hop_dong',
        ];
        foreach ($childTables as $tbl) {
            try {
                $this->db->prepare("DELETE FROM `$tbl` WHERE nguoi_thue_id = ?")->execute([$ntId]);
            } catch (Throwable $e) {}
        }
        try {
            $this->db->prepare("DELETE FROM nguoi_thue WHERE id = ?")->execute([$ntId]);
        } catch (Throwable $e) {}
    }

    private function xoaDuLieuConAccount(int $accountId): void {
        if ($accountId <= 0) return;
        $userIdTables = [
            'chat_messages'        => 'user_id',
            'thong_bao_da_doc'     => 'user_id',
            'thong_bao_nguoi_nhan' => 'user_id',
            'yeu_cau_sua_chua'     => 'user_id',
            'yeu_cau_nguoi_o_cung' => 'user_id',
            'yeu_cau_tra_phong'    => 'user_id',
            'ai_unknown'           => 'user_id',
            'xe_dang_ky'           => 'account_id',
        ];
        foreach ($userIdTables as $tbl => $col) {
            try {
                $this->db->prepare("DELETE FROM `$tbl` WHERE `$col` = ?")->execute([$accountId]);
            } catch (Throwable $e) {}
        }
    }

    // Tài khoản và người thuê gắn liền nhau: xóa account thì xóa luôn hồ sơ người thuê (không còn SET NULL)
    private function ensureAccountCascade(): void {
        try {
            $s = $this->db->query(
                "SELECT constraint_name, delete_rule FROM information_schema.referential_constraints
                 WHERE constraint_schema = DATABASE() AND table_name = 'nguoi_thue' AND referenced_table_name = 'account'"
            );
            $fk = $s->fetch();
            if ($fk && strtoupper($fk['delete_rule']) !== 'CASCADE') {
                $this->db->exec("ALTER TABLE nguoi_thue DROP FOREIGN KEY `{$fk['constraint_name']}`");
                $this->db->exec("ALTER TABLE nguoi_thue ADD CONSTRAINT `{$fk['constraint_name']}` FOREIGN KEY (account_id) REFERENCES account(id) ON DELETE CASCADE");
            }
        } catch (Throwable $e) {
            error_log('ensureAccountCascade: ' . $e->getMessage());
        }
    }

    // Xóa hồ sơ người thuê và tài khoản người thuê (vai trò 'user') đi kèm cùng toàn bộ bảng con (không bị chặn bởi Foreign Key)
    private function xoaHoSoVaTaiKhoan(int $id): bool {
        try {
            $s = $this->db->prepare("SELECT account_id FROM nguoi_thue WHERE id=?");
            $s->execute([$id]);
            $row = $s->fetch();
            if (!$row) return false;
            $accountId = (int)($row['account_id'] ?? 0);

            $this->db->exec("SET FOREIGN_KEY_CHECKS = 0");
            $this->xoaDuLieuConNguoiThue($id);

            if ($accountId > 0) {
                $chk = $this->db->prepare("SELECT COUNT(*) FROM nguoi_thue WHERE account_id = ?");
                $chk->execute([$accountId]);
                if ((int)$chk->fetchColumn() === 0) {
                    $this->xoaDuLieuConAccount($accountId);
                    $this->db->prepare("DELETE FROM account WHERE id = ? AND vai_tro = 'user'")->execute([$accountId]);
                }
            }
            $this->db->exec("SET FOREIGN_KEY_CHECKS = 1");
            return true;
        } catch (Throwable $e) {
            try { $this->db->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (Throwable $ex) {}
            error_log('xoaHoSoVaTaiKhoan: ' . $e->getMessage());
            return false;
        }
    }

    private function ensureAccountLifecycleColumns(): void {
        $columns = [
            'account_status' => "ENUM('dang_hoat_dong','ngung_hoat_dong','luu_tru') NOT NULL DEFAULT 'dang_hoat_dong'",
            'account_status_changed_at' => 'DATETIME NULL',
            'account_status_reason' => 'VARCHAR(255) NULL',
        ];

        foreach ($columns as $column => $definition) {
            $s = $this->db->prepare("SHOW COLUMNS FROM account LIKE ?");
            $s->execute([$column]);
            if (!$s->fetch()) {
                $this->db->exec("ALTER TABLE account ADD COLUMN {$column} {$definition}");
            }
        }
    }

    // Lấy danh sách người thuê kèm thông tin phòng/HĐ hiện tại
    public function getAll(string $kw = ''): array {
        $sql = "SELECT nt.*,
                    a.account_status,
                    a.account_status_reason,
                    hd.id          AS hop_dong_id,
                    hd.trang_thai  AS hd_trang_thai,
                    hd.ngay_ket_thuc,
                    hd.id          AS hd_id,
                    p.so_phong,
                    p.id           AS phong_id,
                    k.ten_khu
                FROM nguoi_thue nt
                LEFT JOIN account a
                    ON a.id = nt.account_id
                LEFT JOIN hop_dong hd
                    ON hd.nguoi_thue_id = nt.id AND hd.trang_thai = 'hieu_luc'
                LEFT JOIN phong p   ON hd.phong_id = p.id
                LEFT JOIN khu_tro k ON p.khu_id = k.id";
        if ($kw) {
            $sql .= " WHERE nt.ho_ten LIKE ?
                       OR nt.cccd LIKE ?
                       OR nt.sdt LIKE ?
                       OR nt.dia_chi LIKE ?
                       OR a.username LIKE ?
                       OR a.email LIKE ?
                       OR p.so_phong LIKE ?
                       OR k.ten_khu LIKE ?";
            $s = $this->db->prepare($sql . " ORDER BY nt.ho_ten");
            $k = "%$kw%";
            $s->execute([$k, $k, $k, $k, $k, $k, $k, $k]);
        } else {
            $s = $this->db->query($sql . " ORDER BY nt.ho_ten");
        }
        return $s->fetchAll();
    }

    public function quickSearch(string $kw, int $limit = 8): array {
        $kw = trim($kw);
        if ($kw === '') return [];

        $sql = "SELECT * FROM (
                SELECT
                    'tenant' AS result_type,
                    nt.id,
                    nt.id AS nguoi_thue_id,
                    NULL AS nguoi_o_cung_id,
                    nt.ho_ten, nt.sdt, nt.cccd, nt.dia_chi,
                    hd.id AS hop_dong_id, hd.trang_thai AS hd_trang_thai,
                    hd.ngay_bat_dau, hd.ngay_ket_thuc,
                    p.id AS phong_id, p.so_phong,
                    k.ten_khu,
                    a.username, a.email AS account_email,
                    1 AS la_chu_hop_dong
                FROM nguoi_thue nt
                LEFT JOIN account a ON a.id = nt.account_id
                LEFT JOIN hop_dong hd ON hd.nguoi_thue_id = nt.id AND hd.trang_thai = 'hieu_luc'
                LEFT JOIN phong p ON hd.phong_id = p.id
                LEFT JOIN khu_tro k ON p.khu_id = k.id
                WHERE nt.ho_ten LIKE ?
                   OR nt.sdt LIKE ?
                   OR nt.cccd LIKE ?
                   OR nt.dia_chi LIKE ?
                   OR a.username LIKE ?
                   OR a.email LIKE ?
                   OR p.so_phong LIKE ?
                   OR k.ten_khu LIKE ?
                UNION ALL
                SELECT
                    'roommate' AS result_type,
                    ntp.id AS id,
                    hd.nguoi_thue_id,
                    ntp.id AS nguoi_o_cung_id,
                    ntp.ho_ten, ntp.sdt, ntp.cccd, ntp.que_quan AS dia_chi,
                    hd.id AS hop_dong_id, hd.trang_thai AS hd_trang_thai,
                    hd.ngay_bat_dau, hd.ngay_ket_thuc,
                    p.id AS phong_id, p.so_phong,
                    k.ten_khu,
                    NULL AS username, NULL AS account_email,
                    ntp.la_chu_hop_dong
                FROM nguoi_thue_phong ntp
                JOIN hop_dong hd ON hd.id = ntp.hop_dong_id
                LEFT JOIN phong p ON ntp.phong_id = p.id
                LEFT JOIN khu_tro k ON p.khu_id = k.id
                WHERE ntp.la_chu_hop_dong = 0
                  AND (
                    ntp.ho_ten LIKE ?
                    OR ntp.sdt LIKE ?
                    OR ntp.cccd LIKE ?
                    OR ntp.que_quan LIKE ?
                    OR p.so_phong LIKE ?
                    OR k.ten_khu LIKE ?
                  )
                ) results
                ORDER BY
                    CASE
                        WHEN ho_ten LIKE ? THEN 0
                        WHEN so_phong LIKE ? THEN 1
                        WHEN sdt LIKE ? THEN 2
                        ELSE 3
                    END,
                    result_type,
                    ho_ten
                LIMIT " . max(1, min(20, $limit));

        $like = "%$kw%";
        $prefix = "$kw%";
        $s = $this->db->prepare($sql);
        $s->execute([
            $like, $like, $like, $like, $like, $like, $like, $like,
            $like, $like, $like, $like, $like, $like,
            $prefix, $prefix, $prefix
        ]);
        return $s->fetchAll();
    }

    public function getById(int $id): array|false {
        $s = $this->db->prepare(
            "SELECT nt.*,
                    hd.id AS hop_dong_id, hd.trang_thai AS hd_trang_thai,
                    hd.ngay_ket_thuc, p.so_phong, p.id AS phong_id, k.ten_khu
             FROM nguoi_thue nt
             LEFT JOIN hop_dong hd ON hd.nguoi_thue_id=nt.id AND hd.trang_thai='hieu_luc'
             LEFT JOIN phong p ON hd.phong_id=p.id
             LEFT JOIN khu_tro k ON p.khu_id=k.id
             WHERE nt.id=?"
        );
        $s->execute([$id]);
        return $s->fetch();
    }

    public function create(string $ho_ten, string $cccd, string $sdt, string $dia_chi): bool {
        $s = $this->db->prepare(
            "INSERT INTO nguoi_thue (ho_ten,cccd,sdt,dia_chi) VALUES(?,?,?,?)"
        );
        return $s->execute([$ho_ten, $cccd, $sdt, $dia_chi]);
    }

    public function getLastId(): int {
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, string $ho_ten, string $cccd, string $sdt, string $dia_chi, string $avatar = ''): bool {
        $s = $this->db->prepare(
            "UPDATE nguoi_thue SET ho_ten=?,cccd=?,sdt=?,dia_chi=?,avatar=? WHERE id=?"
        );
        return $s->execute([$ho_ten, $cccd, $sdt, $dia_chi, $avatar, $id]);
    }

    // Xóa người thuê và tài khoản đi kèm (xóa sạch cả bảng con và giải phóng phòng nếu có)
    public function delete(int $id): bool {
        return $this->xoaHoSoVaTaiKhoan($id);
    }

    // Xóa cứng - dùng khi xóa HĐ
    public function forceDelete(int $id): bool {
        $this->xoaHoSoVaTaiKhoan($id);
        return true;
    }

    public function getByAccountId(int $account_id): array|false {
        $s = $this->db->prepare(
            "SELECT nt.*,
                    hd.id AS hop_dong_id, hd.trang_thai AS hd_trang_thai,
                    hd.ngay_bat_dau, hd.ngay_ket_thuc, hd.tien_coc, hd.ghi_chu,
                    p.so_phong, p.id AS phong_id, p.gia,
                    k.ten_khu
             FROM nguoi_thue nt
             LEFT JOIN hop_dong hd ON hd.nguoi_thue_id=nt.id AND hd.trang_thai='hieu_luc'
             LEFT JOIN phong p ON hd.phong_id=p.id
             LEFT JOIN khu_tro k ON p.khu_id=k.id
             WHERE nt.account_id=?
             ORDER BY hd.id IS NULL, hd.id DESC, nt.id DESC
             LIMIT 1"
        );
        $s->execute([$account_id]);
        $result = $s->fetch();
        if ($result && !empty($result['hop_dong_id'])) {
            return $result;
        }

        // Người ở cùng không nằm trong bảng nguoi_thue (chủ hợp đồng).
        // Tìm hợp đồng của họ qua hồ sơ người ở cùng và khớp tài khoản
        // theo CCCD, số điện thoại hoặc họ tên.
        $fallback = $this->db->prepare(
            "SELECT COALESCE(na.id, 0) AS id,
                    ntp.ho_ten, ntp.cccd, ntp.sdt, ntp.ngay_sinh, ntp.gioi_tinh,
                    ntp.que_quan AS dia_chi, ntp.avatar, a.id AS account_id,
                    hd.id AS hop_dong_id, hd.trang_thai AS hd_trang_thai,
                    hd.ngay_bat_dau, hd.ngay_ket_thuc, hd.tien_coc, hd.ghi_chu,
                    p.so_phong, p.id AS phong_id, p.gia,
                    k.ten_khu
             FROM account a
             LEFT JOIN nguoi_thue na ON na.account_id = a.id
             JOIN nguoi_thue_phong ntp ON
                    (na.id IS NOT NULL AND ntp.cccd <> '' AND na.cccd <> '' AND ntp.cccd = na.cccd)
                 OR (na.id IS NOT NULL AND ntp.sdt <> '' AND na.sdt <> '' AND ntp.sdt = na.sdt)
                 OR (na.id IS NOT NULL AND LOWER(TRIM(ntp.ho_ten)) = LOWER(TRIM(na.ho_ten)))
                 OR (a.sdt <> '' AND ntp.sdt <> '' AND a.sdt = ntp.sdt)
                 OR (LOWER(TRIM(ntp.ho_ten)) = LOWER(TRIM(a.ho_ten)))
             JOIN hop_dong hd ON hd.id = ntp.hop_dong_id
                            AND hd.trang_thai = 'hieu_luc'
             JOIN phong p ON p.id = hd.phong_id
             LEFT JOIN khu_tro k ON k.id = p.khu_id
             WHERE a.id = ?
             ORDER BY
                CASE
                    WHEN ntp.cccd <> '' AND na.cccd <> '' AND ntp.cccd = na.cccd THEN 0
                    WHEN ntp.sdt <> '' AND na.sdt <> '' AND ntp.sdt = na.sdt THEN 1
                    WHEN a.sdt <> '' AND ntp.sdt <> '' AND a.sdt = ntp.sdt THEN 2
                    WHEN LOWER(TRIM(ntp.ho_ten)) = LOWER(TRIM(a.ho_ten)) THEN 3
                    ELSE 4
                END,
                hd.id DESC
             LIMIT 1"
        );
        $fallback->execute([$account_id]);
        return $fallback->fetch() ?: $result;
    }

    /**
     * Hợp đồng đang hiệu lực mà tài khoản này được ghi là NGƯỜI Ở CÙNG (không phải người đứng tên).
     * Khớp theo CCCD hoặc số điện thoại (khác rỗng) của tài khoản / hồ sơ người thuê với người ở cùng trong hợp đồng.
     * Trả 0 nếu không có. Dùng để cho người ở cùng XEM hợp đồng (chỉ xem).
     */
    public function getHopDongIdNguoiOCung(int $account_id): int {
        $s = $this->db->prepare(
            "SELECT ntp.hop_dong_id
             FROM nguoi_thue_phong ntp
             JOIN hop_dong hd ON hd.id = ntp.hop_dong_id AND hd.trang_thai = 'hieu_luc'
             WHERE ntp.la_chu_hop_dong = 0
               AND (
                    (ntp.cccd <> '' AND ntp.cccd IN (SELECT cccd FROM nguoi_thue WHERE account_id = ? AND cccd <> ''))
                 OR (ntp.sdt  <> '' AND ntp.sdt  IN (SELECT sdt  FROM nguoi_thue WHERE account_id = ? AND sdt  <> ''))
                 OR (ntp.sdt  <> '' AND ntp.sdt  IN (SELECT sdt  FROM account    WHERE id = ?         AND sdt  <> ''))
               )
             ORDER BY hd.id DESC
             LIMIT 1"
        );
        $s->execute([$account_id, $account_id, $account_id]);
        return (int)$s->fetchColumn();
    }

    /**
     * Hợp đồng đang hiệu lực mà tài khoản này được ghi là NGƯỜI Ở CÙNG (không phải người đứng tên).
     * Khớp theo CCCD hoặc số điện thoại (khác rỗng) của tài khoản / hồ sơ người thuê với người ở cùng trong hợp đồng.
     * Trả 0 nếu không có. Dùng để cho người ở cùng XEM hợp đồng (chỉ xem).
     */
    public function getHopDongIdNguoiOCung(int $account_id): int {
        $s = $this->db->prepare(
            "SELECT ntp.hop_dong_id
             FROM nguoi_thue_phong ntp
             JOIN hop_dong hd ON hd.id = ntp.hop_dong_id AND hd.trang_thai = 'hieu_luc'
             WHERE ntp.la_chu_hop_dong = 0
               AND (
                    (ntp.cccd <> '' AND ntp.cccd IN (SELECT cccd FROM nguoi_thue WHERE account_id = ? AND cccd <> ''))
                 OR (ntp.sdt  <> '' AND ntp.sdt  IN (SELECT sdt  FROM nguoi_thue WHERE account_id = ? AND sdt  <> ''))
                 OR (ntp.sdt  <> '' AND ntp.sdt  IN (SELECT sdt  FROM account    WHERE id = ?         AND sdt  <> ''))
               )
             ORDER BY hd.id DESC
             LIMIT 1"
        );
        $s->execute([$account_id, $account_id, $account_id]);
        return (int)$s->fetchColumn();
    }

    public function linkAccount(int $id, ?int $account_id): bool {
        $s = $this->db->prepare("UPDATE nguoi_thue SET account_id=? WHERE id=?");
        return $s->execute([$account_id ?: null, $id]);
    }

    public function count(): int {
        return (int)$this->db->query("SELECT COUNT(*) FROM nguoi_thue")->fetchColumn();
    }

    public function countDangThue(): int {
        return (int)$this->db->query(
            "SELECT COUNT(DISTINCT nguoi_thue_id) FROM hop_dong WHERE trang_thai='hieu_luc'"
        )->fetchColumn();
    }
}
