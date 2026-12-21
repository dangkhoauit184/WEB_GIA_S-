<?php
namespace App\Modules\Reporting\Features\Dashboard;

use App\Shared\Store;

final class DashboardRepository
{
    public static function summary(\DateTimeImmutable $month): array
    {
        $start = $month->format('Y-m-d');
        $end = $month->modify('+1 month')->format('Y-m-d');
        $seriesStart = $month->modify('-5 months')->format('Y-m-d');

        $counts = Store::one("SELECT
            (SELECT COUNT(*) FROM hoc_vien WHERE deleted_at IS NULL AND trang_thai='dang_hoc') AS students,
            (SELECT COUNT(*) FROM khoa_hoc WHERE is_active=1) AS courses,
            (SELECT COUNT(*) FROM lop_hoc WHERE deleted_at IS NULL AND trang_thai='dang_hoc') AS classes,
            (SELECT COALESCE(SUM(GREATEST(0, phai_thu - da_thu)), 0) FROM hoa_don WHERE trang_thai IN ('chua_thanh_toan','mot_phan')) AS debt,
            (SELECT COUNT(*) FROM hoa_don WHERE trang_thai IN ('chua_thanh_toan','mot_phan') AND han_thanh_toan IS NOT NULL AND han_thanh_toan < CURRENT_DATE()) AS overdueInvoices");

        $pending = Store::one("SELECT
            (SELECT COUNT(*) FROM dang_ky_khoa_hoc WHERE trang_thai='cho_xep_lop') AS enrollments,
            (SELECT COUNT(*) FROM giao_dich_truc_tuyen WHERE trang_thai='cho_xac_nhan') AS payments,
            (SELECT COUNT(*) FROM dieu_chinh_cong WHERE trang_thai='cho_duyet') AS corrections,
            (SELECT COUNT(*) FROM yeu_cau_nghi_lop WHERE trang_thai='cho_duyet') AS classLeave");

        // 6-month confirmed net revenue series (uses idx_tt_ngay range scan; Asia/Ho_Chi_Minh session timezone)
        $revenue = Store::rows(
            "SELECT DATE_FORMAT(ngay_thanh_toan, '%Y-%m') AS month,
                    COALESCE(SUM(CASE WHEN loai='thu' THEN so_tien ELSE -so_tien END), 0) AS amount
             FROM thanh_toan
             WHERE trang_thai='hop_le' AND ngay_thanh_toan >= ? AND ngay_thanh_toan < ?
             GROUP BY DATE_FORMAT(ngay_thanh_toan, '%Y-%m')
             ORDER BY month",
            [$seriesStart.' 00:00:00', $end.' 00:00:00']
        );
        $amounts = array_column($revenue, 'amount', 'month');
        $series = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = $month->modify("-$i months")->format('Y-m');
            $series[] = ['month' => $key, 'amount' => (int)($amounts[$key] ?? 0)];
        }

        $currentKey = $month->format('Y-m');
        $prevKey = $month->modify('-1 month')->format('Y-m');
        $received = (int)($amounts[$currentKey] ?? 0);
        $previousReceived = (int)($amounts[$prevKey] ?? 0);
        $revenueChangePct = $previousReceived > 0
            ? round(($received - $previousReceived) * 100 / $previousReceived, 1)
            : null;

        // Admin-only teaching payroll summary for the selected month, following PayrollRepository::summary rules
        $yearNum = (int)$month->format('Y');
        $monthNum = (int)$month->format('m');
        $payrollRow = Store::one(
            "SELECT
                COALESCE(SUM(COALESCE(bc.thuc_nhan, w.tien, 0)), 0) AS total,
                COALESCE(SUM(CASE WHEN COALESCE(bc.trang_thai, 'mo') = 'da_tra' THEN COALESCE(bc.thuc_nhan, 0) ELSE 0 END), 0) AS paid,
                COALESCE(SUM(CASE WHEN COALESCE(bc.trang_thai, 'mo') = 'da_chot' THEN COALESCE(bc.thuc_nhan, 0) ELSE 0 END), 0) AS closed,
                COALESCE(SUM(CASE WHEN COALESCE(bc.trang_thai, 'mo') = 'mo' THEN COALESCE(bc.thuc_nhan, w.tien, 0) ELSE 0 END), 0) AS openAmount,
                COALESCE(SUM(COALESCE(bc.so_buoi, w.so_buoi, 0)), 0) AS sessions,
                COALESCE(SUM(COALESCE(bc.tong_phut, w.tong_phut, 0)), 0) AS minutes,
                COUNT(DISTINCT CASE WHEN COALESCE(bc.so_buoi, w.so_buoi, 0) > 0 OR bc.id IS NOT NULL THEN u.user_id END) AS staffCount
             FROM nhan_su_chuyen_mon ns
             JOIN users u ON u.user_id = ns.user_id
             LEFT JOIN bang_cong_thang bc ON bc.user_id = u.user_id AND bc.nam = ? AND bc.thang = ?
             LEFT JOIN (
                 SELECT pc.user_id,
                        COUNT(*) AS so_buoi,
                        COALESCE(SUM(pc.so_phut_tinh_cong), 0) AS tong_phut,
                        COALESCE(SUM(fn_tien_cong(pc.cach_tinh_luong, pc.don_gia, pc.so_phut_tinh_cong)), 0) AS tien
                 FROM phan_cong_buoi_hoc pc
                 JOIN buoi_hoc b ON b.id = pc.buoi_hoc_id
                 WHERE b.ngay >= ? AND b.ngay < ?
                   AND b.trang_thai = 'da_day'
                   AND pc.trang_thai = 'da_day'
                   AND pc.trang_thai_cong = 'hop_le'
                   AND pc.cach_tinh_luong IS NOT NULL
                   AND pc.so_phut_tinh_cong IS NOT NULL
                 GROUP BY pc.user_id
             ) w ON w.user_id = u.user_id
             WHERE ns.deleted_at IS NULL OR bc.id IS NOT NULL",
            [$yearNum, $monthNum, $start, $end]
        );

        return [
            'month' => $currentKey,
            'previousMonth' => $prevKey,
            'counts' => array_map('intval', $counts),
            'pending' => array_map('intval', $pending),
            'revenue' => $series,
            'received' => $received,
            'previousReceived' => $previousReceived,
            'revenueDelta' => $received - $previousReceived,
            'revenueChangePct' => $revenueChangePct,
            'payroll' => [
                'total' => (int)($payrollRow['total'] ?? 0),
                'paid' => (int)($payrollRow['paid'] ?? 0),
                'closed' => (int)($payrollRow['closed'] ?? 0),
                'open' => (int)($payrollRow['openAmount'] ?? 0),
                'sessions' => (int)($payrollRow['sessions'] ?? 0),
                'minutes' => (int)($payrollRow['minutes'] ?? 0),
                'staffCount' => (int)($payrollRow['staffCount'] ?? 0),
            ],
            'recent' => \App\Modules\Administration\Features\Audit\AuditRepository::all(['page' => 1, 'perPage' => 6])['items'],
        ];
    }

    private static function actorCan(array $actor, string $functionName): bool
    {
        if (($actor['role'] ?? '') === 'ADMIN') return true;
        foreach ($actor['permissions'] ?? [] as $perm) {
            if (($perm['functionName'] ?? '') === $functionName && !empty($perm['view'])) {
                return true;
            }
        }
        return false;
    }

    public static function smartAlerts(array $actor): array
    {
        $isAdmin = ($actor['role'] ?? '') === 'ADMIN';
        [$clsScope, $clsParams] = \App\Shared\Access::classScope($actor);

        // 0. (Chỉ Admin) Giao dịch chuyển khoản trực tuyến đang chờ Admin đối soát
        $pendingPayments = [];
        if ($isAdmin) {
            $txRows = Store::rows(
                "SELECT gd.id, gd.ma_yeu_cau, gd.nha_cung_cap, gd.so_tien, gd.trang_thai, gd.created_at,
                        hd.ma_hd, hv.ho_ten AS ten_hoc_vien, ph.hoten AS ten_phu_huynh,
                        COALESCE(
                            JSON_UNQUOTE(JSON_EXTRACT(gd.metadata_json, '$.sepay_review.reason')),
                            JSON_UNQUOTE(JSON_EXTRACT(gd.metadata_json, '$.payos_review.reason'))
                        ) AS payment_review
                 FROM giao_dich_truc_tuyen gd
                 JOIN hoa_don hd ON hd.id = gd.hoa_don_id
                 JOIN users ph ON ph.user_id = gd.phu_huynh_id
                 LEFT JOIN dang_ky_khoa_hoc dk ON dk.id = hd.dang_ky_khoa_hoc_id
                 LEFT JOIN lop_hoc_vien lhv ON lhv.id = hd.lop_hoc_vien_id
                 LEFT JOIN hoc_vien hv ON hv.id = COALESCE(dk.hoc_vien_id, lhv.hoc_vien_id)
                 WHERE gd.trang_thai = 'cho_xac_nhan'
                 ORDER BY (COALESCE(
                            JSON_EXTRACT(gd.metadata_json, '$.sepay_review'),
                            JSON_EXTRACT(gd.metadata_json, '$.payos_review')
                          ) IS NOT NULL) DESC,
                          gd.created_at DESC, gd.id DESC
                 LIMIT 10"
            );
            $providerMap = ['VIETQR_NAPAS' => 'VietQR', 'SEPAY' => 'SePay', 'PAYOS' => 'payOS'];
            foreach ($txRows as $r) {
                $prov = $providerMap[(string)$r['nha_cung_cap']] ?? (string)$r['nha_cung_cap'];
                $timeStr = !empty($r['created_at']) ? date('d/m H:i', strtotime((string)$r['created_at'])) : '';
                $stuName = (string)($r['ten_hoc_vien'] ?: 'Học viên');
                $review = trim((string)($r['payment_review'] ?? ''));
                $statusNote = $review !== ''
                    ? $review
                    : ($r['nha_cung_cap'] === 'SEPAY'
                        ? 'SePay chờ ngân hàng/Admin đối soát'
                        : ($r['nha_cung_cap'] === 'PAYOS'
                            ? 'payOS chờ kiểm tra/đối soát'
                            : 'Phụ huynh đã báo chuyển khoản · Chờ Admin đối soát'));
                $detailParts = array_filter([
                    "{$stuName} (PH {$r['ten_phu_huynh']})",
                    $prov,
                    $timeStr !== '' ? "lúc {$timeStr}" : null,
                    $statusNote,
                ]);
                $pendingPayments[] = [
                    'id' => 'pay-' . (int)$r['id'],
                    'severity' => 'critical',
                    'title' => "GD-{$r['id']} · {$r['ma_hd']} · " . number_format((int)$r['so_tien'], 0, ',', '.') . ' ₫',
                    'detail' => implode(' · ', $detailParts),
                    'actionLabel' => 'Đối soát ngay',
                    'screen' => 'admin-payments',
                    'searchKey' => 'apTxSearch',
                    'searchQuery' => 'GD-' . (int)$r['id'],
                ];
            }
        }

        // 1. Học viên có nguy cơ tụt phong độ (vắng >= 2 buổi trong 30 ngày hoặc điểm giảm >= 1.5 / điểm mới nhất < 5.0)
        $studentRisk = [];
        if (self::actorCan($actor, 'QuanLyLopHoc') || self::actorCan($actor, 'VanHanhBuoiHoc') || self::actorCan($actor, 'BaoCaoThongKe')) {
            $logRows = Store::rows(
                "SELECT s.hoc_vien_id, hv.ma_hv, hv.ho_ten, l.ma_lop, b.ngay,
                        s.trang_thai_diem_danh, s.diem_bai_tap_giay
                 FROM so_theo_doi_buoi_hoc s
                 JOIN buoi_hoc b ON b.id = s.buoi_hoc_id
                 JOIN lop_hoc l ON l.id = b.lop_id
                 JOIN hoc_vien hv ON hv.id = s.hoc_vien_id
                 WHERE hv.deleted_at IS NULL AND l.deleted_at IS NULL
                   AND b.trang_thai <> 'huy'
                   AND b.ngay >= DATE_SUB(CURRENT_DATE(), INTERVAL 45 DAY)" . $clsScope . "
                 ORDER BY b.ngay DESC, s.id DESC
                 LIMIT 400",
                $clsParams
            );
            $byStudent = [];
            $thirtyDaysAgo = date('Y-m-d', strtotime('-30 days'));
            foreach ($logRows as $r) {
                $sid = (int)$r['hoc_vien_id'];
                if (!isset($byStudent[$sid])) {
                    $byStudent[$sid] = [
                        'id' => $sid,
                        'maHv' => $r['ma_hv'],
                        'hoTen' => $r['ho_ten'],
                        'maLop' => $r['ma_lop'],
                        'absentTotal' => 0,
                        'absentUnexcused' => 0,
                        'scores' => [],
                    ];
                }
                if ((string)$r['ngay'] >= $thirtyDaysAgo && in_array($r['trang_thai_diem_danh'], ['vang_co_phep', 'vang_khong_phep'], true)) {
                    $byStudent[$sid]['absentTotal']++;
                    if ($r['trang_thai_diem_danh'] === 'vang_khong_phep') {
                        $byStudent[$sid]['absentUnexcused']++;
                    }
                }
                if ($r['diem_bai_tap_giay'] !== null && $r['diem_bai_tap_giay'] !== '') {
                    $byStudent[$sid]['scores'][] = (float)$r['diem_bai_tap_giay'];
                }
            }
            foreach ($byStudent as $st) {
                $reasons = [];
                $severity = 'warning';
                if ($st['absentTotal'] >= 2) {
                    $reasons[] = "Vắng {$st['absentTotal']} buổi trong 30 ngày qua" . ($st['absentUnexcused'] > 0 ? " ({$st['absentUnexcused']} không phép)" : '');
                    if ($st['absentUnexcused'] >= 2) $severity = 'critical';
                }
                if (count($st['scores']) >= 1 && $st['scores'][0] < 5.0) {
                    $reasons[] = 'Điểm gần nhất dưới trung bình (' . rtrim(rtrim(number_format($st['scores'][0], 1, '.', ''), '0'), '.') . '/10)';
                    $severity = 'critical';
                } elseif (count($st['scores']) >= 2 && ($st['scores'][1] - $st['scores'][0]) >= 1.5) {
                    $drop = number_format($st['scores'][1] - $st['scores'][0], 1, '.', '');
                    $reasons[] = "Điểm giảm {$drop}đ ({$st['scores'][1]} → {$st['scores'][0]})";
                }
                if ($reasons) {
                    $studentRisk[] = [
                        'id' => 'stu-' . $st['id'],
                        'severity' => $severity,
                        'title' => "{$st['hoTen']} ({$st['maHv']})",
                        'detail' => "{$st['maLop']} · " . implode(' · ', $reasons),
                        'actionLabel' => $isAdmin ? 'Xem báo cáo' : 'Xem học viên',
                        'screen' => $isAdmin ? 'admin-reports' : 'staff-students',
                        'searchKey' => $isAdmin ? null : 'stuBody',
                        'searchQuery' => $st['maHv'],
                    ];
                }
            }
            usort($studentRisk, static fn($a, $b) => ($a['severity'] === 'critical' ? 0 : 1) <=> ($b['severity'] === 'critical' ? 0 : 1));
            $studentRisk = array_slice($studentRisk, 0, 8);
        }

        // 2. Ca học trong 48 giờ tới chưa đủ phân công hoặc đang mở tuyển ca
        $unassignedSessions = [];
        if (self::actorCan($actor, 'VanHanhBuoiHoc')) {
            $sessRows = Store::rows(
                "SELECT b.id, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma_lop, l.ten_lop,
                        (SELECT COUNT(*) FROM phan_cong_buoi_hoc pc
                         WHERE pc.buoi_hoc_id = b.id AND pc.vai_tro = 'day_chinh' AND pc.trang_thai <> 'da_go') AS has_main,
                        (SELECT GROUP_CONCAT(DISTINCT tc.vai_tro SEPARATOR ',') FROM de_xuat_tuyen_ca tc
                         WHERE tc.buoi_hoc_id = b.id AND tc.trang_thai = 'dang_mo') AS open_roles
                 FROM buoi_hoc b
                 JOIN lop_hoc l ON l.id = b.lop_id
                 WHERE l.deleted_at IS NULL
                   AND b.trang_thai = 'du_kien'
                   AND TIMESTAMP(b.ngay, b.gio_bat_dau) >= NOW()
                   AND TIMESTAMP(b.ngay, b.gio_bat_dau) <= DATE_ADD(NOW(), INTERVAL 48 HOUR)" . $clsScope . "
                 HAVING has_main = 0 OR open_roles IS NOT NULL
                 ORDER BY b.ngay ASC, b.gio_bat_dau ASC
                 LIMIT 8",
                $clsParams
            );
            foreach ($sessRows as $r) {
                $missingMain = (int)$r['has_main'] === 0;
                $dayStr = date('d/m', strtotime((string)$r['ngay']));
                $timeStr = substr((string)$r['gio_bat_dau'], 0, 5) . '–' . substr((string)$r['gio_ket_thuc'], 0, 5);
                $reason = $missingMain
                    ? 'Chưa phân công Giáo viên/Gia sư chính'
                    : 'Đang mở tuyển ca (' . str_replace(['day_chinh', 'tro_giang'], ['Dạy chính', 'Trợ giảng'], (string)$r['open_roles']) . ')';
                $unassignedSessions[] = [
                    'id' => 'ses-' . (int)$r['id'],
                    'severity' => $missingMain ? 'critical' : 'warning',
                    'title' => "{$r['ma_lop']} · {$dayStr} ({$timeStr})",
                    'detail' => "{$r['ten_lop']} · {$reason}",
                    'actionLabel' => $missingMain ? 'Xếp người dạy' : 'Duyệt tuyển ca',
                    'screen' => $missingMain ? ($isAdmin ? 'admin-schedule' : 'staff-schedule') : 'staff-recruitment',
                    'searchKey' => null,
                    'searchQuery' => null,
                ];
            }
        }

        // 3. Hóa đơn quá hạn / sắp đến hạn trong 3 ngày chưa thu đủ
        $overdueInvoices = [];
        if (self::actorCan($actor, 'HocPhiThanhToan')) {
            $invScope = '';
            $invParams = [];
            if (!$isAdmin && !empty($actor['coSoId'])) {
                $invScope = " AND (EXISTS (SELECT 1 FROM lop_hoc_vien x JOIN lop_hoc lx ON lx.id=x.lop_id
                    WHERE x.hoc_vien_id = hv.id AND lx.co_so_id = ? AND lx.deleted_at IS NULL)
                    OR NOT EXISTS (SELECT 1 FROM lop_hoc_vien x WHERE x.hoc_vien_id = hv.id))";
                $invParams[] = (int)$actor['coSoId'];
            }
            $invRows = Store::rows(
                "SELECT hd.id, hd.ma_hd, hd.phai_thu, hd.da_thu, hd.han_thanh_toan,
                        DATEDIFF(CURRENT_DATE(), hd.han_thanh_toan) AS days_past,
                        hv.ho_ten AS ten_hoc_vien, hv.ma_hv
                 FROM hoa_don hd
                 LEFT JOIN dang_ky_khoa_hoc dk ON dk.id = hd.dang_ky_khoa_hoc_id
                 LEFT JOIN lop_hoc_vien lhv ON lhv.id = hd.lop_hoc_vien_id
                 JOIN hoc_vien hv ON hv.id = COALESCE(dk.hoc_vien_id, lhv.hoc_vien_id)
                 WHERE hv.deleted_at IS NULL
                   AND hd.trang_thai IN ('chua_thanh_toan', 'mot_phan')
                   AND (hd.phai_thu - hd.da_thu) > 0
                   AND hd.han_thanh_toan IS NOT NULL
                   AND hd.han_thanh_toan <= DATE_ADD(CURRENT_DATE(), INTERVAL 3 DAY)" . $invScope . "
                 ORDER BY hd.han_thanh_toan ASC, hd.id ASC
                 LIMIT 8",
                $invParams
            );
            foreach ($invRows as $r) {
                $daysPast = (int)$r['days_past'];
                $remaining = max(0, (int)$r['phai_thu'] - (int)$r['da_thu']);
                $dueNote = $daysPast > 0
                    ? "Quá hạn {$daysPast} ngày"
                    : ($daysPast === 0 ? 'Đến hạn hôm nay' : 'Còn ' . abs($daysPast) . ' ngày tới hạn');
                $overdueInvoices[] = [
                    'id' => 'inv-' . (int)$r['id'],
                    'severity' => $daysPast > 0 ? 'critical' : 'warning',
                    'title' => "{$r['ma_hd']} · {$r['ten_hoc_vien']}",
                    'detail' => "{$dueNote} (hạn " . date('d/m/Y', strtotime((string)$r['han_thanh_toan'])) . ') · Còn ' . number_format($remaining, 0, ',', '.') . ' ₫',
                    'actionLabel' => $isAdmin ? 'Đối soát thu' : 'Xem hóa đơn',
                    'screen' => $isAdmin ? 'admin-payments' : 'staff-billing',
                    'searchKey' => $isAdmin ? 'apTxSearch' : 'invSearch',
                    'searchQuery' => $r['ma_hd'],
                ];
            }
        }

