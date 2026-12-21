<?php
namespace App\Modules\Administration\Features\Staff;

use App\Shared\{ApiException,Store};
use App\Modules\Administration\Features\Permissions\PermissionsRepository;

final class StaffRepository
{
    public static function all(): array
    {
        $hidden = array_flip(\App\Modules\People\Features\Parents\ParentsRepository::hiddenPublicTeacherIds());
        $avatars = self::avatarUrlMap();
        $rows = Store::rows("SELECT u.user_id,u.hoten,u.email,u.sdt,a.account_id,a.username,a.status,g.group_name,
            ns.id AS nhan_su_id,ns.phan_loai,ns.don_gia_gio_chuan,ns.gioi_thieu,ns.ngan_hang,ns.so_tai_khoan,
            (SELECT GROUP_CONCAT(CONCAT(m.ten,' ',sm.cap_lop_tu,'–',sm.cap_lop_den) SEPARATOR ', ')
                FROM nhan_su_mon sm JOIN mon_hoc m ON m.id=sm.mon_hoc_id WHERE sm.nhan_su_id=ns.id) AS chuyen_mon,
            (SELECT GROUP_CONCAT(CONCAT(CASE WHEN lr.thu=8 THEN 'CN' ELSE CONCAT('T',lr.thu) END,' ',TIME_FORMAT(lr.gio_bat_dau,'%H:%i'),'–',TIME_FORMAT(lr.gio_ket_thuc,'%H:%i')) SEPARATOR ', ')
                FROM nhan_su_lich_ranh lr WHERE lr.nhan_su_id=ns.id) AS lich_ranh
            FROM account a JOIN users u ON u.user_id=a.user_id JOIN role_group g ON g.group_id=a.group_id
            LEFT JOIN nhan_su_chuyen_mon ns ON ns.user_id=u.user_id AND ns.deleted_at IS NULL
            WHERE a.is_deleted=0 AND u.is_deleted=0 AND g.is_deleted=0 AND g.group_name<>'PhuHuynh'
            ORDER BY u.hoten,u.user_id LIMIT 1000");
        foreach ($rows as &$row) {
            $nsId = isset($row['nhan_su_id']) ? (int)$row['nhan_su_id'] : 0;
            $row['hien_thi_cong_khai'] = $nsId > 0 ? !isset($hidden[$nsId]) : false;
            $row['avatar_url'] = $avatars[(int)$row['user_id']] ?? null;
        }
        unset($row);
        return $rows;
    }
    public static function find(int $userId): array
    {
        return Store::one('SELECT u.*,ns.id AS nhan_su_id FROM users u LEFT JOIN nhan_su_chuyen_mon ns
            ON ns.user_id=u.user_id AND ns.deleted_at IS NULL WHERE u.user_id=? AND u.is_deleted=0',[$userId])
            ?? throw new ApiException(404,'Không tìm thấy nhân sự.');
    }
    public static function create(array $data,array $actor): int
    {
        return Store::transaction(function() use($data,$actor) {
            PermissionsRepository::lockAdministrator($actor);
            if(Store::one('SELECT account_id FROM account WHERE username=? FOR UPDATE',[$data['username']])) {
                throw new ApiException(409,'Tên đăng nhập này đã được sử dụng. Vui lòng chọn tên khác.','USERNAME_EXISTS');
            }
            if(!empty($data['email']) && Store::one('SELECT user_id FROM users WHERE email=? FOR UPDATE',[$data['email']])) {
                throw new ApiException(409,'Địa chỉ Email này đã được sử dụng bởi hồ sơ khác.','EMAIL_EXISTS');
            }
            if(!empty($data['sdt']) && Store::one('SELECT user_id FROM users WHERE sdt=? FOR UPDATE',[$data['sdt']])) {
                throw new ApiException(409,'Số điện thoại này đã được sử dụng bởi hồ sơ khác.','PHONE_EXISTS');
            }
            $userId=Store::insert('users',['hoten'=>$data['hoTen'],'email'=>$data['email'],'sdt'=>$data['sdt']]);
            $professional=in_array($data['role'],['giao_vien','gia_su','tro_giang'],true);
            $groupName=$professional?($data['role']==='tro_giang'?'TroGiang':'GiangVien'):$data['role'];
            $group=Store::one('SELECT group_id FROM role_group WHERE group_name=? AND is_deleted=0',[$groupName]);
            if(!$group) throw new ApiException(400,'Nhóm quyền chưa được khởi tạo.');
            if($professional) {
                $nsId=Store::insert('nhan_su_chuyen_mon',['user_id'=>$userId,'ma_ns'=>'NS-'.bin2hex(random_bytes(6)),
                    'phan_loai'=>$data['role'],'don_gia_gio_chuan'=>$data['donGiaGio'],'gioi_thieu'=>$data['gioiThieu']]);
                Store::execute('INSERT INTO lich_su_don_gia_gio(nhan_su_id,don_gia_gio,hieu_luc_tu,nguoi_dat_id) VALUES(?,?,NOW(6),?)',[$nsId,$data['donGiaGio'],$actor['userId']]);
            } else {
                Store::insert('nhan_vien',['user_id'=>$userId,'ma_nv'=>'NV-'.bin2hex(random_bytes(6)),
                    'chuc_vu'=>$data['role']==='Admin'?'Quản trị viên':'Giáo vụ','trang_thai'=>'dang_lam']);
            }
            $accountId=Store::insert('account',['user_id'=>$userId,'group_id'=>$group['group_id'],'username'=>$data['username'],
                'password_hash'=>password_hash($data['password'],PASSWORD_BCRYPT),'status'=>'active']);
            Store::recordAudit((int)$actor['userId'],'them','account',$accountId,null,
                ['userId'=>$userId,'username'=>$data['username'],'groupName'=>$groupName]);
            return $userId;
        });
    }

    public static function setPublicVisibility(int $userId, bool $visible, array $actor): array
    {
        return Store::transaction(function() use($userId,$visible,$actor) {
            PermissionsRepository::lockAdministrator($actor);
            $person = self::find($userId);
            if (!$person['nhan_su_id']) {
                throw new ApiException(400, 'Chỉ hồ sơ giáo viên, gia sư hoặc trợ giảng mới có tùy chọn hiển thị công khai.');
            }
            $nsId = (int)$person['nhan_su_id'];
            $beforeRow = Store::one("SELECT * FROM cau_hinh WHERE khoa='public_hidden_teacher_ids' FOR UPDATE");
            $hidden = \App\Modules\People\Features\Parents\ParentsRepository::hiddenPublicTeacherIds();
            if ($visible) {
                $hidden = array_values(array_filter($hidden, static fn($id) => $id !== $nsId));
            } elseif (!in_array($nsId, $hidden, true)) {
                $hidden[] = $nsId;
                sort($hidden);
            }
            $serialized = implode(',', $hidden);
            if (strlen($serialized) > 255) {
                throw new ApiException(400, 'Danh sách ẩn hiển thị đã đạt giới hạn lưu trữ.');
            }
            if ($beforeRow) {
                Store::execute("UPDATE cau_hinh SET gia_tri=? WHERE khoa='public_hidden_teacher_ids'", [$serialized]);
            } else {
                Store::execute("INSERT INTO cau_hinh(khoa,gia_tri,mo_ta) VALUES('public_hidden_teacher_ids',?,?)", [
                    $serialized,
                    'Danh sách ID hồ sơ giảng dạy tạm ẩn khỏi website công khai',
                ]);
            }
            Store::recordAudit((int)$actor['userId'], 'sua', 'nhan_su_chuyen_mon', $nsId,
                ['hienThiCongKhai' => !$visible],
                ['thao_tac' => 'duyet_hien_thi_cong_khai', 'hienThiCongKhai' => $visible]);
            return ['userId' => $userId, 'nhanSuId' => $nsId, 'hienThiCongKhai' => $visible];
        });
    }

    public static function avatarFilePath(string $hash): ?string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            return null;
        }
        return WRITEPATH . 'uploads/staff-avatars/' . $hash . '.jpg';
    }

