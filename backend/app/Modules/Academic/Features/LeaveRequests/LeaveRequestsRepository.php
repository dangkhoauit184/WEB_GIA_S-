<?php
namespace App\Modules\Academic\Features\LeaveRequests;

use App\Shared\{ApiException,Store};
use App\Modules\Administration\Features\Permissions\PermissionsRepository;

final class LeaveRequestsRepository
{
    public static function personal(array $actor,?int $id=null): array
    {
        [$scope,$params]=\App\Shared\Access::classScope($actor);
        $sql='SELECT d.*,b.lop_id,b.ngay,b.gio_bat_dau,b.gio_ket_thuc,l.ma_lop,u.hoten AS nguoi_gui,hv.ho_ten AS ten_hoc_vien
            FROM don_xin_nghi d JOIN buoi_hoc b ON b.id=d.buoi_hoc_id JOIN lop_hoc l ON l.id=b.lop_id
            JOIN users u ON u.user_id=d.nguoi_gui_id LEFT JOIN hoc_vien hv ON hv.id=d.hoc_vien_id
            WHERE l.deleted_at IS NULL'.$scope;
        if($id!==null) { $sql.=' AND d.id=?';$params[]=$id; }
        $rows = Store::rows($sql.' ORDER BY d.id DESC',$params);
        foreach ($rows as $index => $row) {
            if ($row['doi_tuong'] === 'day_chinh') {
                $rows[$index]['lich_de_xuat'] = self::parseRescheduleProposal($row['ly_do']);
            }
        }
        return $rows;
    }