        // 4. Quên check-out (>30 phút sau giờ kết thúc) & Đơn chờ duyệt quá 24 giờ
        $attendanceAndRequests = [];
        if (self::actorCan($actor, 'VanHanhBuoiHoc') || $isAdmin) {
            $forgotRows = Store::rows(
                "SELECT pc.id, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma_lop, u.hoten, pc.vai_tro
                 FROM phan_cong_buoi_hoc pc
                 JOIN buoi_hoc b ON b.id = pc.buoi_hoc_id
                 JOIN lop_hoc l ON l.id = b.lop_id
                 JOIN users u ON u.user_id = pc.user_id
                 WHERE l.deleted_at IS NULL
                   AND pc.trang_thai <> 'da_go'
                   AND pc.checkin_luc IS NOT NULL
                   AND pc.checkout_luc IS NULL
                   AND b.trang_thai <> 'huy'
                   AND TIMESTAMP(b.ngay, b.gio_ket_thuc) < DATE_SUB(NOW(), INTERVAL 30 MINUTE)" . $clsScope . "
                 ORDER BY b.ngay DESC, b.gio_ket_thuc DESC
                 LIMIT 5",
                $clsParams
            );
            foreach ($forgotRows as $r) {
                $dayStr = date('d/m', strtotime((string)$r['ngay']));
                $timeStr = substr((string)$r['gio_bat_dau'], 0, 5) . '–' . substr((string)$r['gio_ket_thuc'], 0, 5);
                $attendanceAndRequests[] = [
                    'id' => 'co-' . (int)$r['id'],
                    'severity' => 'critical',
                    'title' => "{$r['hoten']} chưa Check-out · {$r['ma_lop']}",
                    'detail' => "Ca {$dayStr} ({$timeStr}) đã kết thúc nhưng chưa ghi nhận giờ ra",
                    'actionLabel' => $isAdmin ? 'Xem công/ngoại lệ' : 'Xem lịch ca',
                    'screen' => $isAdmin ? 'admin-exceptions' : 'staff-schedule',
                    'searchKey' => null,
                    'searchQuery' => null,
                ];
            }

            if (!$isAdmin) {
                $stalePersonal = Store::rows(
                    "SELECT d.id, d.doi_tuong, d.created_at, l.ma_lop, b.ngay, u.hoten AS nguoi_gui
                     FROM don_xin_nghi d
                     JOIN buoi_hoc b ON b.id = d.buoi_hoc_id
                     JOIN lop_hoc l ON l.id = b.lop_id
                     JOIN users u ON u.user_id = d.nguoi_gui_id
                     WHERE l.deleted_at IS NULL
                       AND d.trang_thai = 'cho_duyet'
                       AND d.created_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)" . $clsScope . "
                     ORDER BY d.created_at ASC
                     LIMIT 4",
                    $clsParams
                );
                foreach ($stalePersonal as $r) {
                    $attendanceAndRequests[] = [
                        'id' => 'lv-' . (int)$r['id'],
                        'severity' => 'warning',
                        'title' => "Đơn nghỉ/đổi lịch #{$r['id']} chờ > 24h",
                        'detail' => "{$r['nguoi_gui']} · {$r['ma_lop']} ngày " . date('d/m/Y', strtotime((string)$r['ngay'])),
                        'actionLabel' => 'Xử lý đơn',
                        'screen' => 'staff-approve',
                        'searchKey' => null,
                        'searchQuery' => null,
                    ];
                }
            }
        }
        if ($isAdmin) {
            $staleClassLeaves = Store::rows(
                "SELECT r.id, l.ma_lop, b.ngay, u.hoten AS nguoi_gui
                 FROM yeu_cau_nghi_lop r
                 JOIN buoi_hoc b ON b.id = r.buoi_hoc_id
                 JOIN lop_hoc l ON l.id = b.lop_id
                 JOIN users u ON u.user_id = r.nguoi_gui_id
                 WHERE l.deleted_at IS NULL
                   AND r.trang_thai = 'cho_duyet'
                 ORDER BY b.ngay ASC, r.id ASC
                 LIMIT 3"
            );
            foreach ($staleClassLeaves as $r) {
                $attendanceAndRequests[] = [
                    'id' => 'clv-' . (int)$r['id'],
                    'severity' => 'critical',
                    'title' => "Đơn nghỉ cả lớp #{$r['id']} chờ Admin duyệt",
                    'detail' => "{$r['nguoi_gui']} · {$r['ma_lop']} ngày " . date('d/m/Y', strtotime((string)$r['ngay'])),
                    'actionLabel' => 'Duyệt ngay',
                    'screen' => 'admin-exceptions',
                    'searchKey' => null,
                    'searchQuery' => null,
                ];
            }
            $staleCorr = Store::rows(
                "SELECT dc.id, dc.created_at, u.hoten AS nguoi_yeu_cau, l.ma_lop
                 FROM dieu_chinh_cong dc
                 JOIN phan_cong_buoi_hoc pc ON pc.id = dc.phan_cong_id
                 JOIN buoi_hoc b ON b.id = pc.buoi_hoc_id
                 JOIN lop_hoc l ON l.id = b.lop_id
                 JOIN users u ON u.user_id = dc.nguoi_yeu_cau_id
                 WHERE dc.trang_thai = 'cho_duyet'
                   AND dc.created_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                 ORDER BY dc.created_at ASC
                 LIMIT 3"
            );
            foreach ($staleCorr as $r) {
                $attendanceAndRequests[] = [
                    'id' => 'cor-' . (int)$r['id'],
                    'severity' => 'warning',
                    'title' => "Đề nghị chỉnh công #{$r['id']} chờ > 24h",
                    'detail' => "{$r['nguoi_yeu_cau']} · {$r['ma_lop']}",
                    'actionLabel' => 'Duyệt công',
                    'screen' => 'admin-exceptions',
                    'searchKey' => null,
                    'searchQuery' => null,
                ];
            }
        }

        $allItems = array_merge($pendingPayments, $studentRisk, $unassignedSessions, $overdueInvoices, $attendanceAndRequests);
        $criticalCount = count(array_filter($allItems, static fn($i) => $i['severity'] === 'critical'));
        $warningCount = count(array_filter($allItems, static fn($i) => $i['severity'] === 'warning'));

        $categories = [];
        if ($isAdmin) {
            $categories[] = ['key' => 'pendingPayments', 'label' => 'Chờ đối soát CK', 'items' => $pendingPayments];
        }
        $categories[] = ['key' => 'studentRisk', 'label' => 'Học viên cần chú ý', 'items' => $studentRisk];
        $categories[] = ['key' => 'unassignedSessions', 'label' => 'Ca 48h thiếu phân công', 'items' => $unassignedSessions];
        $categories[] = ['key' => 'overdueInvoices', 'label' => 'Hóa đơn quá/sắp hạn', 'items' => $overdueInvoices];
        $categories[] = ['key' => 'attendanceAndRequests', 'label' => 'Quên check-out & Đơn > 24h', 'items' => $attendanceAndRequests];

        return [
            'generatedAt' => date('c'),
            'counts' => [
                'total' => count($allItems),
                'critical' => $criticalCount,
                'warning' => $warningCount,
                'pendingPayments' => count($pendingPayments),
                'studentRisk' => count($studentRisk),
                'unassignedSessions' => count($unassignedSessions),
                'overdueInvoices' => count($overdueInvoices),
                'attendanceAndRequests' => count($attendanceAndRequests),
            ],
            'categories' => $categories,
        ];
    }

    public static function quickSearch(string $q, array $actor): array
    {
        if ($q === '') {
            return ['items' => []];
        }
        $isAdmin = ($actor['role'] ?? '') === 'ADMIN';
        $coSoId = (!$isAdmin && !empty($actor['coSoId'])) ? (int)$actor['coSoId'] : null;
        $like = '%' . $q . '%';
        $items = [];

        // 1. Học viên
        if (self::actorCan($actor, 'QuanLyLopHoc') || self::actorCan($actor, 'TiepNhanYeuCau')) {
            $stuScope = $coSoId ? " AND (EXISTS (SELECT 1 FROM lop_hoc_vien x JOIN lop_hoc l ON l.id=x.lop_id WHERE x.hoc_vien_id=hv.id AND l.co_so_id=? AND l.deleted_at IS NULL) OR NOT EXISTS (SELECT 1 FROM lop_hoc_vien x WHERE x.hoc_vien_id=hv.id))" : '';
            $stuParams = $coSoId ? [$like, $like, $coSoId] : [$like, $like];
            $students = Store::rows(
                "SELECT hv.id, hv.ma_hv, hv.ho_ten, cl.ten AS ten_cap_lop, ph.hoten AS ten_phu_huynh
                 FROM hoc_vien hv
                 LEFT JOIN cap_lop cl ON cl.id = hv.cap_lop_id
                 JOIN users ph ON ph.user_id = hv.phu_huynh_user_id AND ph.is_deleted = 0
                 WHERE hv.deleted_at IS NULL AND (hv.ma_hv LIKE ? OR hv.ho_ten LIKE ?)" . $stuScope . "
                 ORDER BY hv.id DESC LIMIT 5",
                $stuParams
            );
            foreach ($students as $r) {
                $items[] = [
                    'type' => 'student',
                    'typeLabel' => 'Học viên',
                    'id' => (int)$r['id'],
                    'title' => "{$r['ho_ten']} ({$r['ma_hv']})",
                    'subtitle' => trim(($r['ten_cap_lop'] ?: 'Học viên') . ' · PH: ' . $r['ten_phu_huynh']),
                    'screen' => $isAdmin ? 'admin-courses' : 'staff-students',
                    'searchKey' => $isAdmin ? 'acEnrollSearch' : 'stuBody',
                    'searchQuery' => $r['ma_hv'],
                ];
            }
        }

        // 2. Phụ huynh (hỗ trợ cả mã PH-<id>)
        if (self::actorCan($actor, 'TiepNhanYeuCau') || self::actorCan($actor, 'QuanLyLopHoc')) {
            $phId = preg_match('/^PH-?(\d+)$/i', $q, $m) ? (int)$m[1] : null;
            $phScope = $coSoId ? " AND (EXISTS (SELECT 1 FROM hoc_vien hv JOIN lop_hoc_vien x ON x.hoc_vien_id=hv.id JOIN lop_hoc l ON l.id=x.lop_id WHERE hv.phu_huynh_user_id=u.user_id AND hv.deleted_at IS NULL AND l.co_so_id=? AND l.deleted_at IS NULL) OR NOT EXISTS (SELECT 1 FROM hoc_vien hv JOIN lop_hoc_vien x ON x.hoc_vien_id=hv.id WHERE hv.phu_huynh_user_id=u.user_id AND hv.deleted_at IS NULL))" : '';
            $phCond = $phId !== null
                ? "(u.user_id = ? OR CONCAT('PH-', u.user_id) LIKE ?)"
                : "(CONCAT('PH-', u.user_id) LIKE ? OR u.hoten LIKE ? OR u.sdt LIKE ? OR u.email LIKE ?)";
            $phParams = $phId !== null ? [$phId, $like] : [$like, $like, $like, $like];
            if ($coSoId) $phParams[] = $coSoId;
            $parents = Store::rows(
                "SELECT DISTINCT u.user_id, u.hoten, u.sdt, u.email
                 FROM users u
                 LEFT JOIN account a ON a.user_id = u.user_id AND a.is_deleted = 0
                 LEFT JOIN role_group g ON g.group_id = a.group_id AND g.is_deleted = 0
                 WHERE u.is_deleted = 0
                   AND (g.group_name = 'PhuHuynh' OR EXISTS (SELECT 1 FROM hoc_vien hv WHERE hv.phu_huynh_user_id = u.user_id AND hv.deleted_at IS NULL))
                   AND {$phCond}" . $phScope . "
                 ORDER BY u.user_id DESC LIMIT 5",
                $phParams
            );
            foreach ($parents as $r) {
                $code = 'PH-' . (int)$r['user_id'];
                $items[] = [
                    'type' => 'parent',
                    'typeLabel' => 'Phụ huynh',
                    'id' => (int)$r['user_id'],
                    'title' => "{$r['hoten']} ({$code})",
                    'subtitle' => trim(($r['sdt'] ?: '—') . ' · ' . ($r['email'] ?: '—')),
                    'screen' => $isAdmin ? 'staff-intake' : 'staff-parents',
                    'searchKey' => $isAdmin ? null : 'parentsTableBody',
                    'searchQuery' => $code,
                ];
            }
        }

        // 3. Lớp học
        if (self::actorCan($actor, 'QuanLyLopHoc') || self::actorCan($actor, 'VanHanhBuoiHoc')) {
            [$clsScope, $clsParams] = \App\Shared\Access::classScope($actor);
            $classes = Store::rows(
                "SELECT l.id, l.ma_lop, l.ten_lop, l.trang_thai, m.ten AS ten_mon, cs.ten_co_so
                 FROM lop_hoc l
                 JOIN mon_hoc m ON m.id = l.mon_hoc_id
                 LEFT JOIN co_so cs ON cs.id = l.co_so_id
                 WHERE l.deleted_at IS NULL AND (l.ma_lop LIKE ? OR l.ten_lop LIKE ?)" . $clsScope . "
                 ORDER BY l.id DESC LIMIT 5",
                [$like, $like, ...$clsParams]
            );
            foreach ($classes as $r) {
                $items[] = [
                    'type' => 'class',
                    'typeLabel' => 'Lớp học',
                    'id' => (int)$r['id'],
                    'title' => "{$r['ma_lop']} · {$r['ten_lop']}",
                    'subtitle' => trim($r['ten_mon'] . ($r['ten_co_so'] ? ' · ' . $r['ten_co_so'] : ' · Online / Tại nhà')),
                    'screen' => $isAdmin ? 'admin-courses' : 'staff-classes',
                    'searchKey' => $isAdmin ? 'acClassSearch' : 'staffClassSearch',
                    'searchQuery' => $r['ma_lop'],
                ];
            }
        }

        // 4. Hóa đơn
        if (self::actorCan($actor, 'HocPhiThanhToan')) {
            $invScope = $coSoId ? " AND (EXISTS (SELECT 1 FROM lop_hoc_vien x JOIN lop_hoc lx ON lx.id=x.lop_id WHERE x.hoc_vien_id=hv.id AND lx.co_so_id=? AND lx.deleted_at IS NULL) OR NOT EXISTS (SELECT 1 FROM lop_hoc_vien x WHERE x.hoc_vien_id=hv.id))" : '';
            $invParams = $coSoId ? [$like, $like, $coSoId] : [$like, $like];
            $invoices = Store::rows(
                "SELECT hd.id, hd.ma_hd, hd.phai_thu, hd.da_thu, hd.trang_thai, hv.ho_ten AS ten_hoc_vien
                 FROM hoa_don hd
                 LEFT JOIN dang_ky_khoa_hoc dk ON dk.id = hd.dang_ky_khoa_hoc_id
                 LEFT JOIN lop_hoc_vien lhv ON lhv.id = hd.lop_hoc_vien_id
                 JOIN hoc_vien hv ON hv.id = COALESCE(dk.hoc_vien_id, lhv.hoc_vien_id)
                 WHERE hv.deleted_at IS NULL AND (hd.ma_hd LIKE ? OR hv.ho_ten LIKE ?)" . $invScope . "
                 ORDER BY hd.id DESC LIMIT 5",
                $invParams
            );
            foreach ($invoices as $r) {
                $rem = max(0, (int)$r['phai_thu'] - (int)$r['da_thu']);
                $items[] = [
                    'type' => 'invoice',
                    'typeLabel' => 'Hóa đơn',
                    'id' => (int)$r['id'],
                    'title' => "{$r['ma_hd']} · {$r['ten_hoc_vien']}",
                    'subtitle' => $rem > 0 ? 'Còn phải thu ' . number_format($rem, 0, ',', '.') . ' ₫' : 'Đã thu đủ',
                    'screen' => $isAdmin ? 'admin-payments' : 'staff-billing',
                    'searchKey' => $isAdmin ? 'apTxSearch' : 'invSearch',
                    'searchQuery' => $r['ma_hd'],
                ];
            }
        }

        // 5. Nhân sự (CHỈ ADMIN — không lộ lương/đơn giá)
        if ($isAdmin) {
            $staffRows = Store::rows(
                "SELECT u.user_id, u.hoten, u.email, a.username, g.group_name, ns.phan_loai
                 FROM account a
                 JOIN users u ON u.user_id = a.user_id
                 JOIN role_group g ON g.group_id = a.group_id
                 LEFT JOIN nhan_su_chuyen_mon ns ON ns.user_id = u.user_id AND ns.deleted_at IS NULL
                 WHERE a.is_deleted = 0 AND u.is_deleted = 0 AND g.is_deleted = 0 AND g.group_name <> 'PhuHuynh'
                   AND (u.hoten LIKE ? OR u.email LIKE ? OR a.username LIKE ?)
                 ORDER BY u.hoten ASC LIMIT 5",
                [$like, $like, $like]
            );
            foreach ($staffRows as $r) {
                $roleText = $r['group_name'] === 'Admin' ? 'Admin'
                    : ($r['group_name'] === 'NhanVien' ? 'Giáo vụ'
                    : (str_contains((string)$r['phan_loai'], 'giao_vien') ? 'Giáo viên'
                    : (str_contains((string)$r['phan_loai'], 'gia_su') ? 'Gia sư' : 'Trợ giảng')));
                $items[] = [
                    'type' => 'staff',
                    'typeLabel' => 'Nhân sự',
                    'id' => (int)$r['user_id'],
                    'title' => "{$r['hoten']} ({$roleText})",
                    'subtitle' => trim(($r['username'] ?: '—') . ' · ' . ($r['email'] ?: '—')),
                    'screen' => 'admin-staff',
                    'searchKey' => 'staffSearchInput',
                    'searchQuery' => $r['hoten'],
                ];
            }
        }

        return ['items' => $items];
    }
}
