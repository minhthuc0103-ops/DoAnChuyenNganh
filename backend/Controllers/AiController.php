<?php

require_once __DIR__ . '/../config/ai.php';

class AiController
{
    /**
     * API Chat chính của RoomManager AI
     */
    public function chat()
    {
        header('Content-Type: application/json; charset=utf-8');
        $input   = json_decode(file_get_contents('php://input'), true);
        $message = trim($input['message'] ?? '');
        if (!$message) {
            echo json_encode(['ok' => false, 'message' => 'Tin nhắn trống']);
            exit;
        }

        try {
            $db = Database::getInstance();
            $reply = $this->processMessage($db, $message);
            echo json_encode(['ok' => true, 'reply' => $reply], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            error_log('AI Chat Exception: ' . $e->getMessage());
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Xóa lịch sử chat của phiên hiện tại
     */
    public function clear()
    {
        $_SESSION['ai_history'] = [];
        try {
            $db = Database::getInstance();
            $sessId = session_id() ?: 'guest';
            $db->prepare("DELETE FROM ai_messages WHERE session_id = ?")->execute([$sessId]);
        } catch (\Throwable $e) {}

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        exit;
    }

    /**
     * Quy trình xử lý tin nhắn đa tầng:
     * 1. Chuẩn hóa tiếng Việt không dấu một lần
     * 2. Tầng 1: Rule-based & SQL nội bộ (chính xác 100%, 0 delay, 0 cost)
     * 3. Tầng 2: Kho tri thức ai_knowledge (BM25 ranking + pre-filter SQL)
     * 4. Tầng 3: LLM thông minh làm lớp dự phòng (Gemini/Claude/OpenAI) kèm Live Context & Lịch sử
     * 5. Tầng 4: Lưu vào ai_unknown & phản hồi hướng dẫn
     */
    private function processMessage(PDO $db, string $message): string
    {
        $normMsg = self::normalize($message);

        // Chế độ ép buộc dùng riêng 1 LLM (nếu cấu hình)
        if (AI_PROVIDER === 'claude') {
            $reply = $this->callClaudeWithContext($db, $message);
            $this->saveHistoryTurn($db, 'user', $message);
            $this->saveHistoryTurn($db, 'assistant', $reply);
            return $reply;
        }
        if (AI_PROVIDER === 'gemini') {
            $reply = $this->callGeminiWithContext($db, $message);
            $this->saveHistoryTurn($db, 'user', $message);
            $this->saveHistoryTurn($db, 'assistant', $reply);
            return $reply;
        }
        if (AI_PROVIDER === 'openai') {
            $reply = $this->callOpenAIWithContext($db, $message);
            $this->saveHistoryTurn($db, 'user', $message);
            $this->saveHistoryTurn($db, 'assistant', $reply);
            return $reply;
        }

        // TẦNG 1: Logic dữ liệu chính xác nội bộ (SQL + Rules)
        $localReply = $this->localAI($db, $message, $normMsg);
        if ($localReply !== null) {
            $this->saveHistoryTurn($db, 'user', $message);
            $this->saveHistoryTurn($db, 'assistant', $localReply);
            return $localReply;
        }

        // TẦNG 2: Tìm trong kho kiến thức ai_knowledge (BM25 Ranking + Pre-filter)
        $knowledgeReply = $this->searchKnowledge($db, $message, $normMsg);
        if ($knowledgeReply !== null) {
            $this->saveHistoryTurn($db, 'user', $message);
            $this->saveHistoryTurn($db, 'assistant', $knowledgeReply);
            return $knowledgeReply;
        }

        // TẦNG 3: LLM thật (Gemini / Claude / OpenAI) làm lớp dự phòng thông minh
        if (AI_PROVIDER === 'hybrid' || $this->hasAnyLlmKey()) {
            $llmReply = $this->fallbackToLLM($db, $message);
            if ($llmReply !== null) {
                $this->saveHistoryTurn($db, 'user', $message);
                $this->saveHistoryTurn($db, 'assistant', $llmReply);
                return $llmReply;
            }
        }

        // TẦNG 4: Lưu lại câu hỏi chưa có lời giải & hướng dẫn người dùng
        $accountId = (int)($_SESSION['user_id'] ?? 0);
        $hoTen = $_SESSION['ho_ten'] ?? $_SESSION['user'] ?? 'bạn';
        $this->saveUnknown($db, $message, $accountId, $hoTen);

        $defaultReply = "🤔 Tôi chưa có dữ liệu chính xác cho câu hỏi này.\n\n"
                      . "Mình đã ghi nhận lại câu hỏi để quản trị viên cập nhật thêm!\n\n"
                      . "💡 Bạn có thể hỏi nhanh về:\n"
                      . "• \"Phòng trống\" · \"Giá phòng\"\n"
                      . "• \"Tiền tháng này\" · \"Hợp đồng của tôi\"\n"
                      . "• \"Đơn giá điện nước\" · \"Nội quy\"\n"
                      . "• \"Giúp\" — Xem tất cả các câu hỏi hỗ trợ";

        $this->saveHistoryTurn($db, 'user', $message);
        $this->saveHistoryTurn($db, 'assistant', $defaultReply);
        return $defaultReply;
    }

    private function hasAnyLlmKey(): bool
    {
        return (defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '' && !str_starts_with(GEMINI_API_KEY, 'AIzaSy...'))
            || (defined('CLAUDE_API_KEY') && CLAUDE_API_KEY !== '' && !str_starts_with(CLAUDE_API_KEY, 'sk-ant-xxx'))
            || (defined('OPENAI_API_KEY') && OPENAI_API_KEY !== '' && !str_starts_with(OPENAI_API_KEY, 'sk-xxx'));
    }

    // ═══════════════════════════════════════════════════
    //  TẦNG 1: LOCAL AI — Xử lý các câu có dữ liệu chính xác
    // ═══════════════════════════════════════════════════
    private function localAI(PDO $db, string $message, string $normMsg): ?string
    {
        $vaiTro    = $_SESSION['vai_tro']  ?? 'user';
        $accountId = (int)($_SESSION['user_id'] ?? 0);
        $hoTen     = $_SESSION['ho_ten']   ?? $_SESSION['user'] ?? 'bạn';
        $isAdmin   = in_array($vaiTro, ['quan_ly', 'chu_tro'], true);
        $myInfo    = $this->getMyInfo($db, $accountId, $vaiTro);

        // ═══ CHÀO HỎI ═══
        if ($this->match($normMsg, ['xin chao', 'hello', 'chao ban', 'hey', 'alo', 'chao ai', 'hi'])) {
            return "Xin chào $hoTen! 👋\nTôi là trợ lý AI của RoomManager.\n\nTôi có thể giúp bạn:\n• Tra cứu hóa đơn, hợp đồng\n• Thông tin phòng, khu trọ\n• Nội quy, dịch vụ, đơn giá\n• Và nhiều câu hỏi khác...\n\nGõ \"giúp\" để xem danh sách gợi ý nhé!";
        }

        // ═══ CẢM ƠN ═══
        if ($this->match($normMsg, ['cam on', 'thanks', 'thank you', 'ok ban', 'oke', 'cam on nhe'])) {
            return "Không có gì $hoTen! 😊 Nếu cần hỗ trợ thêm cứ nhắn mình nhé.";
        }

        // ═══ TIỀN PHÒNG / HÓA ĐƠN CỦA TÔI (NGƯỜI THUÊ) ═══
        if ($this->match($normMsg, [
            'tien phong toi', 'tien thang nay', 'hoa don cua toi', 'hoa don thang',
            'tien thang toi', 'toi no', 'toi chua dong', 'tong chi phi',
            'chi phi thang', 'tong tien thang', 'toi phai dong', 'bao nhieu tien',
            'thang nay bao nhieu', 'chi phi cua toi', 'tien dien nuoc toi'
        ])) {
            if (!$myInfo || empty($myInfo['phong_id'])) {
                return "Bạn chưa được liên kết với phòng nào. Vui lòng liên hệ quản lý để kiểm tra hợp đồng.";
            }
            $thang = (int)date('m'); $nam = (int)date('Y');
            $s = $db->prepare("SELECT * FROM hoa_don WHERE phong_id=? AND thang=? AND nam=? LIMIT 1");
            $s->execute([$myInfo['phong_id'], $thang, $nam]);
            $hd = $s->fetch(PDO::FETCH_ASSOC);
            if (!$hd) return "📄 Chưa có hóa đơn tháng $thang/$nam cho phòng {$myInfo['so_phong']}. Quản lý sẽ chốt và gửi hóa đơn sớm.";
            $tt = $hd['trang_thai'] === 'da_tt' ? '✅ Đã thanh toán' : '❌ Chưa thanh toán';
            return "🧾 Hóa đơn tháng $thang/$nam — Phòng {$myInfo['so_phong']}:\n\n"
                 . "• Tiền phòng: " . number_format($hd['tien_phong']) . "đ\n"
                 . "• Tiền điện (" . $hd['chi_so_dien_cu'] . "→" . $hd['chi_so_dien_moi'] . " kWh): " . number_format($hd['tien_dien']) . "đ\n"
                 . "• Tiền nước (" . $hd['chi_so_nuoc_cu'] . "→" . $hd['chi_so_nuoc_moi'] . " m³): " . number_format($hd['tien_nuoc']) . "đ\n"
                 . "━━━━━━━━━━━━━━\n"
                 . "💰 Tổng cộng: " . number_format($hd['tong_tien']) . "đ\n"
                 . "Trạng thái: $tt";
        }

        // ═══ HỢP ĐỒNG CỦA TÔI ═══
        if ($this->match($normMsg, ['hop dong cua toi', 'hd cua toi', 'con bao lau', 'het han chua', 'ngay het han', 'han hop dong', 'thoi han hop dong'])) {
            if (!$myInfo || empty($myInfo['hop_dong_id'])) {
                return "Bạn hiện không có hợp đồng hiệu lực. Liên hệ quản lý để ký hợp đồng mới.";
            }
            $kt   = strtotime($myInfo['ngay_ket_thuc']);
            $diff = (int)ceil(($kt - time()) / 86400);
            $icon = $diff > 30 ? '✅' : ($diff > 0 ? '⚠' : '❌');
            return "$icon Hợp đồng phòng {$myInfo['so_phong']}:\n\n"
                 . "• Bắt đầu: " . date('d/m/Y', strtotime($myInfo['ngay_bat_dau'])) . "\n"
                 . "• Kết thúc: " . date('d/m/Y', $kt) . "\n"
                 . ($diff > 0
                     ? "• Còn lại: $diff ngày\n"
                     : "• Đã quá hạn " . abs($diff) . " ngày!\n")
                 . "• Tiền cọc: " . number_format($myInfo['tien_coc']) . "đ\n\n"
                 . ($diff <= 30 && $diff > 0 ? "⚠ Sắp hết hạn! Liên hệ quản lý để làm thủ tục gia hạn." : "");
        }

        // ═══ PHÒNG TÔI ĐANG Ở ═══
        if ($this->match($normMsg, ['phong toi', 'phong cua toi', 'toi o phong', 'toi dang thue', 'so phong cua toi', 'so phong hien tai', 'phong so may', 'toi o phong nao', 'phong toi la', 'minh o phong'])) {
            if (!$myInfo || empty($myInfo['so_phong'])) {
                return "Bạn chưa được liên kết với phòng nào trong hệ thống.";
            }
            return "🏠 Thông tin phòng của bạn:\n\n"
                 . "• Số phòng: " . $myInfo['so_phong'] . "\n"
                 . "• Khu: " . ($myInfo['ten_khu'] ?? '—') . "\n"
                 . "• Giá thuê: " . number_format($myInfo['gia']) . "đ/tháng\n"
                 . (!empty($myInfo['dien_tich']) ? "• Diện tích: {$myInfo['dien_tich']} m²\n" : "")
                 . "• Địa chỉ: " . ($myInfo['dia_chi_khu'] ?? '—');
        }

        // ═══ XE CỦA TÔI ═══
        if ($this->match($normMsg, ['xe cua toi', 'xe toi dang ky', 'bien so xe toi', 'xe toi'])) {
            if (!$myInfo || empty($myInfo['hop_dong_id'])) {
                return "Bạn chưa có hợp đồng hiệu lực nên chưa có xe đăng ký.";
            }
            $s = $db->prepare("SELECT * FROM xe WHERE hop_dong_id=?");
            $s->execute([$myInfo['hop_dong_id']]);
            $xeList = $s->fetchAll(PDO::FETCH_ASSOC);
            if (empty($xeList)) return "🚗 Bạn chưa đăng ký xe nào. Hãy liên hệ quản lý để thêm xe vào phòng.";
            $result = "🚗 Xe của bạn đang đăng ký:\n\n";
            $loaiLabel = ['xe_may'=>'Xe máy','xe_dien'=>'Xe điện','xe_dap'=>'Xe đạp'];
            foreach ($xeList as $x) {
                $result .= "• {$x['bien_so']} — " . ($loaiLabel[$x['loai_xe']] ?? $x['loai_xe']);
                if ($x['mau_sac']) $result .= " ({$x['mau_sac']})";
                $result .= "\n";
            }
            $result .= "\nPhí giữ xe: 100.000đ/xe/tháng";
            return $result;
        }

        // ═══ DỊCH VỤ, TIỆN ÍCH, WIFI ═══
        if ($this->match($normMsg, ['wifi', 'mat khau wifi', 'pass wifi', 'password wifi', 'internet'])) {
            return "📶 Thông tin Wifi:\n\n• Mạng phủ sóng toàn bộ khuôn viên khu trọ\n• Phí dịch vụ: 150.000đ/phòng/tháng (đã gồm wifi, rác, vệ sinh)\n• Mật khẩu: Vui lòng xem bảng tin hành lang hoặc liên hệ quản lý\n📞 " . $this->getSdtQuanLy($db);
        }

        if ($this->match($normMsg, ['phi dich vu', 'phi wifi', 'phi rac', 'phi ve sinh', 'dich vu'])) {
            return "💡 Phí dịch vụ hàng tháng:\n\n• Wifi + Rác + Vệ sinh chung: 150.000đ/phòng/tháng\n• Giữ xe: 100.000đ/xe/tháng\n\nCác khoản phí này được tổng hợp minh bạch trong hóa đơn hàng tháng.";
        }

        if ($this->match($normMsg, ['gio dong cong', 'dong cong', 'mo cong', 'gio cong', 'ra vao', 'khoa cong'])) {
            return "🚪 Giờ giấc ra vào:\n\n• Cổng chính mở: 05:00 — 23:00 hàng ngày\n• Sau 23h: Cổng tự động khóa, cư dân sử dụng khóa vân tay cửa phụ để ra vào\n• Đảm bảo khép cổng cẩn thận sau khi đi qua.\n📞 " . $this->getSdtQuanLy($db);
        }

        if ($this->match($normMsg, ['lien he', 'so dien thoai quan ly', 'sdt quan ly', 'goi cho quan ly', 'contact', 'lien lac'])) {
            $ql = $db->query("SELECT ho_ten, sdt, email FROM account WHERE vai_tro IN ('quan_ly','chu_tro') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$ql) return "Vui lòng liên hệ trực tiếp với quản lý khu trọ.";
            return "📞 Thông tin liên hệ quản lý:\n\n• Họ tên: {$ql['ho_ten']}\n• SĐT: {$ql['sdt']}\n• Email: " . ($ql['email'] ?? '—') . "\n\nGiờ làm việc: 7h00 – 21h30 hàng ngày.";
        }

        if ($this->match($normMsg, ['dia chi', 'khu tro o dau', 'o dau', 'dia diem'])) {
            $rows = $db->query("SELECT ten_khu, dia_chi FROM khu_tro ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) return "Vui lòng liên hệ quản lý để biết địa chỉ khu trọ.";
            $result = "📍 Địa chỉ khu trọ:\n\n";
            foreach ($rows as $r) {
                $result .= "• {$r['ten_khu']}: " . ($r['dia_chi'] ?? '—') . "\n";
            }
            return $result;
        }

        // ═══ QUY TRÌNH THUÊ, TRẢ, CỌC ═══
        if ($this->match($normMsg, ['thue phong', 'dat phong', 'quy trinh thue', 'muon thue', 'cach thue'])) {
            return "📋 Quy trình thuê phòng:\n\n1. Xem phòng thực tế hoặc qua ảnh/video\n2. Đặt cọc giữ phòng (thường 1 tháng tiền phòng)\n3. Ký hợp đồng thuê và cung cấp CCCD đăng ký tạm trú\n4. Thanh toán tiền phòng tháng đầu\n5. Bàn giao chìa khóa & đăng ký vân tay\n\n📞 " . $this->getSdtQuanLy($db);
        }

        if ($this->match($normMsg, ['tra phong', 'don ra', 'chuyen di', 'ngung hop dong', 'huy hop dong'])) {
            return "📦 Quy trình trả phòng:\n\n• Báo trước cho quản lý tối thiểu 30 ngày\n• Dọn dẹp vệ sinh phòng sạch sẽ trước khi bàn giao\n• Chốt chỉ số điện nước và thanh toán các khoản còn lại\n• Nghiệm thu hiện trạng và nhận lại tiền cọc\n\n⚠ Chú ý: Trả phòng đột xuất không báo trước sẽ không được hoàn cọc theo hợp đồng.";
        }

        if ($this->match($normMsg, ['tien coc', 'coc', 'dat coc', 'hoan coc', 'lay lai coc'])) {
            if ($myInfo && !empty($myInfo['tien_coc'])) {
                return "💰 Tiền cọc phòng {$myInfo['so_phong']} của bạn: " . number_format($myInfo['tien_coc']) . "đ\n\n"
                     . "Điều kiện hoàn cọc khi trả phòng:\n• Báo trước tối thiểu 30 ngày\n• Không vi phạm hợp đồng hoặc hư hỏng tài sản\n• Hoàn tất các hóa đơn điện nước.";
            }
            return "💰 Tiền cọc phòng:\n\n• Mức cọc: Bằng 1 tháng tiền thuê phòng\n• Tiền cọc được hoàn lại 100% khi kết thúc hợp đồng đúng hạn và bàn giao phòng nguyên vẹn.\n📞 " . $this->getSdtQuanLy($db);
        }

        if ($this->match($normMsg, ['thanh toan', 'dong tien', 'tra tien', 'cach dong', 'chuyen khoan', 'qr'])) {
            return "💳 Phương thức thanh toán tiền phòng:\n\n1. Chuyển khoản ngân hàng: Quét mã VietQR trên trang Hóa đơn\n2. Ví điện tử: MoMo hoặc VNPay\n3. Tiền mặt: Đóng trực tiếp cho quản lý\n\n📅 Thời hạn: Từ mùng 1 đến mùng 5 hàng tháng.\n📞 " . $this->getSdtQuanLy($db);
        }

        // ═══ DANH SÁCH XE (QUẢN LÝ / NGƯỜI THUÊ) ═══
        if ($this->match($normMsg, ['gui xe', 'bai xe', 'phi xe', 'dang ky xe', 'thong tin xe', 'danh sach xe', 'bien so'])) {
            if ($vaiTro === 'user') {
                return "🚗 Thông tin gửi xe:\n\n• Phí giữ xe: 100.000đ/xe/tháng\n• Bãi xe có camera an ninh 24/7\n• Đăng ký xe mới: Liên hệ quản lý\n• Xem xe của bạn: Nhắn \"xe của tôi\"\n📞 " . $this->getSdtQuanLy($db);
            }
            $rows = $db->query("
                SELECT x.bien_so, x.loai_xe, x.mau_sac, p.so_phong, k.ten_khu
                FROM xe x
                JOIN phong p ON x.phong_id = p.id
                LEFT JOIN khu_tro k ON p.khu_id = k.id
                ORDER BY p.so_phong
            ")->fetchAll(PDO::FETCH_ASSOC);
            $loaiLabel = ['xe_may'=>'Xe máy','xe_dien'=>'Xe điện','xe_dap'=>'Xe đạp'];
            if (empty($rows)) return "Chưa có xe nào được đăng ký.";
            $result = "🚗 Danh sách xe đang đăng ký: " . count($rows) . " xe\n\n";
            foreach ($rows as $x) {
                $result .= "• [{$x['so_phong']}] {$x['bien_so']} — " . ($loaiLabel[$x['loai_xe']] ?? $x['loai_xe']);
                if ($x['mau_sac']) $result .= " ({$x['mau_sac']})";
                $result .= "\n";
            }
            $result .= "\nPhí: 100.000đ/xe/tháng";
            return $result;
        }

        // ═══ PHÒNG TRỐNG ═══
        if ($this->match($normMsg, ['phong trong', 'con trong', 'phong nao trong', 'tim phong trong'])) {
            $rows = $db->query("SELECT p.so_phong, p.gia, p.dien_tich, p.so_nguoi, k.ten_khu FROM phong p LEFT JOIN khu_tro k ON p.khu_id=k.id WHERE p.trang_thai='trong' ORDER BY p.so_phong")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) return "Hiện tại khu trọ đã hết phòng trống. Bạn có thể để lại thông tin để quản lý liên hệ khi có người trả phòng.\n📞 " . $this->getSdtQuanLy($db);
            $result = "🏠 Hiện có " . count($rows) . " phòng trống:\n\n";
            foreach ($rows as $r) {
                $result .= "• Phòng {$r['so_phong']}";
                if ($r['ten_khu']) $result .= " ({$r['ten_khu']})";
                $result .= " — " . number_format($r['gia']) . "đ/tháng";
                if ($r['dien_tich']) $result .= " · {$r['dien_tich']}m²";
                if ($r['so_nguoi']) $result .= " · {$r['so_nguoi']} người";
                $result .= "\n";
            }
            return $result;
        }

        // ═══ GIÁ PHÒNG TỔNG QUAN ═══
        if ($this->match($normMsg, ['gia phong', 'bang gia', 'gia thue tat ca'])) {
            $rows = $db->query("SELECT so_phong, gia, trang_thai FROM phong ORDER BY gia")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) return "Chưa có phòng nào trong hệ thống.";
            $result = "💰 Bảng giá phòng:\n\n";
            foreach ($rows as $r) {
                $tt = $r['trang_thai'] === 'trong' ? '🟢' : ($r['trang_thai'] === 'dang_thue' ? '🔵' : '🟡');
                $result .= "$tt Phòng {$r['so_phong']}: " . number_format($r['gia']) . "đ/tháng\n";
            }
            $result .= "\n🟢 Còn trống · 🔵 Đang thuê · 🟡 Bảo trì";
            return $result;
        }

        // ═══ PHÒNG BẢO TRÌ ═══
        if ($this->match($normMsg, ['phong bao tri', 'bao tri', 'dang sua', 'phong hong'])) {
            $rows = $db->query("SELECT p.so_phong, k.ten_khu FROM phong p LEFT JOIN khu_tro k ON p.khu_id=k.id WHERE p.trang_thai='bao_tri'")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) return "🟢 Tuyệt vời! Hiện không có phòng nào đang phải bảo trì.";
            $result = "🟡 Phòng đang bảo trì (" . count($rows) . " phòng):\n\n";
            foreach ($rows as $r) { $result .= "• Phòng {$r['so_phong']}" . ($r['ten_khu'] ? " ({$r['ten_khu']})" : "") . "\n"; }
            return $result;
        }

        // ═══ TÌM PHÒNG CỤ THỂ (ví dụ "phòng 101", "phong a102") ═══
        if (preg_match('/phong\s*([a-z]?\d+)/i', $normMsg, $m)) {
            $soPhong = strtoupper($m[1]);
            $s = $db->prepare("SELECT p.*, k.ten_khu FROM phong p LEFT JOIN khu_tro k ON p.khu_id=k.id WHERE UPPER(p.so_phong)=?");
            $s->execute([$soPhong]);
            $p = $s->fetch(PDO::FETCH_ASSOC);
            if ($p) {
                $tt = ['trong'=>'🟢 Còn trống','dang_thue'=>'🔵 Đang thuê','bao_tri'=>'🟡 Bảo trì'];
                return "🏠 Thông tin Phòng {$p['so_phong']}:\n"
                     . "• Khu: " . ($p['ten_khu'] ?? '—') . "\n"
                     . "• Giá thuê: " . number_format($p['gia']) . "đ/tháng\n"
                     . "• Diện tích: " . ($p['dien_tich'] ?: '—') . " m²\n"
                     . "• Sức chứa: {$p['so_nguoi']} người\n"
                     . "• Trạng thái: " . ($tt[$p['trang_thai']] ?? $p['trang_thai']) . "\n"
                     . ($p['mo_ta'] ? "• Tiện ích: {$p['mo_ta']}" : "");
            }
        }

        // ═══ CÔNG NỢ (DÀNH CHO QUẢN LÝ) ═══
        if ($this->match($normMsg, ['cong no', 'chua thanh toan', 'phong nao chua dong', 'ai chua dong tien'])) {
            if (!$isAdmin) {
                return '🔒 Thông tin công nợ toàn khu chỉ dành cho quản lý xem.';
            }
            $rows = $db->query("SELECT hd.*, p.so_phong, nt.ho_ten FROM hoa_don hd JOIN phong p ON hd.phong_id=p.id LEFT JOIN hop_dong hopd ON hopd.phong_id=p.id AND hopd.trang_thai='hieu_luc' LEFT JOIN nguoi_thue nt ON nt.id=hopd.nguoi_thue_id WHERE hd.trang_thai='chua_tt' ORDER BY hd.nam DESC, hd.thang DESC")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) return "✅ Tất cả các phòng đã thanh toán đầy đủ hóa đơn.";
            $total = 0;
            $result = "⚠ Có " . count($rows) . " hóa đơn chưa thanh toán:\n\n";
            foreach ($rows as $r) {
                $result .= "• Phòng {$r['so_phong']}";
                if (!empty($r['ho_ten'])) $result .= " ({$r['ho_ten']})";
                $result .= " — T{$r['thang']}/{$r['nam']}: " . number_format($r['tong_tien']) . "đ\n";
                $total += $r['tong_tien'];
            }
            $result .= "\n💰 Tổng dư nợ: " . number_format($total) . "đ";
            return $result;
        }

        // ═══ HỢP ĐỒNG SẮP HẾT HẠN (QUẢN LÝ) ═══
        if ($this->match($normMsg, ['sap het han', 'hop dong het han', 'het han 30', 'het han thang nay'])) {
            if (!$isAdmin) {
                return '🔒 Chức năng này chỉ dành cho quản lý.';
            }
            $rows = $db->query("SELECT hd.*, p.so_phong, nt.ho_ten, nt.sdt FROM hop_dong hd JOIN phong p ON hd.phong_id=p.id JOIN nguoi_thue nt ON hd.nguoi_thue_id=nt.id WHERE hd.trang_thai='hieu_luc' AND hd.ngay_ket_thuc BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY hd.ngay_ket_thuc")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) return "✅ Không có hợp đồng nào sắp hết hạn trong 30 ngày tới.";
            $result = "⚠ Có " . count($rows) . " hợp đồng sắp hết hạn:\n\n";
            foreach ($rows as $r) {
                $days = (int)ceil((strtotime($r['ngay_ket_thuc']) - time()) / 86400);
                $result .= "• Phòng {$r['so_phong']} — {$r['ho_ten']}";
                if ($r['sdt']) $result .= " (📱{$r['sdt']})";
                $result .= " — còn $days ngày (" . date('d/m/Y', strtotime($r['ngay_ket_thuc'])) . ")\n";
            }
            return $result;
        }

        // ═══ THỐNG KÊ NGƯỜI THUÊ (QUẢN LÝ) ═══
        if ($this->match($normMsg, ['nguoi thue', 'khach thue', 'bao nhieu nguoi', 'danh sach nguoi thue'])) {
            if (!$isAdmin) {
                return '🔒 Chức năng này chỉ dành cho quản lý.';
            }
            $total  = (int)$db->query("SELECT COUNT(*) FROM nguoi_thue")->fetchColumn();
            $active = (int)$db->query("SELECT COUNT(DISTINCT nguoi_thue_id) FROM hop_dong WHERE trang_thai='hieu_luc'")->fetchColumn();
            return "👥 Thống kê người thuê:\n• Tổng hồ sơ: $total\n• Đang có hợp đồng: $active\n• Chưa có hợp đồng: " . ($total - $active);
        }

        // ═══ DOANH THU (QUẢN LÝ) ═══
        if ($this->match($normMsg, ['doanh thu', 'thu nhap', 'da thu', 'tong thu', 'so sanh thang', 'doanh thu thang truoc'])) {
            if (!$isAdmin) {
                return "🔒 Bạn không có quyền xem thông tin doanh thu. Chức năng này chỉ dành cho quản trị viên.";
            }
            $thang = (int)date('m'); $nam = (int)date('Y');
            $thangTruoc = $thang === 1 ? 12 : $thang - 1;
            $namTruoc   = $thang === 1 ? $nam - 1 : $nam;

            $s1 = $db->prepare("SELECT COALESCE(SUM(tong_tien),0) FROM hoa_don WHERE thang=? AND nam=? AND trang_thai='da_tt'");
            $s1->execute([$thang, $nam]); $dtThang = (float)$s1->fetchColumn();

            $s2 = $db->prepare("SELECT COALESCE(SUM(tong_tien),0) FROM hoa_don WHERE thang=? AND nam=? AND trang_thai='da_tt'");
            $s2->execute([$thangTruoc, $namTruoc]); $dtTruoc = (float)$s2->fetchColumn();

            $s3 = $db->prepare("SELECT COALESCE(SUM(tong_tien),0) FROM hoa_don WHERE nam=? AND trang_thai='da_tt'");
            $s3->execute([$nam]); $dtNam = (float)$s3->fetchColumn();

            $chenh = $dtThang - $dtTruoc;
            $icon  = $chenh >= 0 ? '↑' : '↓';

            return "💰 Báo cáo doanh thu:\n\n"
                 . "• Tháng $thang/$nam: " . number_format($dtThang) . "đ\n"
                 . "• Tháng $thangTruoc/$namTruoc: " . number_format($dtTruoc) . "đ\n"
                 . "• Chênh lệch: $icon " . number_format(abs($chenh)) . "đ\n"
                 . "━━━━━━━━━━━━━━\n"
                 . "• Lũy kế cả năm $nam: " . number_format($dtNam) . "đ";
        }

        // ═══ ĐƠN GIÁ ĐIỆN NƯỚC ═══
        if ($this->match($normMsg, ['gia dien', 'gia nuoc', 'don gia', 'dien bao nhieu', 'nuoc bao nhieu', 'tien dien', 'tien nuoc', 'dien nuoc', 'chi phi dien', 'chi phi nuoc'])) {
            $dg = $db->query("SELECT * FROM don_gia ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$dg) return "Chưa cài đặt đơn giá. Vui lòng liên hệ quản lý.";
            $result = "⚡ Đơn giá dịch vụ hiện tại:\n\n• Điện sinh hoạt: " . number_format($dg['gia_dien']) . "đ/kWh\n• Nước sinh hoạt: " . number_format($dg['gia_nuoc']) . "đ/m³\n• Dịch vụ chung (Wifi + Rác): 150.000đ/phòng/tháng\n• Giữ xe: 100.000đ/xe/tháng";
            if ($myInfo && !empty($myInfo['phong_id'])) {
                $thang = (int)date('m'); $nam = (int)date('Y');
                $s = $db->prepare("SELECT * FROM hoa_don WHERE phong_id=? AND thang=? AND nam=? LIMIT 1");
                $s->execute([$myInfo['phong_id'], $thang, $nam]);
                $hd = $s->fetch(PDO::FETCH_ASSOC);
                if ($hd) {
                    $result .= "\n\n📋 Tiêu thụ tháng $thang/$nam — Phòng {$myInfo['so_phong']}:\n"
                             . "• Điện (" . $hd['chi_so_dien_cu'] . " → " . $hd['chi_so_dien_moi'] . " kWh): " . number_format($hd['tien_dien']) . "đ\n"
                             . "• Nước (" . $hd['chi_so_nuoc_cu'] . " → " . $hd['chi_so_nuoc_moi'] . " m³): " . number_format($hd['tien_nuoc']) . "đ";
                }
            }
            return $result;
        }

        // ═══ NỘI QUY KHU TRỌ ═══
        if ($this->match($normMsg, ['noi quy', 'quy dinh', 'luat', 'quy tac', 'gio giac'])) {
            return "📋 Nội quy khu trọ RoomManager:\n\n"
                 . "1. 🔕 Giữ trật tự, không mở loa lớn sau 21h30\n"
                 . "2. 🚗 Để xe đúng vị trí vạch kẻ trong nhà xe\n"
                 . "3. 🧹 Vứt rác đúng nơi quy định, giữ vệ sinh hành lang\n"
                 . "4. 🐾 Không nuôi thú cưng gây ồn/mùi (trừ khi có giấy đồng ý)\n"
                 . "5. 🚫 Nghiêm cấm chất kích thích, cờ bạc, tệ nạn\n"
                 . "6. 📅 Báo trước tối thiểu 30 ngày nếu muốn trả phòng\n"
                 . "7. 💰 Đóng tiền phòng từ mùng 1 đến mùng 5 hàng tháng\n"
                 . "8. 📝 Khai báo lưu trú / CCCD đầy đủ theo pháp luật\n"
                 . "9. 👥 Khách ở lại qua đêm cần đăng ký với quản lý\n"
                 . "10. 🔧 Tự ý cải tạo phòng phải được chấp thuận trước.";
        }

        // ═══ GỢI Ý PHÒNG THEO NGÂN SÁCH ═══
        if (preg_match('/(\d[\d\.,]*)\s*(trieu|tr|k|nghin|ngan)/i', $normMsg, $m) &&
            $this->match($normMsg, ['ngan sach', 'tam', 'khoang', 'duoi', 'trong tam', 'phu hop', 'tim phong'])) {
            $num = (float)str_replace([',','.'], ['',''], $m[1]);
            $don = strtolower($m[2]);
            $budget = in_array($don, ['trieu','tr']) ? $num * 1000000 : $num * 1000;
            $s = $db->prepare("SELECT so_phong, gia, dien_tich FROM phong WHERE trang_thai='trong' AND gia <= ? ORDER BY gia DESC LIMIT 5");
            $s->execute([$budget]);
            $list = $s->fetchAll(PDO::FETCH_ASSOC);
            if (empty($list)) return "😔 Hiện không có phòng trống nào trong tầm giá " . number_format($budget) . "đ. Bạn hãy liên hệ quản lý để được tư vấn thêm.\n📞 " . $this->getSdtQuanLy($db);
            $result = "💡 Phòng phù hợp với ngân sách ~" . number_format($budget) . "đ:\n\n";
            foreach ($list as $r) {
                $result .= "• Phòng {$r['so_phong']}: " . number_format($r['gia']) . "đ/tháng";
                if ($r['dien_tich']) $result .= " · {$r['dien_tich']}m²";
                $result .= "\n";
            }
            $result .= "\n📞 Liên hệ xem phòng: " . $this->getSdtQuanLy($db);
            return $result;
        }

        // ═══ HƯỚNG DẪN LỆNH ═══
        if ($this->match($normMsg, ['giup', 'help', 'huong dan', 'lam gi', 'hoi gi', 'lenh'])) {
            $result = "🤖 Tôi có thể hỗ trợ bạn các thông tin sau:\n\n";
            if (!$isAdmin) {
                $result .= "👤 Về phòng của bạn:\n"
                         . "• \"Tiền tháng này\" — Xem hóa đơn chi tiết\n"
                         . "• \"Hợp đồng của tôi\" — Thời hạn & tiền cọc\n"
                         . "• \"Phòng tôi\" — Thông tin phòng hiện tại\n"
                         . "• \"Xe của tôi\" — Danh sách xe đăng ký\n\n";
            }
            $result .= "🏠 Phòng & Khu trọ:\n"
                     . "• \"Phòng trống\" — Danh sách phòng còn trống\n"
                     . "• \"Giá phòng\" — Bảng giá toàn bộ khu\n"
                     . "• \"Phòng 101\" — Xem chi tiết phòng cụ thể\n"
                     . "• \"Ngân sách 3 triệu\" — Gợi ý phòng phù hợp\n\n"
                     . "💡 Dịch vụ & Quy định:\n"
                     . "• \"Wifi\", \"Phí dịch vụ\", \"Giờ đóng cổng\"\n"
                     . "• \"Đơn giá\" — Đơn giá điện, nước, rác\n"
                     . "• \"Nội quy\", \"Thuê phòng\", \"Trả phòng\"\n"
                     . "• \"Liên hệ\" — SĐT quản lý trực tiếp\n";
            if ($isAdmin) {
                $result .= "\n📊 Dành cho Quản lý:\n"
                         . "• \"Công nợ\" — Hóa đơn chưa thanh toán\n"
                         . "• \"Doanh thu\" — Thống kê thu nhập tháng/năm\n"
                         . "• \"Sắp hết hạn\" — Hợp đồng cần gia hạn\n"
                         . "• \"Danh sách xe\" — Quản lý bãi xe\n";
            }
            return $result;
        }

        // Không khớp luật cứng nào -> Trả về null để chuyển sang Tầng 2 (Knowledge) & Tầng 3 (LLM)
        return null;
    }

    // ═══════════════════════════════════════════════════
    //  TẦNG 2: KHO KIẾN THỨC VỚI BM25 VÀ PRE-FILTER SQL
    // ═══════════════════════════════════════════════════
    private function searchKnowledge(PDO $db, string $msg, string $normMsg): ?string
    {
        try {
            $tokens = array_filter(explode(' ', $normMsg), fn($w) => mb_strlen($w) > 1);
            if (empty($tokens)) return null;

            // 1. Pre-filter bằng SQL: Chỉ lấy các bản ghi có chứa từ khóa liên quan, không load toàn bộ bảng
            $whereParts = [];
            $params = [];
            $keyTokens = array_slice($tokens, 0, 6);
            foreach ($keyTokens as $token) {
                $whereParts[] = "(tu_khoa LIKE ? OR cau_hoi_mau LIKE ?)";
                $params[] = "%$token%";
                $params[] = "%$token%";
            }

            $sql = "SELECT id, tu_khoa, cau_hoi_mau, tra_loi, so_lan_dung 
                    FROM ai_knowledge 
                    WHERE " . implode(' OR ', $whereParts) . " 
                    LIMIT 30";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($rows)) return null;

            // 2. So khớp từ khóa cứng chính xác (Exact Keyword Match)
            foreach ($rows as $row) {
                $rawKeywords = array_map('trim', explode(',', $row['tu_khoa']));
                foreach ($rawKeywords as $kw) {
                    if ($kw === '') continue;
                    $normKw = self::normalize($kw);
                    if ($normKw !== '' && mb_strpos($normMsg, $normKw) !== false) {
                        $db->prepare("UPDATE ai_knowledge SET so_lan_dung = so_lan_dung + 1 WHERE id = ?")->execute([$row['id']]);
                        return $row['tra_loi'];
                    }
                }
            }

            // 3. BM25 Ranking trên tập ứng viên đã lọc
            $numDocs = count($rows);
            $docTokensList = [];
            $totalDocLen = 0;
            foreach ($rows as $idx => $row) {
                $docText = self::normalize($row['cau_hoi_mau'] . ' ' . $row['tu_khoa']);
                $docTokens = array_filter(explode(' ', $docText), fn($w) => mb_strlen($w) > 1);
                $docTokensList[$idx] = $docTokens;
                $totalDocLen += count($docTokens);
            }
            $avgdl = $numDocs > 0 ? $totalDocLen / $numDocs : 1.0;

            // Tính IDF cho các query token
            $idf = [];
            foreach ($tokens as $q) {
                $docCountWithQ = 0;
                foreach ($docTokensList as $dTokens) {
                    if (in_array($q, $dTokens, true)) {
                        $docCountWithQ++;
                    }
                }
                $idf[$q] = log(1 + ($numDocs - $docCountWithQ + 0.5) / ($docCountWithQ + 0.5));
            }

            $bestMatch = null;
            $bestScore = 0.0;
            $threshold = 1.0;
            $k1 = 1.5;
            $b  = 0.75;

            foreach ($rows as $idx => $row) {
                $dTokens = $docTokensList[$idx];
                $docLen = count($dTokens);
                if ($docLen === 0) continue;

                $tfMap = array_count_values($dTokens);
                $score = 0.0;

                foreach ($tokens as $q) {
                    if (!isset($tfMap[$q])) continue;
                    $f = $tfMap[$q];
                    $denom = $f + $k1 * (1 - $b + $b * ($docLen / $avgdl));
                    $score += ($idf[$q] ?? 0.0) * ($f * ($k1 + 1)) / $denom;
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestMatch = $row;
                }
            }

            if ($bestScore >= $threshold && $bestMatch) {
                $db->prepare("UPDATE ai_knowledge SET so_lan_dung = so_lan_dung + 1 WHERE id = ?")->execute([$bestMatch['id']]);
                return $bestMatch['tra_loi'];
            }
        } catch (\Throwable $e) {
            error_log('searchKnowledge error: ' . $e->getMessage());
        }

        return null;
    }

    // ═══════════════════════════════════════════════════
    //  TẦNG 3: LLM LÀM LỚP DỰ PHÒNG THÔNG MINH
    // ═══════════════════════════════════════════════════
    private function fallbackToLLM(PDO $db, string $message): ?string
    {
        // 1. Thử gọi Gemini nếu có key
        if (defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '' && !str_starts_with(GEMINI_API_KEY, 'AIzaSy...')) {
            try {
                return $this->callGeminiWithContext($db, $message);
            } catch (\Throwable $e) {
                error_log('Fallback to Gemini error: ' . $e->getMessage());
            }
        }

        // 2. Thử gọi Claude nếu có key
        if (defined('CLAUDE_API_KEY') && CLAUDE_API_KEY !== '' && !str_starts_with(CLAUDE_API_KEY, 'sk-ant-xxx')) {
            try {
                return $this->callClaudeWithContext($db, $message);
            } catch (\Throwable $e) {
                error_log('Fallback to Claude error: ' . $e->getMessage());
            }
        }

        // 3. Thử gọi OpenAI nếu có key
        if (defined('OPENAI_API_KEY') && OPENAI_API_KEY !== '' && !str_starts_with(OPENAI_API_KEY, 'sk-xxx')) {
            try {
                return $this->callOpenAIWithContext($db, $message);
            } catch (\Throwable $e) {
                error_log('Fallback to OpenAI error: ' . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Xây dựng System Prompt với bối cảnh dữ liệu thật (Context & Data)
     */
    private function buildSystemPrompt(PDO $db): string
    {
        $vaiTro    = $_SESSION['vai_tro'] ?? 'user';
        $accountId = (int)($_SESSION['user_id'] ?? 0);
        $hoTen     = $_SESSION['ho_ten'] ?? $_SESSION['user'] ?? 'Khách';
        $isAdmin   = in_array($vaiTro, ['quan_ly', 'chu_tro'], true);

        $myInfo  = $this->getMyInfo($db, $accountId, $vaiTro);
        $context = $this->buildSystemContext($db, $myInfo, $isAdmin, $hoTen);

        return AI_SYSTEM_PROMPT . "\n\n"
             . "=== BỐI CẢNH DỮ LIỆU THỰC TẾ CỦA KHU TRỌ HIỆN TẠI ===\n"
             . $context . "\n\n"
             . "=== QUY TẮC PHẢN HỒI CỦA BẠN ===\n"
             . "1. Trả lời bằng tiếng Việt thân thiện, rõ ràng, ngắn gọn, có cấu trúc (gạch đầu dòng, emoji phù hợp).\n"
             . "2. ƯU TIÊN SỬ DỤNG DỮ LIỆU ĐƯỢC CUNG CẤP TRONG BỐI CẢNH TRÊN để trả lời các câu hỏi về phòng, tiền phòng, hóa đơn, điện nước, nội quy, giờ giấc.\n"
             . "3. Nếu người dùng hỏi câu tiếp theo (ví dụ: 'phòng đó bao nhiêu m²?', 'còn phòng nào rẻ hơn không?'), hãy dựa vào lịch sử trò chuyện gần nhất để hiểu đúng đối tượng đang được đề cập.\n"
             . "4. TUYỆT ĐỐI không bịa đặt số tiền phòng hoặc thông tin tài chính sai lệch.\n"
             . "5. Nếu người dùng là Người thuê, TUYỆT ĐỐI không tiết lộ dữ liệu tài chính của phòng khác.";
    }

    /**
     * Tạo chuỗi ngữ cảnh thời gian thực về phòng, hợp đồng, hóa đơn, bảng giá
     */
    private function buildSystemContext(PDO $db, ?array $myInfo, bool $isAdmin, string $hoTen): string
    {
        $ctx = "Thời gian: " . date('d/m/Y H:i') . "\n";
        $ctx .= "Người dùng: {$hoTen} (" . ($isAdmin ? "QUẢN LÝ KHU TRỌ" : "NGƯỜI THUÊ") . ")\n\n";

        // Thông tin người thuê
        if ($myInfo && !empty($myInfo['phong_id'])) {
            $ctx .= "[PHÒNG CỦA NGƯỜI ĐANG HỎI]\n";
            $ctx .= "• Số phòng: {$myInfo['so_phong']} (Khu: " . ($myInfo['ten_khu'] ?? 'Khu chính') . ")\n";
            $ctx .= "• Giá thuê: " . number_format($myInfo['gia']) . " đ/tháng\n";
            if (!empty($myInfo['dien_tich'])) $ctx .= "• Diện tích: {$myInfo['dien_tich']} m²\n";
            $ctx .= "• Địa chỉ: " . ($myInfo['dia_chi_khu'] ?? 'Chưa cập nhật') . "\n";

            if (!empty($myInfo['hop_dong_id'])) {
                $kt = strtotime($myInfo['ngay_ket_thuc']);
                $diff = (int)ceil(($kt - time()) / 86400);
                $ctx .= "• Hợp đồng: " . date('d/m/Y', strtotime($myInfo['ngay_bat_dau'])) . " -> " . date('d/m/Y', $kt) . " (" . ($diff > 0 ? "còn $diff ngày" : "đã hết hạn") . ")\n";
                $ctx .= "• Tiền cọc: " . number_format($myInfo['tien_coc']) . " đ\n";
            }

            // Hóa đơn tháng hiện tại
            $thang = (int)date('m'); $nam = (int)date('Y');
            $s = $db->prepare("SELECT * FROM hoa_don WHERE phong_id=? AND thang=? AND nam=? LIMIT 1");
            $s->execute([$myInfo['phong_id'], $thang, $nam]);
            $hd = $s->fetch(PDO::FETCH_ASSOC);
            if ($hd) {
                $ctx .= "• Hóa đơn T$thang/$nam: Tổng " . number_format($hd['tong_tien']) . " đ (" . ($hd['trang_thai'] === 'da_tt' ? 'ĐÃ THANH TOÁN' : 'CHƯA THANH TOÁN') . ")\n";
                $ctx .= "  - Điện (" . $hd['chi_so_dien_cu'] . "->" . $hd['chi_so_dien_moi'] . " kWh): " . number_format($hd['tien_dien']) . " đ\n";
                $ctx .= "  - Nước (" . $hd['chi_so_nuoc_cu'] . "->" . $hd['chi_so_nuoc_moi'] . " m³): " . number_format($hd['tien_nuoc']) . " đ\n";
            }
            $ctx .= "\n";
        }

        // Danh sách phòng trống
        try {
            $phongTrong = $db->query("SELECT p.so_phong, p.gia, p.dien_tich, k.ten_khu FROM phong p LEFT JOIN khu_tro k ON p.khu_id=k.id WHERE p.trang_thai='trong' ORDER BY p.gia ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
            $ctx .= "[DANH SÁCH PHÒNG TRỐNG HIỆN CÓ]\n";
            if (!empty($phongTrong)) {
                foreach ($phongTrong as $pt) {
                    $ctx .= "• Phòng {$pt['so_phong']}: " . number_format($pt['gia']) . " đ/tháng, " . ($pt['dien_tich'] ? "{$pt['dien_tich']}m²" : "") . " (Khu: {$pt['ten_khu']})\n";
                }
            } else {
                $ctx .= "Hiện tại hết phòng trống.\n";
            }
            $ctx .= "\n";
        } catch (\Throwable $e) {}

        // Đơn giá dịch vụ
        try {
            $dg = $db->query("SELECT * FROM don_gia ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($dg) {
                $ctx .= "[ĐƠN GIÁ HIỆN HÀNH]\n";
                $ctx .= "• Điện: " . number_format($dg['gia_dien']) . " đ/kWh\n";
                $ctx .= "• Nước: " . number_format($dg['gia_nuoc']) . " đ/m³\n";
                $ctx .= "• Wifi + Rác + Vệ sinh chung: 150.000 đ/phòng/tháng\n";
                $ctx .= "• Gửi xe: 100.000 đ/xe/tháng\n\n";
            }
        } catch (\Throwable $e) {}

        // Nội quy & Giờ giấc
        $ctx .= "[NỘI QUY & GIỜ GIẤC]\n";
        $ctx .= "• Cổng mở 05:00 - 23:00. Sau 23h mở bằng vân tay.\n";
        $ctx .= "• Giữ trật tự sau 21h30. Báo trước 30 ngày khi trả phòng. Đóng tiền phòng ngày 1-5 hàng tháng.\n\n";

        // Liên hệ quản lý
        $ctx .= "[QUẢN LÝ KHU TRỌ]\n• " . $this->getSdtQuanLy($db) . "\n";

        return $ctx;
    }

    /**
     * Bộ công cụ truy vấn SQL có kiểm tra phân quyền (Tool Calling)
     */
    public function executeTool(PDO $db, string $toolName, array $args): string
    {
        $vaiTro = $_SESSION['vai_tro'] ?? 'user';
        $accountId = (int)($_SESSION['user_id'] ?? 0);
        $isAdmin = in_array($vaiTro, ['quan_ly', 'chu_tro'], true);
        $myInfo = $this->getMyInfo($db, $accountId, $vaiTro);

        switch ($toolName) {
            case 'get_hoa_don':
                $thang = (int)($args['thang'] ?? date('m'));
                $nam   = (int)($args['nam'] ?? date('Y'));
                if (!$isAdmin) {
                    if (!$myInfo || empty($myInfo['phong_id'])) return "Bạn chưa được gán phòng.";
                    $s = $db->prepare("SELECT * FROM hoa_don WHERE phong_id=? AND thang=? AND nam=? LIMIT 1");
                    $s->execute([$myInfo['phong_id'], $thang, $nam]);
                } else {
                    $soPhong = trim($args['so_phong'] ?? '');
                    if ($soPhong !== '') {
                        $s = $db->prepare("SELECT hd.*, p.so_phong FROM hoa_don hd JOIN phong p ON hd.phong_id=p.id WHERE UPPER(p.so_phong)=UPPER(?) AND hd.thang=? AND hd.nam=? LIMIT 1");
                        $s->execute([$soPhong, $thang, $nam]);
                    } else {
                        $s = $db->prepare("SELECT hd.*, p.so_phong FROM hoa_don hd JOIN phong p ON hd.phong_id=p.id WHERE hd.thang=? AND hd.nam=?");
                        $s->execute([$thang, $nam]);
                    }
                }
                return json_encode($s->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);

            case 'get_phong_trong':
                $maxPrice = isset($args['gia_toi_da']) ? (float)$args['gia_toi_da'] : 0;
                $sql = "SELECT p.so_phong, p.gia, p.dien_tich, p.so_nguoi, p.mo_ta, k.ten_khu, k.dia_chi 
                        FROM phong p LEFT JOIN khu_tro k ON p.khu_id=k.id 
                        WHERE p.trang_thai='trong'";
                $params = [];
                if ($maxPrice > 0) {
                    $sql .= " AND p.gia <= ?";
                    $params[] = $maxPrice;
                }
                $sql .= " ORDER BY p.gia ASC LIMIT 10";
                $s = $db->prepare($sql);
                $s->execute($params);
                return json_encode($s->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);

            case 'get_chi_tiet_phong':
                $soPhong = trim($args['so_phong'] ?? '');
                if ($soPhong === '') return "Thiếu số phòng";
                $s = $db->prepare("SELECT p.*, k.ten_khu, k.dia_chi FROM phong p LEFT JOIN khu_tro k ON p.khu_id=k.id WHERE UPPER(p.so_phong)=UPPER(?) LIMIT 1");
                $s->execute([$soPhong]);
                $p = $s->fetch(PDO::FETCH_ASSOC);
                if (!$p) return "Không tìm thấy phòng {$soPhong}";
                if (!$isAdmin) unset($p['ghi_chu']);
                return json_encode($p, JSON_UNESCAPED_UNICODE);

            case 'get_hop_dong':
                if (!$isAdmin) {
                    if (!$myInfo || empty($myInfo['hop_dong_id'])) return "Bạn không có hợp đồng hiệu lực.";
                    $s = $db->prepare("SELECT hd.*, p.so_phong FROM hop_dong hd JOIN phong p ON hd.phong_id=p.id WHERE hd.id=? LIMIT 1");
                    $s->execute([$myInfo['hop_dong_id']]);
                } else {
                    $s = $db->prepare("SELECT hd.*, p.so_phong, nt.ho_ten, nt.sdt FROM hop_dong hd JOIN phong p ON hd.phong_id=p.id JOIN nguoi_thue nt ON hd.nguoi_thue_id=nt.id WHERE hd.trang_thai='hieu_luc' ORDER BY hd.ngay_ket_thuc ASC LIMIT 10");
                    $s->execute();
                }
                return json_encode($s->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);

            case 'get_don_gia':
                $dg = $db->query("SELECT * FROM don_gia ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                return json_encode($dg ?: [], JSON_UNESCAPED_UNICODE);

            default:
                return "Lệnh không hỗ trợ";
        }
    }

    /**
     * Gọi Gemini API kèm ngữ cảnh và lịch sử hội thoại
     */
    private function callGeminiWithContext(PDO $db, string $message): string
    {
        $apiKey = GEMINI_API_KEY;
        if (!$apiKey) throw new \Exception('Chưa cấu hình GEMINI_API_KEY trong backend/config/ai.local.php');

        $systemPrompt = $this->buildSystemPrompt($db);
        $history = $this->getRecentHistory(6);

        $contents = [];
        foreach ($history as $h) {
            $role = ($h['role'] === 'user') ? 'user' : 'model';
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => $h['content']]]
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]]
        ];

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]]
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 1024,
            ]
        ];

        $url = "https://generativelanguage.googleapis.com/v1beta/models/" . GEMINI_MODEL . ":generateContent?key=" . $apiKey;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            $err = json_decode($response ?: '', true);
            $msg = $err['error']['message'] ?? $curlErr ?? "HTTP $httpCode";
            throw new \Exception("Gemini API Error: " . $msg);
        }