    private static function parseRescheduleProposal(?string $reason): ?array
    {
        if (!$reason) return null;
        if (!preg_match('/^\[Đổi lịch\].*?·\s*Đề xuất\s+(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2}(?::\d{2})?)[–-](\d{2}:\d{2}(?::\d{2})?)/u', trim($reason), $m)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $m[1]);
        if (!$date || $date->format('Y-m-d') !== $m[1]) return null;
        $start = strlen($m[2]) === 5 ? $m[2].':00' : $m[2];
        $end = strlen($m[3]) === 5 ? $m[3].':00' : $m[3];
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $start)
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $end)
            || $end <= $start) {
            return null;
        }
        return ['ngay' => $m[1], 'gioBatDau' => $start, 'gioKetThuc' => $end];
    }

    public static function decidePersonal(int $id,array $data,array $actor): array
    {
        return Store::transaction(function() use($id,$data,$actor) {
            $row=self::personal($actor,$id)[0]??null;
            if(!$row) throw new ApiException(404,'Không tìm thấy đơn nghỉ cá nhân.');
            \App\Shared\Access::classAllowed((int)$row['lop_id'],$actor);
            $before=Store::one('SELECT * FROM don_xin_nghi WHERE id=? FOR UPDATE',[$id]);
            if($before['trang_thai']===$data['trangThai'] && $before['ly_do_tu_choi']===$data['lyDoTuChoi']) return $before;
            if($before['trang_thai']!=='cho_duyet') throw new ApiException(409,'Đơn đã được xử lý.');

            $rescheduled = null;
            $sessionInfo = null;
            if ($data['trangThai'] === 'da_duyet' && ($before['doi_tuong'] ?? '') === 'day_chinh') {
                $proposal = self::parseRescheduleProposal($before['ly_do'] ?? null);
                if ($proposal !== null) {
                    $sessionId = (int)$before['buoi_hoc_id'];
                    $beforeSession = Store::one('SELECT * FROM buoi_hoc WHERE id=? FOR UPDATE', [$sessionId]);
                    if (!$beforeSession) {
                        throw new ApiException(404, 'Không tìm thấy buổi học cần đổi lịch.');
                    }
                    if ($beforeSession['trang_thai'] !== 'du_kien') {
                        throw new ApiException(409, 'Ca học không còn ở trạng thái dự kiến nên không thể tự động áp dụng lịch đổi.');
                    }
                    $now = Store::one('SELECT NOW() AS now')['now'];
                    if ($proposal['ngay'].' '.$proposal['gioBatDau'] <= $now) {
                        throw new ApiException(
                            409,
                            'Khung giờ đề xuất đổi lịch ('.date('d/m/Y', strtotime($proposal['ngay'])).' '.substr($proposal['gioBatDau'], 0, 5).') đã qua thời điểm hiện tại. Vui lòng từ chối đơn để người dạy gửi lại khung giờ mới.'
                        );
                    }
                    $sameClassConflict = Store::one(
                        "SELECT id, gio_bat_dau, gio_ket_thuc FROM buoi_hoc
                         WHERE lop_id=? AND id<>? AND ngay=? AND trang_thai NOT IN ('huy','doi')
                           AND gio_bat_dau<? AND gio_ket_thuc>? LIMIT 1",
                        [(int)$beforeSession['lop_id'], $sessionId, $proposal['ngay'], $proposal['gioKetThuc'], $proposal['gioBatDau']]
                    );
                    if ($sameClassConflict) {
                        throw new ApiException(
                            409,
                            'Lớp học đã có ca khác trùng khung giờ đề xuất ('.date('d/m/Y', strtotime($proposal['ngay'])).' '.substr((string)$sameClassConflict['gio_bat_dau'], 0, 5).'–'.substr((string)$sameClassConflict['gio_ket_thuc'], 0, 5).').'
                        );
                    }
                    $assignments = Store::rows("SELECT id,user_id,vai_tro,checkin_luc,bang_cong_id FROM phan_cong_buoi_hoc
                        WHERE buoi_hoc_id=? AND trang_thai<>'da_go' ORDER BY user_id FOR UPDATE", [$sessionId]);
                    foreach ($assignments as $pc) {
                        if ($pc['checkin_luc'] !== null || $pc['bang_cong_id'] !== null) {
                            throw new ApiException(409, 'Ca học đã có check-in hoặc chốt công nên không thể tự động đổi lịch.');
                        }
                    }
                    Store::execute('UPDATE buoi_hoc SET ngay=?, gio_bat_dau=?, gio_ket_thuc=? WHERE id=?',
                        [$proposal['ngay'], $proposal['gioBatDau'], $proposal['gioKetThuc'], $sessionId]);
                    Store::execute("UPDATE phan_cong_buoi_hoc SET gio_lich_bat_dau=?, gio_lich_ket_thuc=?
                        WHERE buoi_hoc_id=? AND trang_thai<>'da_go' AND checkin_luc IS NULL",
                        [$proposal['ngay'].' '.$proposal['gioBatDau'], $proposal['ngay'].' '.$proposal['gioKetThuc'], $sessionId]);
                    $afterSession = Store::one('SELECT * FROM buoi_hoc WHERE id=?', [$sessionId]);
                    Store::recordAudit((int)$actor['userId'], 'sua', 'buoi_hoc', $sessionId, $beforeSession,
                        $afterSession + ['thao_tac' => 'duyet_doi_lich', 'don_xin_nghi_id' => $id]);
                    $rescheduled = $proposal;
                    $sessionInfo = Store::one('SELECT b.id, b.lop_id, b.loai, b.pham_vi_bu, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma_lop, l.ten_lop
                        FROM buoi_hoc b JOIN lop_hoc l ON l.id=b.lop_id WHERE b.id=?', [$sessionId]);
                    $sessionInfo['_before'] = $beforeSession;
                    $sessionInfo['_assignments'] = $assignments;
                }
            }

            Store::execute('UPDATE don_xin_nghi SET trang_thai=?,ly_do_tu_choi=?,nguoi_duyet_id=?,duyet_luc=NOW() WHERE id=?',
                [$data['trangThai'],$data['lyDoTuChoi'],$actor['userId'],$id]);
            $after=Store::one('SELECT * FROM don_xin_nghi WHERE id=?',[$id]);
            Store::recordAudit((int)$actor['userId'],'duyet','don_xin_nghi',$id,$before,$after);

            $notifTitle = $rescheduled
                ? 'Đã duyệt đổi lịch ca học · '.($sessionInfo['ma_lop'] ?? '#'.$id)
                : 'Kết quả đơn nghỉ cá nhân #'.$id;
            $notifBody = $data['trangThai'] === 'da_duyet'
                ? ($rescheduled
                    ? 'Đơn đổi lịch #'.$id.' đã được duyệt. Lịch mới: '.date('d/m/Y', strtotime($rescheduled['ngay'])).' ('.substr($rescheduled['gioBatDau'], 0, 5).'–'.substr($rescheduled['gioKetThuc'], 0, 5).').'
                    : 'Đơn đã được duyệt.')
                : $data['lyDoTuChoi'];
            Store::execute("INSERT IGNORE INTO thong_bao(user_id,loai,tieu_de,noi_dung,doi_tuong_loai,doi_tuong_id,khoa_chong_trung,co_gui_email)
                VALUES (?,'duyet_don',?,?,'don_xin_nghi',?,?,1)", [
                (int)$before['nguoi_gui_id'], $notifTitle, $notifBody, $id, 'leave-decision:'.$id,
            ]);

            if ($rescheduled && $sessionInfo) {
                $oldLabel = date('d/m/Y', strtotime((string)$sessionInfo['_before']['ngay']))
                    .' ('.substr((string)$sessionInfo['_before']['gio_bat_dau'], 0, 5).'–'.substr((string)$sessionInfo['_before']['gio_ket_thuc'], 0, 5).')';
                $newLabel = date('d/m/Y', strtotime($rescheduled['ngay']))
                    .' ('.substr($rescheduled['gioBatDau'], 0, 5).'–'.substr($rescheduled['gioKetThuc'], 0, 5).')';
                foreach ($sessionInfo['_assignments'] as $pc) {
                    if ((int)$pc['user_id'] === (int)$before['nguoi_gui_id']) continue;
                    Store::execute("INSERT IGNORE INTO thong_bao(user_id,loai,tieu_de,noi_dung,doi_tuong_loai,doi_tuong_id,khoa_chong_trung,co_gui_email)
                        VALUES (?,'doi_lich',?,?,'buoi_hoc',?,?,1)", [
                        (int)$pc['user_id'],
                        'Cập nhật lịch ca học · '.$sessionInfo['ma_lop'],
                        'Ca học lớp '.$sessionInfo['ten_lop'].' đã được đổi từ '.$oldLabel.' sang '.$newLabel.'.',
                        (int)$sessionInfo['id'],
                        'reschedule-staff:'.$id.':'.(int)$pc['user_id'],
                    ]);
                }
                $parents = ($sessionInfo['loai'] === 'bu' && $sessionInfo['pham_vi_bu'] === 'ca_nhan')
                    ? Store::rows("SELECT DISTINCT hv.phu_huynh_user_id AS user_id FROM hoc_bu_hoc_vien hb JOIN hoc_vien hv ON hv.id=hb.hoc_vien_id
                        WHERE hb.buoi_bu_id=? AND hv.deleted_at IS NULL", [(int)$sessionInfo['id']])
                    : Store::rows("SELECT DISTINCT hv.phu_huynh_user_id AS user_id FROM lop_hoc_vien x JOIN hoc_vien hv ON hv.id=x.hoc_vien_id
                        WHERE x.lop_id=? AND hv.deleted_at IS NULL AND x.trang_thai IN ('dang_hoc','hoc_thu')
                          AND x.ngay_vao<=? AND (x.ngay_roi IS NULL OR x.ngay_roi>=?)",
                        [$sessionInfo['lop_id'], $rescheduled['ngay'], $rescheduled['ngay']]);
                foreach ($parents as $parent) {
                    Store::execute("INSERT IGNORE INTO thong_bao(user_id,loai,tieu_de,noi_dung,doi_tuong_loai,doi_tuong_id,khoa_chong_trung,co_gui_email)
                        VALUES (?,'doi_lich',?,?,'buoi_hoc',?,?,1)", [
                        (int)$parent['user_id'],
                        'Thông báo đổi lịch buổi học · '.$sessionInfo['ma_lop'],
                        'Buổi học lớp '.$sessionInfo['ten_lop'].' đã được đổi từ '.$oldLabel.' sang '.$newLabel.'.',
                        (int)$sessionInfo['id'],
                        'reschedule-parent:'.$id.':'.(int)$parent['user_id'],
                    ]);
                }
            }
            return $after;
        });
    }

    public static function classRequests(?array $actor=null): array
    {
        [$scope,$params]=$actor?\App\Shared\Access::classScope($actor):['',[]];
        return Store::rows('SELECT r.*,l.ma_lop,b.ngay,u.hoten AS nguoi_gui FROM yeu_cau_nghi_lop r
            JOIN buoi_hoc b ON b.id=r.buoi_hoc_id JOIN lop_hoc l ON l.id=b.lop_id
            JOIN users u ON u.user_id=r.nguoi_gui_id WHERE l.deleted_at IS NULL'.$scope.' ORDER BY r.id DESC LIMIT 500',$params);
    }
    public static function decideClass(int $id,array $data,array $actor): array
    {
        return Store::transaction(function() use($id,$data,$actor) {
            PermissionsRepository::lockAdministrator($actor);
            $before=Store::one('SELECT * FROM yeu_cau_nghi_lop WHERE id=? FOR UPDATE',[$id]);
            if(!$before) throw new ApiException(404,'Không tìm thấy yêu cầu nghỉ lớp.');
            if($before['trang_thai']===$data['trangThai']) return $before;
            if($before['trang_thai']!=='cho_duyet') throw new ApiException(409,'Yêu cầu đã được xử lý.','DECISION_CONFLICT');
            Store::execute('UPDATE yeu_cau_nghi_lop SET trang_thai=?,nguoi_duyet_id=?,duyet_luc=NOW(),ghi_chu=? WHERE id=?',
                [$data['trangThai'],$actor['userId'],$data['ghiChu'],$id]);
            $after=Store::one('SELECT * FROM yeu_cau_nghi_lop WHERE id=?',[$id]);
            Store::recordAudit((int)$actor['userId'],'duyet','yeu_cau_nghi_lop',$id,$before,$after);
            $sessionInfo=Store::one('SELECT b.id, b.lop_id, b.ngay, b.gio_bat_dau, b.gio_ket_thuc, l.ma_lop, l.ten_lop FROM buoi_hoc b JOIN lop_hoc l ON l.id=b.lop_id WHERE b.id=?',[$before['buoi_hoc_id']]);
            $approved=$data['trangThai']==='da_duyet';
            Store::execute("INSERT IGNORE INTO thong_bao(user_id,loai,tieu_de,noi_dung,doi_tuong_loai,doi_tuong_id,khoa_chong_trung,co_gui_email)
                VALUES (?,'duyet_don',?,?,'yeu_cau_nghi_lop',?,?,1)", [
                (int)$before['nguoi_gui_id'],
                'Kết quả yêu cầu nghỉ cả lớp #'.$id.($sessionInfo?' · '.$sessionInfo['ma_lop']:''),
                $approved
                    ? 'Yêu cầu nghỉ cả lớp đã được Admin phê duyệt.'.($data['ghiChu']?' Ghi chú: '.$data['ghiChu']:'')
                    : 'Yêu cầu nghỉ cả lớp chưa được duyệt.'.($data['ghiChu']?' Lý do: '.$data['ghiChu']:''),
                $id,
                'class-leave-decision:'.$id,
            ]);
            if($approved && $sessionInfo) {
                $parents=Store::rows("SELECT DISTINCT hv.phu_huynh_user_id AS user_id FROM lop_hoc_vien x JOIN hoc_vien hv ON hv.id=x.hoc_vien_id
                    WHERE x.lop_id=? AND hv.deleted_at IS NULL AND x.trang_thai IN ('dang_hoc','hoc_thu')
                      AND x.ngay_vao<=? AND (x.ngay_roi IS NULL OR x.ngay_roi>=?)",
                    [$sessionInfo['lop_id'],$sessionInfo['ngay'],$sessionInfo['ngay']]);
                foreach($parents as $parent) {
                    Store::execute("INSERT IGNORE INTO thong_bao(user_id,loai,tieu_de,noi_dung,doi_tuong_loai,doi_tuong_id,khoa_chong_trung,co_gui_email)
                        VALUES (?,'doi_lich',?,?,'buoi_hoc',?,?,1)", [
                        (int)$parent['user_id'],
                        'Thông báo nghỉ buổi học · '.$sessionInfo['ma_lop'],
                        'Buổi học lớp '.$sessionInfo['ten_lop'].' ngày '.date('d/m/Y', strtotime((string)$sessionInfo['ngay'])).' ('.substr($sessionInfo['gio_bat_dau'],0,5).'–'.substr($sessionInfo['gio_ket_thuc'],0,5).') đã được trung tâm phê duyệt nghỉ cả lớp.',
                        (int)$sessionInfo['id'],
                        'class-leave-parent:'.$id,
                    ]);
                }
            }
            return $after;
        });
    }
}
