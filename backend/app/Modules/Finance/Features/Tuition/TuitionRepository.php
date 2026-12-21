<?php
namespace App\Modules\Finance\Features\Tuition;

use App\Shared\{ApiException,Store};

final class TuitionRepository
{
    private const SELECT="SELECT gd.*,hd.ma_hd,ph.hoten AS ten_phu_huynh,hv.ho_ten AS ten_hoc_vien,
        ad.hoten AS ten_admin,(SELECT MAX(sk.payload_sha256) FROM su_kien_thanh_toan sk WHERE sk.giao_dich_id=gd.id) AS webhook_hash,
        COALESCE(
            JSON_EXTRACT(gd.metadata_json, '$.sepay_intent'),
            JSON_EXTRACT(gd.metadata_json, '$.payos_link'),
            JSON_EXTRACT(gd.metadata_json, '$.bank_transfer_reported'),
            IF(gd.metadata_json IS NULL,
                (SELECT al.du_lieu_moi FROM audit_log al WHERE al.bang='giao_dich_truc_tuyen' AND al.ban_ghi_id=gd.id
                 AND JSON_UNQUOTE(JSON_EXTRACT(al.du_lieu_moi,'$.action')) IN ('bank_transfer_reported','payos_link','sepay_intent') ORDER BY al.id DESC LIMIT 1),
                NULL)
        ) AS transfer_details,
        COALESCE(
            JSON_UNQUOTE(JSON_EXTRACT(gd.metadata_json, '$.sepay_review.reason')),
            JSON_UNQUOTE(JSON_EXTRACT(gd.metadata_json, '$.payos_review.reason')),
            IF(gd.metadata_json IS NULL,
                (SELECT JSON_UNQUOTE(JSON_EXTRACT(al.du_lieu_moi,'$.reason')) FROM audit_log al WHERE al.bang='giao_dich_truc_tuyen' AND al.ban_ghi_id=gd.id
                 AND JSON_UNQUOTE(JSON_EXTRACT(al.du_lieu_moi,'$.action')) IN ('payos_review','sepay_review') ORDER BY al.id DESC LIMIT 1),
                NULL)
        ) AS payment_review
        FROM giao_dich_truc_tuyen gd JOIN hoa_don hd ON hd.id=gd.hoa_don_id
        JOIN users ph ON ph.user_id=gd.phu_huynh_id
        LEFT JOIN dang_ky_khoa_hoc dk ON dk.id=hd.dang_ky_khoa_hoc_id
        LEFT JOIN lop_hoc_vien lhv ON lhv.id=hd.lop_hoc_vien_id
        LEFT JOIN hoc_vien hv ON hv.id=COALESCE(dk.hoc_vien_id,lhv.hoc_vien_id)
        LEFT JOIN users ad ON ad.user_id=gd.xac_nhan_boi";

    public static function transactions(): array
    {
        return Store::rows(self::SELECT.' ORDER BY gd.id DESC LIMIT 500');
    }
    public static function find(int $id): array
    {
        return Store::one(self::SELECT.' WHERE gd.id=?',[$id])
            ?? throw new ApiException(404,'Không tìm thấy giao dịch.','PAYMENT_NOT_FOUND');
    }

    public static function invoices(array $actor, ?int $id = null): array
    {
        $sql="SELECT h.*,hv.id AS hoc_vien_id,hv.ho_ten AS ten_hoc_vien,hv.ma_hv,ph.hoten AS ten_phu_huynh,
            ph.sdt AS sdt_phu_huynh,k.ten AS ten_khoa,dk.hoc_phi_snapshot
            FROM hoa_don h LEFT JOIN dang_ky_khoa_hoc dk ON dk.id=h.dang_ky_khoa_hoc_id
            LEFT JOIN khoa_hoc k ON k.id=dk.khoa_hoc_id LEFT JOIN lop_hoc_vien x ON x.id=h.lop_hoc_vien_id
            JOIN hoc_vien hv ON hv.id=COALESCE(dk.hoc_vien_id,x.hoc_vien_id) JOIN users ph ON ph.user_id=hv.phu_huynh_user_id
            WHERE hv.deleted_at IS NULL AND ph.is_deleted=0";
        $params=[];
        if ($actor['role']==='GIAO_VU' && $actor['coSoId']) $sql.=\App\Modules\Academic\Features\Admissions\AdmissionsFilter::studentScope('hv.id',(int)$actor['coSoId']);
        if ($id!==null) { $sql.=' AND h.id=?'; $params[]=$id; }
        return Store::rows($sql.' ORDER BY h.id DESC', $params);
    }

    public static function receipts(int $id): array
    {
        return Store::rows('SELECT t.*,u.hoten AS ten_nguoi_thu FROM thanh_toan t JOIN users u ON u.user_id=t.nguoi_thu_id
            WHERE t.hoa_don_id=? ORDER BY t.id DESC', [$id]);
    }

    public static function pendingTransactions(int $id): array
    {
        return Store::rows(
            "SELECT gd.id, gd.ma_yeu_cau, gd.nha_cung_cap, gd.so_tien, gd.trang_thai, gd.created_at,
                    COALESCE(
                        JSON_UNQUOTE(JSON_EXTRACT(gd.metadata_json, '$.sepay_review.reason')),
                        JSON_UNQUOTE(JSON_EXTRACT(gd.metadata_json, '$.payos_review.reason'))
                    ) AS payment_review
             FROM giao_dich_truc_tuyen gd
             WHERE gd.hoa_don_id = ? AND gd.trang_thai IN ('cho_xac_nhan', 'khoi_tao')
             ORDER BY gd.id DESC",
            [$id]
        );
    }
}