        $data = json_decode($response, true);
        $reply = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!$reply) throw new \Exception('Gemini không phản hồi văn bản.');
        return trim($reply);
    }

    /**
     * Gọi Claude (Anthropic) kèm ngữ cảnh và lịch sử hội thoại
     */
    private function callClaudeWithContext(PDO $db, string $message): string
    {
        $apiKey = CLAUDE_API_KEY;
        if (!$apiKey) throw new \Exception('Chưa cấu hình CLAUDE_API_KEY trong backend/config/ai.local.php');

        $systemPrompt = $this->buildSystemPrompt($db);
        $history = $this->getRecentHistory(6);

        $messages = [];
        foreach ($history as $h) {
            $role = ($h['role'] === 'user') ? 'user' : 'assistant';
            $messages[] = [
                'role' => $role,
                'content' => $h['content']
            ];
        }
        $messages[] = [
            'role' => 'user',
            'content' => $message
        ];

        $payload = [
            'model'      => CLAUDE_MODEL,
            'max_tokens' => 1024,
            'system'     => $systemPrompt,
            'messages'   => $messages,
        ];

        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            $err = json_decode($response ?: '', true);
            $msg = $err['error']['message'] ?? $curlErr ?? "HTTP $httpCode";
            throw new \Exception("Claude API Error: " . $msg);
        }

        $data = json_decode($response, true);
        return trim($data['content'][0]['text'] ?? 'Không có phản hồi từ Claude.');
    }

    /**
     * Gọi OpenAI kèm ngữ cảnh và lịch sử hội thoại
     */
    private function callOpenAIWithContext(PDO $db, string $message): string
    {
        $apiKey = OPENAI_API_KEY;
        if (!$apiKey) throw new \Exception('Chưa cấu hình OPENAI_API_KEY trong backend/config/ai.local.php');

        $systemPrompt = $this->buildSystemPrompt($db);
        $history = $this->getRecentHistory(6);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt]
        ];
        foreach ($history as $h) {
            $role = ($h['role'] === 'user') ? 'user' : 'assistant';
            $messages[] = [
                'role' => $role,
                'content' => $h['content']
            ];
        }
        $messages[] = [
            'role' => 'user',
            'content' => $message
        ];

        $payload = [
            'model'       => OPENAI_MODEL,
            'messages'    => $messages,
            'temperature' => 0.4,
            'max_tokens'  => 1024,
        ];

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            $err = json_decode($response ?: '', true);
            $msg = $err['error']['message'] ?? $curlErr ?? "HTTP $httpCode";
            throw new \Exception("OpenAI API Error: " . $msg);
        }

        $data = json_decode($response, true);
        return trim($data['choices'][0]['message']['content'] ?? 'Không có phản hồi từ OpenAI.');
    }

    /**
     * Lưu trữ một lượt hội thoại vào Session & Database
     */
    private function saveHistoryTurn(PDO $db, string $role, string $content): void
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $sessId = session_id() ?: 'guest';

        if (!isset($_SESSION['ai_history']) || !is_array($_SESSION['ai_history'])) {
            $_SESSION['ai_history'] = [];
        }
        $_SESSION['ai_history'][] = [
            'role' => $role,
            'content' => $content,
            'time' => time()
        ];
        if (count($_SESSION['ai_history']) > 12) {
            $_SESSION['ai_history'] = array_slice($_SESSION['ai_history'], -10);
        }

        try {
            $this->ensureAiMessagesTable($db);
            $stmt = $db->prepare("INSERT INTO ai_messages (user_id, session_id, role, content) VALUES (?, ?, ?, ?)");
            $stmt->execute([$userId ?: null, $sessId, $role, $content]);
        } catch (\Throwable $e) {}
    }

    private function getRecentHistory(int $limit = 6): array
    {
        $history = $_SESSION['ai_history'] ?? [];
        if (!is_array($history)) return [];
        return array_slice($history, -$limit);
    }

    private function ensureAiMessagesTable(PDO $db): void
    {
        try {
            $db->exec("
                CREATE TABLE IF NOT EXISTS `ai_messages` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT NULL,
                    `session_id` VARCHAR(100) NOT NULL,
                    `role` ENUM('user', 'assistant') NOT NULL,
                    `content` TEXT NOT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_ai_user` (`user_id`),
                    INDEX `idx_ai_sess` (`session_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
        } catch (\Throwable $e) {}
    }

    private function getMyInfo(PDO $db, int $accountId, string $vaiTro): ?array
    {
        if (!$accountId || $vaiTro !== 'user') return null;
        try {
            $s = $db->prepare("
                SELECT nt.*, hd.id AS hop_dong_id, hd.trang_thai AS hd_tt,
                       hd.ngay_bat_dau, hd.ngay_ket_thuc, hd.tien_coc,
                       p.so_phong, p.id AS phong_id, p.gia, p.dien_tich,
                       k.ten_khu, k.dia_chi AS dia_chi_khu
                FROM nguoi_thue nt
                LEFT JOIN hop_dong hd ON hd.nguoi_thue_id = nt.id AND hd.trang_thai = 'hieu_luc'
                LEFT JOIN phong p ON hd.phong_id = p.id
                LEFT JOIN khu_tro k ON p.khu_id = k.id
                WHERE nt.account_id = ?
                LIMIT 1
            ");
            $s->execute([$accountId]);
            return $s->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function saveUnknown(PDO $db, string $message, int $userId, string $hoTen): void
    {
        try {
            $existing = $db->prepare("SELECT id FROM ai_unknown WHERE cau_hoi=? AND da_xu_ly=0 LIMIT 1");
            $existing->execute([$message]);
            $row = $existing->fetch();

            if ($row) {
                $db->prepare("UPDATE ai_unknown SET so_lan=so_lan+1 WHERE id=?")->execute([$row['id']]);
            } else {
                $db->prepare("INSERT INTO ai_unknown (cau_hoi, user_id, ho_ten) VALUES (?,?,?)")
                   ->execute([$message, $userId ?: null, $hoTen]);
            }
        } catch (\Throwable $e) {}
    }

    private function getSdtQuanLy(PDO $db): string
    {
        try {
            $s = $db->query("SELECT sdt, ho_ten FROM account WHERE vai_tro IN ('quan_ly','chu_tro') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            return $s ? "📞 {$s['ho_ten']}: {$s['sdt']}" : "Liên hệ trực tiếp quản lý khu trọ";
        } catch (\Throwable $e) {
            return "Liên hệ trực tiếp quản lý khu trọ";
        }
    }

    // ═══════════════════════════════════════════════════
    //  CHUẨN HÓA TIẾNG VIỆT KHÔNG DẤU & SO KHỚP TỪ KHÓA
    // ═══════════════════════════════════════════════════
    public static function removeVietnameseAccents(string $str): string
    {
        $accents = [
            'a' => ['á','à','ả','ã','ạ','ă','ắ','ằ','ẳ','ẵ','ặ','â','ấ','ầ','ẩ','ẫ','ậ'],
            'A' => ['Á','À','Ả','Ã','Ạ','Ă','Ắ','Ằ','Ẳ','Ẵ','Ặ','Â','Ấ','Ầ','Ẩ','Ẫ','Ậ'],
            'd' => ['đ'], 'D' => ['Đ'],
            'e' => ['é','è','ẻ','ẽ','ẹ','ê','ế','ề','ể','ễ','ệ'],
            'E' => ['É','È','Ẻ','Ẽ','Ẹ','Ê','Ế','Ề','Ể','Ễ','Ệ'],
            'i' => ['í','ì','ỉ','ĩ','ị'],
            'I' => ['Í','Ì','Ỉ','Ĩ','Ị'],
            'o' => ['ó','ò','ỏ','õ','ọ','ô','ố','ồ','ổ','ỗ','ộ','ơ','ớ','ờ','ở','ỡ','ợ'],
            'O' => ['Ó','Ò','Ỏ','Õ','Ọ','Ô','Ố','Ồ','Ổ','Ỗ','Ộ','Ơ','Ớ','Ờ','Ở','Ỡ','Ợ'],
            'u' => ['ú','ù','ủ','ũ','ụ','ư','ứ','ừ','ử','ữ','ự'],
            'U' => ['Ú','Ù','Ủ','Ũ','Ụ','Ư','Ứ','Ừ','Ử','Ữ','Ự'],
            'y' => ['ý','ỳ','ỷ','ỹ','ỵ'],
            'Y' => ['Ý','Ỳ','Ỷ','Ỹ','Ỵ'],
        ];
        foreach ($accents as $nonAccent => $chars) {
            $str = str_replace($chars, $nonAccent, $str);
        }
        return $str;
    }

    public static function normalize(string $str): string
    {
        $str = mb_strtolower($str, 'UTF-8');
        $str = self::removeVietnameseAccents($str);
        $str = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $str);
        $str = preg_replace('/\s+/', ' ', $str);
        return trim($str);
    }

    private function match(string $normMsg, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            $normKw = self::normalize($kw);
            if ($normKw !== '' && mb_strpos($normMsg, $normKw, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    // Các wrapper tương thích cũ
    private function callClaude(string $message): string
    {
        return $this->callClaudeWithContext(Database::getInstance(), $message);
    }

    private function callGemini(string $message): string
    {
        return $this->callGeminiWithContext(Database::getInstance(), $message);
    }


    public function readMeter()
    {
        header('Content-Type: application/json');
        try {
            $loai = $_POST['type'] ?? 'dien'; // 'dien' hoặc 'nuoc'
            $imagePath = null;
            $base64Data = null;
            $mimeType = 'image/jpeg';

            // Xử lý upload file
            if (!empty($_FILES['meter_image']['name'])) {
                $file = $_FILES['meter_image'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'heic'])) {
                    echo json_encode(['ok' => false, 'message' => 'Định dạng ảnh không hợp lệ (chỉ nhận JPG, PNG, WEBP)']);
                    exit;
                }
                $dir = __DIR__ . '/../../public/uploads/cong_to/';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0777, true);
                }
                $fileName = 'meter_' . $loai . '_' . time() . '_' . rand(100, 999) . '.' . $ext;
                $target = $dir . $fileName;
                if (move_uploaded_file($file['tmp_name'], $target)) {
                    $imagePath = 'public/uploads/cong_to/' . $fileName;
                    $rawBytes = file_get_contents($target);
                    $base64Data = base64_encode($rawBytes);
                    $mimeType = ($ext === 'png') ? 'image/png' : 'image/jpeg';
                }
            } elseif (!empty($_POST['image_base64'])) {
                // Nhận base64 trực tiếp từ camera
                $raw = $_POST['image_base64'];
                if (preg_match('/^data:(image\/\w+);base64,/', $raw, $type)) {
                    $raw = substr($raw, strpos($raw, ',') + 1);
                    $mimeType = strtolower($type[1]);
                }
                $decoded = base64_decode($raw);
                if ($decoded) {
                    $dir = __DIR__ . '/../../public/uploads/cong_to/';
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0777, true);
                    }
                    $ext = ($mimeType === 'image/png') ? 'png' : 'jpg';
                    $fileName = 'meter_' . $loai . '_' . time() . '_' . rand(100, 999) . '.' . $ext;
                    $target = $dir . $fileName;
                    file_put_contents($target, $decoded);
                    $imagePath = 'public/uploads/cong_to/' . $fileName;
                    $base64Data = base64_encode($decoded);
                }
            }

            if (!$imagePath || !$base64Data) {
                echo json_encode(['ok' => false, 'message' => 'Không tìm thấy dữ liệu ảnh công tơ']);
                exit;
            }

            $reading = null;
            $confidence = 0.85;
            $note = '';

            // 1. Thử nhận diện bằng Gemini Vision nếu có API key
            if (defined('GEMINI_API_KEY') && GEMINI_API_KEY) {
                try {
                    $geminiResult = $this->callGeminiVision($base64Data, $mimeType, $loai);
                    if ($geminiResult && isset($geminiResult['reading'])) {
                        $reading = (float)$geminiResult['reading'];
                        $confidence = (float)($geminiResult['confidence'] ?? 0.95);
                        $note = 'Đọc bởi Gemini Vision AI';
                    }
                } catch (\Throwable $ex) {
                    $note = 'Gemini error: ' . $ex->getMessage();
                }
            }

            // 2. Nếu có gửi kèm kết quả OCR text từ frontend (Tesseract.js)
            if ($reading === null && !empty($_POST['ocr_text'])) {
                $extracted = $this->parseMeterFromText($_POST['ocr_text'], $loai);
                if ($extracted !== null) {
                    $reading = $extracted;
                    $confidence = 0.9;
                    $note = 'Nhận diện tự động qua AI OCR';
                }
            }

            echo json_encode([
                'ok' => true,
                'reading' => $reading,
                'confidence' => $confidence,
                'file_path' => $imagePath,
                'type' => $loai,
                'note' => $note
            ]);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    private function parseMeterFromText(string $text, string $type): ?float
    {
        // Loại bỏ ký tự không phải số và dấu chấm, phẩy
        // Tìm các cụm số liên tục dạng 12345 hoặc 1234.5 hoặc 00123
        preg_match_all('/\b\d+(?:[\.,]\d+)?\b/', $text, $matches);
        if (!empty($matches[0])) {
            foreach ($matches[0] as $numStr) {
                $val = (float)str_replace(',', '.', $numStr);
                if ($val > 0 && $val < 999999) {
                    return $val;
                }
            }
        }
        return null;
    }

    private function callGeminiVision(string $base64Image, string $mimeType, string $type): ?array
    {
        $apiKey = GEMINI_API_KEY;
        $url = "https://generativelanguage.googleapis.com/v1beta/models/" . GEMINI_MODEL . ":generateContent?key=" . $apiKey;
        $prompt = "Hình ảnh này là đồng hồ công tơ " . ($type === 'dien' ? 'điện (kWh)' : 'nước (m3)') . " sinh hoạt. "
                . "Hãy nhận diện và đọc CHÍNH XÁC chỉ số tiêu thụ hiện tại hiển thị trên mặt số đồng hồ. "
                . "Bỏ qua các chữ số thập phân màu đỏ nếu là đồng hồ cơ nước/điện dạng đĩa. "
                . "Chỉ trả về định dạng JSON thuần túy: {\"reading\": 1234, \"confidence\": 0.95}";

        $payload = json_encode([
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inlineData' => [
                                'mimeType' => $mimeType,
                                'data' => $base64Image
                            ]
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 200
            ]
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        if (!$response) return null;
        $resData = json_decode($response, true);
        $rawText = $resData['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        // Trích xuất JSON từ phản hồi
        if (preg_match('/\{[\s\S]*?\}/', $rawText, $m)) {
            return json_decode($m[0], true);
        }
        return null;
    }

    private function callOpenAI(string $message): string
    {
        $apiKey = OPENAI_API_KEY;
        if (!$apiKey) return 'Chưa cấu hình OPENAI_API_KEY trong config/ai.php';
        $payload = json_encode(['model' => OPENAI_MODEL, 'messages' => [['role' => 'system', 'content' => AI_SYSTEM_PROMPT], ['role' => 'user', 'content' => $message]], 'temperature' => 0.7, 'max_tokens' => 1024]);
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey], CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 30, CURLOPT_SSL_VERIFYPEER => false]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode !== 200) { $err = json_decode($response, true); throw new \Exception($err['error']['message'] ?? "HTTP $httpCode"); }
        $data = json_decode($response, true);
        return $data['choices'][0]['message']['content'] ?? 'Không có phản hồi.';
    }
}