    public static function avatarUrlFromValue(?string $raw): ?string
    {
        $val = trim((string)$raw);
        if ($val === '') {
            return null;
        }
        if (preg_match('/^[a-f0-9]{64}$/D', $val)) {
            $path = self::avatarFilePath($val);
            return ($path !== null && is_file($path))
                ? '/api/administration/staff/avatars/' . $val . '.jpg'
                : null;
        }
        if (preg_match('~^https://~i', $val)) {
            return $val;
        }
        return null;
    }

    public static function avatarUrlMap(): array
    {
        $rows = Store::rows("SELECT khoa, gia_tri FROM cau_hinh WHERE khoa LIKE 'staff.avatar.%'");
        $map = [];
        foreach ($rows as $row) {
            $uid = (int)substr((string)$row['khoa'], strlen('staff.avatar.'));
            if ($uid <= 0) continue;
            $url = self::avatarUrlFromValue((string)$row['gia_tri']);
            if ($url !== null) {
                $map[$uid] = $url;
            }
        }
        return $map;
    }

    public static function avatarUrl(int $userId): ?string
    {
        $row = Store::one('SELECT gia_tri FROM cau_hinh WHERE khoa=?', ['staff.avatar.' . $userId]);
        return $row ? self::avatarUrlFromValue((string)$row['gia_tri']) : null;
    }

