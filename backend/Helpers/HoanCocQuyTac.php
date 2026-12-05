<?php
/**
 * Quy tắc hoàn cọc khi người thuê KHAI BÁO TRẢ PHÒNG:
 *  - Chỉ được hoàn cọc (trừ các khoản phát sinh như bình thường) nếu ngày khai báo nằm trong NGÀY 1–5 CỦA THÁNG CUỐI hợp đồng
 *    (tháng chứa ngày kết thúc hợp đồng).
 *  - Khai báo vào thời điểm khác thì KHÔNG được hoàn cọc.
 */
class HoanCocQuyTac
{
    public const NGAY_DAU = 1;
    public const NGAY_CUOI = 5;

    /**
     * @param string      $ngayKetThuc  ngày kết thúc hợp đồng (Y-m-d)
     * @param string|null $ngayKhaiBao  ngày khai báo (Y-m-d); null = hôm nay
     * @return array{hoan_coc:bool,khung:string,thang_cuoi:string,ly_do:string}
     */
    public static function danhGia(string $ngayKetThuc, ?string $ngayKhaiBao = null): array
    {
        $kt  = new DateTime($ngayKetThuc);
        $hom = new DateTime($ngayKhaiBao ?: 'today');

        $thangCuoi = $kt->format('m/Y');
        $khung = sprintf('%02d–%02d/%s', self::NGAY_DAU, self::NGAY_CUOI, $thangCuoi);
        $ngay  = (int)$hom->format('j');
        $dung  = $hom->format('Y-m') === $kt->format('Y-m') && $ngay >= self::NGAY_DAU && $ngay <= self::NGAY_CUOI;

        if ($dung) {
            $lyDo = "Khai báo trong khung ngày $khung nên được hoàn cọc (sau khi trừ các khoản phát sinh).";
        } elseif ($hom->format('Y-m') < $kt->format('Y-m')) {
            $lyDo = "Khai báo trước tháng cuối hợp đồng (hợp đồng đến hết " . $kt->format('d/m/Y') . "), chưa đúng khung ngày $khung nên KHÔNG được hoàn cọc.";
        } else {
            $lyDo = "Khai báo ngoài khung ngày $khung nên KHÔNG được hoàn cọc.";
        }

        return ['hoan_coc' => $dung, 'khung' => $khung, 'thang_cuoi' => $thangCuoi, 'ly_do' => $lyDo];
    }
}