    public static function saveAvatar(int $userId, string $hash, array $actor): array
    {
        return Store::transaction(function () use ($userId, $hash, $actor) {
            PermissionsRepository::lockAdministrator($actor);
            $person = self::find($userId);
            if (!$person['nhan_su_id']) {
                throw new ApiException(400, 'Chỉ hồ sơ giáo viên, gia sư hoặc trợ giảng mới hỗ trợ ảnh đại diện.');
            }
            $key = 'staff.avatar.' . $userId;
            $before = Store::one('SELECT * FROM cau_hinh WHERE khoa=? FOR UPDATE', [$key]);
            Store::execute(
                'INSERT INTO cau_hinh(khoa,gia_tri,mo_ta) VALUES(?,?,?) ON DUPLICATE KEY UPDATE gia_tri=VALUES(gia_tri)',
                [$key, $hash, 'Ảnh đại diện giảng viên công khai']
            );
            Store::recordAudit((int)$actor['userId'], 'sua', 'nhan_su_chuyen_mon', (int)$person['nhan_su_id'],
                $before ? ['avatar' => $before['gia_tri']] : null,
                ['thao_tac' => 'cap_nhat_avatar', 'avatar' => $hash]);
            return ['userId' => $userId, 'avatarUrl' => '/api/administration/staff/avatars/' . $hash . '.jpg'];
        });
    }

    public static function deleteAvatar(int $userId, array $actor): array
    {
        return Store::transaction(function () use ($userId, $actor) {
            PermissionsRepository::lockAdministrator($actor);
            $person = self::find($userId);
            $key = 'staff.avatar.' . $userId;
            $before = Store::one('SELECT * FROM cau_hinh WHERE khoa=? FOR UPDATE', [$key]);
            Store::execute('DELETE FROM cau_hinh WHERE khoa=?', [$key]);
            if ($before) {
                Store::recordAudit((int)$actor['userId'], 'sua', 'nhan_su_chuyen_mon',
                    $person['nhan_su_id'] ? (int)$person['nhan_su_id'] : null,
                    ['avatar' => $before['gia_tri']],
                    ['thao_tac' => 'xoa_avatar', 'avatar' => null]);
            }
            return ['userId' => $userId, 'avatarUrl' => null];
        });
    }
}
