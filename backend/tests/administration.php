<?php
if(getenv('TEST_WITH_DB')!=='1' || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*_test$/D',getenv('DB_NAME')?:'')) {
    fwrite(STDERR,"Refusing administration tests outside an isolated *_test database.\n");exit(1);
}
require __DIR__.'/bootstrap.php';

use App\Shared\Store;
use App\Modules\Administration\Features\Auth\AuthService;

$server=null;
try {
    [$server]=startServer(); $suffix=bin2hex(random_bytes(4));
    $adminName='catalog_'.$suffix;
    AuthService::bootstrap(['username'=>$adminName,'password'=>'Admin@123','hoTen'=>'Admin danh mục',
        'email'=>"admin.catalog.$suffix@example.test",'sdt'=>null]);
    $login=requestOk('/api/auth/login','POST',['username'=>$adminName,'password'=>'Admin@123']);
    $admin=$login['user'];$token=$login['token'];
    $groups=requestOk('/api/administration/permissions/groups','GET',null,$token);
    $groupIds=array_column($groups,'groupId','groupName');
    check(count($groups)===5,'five canonical groups');
    $functions=requestOk('/api/administration/permissions/functions','GET',null,$token);
    check(count($functions)===8,'eight canonical functions');
    $functionIds=array_column($functions,'functionId','functionName');
    check(http('/api/administration/catalog')[0]===401,'catalog requires login');
    check(http('/api/administration/permissions/groups')[0]===401,'permissions require login');

    $parent=Store::insert('users',['hoten'=>'Phụ huynh danh mục','email'=>"parent.catalog.$suffix@example.test"]);
    $parentAccount=Store::insert('account',['user_id'=>$parent,'group_id'=>$groupIds['PhuHuynh'],'username'=>'parent_'.$suffix,
        'password_hash'=>password_hash('Parent@123',PASSWORD_BCRYPT),'status'=>'active']);
    $parentToken=requestOk('/api/auth/login','POST',['username'=>'parent_'.$suffix,'password'=>'Parent@123'])['token'];
    $staff=Store::insert('users',['hoten'=>'Giáo vụ danh mục','email'=>"staff.catalog.$suffix@example.test"]);
    Store::insert('nhan_vien',['user_id'=>$staff,'ma_nv'=>'NV-'.$suffix,'trang_thai'=>'dang_lam']);
    $staffAccount=Store::insert('account',['user_id'=>$staff,'group_id'=>$groupIds['NhanVien'],'username'=>'staff_'.$suffix,
        'password_hash'=>password_hash('Staff@123',PASSWORD_BCRYPT),'status'=>'active']);
    $staffToken=requestOk('/api/auth/login','POST',['username'=>'staff_'.$suffix,'password'=>'Staff@123'])['token'];
    $catalog='/api/administration/catalog';$permissions='/api/administration/permissions';
    $lookups=requestOk($catalog,'GET',null,$parentToken);
    check(count($lookups['subjects'])>=6 && count($lookups['grade-levels'])===12,'parent lookup bootstrap');
    check(http($catalog.'/settings','GET',null,$parentToken)[0]===403,'parent cannot read operational settings');
    check(http($permissions.'/groups','GET',null,$staffToken)[0]===403,'staff cannot administer permissions');
    check(http($permissions.'/accounts','GET',null,$parentToken)[0]===403,'parent cannot enumerate accounts');
    check(http($catalog.'/subjects','POST',['ma'=>'NO','ten'=>'Không được phép'],$staffToken)[0]===403,'staff cannot mutate system catalogs');

    $subject=requestOk($catalog.'/subjects','POST',['ma'=>'M-'.$suffix,'ten'=>'Môn kiểm thử '.$suffix],$token,201);
    check($subject['isActive']===true,'subject default active');
    check(http($catalog.'/subjects','POST',['ma'=>'M-'.$suffix,'ten'=>'Môn khác '.$suffix],$token)[0]===409,'duplicate subject code');
    $changed=requestOk($catalog.'/subjects/'.$subject['id'],'PUT',['ten'=>'Môn đã sửa '.$suffix],$token);
    check($changed['ma']===$subject['ma'] && $changed['ten']!==$subject['ten'],'catalog partial update');
    $search=requestOk($catalog.'/subjects?q='.urlencode($changed['ten']),'GET',null,$parentToken);
    check(count($search)===1 && $search[0]['id']===$subject['id'],'Unicode catalog search');
    requestOk($catalog.'/subjects/'.$subject['id'],'DELETE',null,$token);
    $active=requestOk($catalog.'/subjects?isActive=1','GET',null,$parentToken);
    check(!in_array($subject['id'],array_column($active,'id'),true),'inactive subject excluded from picker');
    check(Store::one('SELECT id FROM mon_hoc WHERE id=?',[$subject['id']])!==null,'deactivation retains referenced row');
    check(requestOk($catalog.'/subjects/'.$subject['id'],'GET',null,$token)['isActive']===false,'inactive detail retained');
    requestOk($catalog.'/subjects/'.$subject['id'],'PUT',['isActive'=>true],$token);
    check(http($catalog.'/subjects/99999999','PUT',['ten'=>'Missing'],$token)[0]===404,'missing catalog item');
    check(http($catalog.'/subjects','POST',['ma'=>str_repeat('X',21),'ten'=>'Quá dài'],$token)[0]===400,'catalog string length');
    check(http($catalog.'/subjects','POST',['ma'=>'Bad','ten'=>'Bad','isActive'=>'false'],$token)[0]===400,'strict boolean');
    check(http($catalog.'/subjects/'.$subject['id'],'PUT',['id'=>999],$token)[0]===400,'immutable id');
    check(http($catalog.'/subjects?isActive=garbage','GET',null,$token)[0]===400,'invalid list filter');
    check(http($catalog.'/account','GET',null,$token)[0]===404,'catalog table whitelist');
    $grade=requestOk($catalog.'/grade-levels/9','GET',null,$token);
    requestOk($catalog.'/grade-levels/9','PUT',['ten'=>'Lớp Chín'],$token);
    requestOk($catalog.'/grade-levels/9','PUT',['ten'=>$grade['ten']],$token);
    check(http($catalog.'/grade-levels/9','DELETE',null,$token)[0]===405,'fixed grade not deleted');
    check(http($catalog.'/grade-levels','POST',['ten'=>'Lớp mới'],$token)[0]===405,'fixed grade not created');
    check(http($catalog.'/grade-levels/9','PUT',['capHoc'=>'thpt'],$token)[0]===400,'grade curriculum identity immutable');

    $region=requestOk($catalog.'/regions','POST',['ten'=>'Khu vực '.$suffix],$token,201);
    check($region['thanhPho']==='TP. Hồ Chí Minh','region city default');
    $campus=requestOk($catalog.'/campuses','POST',['maCoSo'=>'CS-'.$suffix,'tenCoSo'=>'Cơ sở kiểm thử',
        'diaChi'=>'Thủ Đức','email'=>"campus.$suffix@example.test",'khuVucId'=>$region['id'],'quanLyId'=>$staff],$token,201);
    requestOk($catalog.'/regions/'.$region['id'],'DELETE',null,$token);
    check(requestOk($catalog.'/campuses/'.$campus['id'],'GET',null,$token)['khuVucId']===$region['id'],'region deactivation does not erase campus linkage');
    check(http($catalog.'/campuses','POST',['maCoSo'=>'BAD-'.$suffix,'tenCoSo'=>'Không hợp lệ','diaChi'=>'X','khuVucId'=>$region['id']],$token)[0]===400,'cannot assign inactive region');
    check(http($catalog.'/campuses/'.$campus['id'],'PUT',['quanLyId'=>$parent],$token)[0]===400,'campus manager requires employee profile');
    requestOk($catalog.'/campuses/'.$campus['id'],'PUT',['tenCoSo'=>'Cơ sở mới','email'=>null],$token);
    requestOk($catalog.'/campuses/'.$campus['id'],'DELETE',null,$token);
    requestOk($catalog.'/regions/'.$region['id'],'PUT',['isActive'=>true],$token);
    $settings=requestOk($catalog.'/settings','GET',null,$token);
    $initialSetting=array_column($settings,'giaTri','khoa')['checkin_truoc_phut'];
    check(http($catalog.'/settings/checkin_truoc_phut','PUT',['giaTri'=>45],$token)[0]===400,'fixed unlimited checkin policy cannot be overridden');
    requestOk($catalog.'/settings/checkin_truoc_phut','PUT',['giaTri'=>(int)$initialSetting],$token);
    check(http($catalog.'/settings/checkin_truoc_phut','PUT',['giaTri'=>-2],$token)[0]===400,'values below unlimited sentinel denied');
    check(requestOk($catalog.'/settings/checkout_sau_phut','PUT',['giaTri'=>-1],$token)['giaTri']==='-1','unlimited checkout policy persisted');
    check(requestOk($catalog.'/settings/checkin_minh_chung','PUT',['giaTri'=>'khong'],$token)['giaTri']==='khong','no proof policy persisted');
    check(http($catalog.'/settings/checkin_minh_chung','PUT',['giaTri'=>'gps'],$token)[0]===400,'proof collection not enabled by current policy');
    check(http($catalog.'/settings/han_nhap_bao_cao_gio','PUT',['giaTri'=>0],$token)[0]===400,'report deadline must be positive');
    check(http($catalog.'/settings/JWT_SECRET','PUT',['giaTri'=>1],$token)[0]===404,'setting key whitelist');
    check(http($catalog.'/settings/checkin_tre_sau_phut','PUT',['giaTri'=>15],$token)[0]===400,'late threshold stays zero');
    $course=requestOk($catalog.'/courses','POST',['ma'=>'K-'.$suffix,'ten'=>'Khóa cơ bản học kỳ 1 đầy đủ','hocPhi'=>1200000],$token,201);
    check($course['hocPhi']===1200000 && $course['isActive'],'course created');
    check(http($catalog.'/courses','POST',['ma'=>'K-'.$suffix,'ten'=>'Trùng','hocPhi'=>1],$token)[0]===409,'duplicate course code');
    check(http($catalog.'/courses','POST',['ma'=>'FRAC-'.$suffix,'ten'=>'Lỗi','hocPhi'=>1.5],$token)[0]===400,'VND course fee is an integer');
    check(http($catalog.'/courses','GET',null,$staffToken)[0]===403,'course administration is admin only');
    requestOk($catalog.'/courses/'.$course['id'],'PUT',['hocPhi'=>1500000],$token);
    requestOk($catalog.'/courses/'.$course['id'],'DELETE',null,$token);
    check(Store::one('SELECT is_active FROM khoa_hoc WHERE id=?',[$course['id']])['is_active']===0,'course deactivation preserves row');

    $staffGroup=$groupIds['NhanVien'];
    $initial=requestOk("$permissions/groups/$staffGroup/permissions",'GET',null,$token);
    check(count($initial['permissions'])===8,'matrix includes absent deny rows');
    check(http('/api/people/teachers','GET',null,$staffToken)[0]===403,'staff initially lacks personnel permission');
    $payload=['version'=>$initial['version'],'permissions'=>[]];
    foreach($initial['permissions'] as $row) {
        unset($row['functionName']);
        if($row['functionId']===$functionIds['QuanLyNhanSu']) { $row['view']=true;$row['add']=true; }
        $payload['permissions'][]=$row;
    }
    $saved=requestOk("$permissions/groups/$staffGroup/permissions",'PUT',$payload,$token);
    check($saved['version']!==$initial['version'],'matrix version changes');
    $salaryPayload=['version'=>$saved['version'],'permissions'=>$payload['permissions']];
    foreach($salaryPayload['permissions'] as &$salaryRow) {
        if($salaryRow['functionId']===$functionIds['ChamCongLuong']) $salaryRow['view']=true;
    }
    unset($salaryRow);
    check(http("$permissions/groups/$staffGroup/permissions",'PUT',$salaryPayload,$token)[0]===400,'non admin cannot be granted salary access');
    requestOk('/api/people/teachers','GET',null,$staffToken);
    check(http("$permissions/groups/$staffGroup/permissions",'PUT',$payload,$token)[0]===409,'stale matrix rejected');
    $bad=['version'=>$saved['version'],'permissions'=>$payload['permissions']];
    array_pop($bad['permissions']);
    check(http("$permissions/groups/$staffGroup/permissions",'PUT',$bad,$token)[0]===400,'partial matrix rejected');
    check(requestOk("$permissions/groups/$staffGroup/permissions",'GET',null,$token)['version']===$saved['version'],'invalid matrix rolls back');
    $bad=['version'=>$saved['version'],'permissions'=>$payload['permissions']];
    $bad['permissions'][]=$bad['permissions'][0];
    check(http("$permissions/groups/$staffGroup/permissions",'PUT',$bad,$token)[0]===400,'duplicate matrix row rejected');
    $restore=[];
    foreach($initial['permissions'] as $row) { unset($row['functionName']);$restore[]=$row; }
    requestOk("$permissions/groups/$staffGroup/permissions",'PUT',['version'=>$saved['version'],'permissions'=>$restore],$token);
    check(http('/api/people/teachers','GET',null,$staffToken)[0]===403,'revoked right takes effect on existing token');
    $adminMatrix=requestOk($permissions.'/groups/'.$groupIds['Admin'].'/permissions','GET',null,$token);
    check(!in_array(false,array_column($adminMatrix['permissions'],'delete'),true),'admin effective full rights');
    $adminPayload=['version'=>$adminMatrix['version'],'permissions'=>$restore];
    check(http($permissions.'/groups/'.$groupIds['Admin'].'/permissions','PUT',$adminPayload,$token)[0]===400,'admin matrix immutable');
    check(http($permissions.'/groups/999999/permissions','GET',null,$token)[0]===404,'unknown group');
    requestOk("$permissions/groups/$staffGroup",'PUT',['description'=>'Giáo vụ kiểm thử'],$token);
    requestOk("$permissions/groups/$staffGroup",'PUT',['description'=>$initial['group']['description']],$token);

    $accounts=requestOk($permissions.'/accounts?q='.urlencode('staff_'.$suffix).'&perPage=1','GET',null,$token);
    check($accounts['total']===1 && count($accounts['items'])===1,'account search and pagination');
    check(!str_contains(json_encode($accounts),'password_hash'),'account API excludes credentials');
    check(http($permissions.'/accounts?perPage=101','GET',null,$token)[0]===400,'bounded pagination');
    check(http($permissions.'/accounts/'.$admin['accountId'].'/group','PUT',['groupId'=>$groupIds['PhuHuynh']],$token)[0]===403,'cannot demote oneself');
    check(http($permissions.'/accounts/'.$parentAccount.'/group','PUT',['groupId'=>$staffGroup],$token)[0]===400,'employee role requires employee profile');
    check(http($permissions.'/accounts/'.$parentAccount.'/group','PUT',['groupId'=>$groupIds['GiangVien']],$token)[0]===400,'teacher role requires professional profile');
    check(http($permissions.'/accounts/'.$staffAccount.'/group','PUT',['groupId'=>$groupIds['Admin']],$staffToken)[0]===403,'staff cannot escalate role');
    requestOk($permissions.'/accounts/'.$staffAccount.'/group','PUT',['groupId'=>$groupIds['PhuHuynh']],$token);
    check(requestOk('/api/auth/me','GET',null,$staffToken)['user']['role']==='PHU_HUYNH','role reassignment reflected without relogin');
    check(http('/api/people/students','POST',['maHv'=>'NO','hoTen'=>'Không','phuHuynhUserId'=>$parent],$staffToken)[0]===403,'stale staff JWT cannot write after reassignment');
    requestOk($permissions.'/accounts/'.$staffAccount.'/group','PUT',['groupId'=>$staffGroup],$token);
    check(requestOk('/api/auth/me','GET',null,$staffToken)['user']['role']==='GIAO_VU','staff role restored');
    $otherName='other_admin_'.$suffix;
    AuthService::bootstrap(['username'=>$otherName,'password'=>'Other@123','hoTen'=>'Admin khác','email'=>"other.$suffix@example.test",'sdt'=>null]);
    $other=requestOk('/api/auth/login','POST',['username'=>$otherName,'password'=>'Other@123']);
    requestOk($permissions.'/accounts/'.$other['user']['accountId'].'/group','PUT',['groupId'=>$groupIds['PhuHuynh']],$token);
    check(http($permissions.'/groups','GET',null,$other['token'])[0]===403,'demoted admin immediately loses management access');
    check(Store::one("SELECT COUNT(*) AS n FROM audit_log WHERE user_id=? AND bang='role_group_function'",[$admin['userId']])['n']===2,'matrix writes audited, rejected writes not audited');
    check(Store::one("SELECT COUNT(*) AS n FROM audit_log WHERE user_id=? AND bang IN ('mon_hoc','khu_vuc','co_so','cap_lop','cau_hinh')",[$admin['userId']])['n']>=12,'catalog writes audited');
    $candidate=Store::insert('users',['hoten'=>'Hồ sơ chưa có tài khoản','email'=>"candidate.$suffix@example.test"]);
    $candidates=requestOk($permissions.'/account-candidates?q='.urlencode("candidate.$suffix"),'GET',null,$token);
    check(in_array($candidate,array_column($candidates,'userId'),true),'candidate lookup finds unassigned profile');
    $created=requestOk($permissions.'/accounts','POST',['userId'=>$candidate,'groupId'=>$groupIds['PhuHuynh'],
        'username'=>'created_'.$suffix,'password'=>'Initial@123'],$token,201);
    $createdId=$created['accountId'];
    check(!str_contains(json_encode($created),'password'),'created account excludes password');
    $oldToken=requestOk('/api/auth/login','POST',['username'=>'created_'.$suffix,'password'=>'Initial@123'])['token'];
    requestOk($permissions.'/accounts/'.$createdId,'PUT',['status'=>'locked'],$token);
    check(http('/api/auth/me','GET',null,$oldToken)[0]===401,'locking invalidates the authenticated session');
    requestOk($permissions.'/accounts/'.$createdId,'PUT',['status'=>'active'],$token);
    check(http('/api/auth/me','GET',null,$oldToken)[0]===401,'unlocking does not restore revoked sessions');
    $newToken=requestOk('/api/auth/login','POST',['username'=>'created_'.$suffix,'password'=>'Initial@123'])['token'];
    requestOk($permissions.'/accounts/'.$createdId.'/password','PUT',['password'=>'Changed@123'],$token);
    check(http('/api/auth/me','GET',null,$newToken)[0]===401,'reset password revokes old session');
    check(http('/api/auth/login','POST',['username'=>'created_'.$suffix,'password'=>'Initial@123'])[0]===401,'old password rejected');
    requestOk('/api/auth/login','POST',['username'=>'created_'.$suffix,'password'=>'Changed@123']);
    check(http($permissions.'/accounts/'.$admin['accountId'],'PUT',['status'=>'locked'],$token)[0]===403,'self lock is forbidden');
    check(http($permissions.'/accounts/'.$createdId.'/password','PUT',['password'=>'NoRight@123'],$staffToken)[0]===403,'non admin cannot reset passwords');
    check(http($permissions.'/accounts','POST',['userId'=>$candidate,'groupId'=>$groupIds['PhuHuynh'],'username'=>'dup_'.$suffix,'password'=>'Duplicate@123'],$token)[0]===409,'one account per user');
    Store::recordAudit((int)$admin['userId'],'khac','account',$createdId,null,['password_hash'=>'sensitive','nested'=>['tokenHash'=>'sensitive']]);
    $sensitiveId=(int)Store::db()->insertID();
    $audit=requestOk('/api/administration/audit?bang=account&perPage=100','GET',null,$token);
    check($audit['total']>0,'audit pagination');
    $sensitive=requestOk('/api/administration/audit/'.$sensitiveId,'GET',null,$token);
    check($sensitive['duLieuMoi']['password_hash']==='[đã ẩn]' && $sensitive['duLieuMoi']['nested']['tokenHash']==='[đã ẩn]','audit recursively redacts secrets');
    check(http('/api/administration/audit','GET',null,$staffToken)[0]===403,'audit is admin only');
    check(http('/api/administration/audit?tuNgay=2026-11-20&denNgay=2026-11-01','GET',null,$token)[0]===400,'audit date order validated');
    check(http('/api/administration/audit/99999999','GET',null,$token)[0]===404,'missing audit returns 404');
    $summary=requestOk('/api/reporting/dashboard?month=2026-11','GET',null,$token);
    check(count($summary['revenue'])===6 && isset($summary['counts']['debt'],$summary['payroll']['total'],$summary['previousMonth']),'dashboard returns six months, debt, and admin payroll summary');
    check(http('/api/reporting/dashboard','GET',null,$staffToken)[0]===403,'admin dashboard blocked for staff');
    check(http('/api/reporting/dashboard?month=2026-99','GET',null,$token)[0]===400,'invalid dashboard month');
    check(http('/admin')[0]===303,'administration alias redirects to shared application');
    check(http('/admin-assets/administration.js')[0]===200 && http('/admin-assets/dashboard.css')[0]===200,'administration and reporting assets served');
    check(http('/admin-assets/server.env')[0]===404,'asset whitelist blocks private paths');

    // Approved prototype flows use the same isolated database as the administration suite.
    $phone='09'.str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT);
    $person=requestOk('/api/administration/staff','POST',['hoTen'=>'Người dạy quản trị','email'=>"operator.$suffix@example.test",
        'sdt'=>$phone,'role'=>'giao_vien','username'=>'operator_'.$suffix,'password'=>'Operator@123','donGiaGio'=>180000],$token,201);
    $personId=(int)$person['user']['userId']; $nsId=(int)$person['professional']['id'];
    check($person['professional']['donGiaGioChuan']==180000,'staff creation includes professional profile and initial rate');
    check(Store::one('SELECT COUNT(*) AS n FROM lich_su_don_gia_gio WHERE nhan_su_id=?',[$nsId])['n']===1,'initial rate history recorded');
    requestOk('/api/administration/staff','GET',null,$token);
    check(http('/api/administration/staff','GET',null,$staffToken)[0]===403,'personnel administration is admin only');
    $operatorToken=requestOk('/api/auth/login','POST',['username'=>'operator_'.$suffix,'password'=>'Operator@123'])['token'];
    $own=requestOk('/api/people/teachers/'.$nsId,'GET',null,$operatorToken);
    check(!array_key_exists('donGiaGioChuan',$own),'teacher cannot read hourly wage through legacy profile');
    requestOk('/api/administration/staff/'.$personId.'/profile','PUT',['monDays'=>[['monHocId'=>1,'capLopTu'=>1,'capLopDen'=>12,'hocPhiBuoiDeXuat'=>150000]],
        'lichRanhs'=>[['thu'=>2,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00']],'nganHang'=>'Test bank'],$token);
    check(count(requestOk('/api/administration/staff/'.$personId.'/profile','GET',null,$token)['professional']['lichRanhs'])===1,'professional subjects and availability persisted');
    check(http('/api/people/teachers/'.$nsId,'PUT',['donGiaGioChuan'=>1],$token)[0]===400,'legacy rate change must use snapshot-aware procedure');
    $room=requestOk($catalog.'/rooms','POST',['ten'=>'Phong-'.$suffix],$token,201);
    check(http($catalog.'/rooms','POST',['ten'=>'Phong-'.$suffix],$token)[0]===409,'duplicate room label rejected');
    requestOk($catalog.'/rooms','GET',null,$token);
    $activeCourse=requestOk($catalog.'/courses','POST',['ma'=>'LIVE-'.$suffix,'ten'=>'Khóa theo prototype','hocPhi'=>1950000],$token,201);
    $studentId=Store::insert('hoc_vien',['ma_hv'=>'HVA-'.$suffix,'ho_ten'=>'Học viên prototype','phu_huynh_user_id'=>$parent,'cap_lop_id'=>9]);
    $registrationId=Store::insert('dang_ky_khoa_hoc',['khoa_hoc_id'=>$activeCourse['id'],'hoc_vien_id'=>$studentId,'hoc_phi_snapshot'=>1950000]);
    $day=(new DateTimeImmutable('yesterday',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    $future=(new DateTimeImmutable($day))->modify('+2 months')->format('Y-m-d');
    $class=requestOk('/api/academic/classes','POST',['maLop'=>'LPA-'.$suffix,'tenLop'=>'Lớp quản trị','loaiLop'=>'nhom',
        'monHocId'=>1,'capLopId'=>9,'nguoiDayChinhId'=>$nsId,'khoaHocId'=>$activeCourse['id'],
        'siSoToiDa'=>2,'ngayBatDau'=>$day,'cachThuPhi'=>'theo_khoa','cachTinhLuong'=>'theo_gio'],$token,201);
    $classId=(int)$class['id'];
    $placement=requestOk('/api/academic/classes/registrations/'.$registrationId.'/assign','POST',['lopId'=>$classId],$token);
    check((int)$placement['xepBoi']===(int)$admin['userId'],'admin may place an unpaid registration without an invoice');
    check(requestOk('/api/academic/classes/registrations/'.$registrationId.'/assign','POST',['lopId'=>$classId],$token)['id']===$placement['id'],'repeat placement is idempotent');
    check(http('/api/academic/classes/registrations/'.$registrationId.'/assign','POST',['lopId'=>$classId],$staffToken)[0]===403,'staff cannot place students');
    check(http('/api/academic/classes/'.$classId.'/enrollments','POST',['hocVienId'=>$studentId],$staffToken)[0]===403,'legacy placement also requires admin');
    check(!array_key_exists('mucTraChinh',requestOk('/api/academic/classes/'.$classId,'GET',null,$operatorToken)),'class response hides wage from teacher');
    requestOk($catalog.'/courses/'.$activeCourse['id'],'PUT',['hocPhi'=>2300000],$token);
    check((int)Store::one('SELECT hoc_phi_snapshot FROM dang_ky_khoa_hoc WHERE id=?',[$registrationId])['hoc_phi_snapshot']===1950000,'editing course does not rewrite registration price');
    $sessionBody=['lopId'=>$classId,'ngay'=>$day,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00','userId'=>$personId,'troGiangIds'=>[],
        'phongHoc'=>'Phong-'.$suffix,'repeatCount'=>1];
    $assistantIds=[];
    foreach(['tro_giang','giao_vien'] as $index=>$type) {
        $assistantId=Store::insert('users',['hoten'=>'Kiểm tra vai trò '.$index,'email'=>"role.$index.$suffix@example.test"]);
        Store::insert('nhan_su_chuyen_mon',['user_id'=>$assistantId,'ma_ns'=>'ROLE-'.$index.'-'.$suffix,'phan_loai'=>$type]);
        $assistantIds[]=$assistantId;
    }
    check(http('/api/academic/scheduling/admin-sessions','POST',array_replace($sessionBody,['troGiangIds'=>$assistantIds]),$token)[0]===400,'every assistant must have the assistant profile, including the second');
    check(!Store::one('SELECT id FROM buoi_hoc WHERE lop_id=?',[$classId]),'invalid secondary assistant leaves no partial session');
    $sessionId=requestOk('/api/academic/scheduling/admin-sessions','POST',$sessionBody,$token,201)['ids'][0];
    $pc=Store::one('SELECT * FROM phan_cong_buoi_hoc WHERE buoi_hoc_id=? AND user_id=?',[$sessionId,$personId]);
    check((int)$pc['don_gia']===180000,'new session snapshots the person hourly rate');
    Store::execute("UPDATE phan_cong_buoi_hoc SET checkin_luc=?,checkout_luc=?,trang_thai='da_day',trang_thai_cong='hop_le' WHERE id=?",[$day.' 18:10:00',$day.' 20:05:00',$pc['id']]);
    Store::execute("UPDATE buoi_hoc SET trang_thai='da_day' WHERE id=?",[$sessionId]);
    $adjustment=Store::insert('dieu_chinh_cong',['phan_cong_id'=>$pc['id'],'loai'=>'sua_gio','checkin_cu'=>$day.' 18:10:00','checkout_cu'=>$day.' 20:05:00',
        'checkin_moi'=>$day.' 18:00:00','checkout_moi'=>$day.' 20:00:00','ly_do'=>'Điều chỉnh có xác nhận','nguoi_yeu_cau_id'=>$personId]);
    $period=substr($day,0,7);
    check(http('/api/finance/payroll/close','POST',['userId'=>$personId,'month'=>$period],$token)[0]===400,'pending corrections prevent closing payroll');
    check(http('/api/finance/timekeeping/corrections/'.$adjustment.'/decision','POST',['trangThai'=>'da_duyet'],$staffToken)[0]===403,'staff cannot approve time corrections');
    requestOk('/api/finance/timekeeping/corrections/'.$adjustment.'/decision','POST',['trangThai'=>'da_duyet'],$token);
    requestOk('/api/finance/timekeeping/corrections/'.$adjustment.'/decision','POST',['trangThai'=>'da_duyet'],$token);
    check((int)Store::one('SELECT so_phut_tinh_cong FROM phan_cong_buoi_hoc WHERE id=?',[$pc['id']])['so_phut_tinh_cong']===120,'approval atomically applies corrected hours');
    $futureBody=array_merge($sessionBody,['ngay'=>$future]);
    $futureId=requestOk('/api/academic/scheduling/admin-sessions','POST',$futureBody,$token,201)['ids'][0];

    $editedFuture=array_merge($futureBody,['gioBatDau'=>'18:30','gioKetThuc'=>'20:30','phongHoc'=>'Ca-'.$suffix]);
    requestOk('/api/academic/scheduling/admin-sessions/'.$futureId,'PUT',$editedFuture,$token);
    check(in_array('Ca-'.$suffix,array_column(requestOk($catalog.'/rooms','GET',null,$token),'ten'),true),'room catalogue includes a label used only by a session');
    check(Store::one('SELECT gio_bat_dau FROM buoi_hoc WHERE id=?',[$futureId])['gio_bat_dau']==='18:30:00','editing unstarted session updates date/time');
    check(Store::one('SELECT gio_lich_bat_dau FROM phan_cong_buoi_hoc WHERE buoi_hoc_id=? AND trang_thai<>\'da_go\'',[$futureId])['gio_lich_bat_dau']===$future.' 18:30:00','edited assignment refreshes schedule snapshot');
    check(http('/api/academic/scheduling/admin-sessions/'.$sessionId,'PUT',$sessionBody,$token)[0]===409,'completed session cannot be silently rescheduled');

    requestOk('/api/finance/payroll/rates/'.$nsId,'PUT',['donGiaGio'=>195000],$token);
    check((int)Store::one('SELECT don_gia FROM phan_cong_buoi_hoc WHERE id=?',[$pc['id']])['don_gia']===180000,'rate increase keeps started session price');
    check((int)Store::one('SELECT don_gia FROM phan_cong_buoi_hoc WHERE buoi_hoc_id=?',[$futureId])['don_gia']===195000,'rate increase updates future unstarted session');
    $summary=requestOk('/api/finance/payroll/close','POST',['userId'=>$personId,'month'=>$period],$token);
    $payrollRow=array_values(array_filter($summary['items'],fn($row)=>(int)$row['userId']===$personId))[0];
    check((int)$payrollRow['thucNhan']===360000,'payroll uses historical snapshot rather than current rate');
    $payrollId=(int)$payrollRow['id'];
    requestOk('/api/finance/payroll/'.$payrollId.'/unlock','POST',['lyDo'=>'Kiểm tra trước chi trả'],$token);
    requestOk('/api/finance/payroll/close','POST',['userId'=>$personId,'month'=>$period],$token);
    requestOk('/api/finance/payroll/'.$payrollId.'/pay','POST',['maGiaoDich'=>'SAL-'.$suffix],$token);
    requestOk('/api/finance/payroll/'.$payrollId.'/pay','POST',['maGiaoDich'=>'SAL-'.$suffix],$token);
    check(http('/api/finance/payroll/'.$payrollId.'/unlock','POST',['lyDo'=>'Sai quy trình'],$token)[0]===400,'paid payroll remains protected');
    requestOk('/api/finance/payroll/'.$personId.'/sessions?month='.$period,'GET',null,$token);
    $classLeave=Store::insert('yeu_cau_nghi_lop',['buoi_hoc_id'=>$futureId,'nguoi_gui_id'=>$staff,'ly_do'=>'Nghỉ cả lớp theo thông báo']);
    requestOk('/api/academic/leave-requests/classes/'.$classLeave.'/decision','POST',['trangThai'=>'da_duyet'],$token);
    check(Store::one('SELECT trang_thai FROM buoi_hoc WHERE id=?',[$futureId])['trang_thai']==='huy','class leave approval cancels the source session');
    check(http('/api/academic/leave-requests/classes/'.$classLeave.'/decision','POST',['trangThai'=>'tu_choi'],$token)[0]===409,'cannot change a processed class decision');
    $makeupBody=array_merge($futureBody,['ngay'=>(new DateTimeImmutable($future))->modify('+1 day')->format('Y-m-d'),
        'loai'=>'bu','buoiGocId'=>$futureId,'phamViBu'=>'ca_lop']);
    requestOk('/api/academic/scheduling/admin-sessions','POST',$makeupBody,$token,201);
    $personalBody=array_merge($futureBody,['ngay'=>(new DateTimeImmutable($future))->modify('+2 days')->format('Y-m-d'),
        'loai'=>'bu','buoiGocId'=>$sessionId,'phamViBu'=>'ca_nhan','hocVienIds'=>[$studentId],'ghiChuBu'=>'Đã chốt ngoài hệ thống']);
    $personalId=requestOk('/api/academic/scheduling/admin-sessions','POST',$personalBody,$token,201)['ids'][0];
    check((int)Store::one('SELECT hoc_vien_id FROM hoc_bu_hoc_vien WHERE buoi_bu_id=?',[$personalId])['hoc_vien_id']===$studentId,'individual makeup links the agreed student without quota/fee');
    $invoiceId=Store::insert('hoa_don',['ma_hd'=>'HDA-'.$suffix,'dang_ky_khoa_hoc_id'=>$registrationId,'tong_tien'=>1950000,'nguoi_lap_id'=>$staff]);
    Store::execute("UPDATE hoa_don SET trang_thai='chua_thanh_toan',phat_hanh_boi=?,phat_hanh_luc=NOW() WHERE id=?",[$staff,$invoiceId]);
    $transactionId=Store::insert('giao_dich_truc_tuyen',['ma_yeu_cau'=>'GDA-'.$suffix,'hoa_don_id'=>$invoiceId,'phu_huynh_id'=>$parent,'nha_cung_cap'=>'sandbox','so_tien'=>1950000]);
    check(http('/api/finance/tuition/transactions/'.$transactionId.'/confirm','POST',[],$token)[0]===400,'initial transaction cannot be treated as received money');
    Store::execute("UPDATE giao_dich_truc_tuyen SET trang_thai='cho_xac_nhan' WHERE id=?",[$transactionId]);
    check(http('/api/finance/tuition/transactions/'.$transactionId.'/confirm','POST',[],$staffToken)[0]===403,'staff cannot confirm receipt');
    requestOk('/api/finance/tuition/transactions','GET',null,$token);
    requestOk('/api/finance/tuition/transactions/'.$transactionId.'/confirm','POST',[],$token);
    requestOk('/api/finance/tuition/transactions/'.$transactionId.'/confirm','POST',[],$token);
    check(Store::one('SELECT COUNT(*) AS n FROM thanh_toan WHERE hoa_don_id=?',[$invoiceId])['n']===1,'repeated reconciliation creates one receipt');
    check((int)Store::one('SELECT da_thu FROM hoa_don WHERE id=?',[$invoiceId])['da_thu']===1950000,'reconciliation updates the invoice balance');

    // Admissions uses the existing feature files and an isolated database only.
    $admissions='/api/academic/admissions';
    check(http($admissions.'/requests')[0]===401,'intake requires authentication');
    check(http($admissions.'/requests','GET',null,$parentToken)[0]===403,'parents cannot enumerate intake requests');
    check(http($admissions.'/registrations','GET',null,$operatorToken)[0]===403,'teachers cannot enumerate course registrations');
    check(http($admissions.'/lookups','GET',null,$parentToken)[0]===403,'parent cannot search unrelated intake students');
    $intakeParent=requestOk('/api/people/parents','POST',['hoTen'=>'Phụ huynh tuyển sinh','email'=>"intake.parent.$suffix@example.test",
        'username'=>'intake_parent_'.$suffix,'password'=>'Parent@123'],$token,201);
    $intakeParentToken=requestOk('/api/auth/login','POST',['username'=>'intake_parent_'.$suffix,'password'=>'Parent@123'])['token'];
    $intakeStudent=requestOk('/api/people/students','POST',['maHv'=>'INT-'.$suffix,'hoTen'=>'Học viên tuyển sinh',
        'phuHuynhUserId'=>$intakeParent['userId'],'capLopId'=>9,'khuVucId'=>1],$token,201);
    $intakeTeacherInput=['maNs'=>'INT-NS-'.$suffix,'hoTen'=>'Người dạy tuyển sinh','email'=>"intake.teacher.$suffix@example.test",
        'username'=>'intake_teacher_'.$suffix,'password'=>'Teacher@123','phanLoai'=>['giao_vien','gia_su'],'hinhThucDay'=>['online','offline'],
        'donGiaGioChuan'=>333333,'kinhNghiemNam'=>3,'nganHang'=>'PRIVATE_BANK',
        'monDays'=>[['monHocId'=>1,'capLopTu'=>6,'capLopDen'=>9,'hocPhiBuoiDeXuat'=>180000]],'khuVucIds'=>[1],
        'lichRanhs'=>[['thu'=>3,'gioBatDau'=>'17:00','gioKetThuc'=>'21:00'],['thu'=>5,'gioBatDau'=>'17:00','gioKetThuc'=>'21:00']]];
    $intakeTeacher=requestOk('/api/people/teachers','POST',$intakeTeacherInput,$token,201);
    $intakeTeacher2=requestOk('/api/people/teachers','POST',array_replace($intakeTeacherInput,['maNs'=>'INT-ALT-'.$suffix,
        'email'=>"intake.alt.$suffix@example.test",'username'=>'intake_alt_'.$suffix,'hoTen'=>'Người dạy thay thế']),$token,201);
    $intakeTeacherToken=requestOk('/api/auth/login','POST',['username'=>'intake_teacher_'.$suffix,'password'=>'Teacher@123'])['token'];
    $intakeTeacher2Token=requestOk('/api/auth/login','POST',['username'=>'intake_alt_'.$suffix,'password'=>'Teacher@123'])['token'];
    $intakeBody=['hocVienId'=>$intakeStudent['id'],'monHocId'=>1,'capLopId'=>9,'khuVucId'=>1,
        'nganSachMin'=>1000000,'nganSachMax'=>2000000,'donViNganSach'=>'theo_khoa',
        'lichYeuCau'=>[['thu'=>3,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],['thu'=>5,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00']]];
    $intakeRequest=requestOk($admissions.'/requests','POST',$intakeBody,$staffToken,201);
    $intakeId=$intakeRequest['id'];
    check($intakeRequest['trangThai']==='moi' && count($intakeRequest['lichYeuCau'])===2,'intake starts new and saves all weekly requirements');
    check((int)$intakeRequest['nguoiGuiId']===$staff,'intake author comes from authenticated account');
    check(http($admissions.'/requests','POST',$intakeBody+['nhanVienId'=>999],$staffToken)[0]===400,'client cannot forge intake operator');
    check(http($admissions.'/requests','POST',array_replace($intakeBody,['nganSachMin'=>3000000]),$staffToken)[0]===400,'inverted budget rejected');
    check(http($admissions.'/requests','POST',array_replace($intakeBody,['donViNganSach'=>null]),$staffToken)[0]===400,'budget requires explicit unit');
    check(http($admissions.'/requests','POST',array_replace($intakeBody,['lichYeuCau'=>[]]),$staffToken)[0]===400,'intake requires a matching schedule');
    check(http($admissions.'/requests','POST',array_replace($intakeBody,['lichYeuCau'=>[
        ['thu'=>3,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],['thu'=>3,'gioBatDau'=>'19:00','gioKetThuc'=>'21:00']]]),$staffToken)[0]===400,'overlapping requested slots rejected');
    $intakeMatches=requestOk($admissions.'/requests/'.$intakeId.'/candidates','GET',null,$staffToken);
    check(in_array($intakeTeacher['id'],array_column($intakeMatches,'id'),true),'matching covers all slots, subject, grade and region');
    check($intakeMatches[0]['nganSachCanThoaThuan']===true,'course budget is never equated to per-session profile price');
    $intakeSerialized=json_encode($intakeMatches);
    check(!str_contains($intakeSerialized,'donGia') && !str_contains($intakeSerialized,'nganHang') && !str_contains($intakeSerialized,'PRIVATE_BANK'),'matching response contains no internal pay or bank fields');
    Store::execute('DELETE FROM nhan_su_lich_ranh WHERE nhan_su_id=? AND thu=5',[$intakeTeacher['id']]);
    check(!in_array($intakeTeacher['id'],array_column(requestOk($admissions.'/requests/'.$intakeId.'/candidates','GET',null,$staffToken),'id'),true),'candidate missing one requested slot excluded');
    Store::insert('nhan_su_lich_ranh',['nhan_su_id'=>$intakeTeacher['id'],'thu'=>5,'gio_bat_dau'=>'17:00','gio_ket_thuc'=>'21:00']);
    $intakeClass=requestOk('/api/academic/classes','POST',['maLop'=>'INT-CL-'.$suffix,'tenLop'=>'Lịch trùng tuyển sinh',
        'monHocId'=>1,'capLopId'=>9,'nguoiDayChinhId'=>$intakeTeacher['id'],'ngayBatDau'=>date('Y-m-d'),
        'cachThuPhi'=>'theo_khoa','cachTinhLuong'=>'theo_gio'],$token,201);
    $intakeWeekly=Store::insert('lich_hoc',['lop_id'=>$intakeClass['id'],'thu'=>3,'gio_bat_dau'=>'19:00','gio_ket_thuc'=>'21:00','hieu_luc_tu'=>date('Y-m-d')]);
    check(!in_array($intakeTeacher['id'],array_column(requestOk($admissions.'/requests/'.$intakeId.'/candidates','GET',null,$staffToken),'id'),true),'future weekly conflicts excluded before sessions are generated');
    check(http($admissions.'/requests/'.$intakeId.'/proposals','POST',['nhanSuId'=>$intakeTeacher['id']],$staffToken)[0]===409,'proposal rechecks candidate availability');
    Store::execute('UPDATE lich_hoc SET is_active=0 WHERE id=?',[$intakeWeekly]);
    $intakeReceived=requestOk($admissions.'/requests/'.$intakeId.'/receive','POST',[],$staffToken);
    check($intakeReceived['trangThai']==='dang_tim','receive moves new intake to matching');
    $intakeProposal=requestOk($admissions.'/requests/'.$intakeId.'/proposals','POST',['nhanSuId'=>$intakeTeacher['id'],'hocPhiDeXuat'=>1500000],$staffToken,201);
    $intakeProposal2=requestOk($admissions.'/requests/'.$intakeId.'/proposals','POST',['nhanSuId'=>$intakeTeacher2['id']],$staffToken,201);
    check($intakeProposal['ttNhanSu']==='cho' && $intakeProposal['ttPhuHuynh']==='cho' && $intakeProposal['cachThuPhiDeXuat']==='theo_khoa','proposal waits for two independent responses');
    check(http($admissions.'/requests/'.$intakeId.'/proposals','POST',['nhanSuId'=>$intakeTeacher['id']],$staffToken)[0]===409,'duplicate proposal prevented');
    check(http($admissions.'/requests/'.$intakeId,'PUT',$intakeBody,$staffToken)[0]===409,'published proposal criteria cannot be silently changed');
    check(http($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$staffToken)[0]===403,'staff cannot impersonate either response');
    check(http($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$token)[0]===403,'admin cannot impersonate participant response');
    check(http($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$parentToken)[0]===404,'unrelated parent cannot respond');
    check(http($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$intakeTeacher2Token)[0]===404,'unrelated teacher cannot respond');
    check(http($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y','phuHuynhPhanHoiBoi'=>1],$intakeParentToken)[0]===400,'response actor cannot be forged');
    $intakeOwn=requestOk($admissions.'/proposals','GET',null,$intakeParentToken);
    check(count($intakeOwn['items'])===2 && array_unique(array_column($intakeOwn['items'],'yeuCauId'))===[$intakeId],'parent only lists own proposals');
    check(requestOk($admissions.'/proposals?trangThai=san_sang','GET',null,$staffToken)['total']===0,'no handoff before two acceptances');
    $intakeTeacherReply=requestOk($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$intakeTeacherToken);
    check($intakeTeacherReply['nhanSuPhanHoiLuc']!==null && $intakeTeacherReply['ttPhuHuynh']==='cho','teacher consent does not supply parent consent');
    $intakeReply=requestOk($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$intakeParentToken);
    check((int)$intakeReply['phuHuynhPhanHoiBoi']===(int)$intakeParent['userId'] && $intakeReply['phuHuynhPhanHoiLuc']!==null,'parent actor and server timestamp recorded');
    $intakeAuditCount=(int)Store::one("SELECT COUNT(*) AS n FROM audit_log WHERE bang='de_xuat_nhan_su' AND ban_ghi_id=?",[$intakeProposal['id']])['n'];
    requestOk($admissions.'/proposals/'.$intakeProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$intakeParentToken);
    check((int)Store::one("SELECT COUNT(*) AS n FROM audit_log WHERE bang='de_xuat_nhan_su' AND ban_ghi_id=?",[$intakeProposal['id']])['n']===$intakeAuditCount,'retry response creates no duplicate audit');
    check(requestOk($admissions.'/proposals?trangThai=san_sang','GET',null,$staffToken)['total']===1,'two acceptances appear in handoff list');
    check(requestOk($admissions.'/requests/'.$intakeId,'GET',null,$staffToken)['trangThai']==='da_chot','accepted request marked agreed without creating class');
    check(!Store::one('SELECT id FROM lop_hoc WHERE de_xuat_id=?',[$intakeProposal['id']]),'handoff never auto creates a class');
    check(http($admissions.'/proposals/'.$intakeProposal2['id'].'/respond','POST',['trangThai'=>'dong_y'],$intakeTeacher2Token)[0]===409,'closed request cannot acquire another accepted winner');
    check(http($admissions.'/requests/'.$intakeId.'/receive','POST',[],$staffToken)[0]===409,'closed intake cannot reopen implicitly');
    $intakeRejectedRequest=requestOk($admissions.'/requests','POST',$intakeBody,$staffToken,201);
    $intakeRejectedProposal=requestOk($admissions.'/requests/'.$intakeRejectedRequest['id'].'/proposals','POST',['nhanSuId'=>$intakeTeacher['id']],$staffToken,201);
    check(http($admissions.'/proposals/'.$intakeRejectedProposal['id'].'/respond','POST',['trangThai'=>'tu_choi'],$intakeParentToken)[0]===400,'decline requires explanation');
    requestOk($admissions.'/proposals/'.$intakeRejectedProposal['id'].'/respond','POST',['trangThai'=>'tu_choi','lyDo'=>'Chưa phù hợp nhu cầu'],$intakeParentToken);
    $intakeRejected=Store::one('SELECT * FROM de_xuat_nhan_su WHERE id=?',[$intakeRejectedProposal['id']]);
    check($intakeRejected['ly_do_tu_choi_phu_huynh']==='Chưa phù hợp nhu cầu' && $intakeRejected['ly_do_tu_choi_nhan_su']===null,'rejection reasons kept on the correct side');
    check(http($admissions.'/proposals/'.$intakeRejectedProposal['id'].'/respond','POST',['trangThai'=>'dong_y'],$intakeParentToken)[0]===409,'response history cannot be overwritten');
    $intakeList=requestOk($admissions.'/requests?q='.urlencode($intakeRequest['maYc']).'&perPage=1','GET',null,$staffToken);
    check($intakeList['total']===1 && count($intakeList['items'])===1,'intake search and pagination');
    check(http($admissions.'/requests?page=0','GET',null,$staffToken)[0]===400,'invalid page rejected');
    check(requestOk($admissions.'/registrations','GET',null,$staffToken)['total']>=1,'staff can read registrations without admin placement permission');
    check(count(requestOk($admissions.'/lookups?q='.urlencode('INT-'.$suffix),'GET',null,$staffToken)['students'])===1,'intake searches real student profiles');
    $intakeGuest=requestOk($admissions.'/requests','POST',array_replace($intakeBody,['hocVienId'=>null,'hoTenLienHe'=>'Khách tư vấn','sdtLienHe'=>'0900111222']),$staffToken,201);
    check(http($admissions.'/requests/'.$intakeGuest['id'].'/proposals','POST',['nhanSuId'=>$intakeTeacher['id']],$staffToken)[0]===409,'guest intake waits for a parent identity before sending actionable proposal');
    requestOk($admissions.'/requests/'.$intakeGuest['id'],'PUT',$intakeBody,$staffToken);
    requestOk($admissions.'/requests/'.$intakeGuest['id'].'/proposals','POST',['nhanSuId'=>$intakeTeacher['id']],$staffToken,201);
    check((int)Store::one('SELECT COUNT(*) AS n FROM thong_bao WHERE doi_tuong_loai=? AND doi_tuong_id=?',['de_xuat_nhan_su',$intakeProposal['id']])['n']>=4,'proposal and response notifications persisted');
    [$intakePageStatus,,$intakePage]=http('/app','GET',null,null,null,['Cookie: educenter_session='.$staffToken]);
    check($intakePageStatus===200 && str_contains($intakePage,'data-portal="admissions"') && !str_contains($intakePage,'data-screen="admin-payroll"'),'staff uses shared shell with correct menu');
    check(http('/admin-assets/admissions.html')[0]===200,'approved intake template available');

    $intakeBudgetRequest=requestOk($admissions.'/requests','POST',array_replace($intakeBody,
        ['nganSachMin'=>100000,'nganSachMax'=>170000,'donViNganSach'=>'theo_buoi']),$staffToken,201);
    check(!in_array($intakeTeacher['id'],array_column(requestOk($admissions.'/requests/'.$intakeBudgetRequest['id'].'/candidates','GET',null,$staffToken),'id'),true),'per-session budget compared with per-session quote');
    check(http($admissions.'/requests/'.$intakeBudgetRequest['id'].'/proposals','POST',['nhanSuId'=>$intakeTeacher['id']],$staffToken)[0]===409,'cannot bypass budget filtering with a direct proposal');
    requestOk($admissions.'/requests/'.$intakeBudgetRequest['id'],'PUT',array_replace($intakeBody,
        ['nganSachMin'=>100000,'nganSachMax'=>200000,'donViNganSach'=>'theo_buoi']),$staffToken);
    check(in_array($intakeTeacher['id'],array_column(requestOk($admissions.'/requests/'.$intakeBudgetRequest['id'].'/candidates','GET',null,$staffToken),'id'),true),'matching budget includes candidate');
    Store::execute("UPDATE nhan_su_chuyen_mon SET hinh_thuc_day='online' WHERE id=?",[$intakeTeacher['id']]);
    check(!in_array($intakeTeacher['id'],array_column(requestOk($admissions.'/requests/'.$intakeBudgetRequest['id'].'/candidates','GET',null,$staffToken),'id'),true),'offline requirement excludes online-only profile');
    Store::execute("UPDATE nhan_su_chuyen_mon SET hinh_thuc_day='online,offline' WHERE id=?",[$intakeTeacher['id']]);
    $intakeNext=(new DateTimeImmutable('next Tuesday'))->format('Y-m-d');
    requestOk('/api/academic/scheduling/admin-sessions','POST',['lopId'=>$intakeClass['id'],'ngay'=>$intakeNext,
        'gioBatDau'=>'19:00','gioKetThuc'=>'21:00','userId'=>$intakeTeacher['userId'],'troGiangIds'=>[],
        'repeatCount'=>1],$token,201);
    check(!in_array($intakeTeacher['id'],array_column(requestOk($admissions.'/requests/'.$intakeBudgetRequest['id'].'/candidates','GET',null,$staffToken),'id'),true),'actual future assignment excludes candidate even with weekly schedule inactive');
    $intakeCampusA=requestOk($catalog.'/campuses','POST',['maCoSo'=>'INT-A-'.$suffix,'tenCoSo'=>'Tuyển sinh A','diaChi'=>'A'],$token,201);
    $intakeCampusB=requestOk($catalog.'/campuses','POST',['maCoSo'=>'INT-B-'.$suffix,'tenCoSo'=>'Tuyển sinh B','diaChi'=>'B'],$token,201);
    Store::execute('UPDATE nhan_vien SET co_so_id=? WHERE user_id=?',[$intakeCampusA['id'],$staff]);
    $intakeRemote=requestOk($admissions.'/requests','POST',array_replace($intakeBody,['coSoMongMuonId'=>$intakeCampusB['id']]),$token,201);
    check(http($admissions.'/requests/'.$intakeRemote['id'],'GET',null,$staffToken)[0]===404,'staff cannot read another campus intake');
    check(http($admissions.'/requests/'.$intakeRemote['id'].'/receive','POST',[],$staffToken)[0]===404,'staff cannot claim another campus intake');
    check(http($admissions.'/requests','POST',array_replace($intakeBody,['coSoMongMuonId'=>$intakeCampusB['id']]),$staffToken)[0]===403,'staff cannot create intake for another campus');
    check(!in_array($intakeCampusB['id'],array_column(requestOk($admissions.'/lookups','GET',null,$staffToken)['campuses'],'id'),true),'campus picker respects scope');
    Store::execute('UPDATE lop_hoc SET co_so_id=? WHERE id=?',[$intakeCampusB['id'],$intakeClass['id']]);
    requestOk('/api/academic/classes/'.$intakeClass['id'].'/enrollments','POST',['hocVienId'=>$intakeStudent['id']],$token,201);
    check(!in_array($intakeStudent['id'],array_column(requestOk($admissions.'/lookups','GET',null,$staffToken)['students'],'id'),true),'student lookup excludes students assigned exclusively to another campus');
    check(http($admissions.'/requests/'.$intakeId,'GET',null,$staffToken)[0]===404,'unassigned-campus request cannot bypass student campus scope');
    check(http($admissions.'/requests','POST',$intakeBody,$staffToken)[0]===400,'student id cannot bypass campus scope in write payload');
    Store::execute('UPDATE nhan_vien SET co_so_id=NULL WHERE user_id=?',[$staff]);
    Store::execute('UPDATE role_group_function SET `view`=0 WHERE group_id=? AND function_id=?',[$groupIds['NhanVien'],$functionIds['TiepNhanYeuCau']]);
    check(http($admissions.'/requests','GET',null,$staffToken)[0]===403,'revoked intake permission takes effect on existing JWT');
    Store::execute('UPDATE role_group_function SET `view`=1 WHERE group_id=? AND function_id=?',[$groupIds['NhanVien'],$functionIds['TiepNhanYeuCau']]);
    Store::execute("UPDATE nhan_vien SET trang_thai='nghi_viec' WHERE user_id=?",[$staff]);
    check(http($admissions.'/requests','GET',null,$staffToken)[0]===403,'inactive employee cannot operate admissions');
    foreach (['/api/people/students','/api/people/parents','/api/academic/scheduling/sessions'] as $staffPath) {
        check(http($staffPath,'GET',null,$staffToken)[0]===403,'inactive employee cannot use staff people/calendar APIs');
    }
    Store::execute("UPDATE nhan_vien SET trang_thai='dang_lam' WHERE user_id=?",[$staff]);

    // Complete staff portal uses existing people, scheduling, leave and tuition features.
    $affairs='/api/academic/academic-affairs';
    check(http($affairs.'/dashboard','GET',null,$intakeParentToken)[0]===403,'parent cannot read staff dashboard');
    requestOk($affairs.'/dashboard','GET',null,$staffToken);
    $operatingPeople=requestOk($affairs.'/people','GET',null,$staffToken);
    check(!str_contains(json_encode($operatingPeople),'donGia')&&!str_contains(json_encode($operatingPeople),'nganHang'),'staff scheduling options never expose salary or banking');
    requestOk($affairs.'/rooms','GET',null,$staffToken);
    requestOk($affairs.'/courses','GET',null,$staffToken);
    $staffParent=requestOk('/api/people/parents','POST',['hoTen'=>'Phụ huynh do giáo vụ nhập','email'=>"staff.parent.$suffix@example.test",'sdt'=>'0900111333'],$staffToken,201);
    check($staffParent['username']===null,'staff creates contact profile without provisioning credentials');
    check(in_array($staffParent['userId'],array_column(requestOk('/api/people/parents','GET',null,$staffToken),'userId'),true),'parent profile visible before child/account creation');
    check(http('/api/people/parents/'.$admin['userId'],'PUT',['hoTen'=>'Sai quyền'],$staffToken)[0]===404,'parent editor cannot mutate an administrator profile');
    check(http('/api/people/parents','POST',['hoTen'=>'Không được cấp tài khoản','email'=>"forbidden.parent.$suffix@example.test",'username'=>'bad_parent_'.$suffix,'password'=>'Password@123'],$staffToken)[0]===403,'staff profile form cannot provision accounts');
    $staffStudentBody=['phuHuynhUserId'=>$staffParent['userId'],'maHv'=>'STAFF-HV-'.$suffix,'hoTen'=>'Học viên do giáo vụ nhập','capLopId'=>9,'khoaHocId'=>$activeCourse['id']];
    $beforeStudents=(int)Store::one('SELECT COUNT(*) AS n FROM hoc_vien')['n'];
    check(http($affairs.'/students','POST',array_replace($staffStudentBody,['khoaHocId'=>99999999]),$staffToken)[0]===400,'student and invalid course fail atomically');
    check((int)Store::one('SELECT COUNT(*) AS n FROM hoc_vien')['n']===$beforeStudents,'failed course registration leaves no partial student');
    $staffStudent=requestOk($affairs.'/students','POST',$staffStudentBody,$staffToken,201);
    check($staffStudent['trangThaiHocTap']==='cho_xep_lop','new registration waits for placement regardless of active profile');
    $unplacedBody=$staffStudentBody;
    unset($unplacedBody['khoaHocId']);
    $unplacedBody['maHv']='NO-CLASS-'.$suffix;
    $unplaced=requestOk('/api/people/students','POST',$unplacedBody,$staffToken,201);
    check($unplaced['trangThaiHocTap']==='chua_xep_lop','student without registration or enrollment is not displayed as studying');
    $staffRegistration=requestOk($affairs.'/students/'.$staffStudent['id'].'/registrations','POST',['khoaHocId'=>$activeCourse['id']],$staffToken,201);
    check((int)$staffRegistration['hocPhiSnapshot']===2300000,'registration uses current course snapshot');
    check((int)Store::one('SELECT COUNT(*) AS n FROM dang_ky_khoa_hoc WHERE hoc_vien_id=?',[$staffStudent['id']])['n']===1,'repeated active course registration is idempotent');
    $staffInvoice=requestOk('/api/finance/tuition/invoices','POST',['dangKyKhoaHocId'=>$staffRegistration['id']],$staffToken,201);
    check($staffInvoice['trangThai']==='nhap'&&(int)$staffInvoice['tongTien']===2300000,'staff creates draft full-course invoice');
    check(requestOk('/api/finance/tuition/invoices','POST',['dangKyKhoaHocId'=>$staffRegistration['id']],$staffToken,201)['id']===$staffInvoice['id'],'duplicate invoice creation returns existing invoice');
    requestOk('/api/finance/tuition/invoices/'.$staffInvoice['id'].'/publish','POST',[],$staffToken);
    $publishedInvoice=requestOk('/api/finance/tuition/invoices/'.$staffInvoice['id'].'/publish','POST',[],$staffToken);
    check($publishedInvoice['phatHanhLuc']!==null&&(int)$publishedInvoice['phatHanhBoi']===$staff,'invoice publication records staff identity and server time');
    $receiptBody=['soTien'=>500000,'phuongThuc'=>'tien_mat','maGiaoDich'=>'STAFF-CASH-'.$suffix];
    check(http('/api/finance/tuition/invoices/'.$staffInvoice['id'].'/receipts','POST',$receiptBody,$staffToken)[0]===403,'only Admin confirms received money');
    requestOk('/api/finance/tuition/invoices/'.$staffInvoice['id'].'/receipts','POST',$receiptBody,$token);
    $receivedInvoice=requestOk('/api/finance/tuition/invoices/'.$staffInvoice['id'].'/receipts','POST',$receiptBody,$token);
    check((int)$receivedInvoice['daThu']===500000&&count($receivedInvoice['receipts'])===1,'repeated receipt creates exactly one payment');
    check(http('/api/finance/tuition/invoices/'.$staffInvoice['id'].'/receipts','POST',array_replace($receiptBody,['soTien'=>2300000,'maGiaoDich'=>'OVER-'.$suffix]),$token)[0]===409,'manual receipt cannot exceed remaining balance');
    $staffClass=requestOk('/api/academic/classes','POST',['maLop'=>'STAFF-L-'.$suffix,'tenLop'=>'Lớp giáo vụ vận hành','monHocId'=>1,'capLopId'=>9,
        'nguoiDayChinhId'=>$intakeTeacher2['id'],'khoaHocId'=>$activeCourse['id'],'cachThuPhi'=>'theo_khoa','cachTinhLuong'=>'theo_gio','ngayBatDau'=>date('Y-m-d')],$token,201);
    requestOk('/api/academic/classes/registrations/'.$staffRegistration['id'].'/assign','POST',['lopId'=>$staffClass['id']],$token);
    check(requestOk('/api/people/students/'.$staffStudent['id'],'GET',null,$staffToken)['trangThaiHocTap']==='da_xep_lop','placement in upcoming class is displayed as assigned');
    Store::execute("UPDATE lop_hoc SET trang_thai='dang_hoc' WHERE id=?",[$staffClass['id']]);
    check(requestOk('/api/people/students/'.$staffStudent['id'],'GET',null,$staffToken)['trangThaiHocTap']==='dang_hoc','active class determines studying state while tuition remains unpaid in full');
    $staffSessionDate=(new DateTimeImmutable('next Thursday'))->modify('+7 days')->format('Y-m-d');
    $staffSessionBody=['lopId'=>$staffClass['id'],'ngay'=>$staffSessionDate,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00',
        'userId'=>$intakeTeacher2['userId'],'troGiangIds'=>[],'repeatCount'=>1];
    $staffSession=requestOk('/api/academic/scheduling/operations-sessions','POST',$staffSessionBody,$staffToken,201)['ids'][0];
    [$earlyStatus,$earlyError]=http('/api/academic/scheduling/operations-sessions','POST',array_replace($staffSessionBody,['gioBatDau'=>'06:00','gioKetThuc'=>'08:00']),$staffToken);
    check($earlyStatus===400&&str_contains($earlyError['message'],'lịch rảnh')&&str_contains($earlyError['message'],'Thứ 5'),'outside-availability rejection identifies the registered weekday');
    $schedulePeople=requestOk($affairs.'/people','GET',null,$staffToken);
    $scheduleTeacher=array_values(array_filter($schedulePeople,fn($row)=>(int)$row['userId']===$intakeTeacher2['userId']))[0];
    check(!empty($scheduleTeacher['lichRanh'])&&!isset($scheduleTeacher['donGiaGioChuan']),'staff scheduling exposes availability without pay');
    check(http('/api/academic/scheduling/operations-sessions','POST',$staffSessionBody+['donGia'=>1],$staffToken)[0]===400,'staff cannot supply internal wage in schedule');
    requestOk('/api/academic/scheduling/operations-sessions/'.$staffSession,'PUT',array_replace($staffSessionBody,['gioBatDau'=>'18:30']),$staffToken);
    $staffLeave=Store::insert('don_xin_nghi',['buoi_hoc_id'=>$staffSession,'doi_tuong'=>'hoc_vien','hoc_vien_id'=>$staffStudent['id'],
        'nguoi_gui_id'=>$staffParent['userId'],'ly_do'=>'Gia đình đã liên hệ xin nghỉ']);
    check(http('/api/academic/leave-requests/personal/'.$staffLeave.'/decide','POST',['trangThai'=>'da_duyet'],$intakeParentToken)[0]===403,'parent cannot approve leave');
    requestOk('/api/academic/leave-requests/personal/'.$staffLeave.'/decide','POST',['trangThai'=>'da_duyet'],$staffToken);
    requestOk('/api/academic/leave-requests/personal/'.$staffLeave.'/decide','POST',['trangThai'=>'da_duyet'],$staffToken);
    check(Store::one('SELECT trang_thai FROM buoi_hoc WHERE id=?',[$staffSession])['trang_thai']!=='huy','individual absence never cancels the whole class');
    $staffMakeup=requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($staffSessionBody,[
        'ngay'=>(new DateTimeImmutable($staffSessionDate))->modify('+7 days')->format('Y-m-d'), 'loai'=>'bu','phamViBu'=>'ca_nhan','buoiGocId'=>$staffSession,
        'hocVienIds'=>[$staffStudent['id']],'ghiChuBu'=>'Phụ huynh đã thỏa thuận trực tiếp']),$staffToken,201)['ids'][0];
    check(Store::one('SELECT xep_boi,don_xin_nghi_id FROM hoc_bu_hoc_vien WHERE buoi_bu_id=?',[$staffMakeup])['don_xin_nghi_id']===null,'makeup may be scheduled without a leave request or fee');
    requestOk($affairs.'/makeups','GET',null,$staffToken);
    requestOk('/api/academic/leave-requests/class-overview','GET',null,$staffToken);
    $staffNotifications=requestOk($affairs.'/notifications','GET',null,$staffToken);
    check(count($staffNotifications)>0,'staff notification menu reads persisted notifications');
    requestOk($affairs.'/notifications/'.$staffNotifications[0]['id'].'/read','POST',[],$staffToken);
    check(http($affairs.'/notifications/'.$staffNotifications[0]['id'].'/read','POST',[],$token)[0]===404,'another account cannot mark staff notification read');
    [$staffHtmlStatus,,$staffHtml]=http('/app','GET',null,null,null,['Cookie: educenter_session='.$staffToken]);
    foreach(['staff-dash','staff-intake','staff-schedule','staff-classes','staff-students','staff-parents','staff-approve','staff-billing'] as $staffScreen) check(str_contains($staffHtml,'data-screen="'.$staffScreen.'"'),'staff menu includes '.$staffScreen);
    check($staffHtmlStatus===200&&str_contains($staffHtml,'id="modalSessionForm"')&&str_contains($staffHtml,'id="notifPanel"'),'staff uses shared calendar modals and notification panel');

    // Deleting a mistaken, unstarted session is an operation distinct from class absence approval.
    Store::execute('UPDATE lop_hoc SET co_so_id=? WHERE id=?',[$intakeCampusA['id'],$staffClass['id']]);
    $deleteDate=(new DateTimeImmutable($staffSessionDate))->modify('+21 days')->format('Y-m-d');
    $deleteBody=array_replace($staffSessionBody,['ngay'=>$deleteDate,'coSoId'=>$intakeCampusA['id'],'phongHoc'=>'DELETE-'.$suffix]);
    $deletable=requestOk('/api/academic/scheduling/operations-sessions','POST',$deleteBody,$staffToken,201)['ids'][0];
    check((int)Store::one('SELECT co_so_id FROM buoi_hoc WHERE id=?',[$deletable])['co_so_id']===$intakeCampusA['id'],'session stores chosen campus');
    check(http('/api/academic/scheduling/operations-sessions/'.$deletable,'PUT',array_replace($deleteBody,['coSoId'=>null]),$staffToken)[0]===400,'staff cannot keep a campus room when switching to home');
    check((int)Store::one('SELECT co_so_id FROM buoi_hoc WHERE id=?',[$deletable])['co_so_id']===$intakeCampusA['id'],'invalid switch leaves existing campus unchanged');
    requestOk('/api/academic/scheduling/operations-sessions/'.$deletable,'PUT',array_replace($deleteBody,['coSoId'=>null,'phongHoc'=>null]),$staffToken);
    check(Store::one('SELECT co_so_id FROM buoi_hoc WHERE id=?',[$deletable])['co_so_id']===null,'explicit home location clears campus even when class belongs to a campus');
    $listedDelete=array_values(array_filter(requestOk('/api/academic/scheduling/sessions?lopId='.$staffClass['id'],'GET',null,$staffToken),fn($row)=>$row['id']===$deletable))[0];
    check($listedDelete['chuaBatDau']===true,'server exposes unstarted scheduling state');
    check($listedDelete['lyDoKhongXoa']===null,'unused future lesson has no deletion blocker');
    $blockedLesson=array_values(array_filter(requestOk('/api/academic/scheduling/sessions?lopId='.$staffClass['id'],'GET',null,$staffToken),fn($row)=>$row['id']===$staffSession))[0];
    check(str_contains($blockedLesson['lyDoKhongXoa'],'đơn nghỉ'),'lesson detail exposes the actual leave dependency before deletion');
    [$leaveDeleteStatus,$leaveDeleteError]=http('/api/academic/scheduling/sessions/'.$staffSession,'DELETE',null,$staffToken);
    check($leaveDeleteStatus===409&&$leaveDeleteError['message']===$blockedLesson['lyDoKhongXoa'],'delete returns the same precise dependency as the calendar');
    check(http('/api/academic/scheduling/sessions/'.$deletable,'DELETE',[],$intakeParentToken)[0]===403,'parent cannot delete staff sessions');
    Store::execute('UPDATE role_group_function SET edit=0 WHERE group_id=? AND function_id=?',[$groupIds['NhanVien'],$functionIds['VanHanhBuoiHoc']]);
    check(http('/api/academic/scheduling/sessions/'.$deletable,'DELETE',[],$staffToken)[0]===403,'revoked scheduling edit permission prevents mistaken-session removal');
    Store::execute('UPDATE role_group_function SET edit=1 WHERE group_id=? AND function_id=?',[$groupIds['NhanVien'],$functionIds['VanHanhBuoiHoc']]);
    Store::execute('UPDATE lop_hoc SET co_so_id=? WHERE id=?',[$intakeCampusB['id'],$staffClass['id']]);
    Store::execute('UPDATE nhan_vien SET co_so_id=? WHERE user_id=?',[$intakeCampusA['id'],$staff]);
    check(http('/api/academic/scheduling/sessions/'.$deletable,'DELETE',[],$staffToken)[0]===404,'staff cannot delete another campus session');
    Store::execute('UPDATE nhan_vien SET co_so_id=NULL WHERE user_id=?',[$staff]);
    requestOk('/api/academic/scheduling/sessions/'.$deletable,'DELETE',null,$staffToken);
    check(!Store::one('SELECT id FROM buoi_hoc WHERE id=?',[$deletable])&&!Store::one('SELECT id FROM phan_cong_buoi_hoc WHERE buoi_hoc_id=?',[$deletable]),'delete removes unused session and its assignments');
    check((int)Store::one("SELECT COUNT(*) AS n FROM audit_log WHERE bang='buoi_hoc' AND ban_ghi_id=? AND hanh_dong='xoa' AND user_id=?",[$deletable,$staff])['n']===1,'deletion keeps actor and original session in audit');
    check(http('/api/academic/scheduling/sessions/'.$deletable,'DELETE',[],$staffToken)[0]===404,'repeated deletion leaves the same absent state');
    requestOk('/api/academic/scheduling/sessions/'.$staffMakeup,'DELETE',[],$staffToken);
    check(!Store::one('SELECT id FROM hoc_bu_hoc_vien WHERE buoi_bu_id=?',[$staffMakeup]),'deleting an unused makeup removes only its student links');

    $checkedId=requestOk('/api/academic/scheduling/operations-sessions','POST',$deleteBody,$staffToken,201)['ids'][0];
    Store::execute('UPDATE phan_cong_buoi_hoc SET checkin_luc=? WHERE buoi_hoc_id=?',[$deleteDate.' 18:00:00',$checkedId]);
    check(http('/api/academic/scheduling/sessions/'.$checkedId,'DELETE',[],$staffToken)[0]===409,'checked-in session cannot be deleted');
    check(Store::one('SELECT id FROM phan_cong_buoi_hoc WHERE buoi_hoc_id=?',[$checkedId])!==null,'failed deletion preserves attendance assignments');
    $academicDate=(new DateTimeImmutable($deleteDate))->modify('+7 days')->format('Y-m-d');
    $academicId=requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,['ngay'=>$academicDate]),$staffToken,201)['ids'][0];
    Store::insert('bai_tap',['buoi_hoc_id'=>$academicId,'tieu_de'=>'Bài tập đã giao','nguoi_tao_id'=>$intakeTeacher2['userId']]);
    check(http('/api/academic/scheduling/sessions/'.$academicId,'DELETE',[],$staffToken)[0]===409,'session with coursework cannot be deleted');
    check(http('/api/academic/scheduling/sessions/'.$sessionId,'DELETE',[],$token)[0]===409,'completed lesson remains protected for Admin too');

    // Regression tests for logic audit fixes (2026-11-29):
    // 1. Virtual room labels ("Online", "Google Meet") excluded from physical room catalog & Offline schedule.
    check(http($catalog.'/rooms','POST',['ten'=>'Online'],$token)[0]===400,'physical room catalog rejects Online label');
    check(http($catalog.'/rooms','POST',['ten'=>'Google Meet'],$token)[0]===400,'physical room catalog rejects Google Meet label');
    $onlineOnlyDate=(new DateTimeImmutable($academicDate))->modify('+7 days')->format('Y-m-d');
    requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,['ngay'=>$onlineOnlyDate,'isOnline'=>true,'phongHoc'=>null,'coSoId'=>null]),$staffToken,201);
    $roomNames=array_map(fn($r)=>mb_strtolower(trim((string)$r['ten'])),requestOk($catalog.'/rooms','GET',null,$token));
    check(!in_array('online',$roomNames,true)&&!in_array('google meet',$roomNames,true),'room catalog hides Online/Google Meet used by online sessions');
    check(http('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,['ngay'=>(new DateTimeImmutable($onlineOnlyDate))->modify('+7 days')->format('Y-m-d'),'isOnline'=>false,'phongHoc'=>'Online']),$staffToken)[0]===400,'offline session rejects Online room label');

    // 2. Personal makeup on an upcoming session does NOT block check-in/updates on the original class session.
    $origDate=(new DateTimeImmutable($onlineOnlyDate))->modify('+14 days')->format('Y-m-d');
    $origForMakeup=requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,['ngay'=>$origDate,'phongHoc'=>'P-MK-'.$suffix]),$staffToken,201)['ids'][0];
    $makeupForOrigDate=(new DateTimeImmutable($origDate))->modify('+7 days')->format('Y-m-d');
    requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,[
        'ngay'=>$makeupForOrigDate,'loai'=>'bu','phamViBu'=>'ca_nhan','buoiGocId'=>$origForMakeup,
        'hocVienIds'=>[$staffStudent['id']],'ghiChuBu'=>'Bù cá nhân kiểm thử check-in'
    ]),$staffToken,201);
    $origCheckin=requestOk('/api/academic/attendance/sessions/'.$origForMakeup.'/checkin','POST',[],$intakeTeacher2Token);
    check($origCheckin['trangThai']==='dang_day'&&$origCheckin['checkinLuc']!==null,'original session with personal makeup still allows teacher check-in');

    // 3. Approving a main teacher reschedule request updates buoi_hoc + phan_cong_buoi_hoc schedule snapshot atomically.
    $reschedDate=(new DateTimeImmutable($makeupForOrigDate))->modify('+7 days')->format('Y-m-d');
    $reschedNewDate=(new DateTimeImmutable($reschedDate))->modify('+2 days')->format('Y-m-d');
    $reschedSession=requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,['ngay'=>$reschedDate,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00','phongHoc'=>'P-RS-'.$suffix]),$staffToken,201)['ids'][0];
    $reschedReq=requestOk('/api/academic/attendance/requests','POST',[
        'loai'=>'doi_lich','buoiHocId'=>$reschedSession,'lyDo'=>'Đổi lịch sang chiều',
        'ngayMoi'=>$reschedNewDate,'gioBatDau'=>'14:00','gioKetThuc'=>'16:00'
    ],$intakeTeacher2Token,201);
    requestOk('/api/academic/leave-requests/personal/'.$reschedReq['id'].'/decide','POST',['trangThai'=>'da_duyet'],$staffToken);
    $reschedAfter=Store::one('SELECT ngay,gio_bat_dau,gio_ket_thuc FROM buoi_hoc WHERE id=?',[$reschedSession]);
    check($reschedAfter['ngay']===$reschedNewDate&&$reschedAfter['gio_bat_dau']==='14:00:00'&&$reschedAfter['gio_ket_thuc']==='16:00:00','approving teacher reschedule request updates buoi_hoc date and time');
    $reschedPc=Store::one("SELECT gio_lich_bat_dau,gio_lich_ket_thuc FROM phan_cong_buoi_hoc WHERE buoi_hoc_id=? AND trang_thai<>'da_go'",[$reschedSession]);
    check($reschedPc['gio_lich_bat_dau']===$reschedNewDate.' 14:00:00'&&$reschedPc['gio_lich_ket_thuc']===$reschedNewDate.' 16:00:00','approving teacher reschedule refreshes assignment schedule snapshot');
    check(Store::one("SELECT id FROM thong_bao WHERE doi_tuong_loai='buoi_hoc' AND doi_tuong_id=? AND loai='doi_lich' AND user_id=?",[$reschedSession,$staffParent['userId']])!==null,'reschedule approval notifies enrolled parents');

    // 4. Parent-only course enrollment & portal endpoints reject Admin and Staff roles (403).
    check(http('/api/people/parents/portal','GET',null,$token)[0]===403,'admin cannot access parent-only portal endpoint');
    check(http('/api/people/parents/enrollments','POST',['khoaHocId'=>$activeCourse['id'],'hoTenHocVien'=>'Admin không được đăng ký'],$token)[0]===403,'admin cannot self-enroll through parent course endpoint');
    check(http('/api/people/parents/enrollments','POST',['khoaHocId'=>$activeCourse['id'],'hoTenHocVien'=>'Staff không được đăng ký'],$staffToken)[0]===403,'staff cannot self-enroll through parent course endpoint');

    // 5. TV1 Regression Suite (2026-12-15):
    // 5a. Parent self-registration requires real email & legacy @phuhuynh.educenter.local gives clear 400 on OTP recovery.
    $regPhone='09'.str_pad((string)random_int(10000000,99999999),8,'0',STR_PAD_LEFT);
    check(http('/api/auth/register','POST',['hoTen'=>'PH Thiếu Email','sdt'=>$regPhone,'username'=>'ph_noemail_'.$suffix,'password'=>'Reg@12345','confirmPassword'=>'Reg@12345'])[0]===400,'POST /api/auth/register requires email');
    $regEmail="ph.reg.$suffix@example.test";
    $registeredParent=requestOk('/api/auth/register','POST',['hoTen'=>'PH Có Email','sdt'=>$regPhone,'email'=>$regEmail,'username'=>'ph_email_'.$suffix,'password'=>'Reg@12345','confirmPassword'=>'Reg@12345'],null,201);
    check(($registeredParent['email']??'')===$regEmail && Store::one('SELECT email FROM users WHERE user_id=?',[$registeredParent['userId']])['email']===$regEmail,'POST /api/auth/register stores normalized real email');
    $legacyNoEmailUser=Store::insert('users',['hoten'=>'PH Cũ Không Email','email'=>"legacy.$suffix@phuhuynh.educenter.local"]);
    Store::insert('account',['user_id'=>$legacyNoEmailUser,'group_id'=>$groupIds['PhuHuynh'],'username'=>'legacy_ph_'.$suffix,'password_hash'=>password_hash('Legacy@123',PASSWORD_BCRYPT),'status'=>'active']);
    [$legacyOtpStatus,$legacyOtpErr]=http('/api/auth/forgot-password/send-otp','POST',['identifier'=>'legacy_ph_'.$suffix]);
    check($legacyOtpStatus===400 && ($legacyOtpErr['code']??'')==='ACCOUNT_NO_RECOVERY_EMAIL','legacy synthetic @phuhuynh.educenter.local account returns 400 ACCOUNT_NO_RECOVERY_EMAIL instead of 503');

    // 5b. Self password change & OTP reset reject reusing current password (400 SAME_PASSWORD), while Admin reset allows any valid password (OWASP).
    $regToken=requestOk('/api/auth/login','POST',['username'=>'ph_email_'.$suffix,'password'=>'Reg@12345'])['token'];
    [$samePwdStatus,$samePwdErr]=http('/api/auth/change-password','PUT',['currentPassword'=>'Reg@12345','newPassword'=>'Reg@12345','confirmPassword'=>'Reg@12345'],$regToken);
    check($samePwdStatus===400 && ($samePwdErr['code']??'')==='SAME_PASSWORD','change-password rejects reusing current password');
    $mockMailer = new class extends \CodeIgniter\Email\Email {
        public string $sentBody = '';
        public function send($autoClear = true) { $this->sentBody = $this->body; return true; }
    };
    \Config\Services::injectMock('email', $mockMailer);
    try {
        AuthService::sendOtp(['identifier'=>'ph_email_'.$suffix]);
        preg_match('/\b[0-9]{6}\b/', $mockMailer->sentBody, $regOtpMatch);
        [$sameOtpResetStatus,$sameOtpResetErr]=http('/api/auth/forgot-password/reset','POST',[
            'identifier'=>'ph_email_'.$suffix,'otp'=>$regOtpMatch[0],'newPassword'=>'Reg@12345','confirmPassword'=>'Reg@12345'
        ]);
        check($sameOtpResetStatus===400 && ($sameOtpResetErr['code']??'')==='SAME_PASSWORD','forgot-password reset rejects reusing current password');
    } finally {
        \Config\Services::resetSingle('email');
    }
    requestOk($permissions.'/accounts/'.$createdId.'/password','PUT',['password'=>'Changed@123'],$token);

    // 5c. Admin staff profile update & teacher creation reject duplicate/overlapping availability slots (400).
    check(http('/api/administration/staff/'.$personId.'/profile','PUT',[
        'lichRanhs'=>[['thu'=>2,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],['thu'=>2,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00']]
    ],$token)[0]===400,'Admin staff profile update rejects duplicate availability slots');
    check(http('/api/people/teachers','POST',[
        'maNs'=>'NS-OV-'.$suffix,'hoTen'=>'GV Trùng Giờ','email'=>"ov.$suffix@example.test",'phanLoai'=>'giao_vien',
        'lichRanhs'=>[['thu'=>4,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],['thu'=>4,'gioBatDau'=>'19:30','gioKetThuc'=>'21:00']]
    ],$token)[0]===400,'POST /api/people/teachers rejects overlapping availability slots');

    // 5d. Specific duplicate field messages/codes (409) instead of generic "Dữ liệu đã tồn tại." across Admin create/update endpoints.
    [$dupEmailSt,$dupEmailBody]=http('/api/administration/staff','POST',[
        'hoTen'=>'NV Trùng Email','email'=>"operator.$suffix@example.test",'sdt'=>'09'.str_pad((string)random_int(10000000,99999999),8,'0',STR_PAD_LEFT),
        'role'=>'NhanVien','username'=>'unique_u1_'.$suffix,'password'=>'Staff@123'
    ],$token);
    check($dupEmailSt===409 && ($dupEmailBody['code']??'')==='EMAIL_EXISTS' && ($dupEmailBody['message']??'')!=='Dữ liệu đã tồn tại.','Admin staff create reports specific EMAIL_EXISTS error');
    [$dupPhoneSt,$dupPhoneBody]=http('/api/administration/staff','POST',[
        'hoTen'=>'NV Trùng SĐT','email'=>"unique.e1.$suffix@example.test",'sdt'=>$phone,
        'role'=>'NhanVien','username'=>'unique_u2_'.$suffix,'password'=>'Staff@123'
    ],$token);
    check($dupPhoneSt===409 && ($dupPhoneBody['code']??'')==='PHONE_EXISTS' && ($dupPhoneBody['message']??'')!=='Dữ liệu đã tồn tại.','Admin staff create reports specific PHONE_EXISTS error');
    [$dupUserSt,$dupUserBody]=http('/api/administration/staff','POST',[
        'hoTen'=>'NV Trùng Username','email'=>"unique.e2.$suffix@example.test",'sdt'=>'09'.str_pad((string)random_int(10000000,99999999),8,'0',STR_PAD_LEFT),
        'role'=>'NhanVien','username'=>'operator_'.$suffix,'password'=>'Staff@123'
    ],$token);
    check($dupUserSt===409 && ($dupUserBody['code']??'')==='USERNAME_EXISTS' && ($dupUserBody['message']??'')!=='Dữ liệu đã tồn tại.','Admin staff create reports specific USERNAME_EXISTS error');
    $cand2=Store::insert('users',['hoten'=>'Ứng viên TK 2','email'=>"cand2.$suffix@example.test"]);
    [$dupAccUserSt,$dupAccUserBody]=http($permissions.'/accounts','POST',[
        'userId'=>$cand2,'groupId'=>$groupIds['PhuHuynh'],'username'=>'operator_'.$suffix,'password'=>'Initial@123'
    ],$token);
    check($dupAccUserSt===409 && ($dupAccUserBody['code']??'')==='USERNAME_EXISTS','Permissions createAccount reports specific USERNAME_EXISTS error');
    [$dupParentPhoneSt,$dupParentPhoneBody]=http('/api/people/parents','POST',[
        'hoTen'=>'PH Trùng SĐT','sdt'=>$regPhone,'email'=>"unique.ph.$suffix@example.test"
    ],$token);
    check($dupParentPhoneSt===409 && ($dupParentPhoneBody['code']??'')==='PHONE_EXISTS','Parents create reports specific PHONE_EXISTS error');

    // 5e. Student-home session ("Tại nhà học viên": isOnline=false, coSoId=null) rejects campus room & Offline session on Online class keeps offline location.
    $homeErrDate=(new DateTimeImmutable($reschedDate))->modify('+21 days')->format('Y-m-d');
    check(http('/api/academic/scheduling/admin-sessions','POST',array_replace($deleteBody,[
        'ngay'=>$homeErrDate,'isOnline'=>false,'coSoId'=>null,'phongHoc'=>'Phong-'.$suffix
    ]),$token)[0]===400,'Offline session at student home (coSoId=null) rejects campus room');
    $onlineTutorClass=requestOk('/api/academic/classes','POST',[
        'maLop'=>'KEM-ONL-'.$suffix,'tenLop'=>'Lớp Kèm 1:2 Trực tuyến','loaiLop'=>'kem_1_2','hinhThuc'=>'online',
        'monHocId'=>1,'capLopId'=>9,'nguoiDayChinhId'=>$intakeTeacher2['id'],'khoaHocId'=>$activeCourse['id'],
        'siSoToiDa'=>2,'ngayBatDau'=>date('Y-m-d'),'cachThuPhi'=>'theo_khoa','cachTinhLuong'=>'theo_gio'
    ],$token,201);
    $homeOnOnlineDate=(new DateTimeImmutable($homeErrDate))->modify('+7 days')->format('Y-m-d');
    $homeOnOnlineId=requestOk('/api/academic/scheduling/admin-sessions','POST',[
        'lopId'=>$onlineTutorClass['id'],'ngay'=>$homeOnOnlineDate,'gioBatDau'=>'14:00','gioKetThuc'=>'16:00',
        'userId'=>$intakeTeacher2['userId'],'troGiangIds'=>[],'isOnline'=>false,'coSoId'=>null,'phongHoc'=>null,'repeatCount'=>1
    ],$token,201)['ids'][0];
    check(http('/api/academic/scheduling/admin-sessions/'.$homeOnOnlineId,'PUT',[
        'lopId'=>$onlineTutorClass['id'],'ngay'=>$homeOnOnlineDate,'gioBatDau'=>'14:00','gioKetThuc'=>'16:00',
        'userId'=>$intakeTeacher2['userId'],'troGiangIds'=>[],'isOnline'=>false,'coSoId'=>null,'phongHoc'=>'Phong-'.$suffix,'repeatCount'=>1
    ],$token)[0]===400,'PUT student-home session rejects a campus room');
    $homeStored=Store::one('SELECT co_so_id,phong_hoc FROM buoi_hoc WHERE id=?',[$homeOnOnlineId]);
    check($homeStored['co_so_id']===null && $homeStored['phong_hoc']==='Tại nhà học viên','Offline student-home session on an Online class stores explicit home marker');
    $roomNamesAfterHome=array_map(fn($r)=>mb_strtolower(trim((string)$r['ten'])),requestOk($catalog.'/rooms','GET',null,$token));
    check(!in_array('tại nhà học viên',$roomNamesAfterHome,true),'room catalog never leaks Tại nhà học viên marker');
    $recHome=requestOk('/api/academic/scheduling/openings','POST',[
        'buoiHocId'=>$homeOnOnlineId,'vaiTro'=>'tro_giang','yeuCau'=>'Tuyển TG hỗ trợ tại nhà'
    ],$token,201);
    check(($recHome['hinhThuc']??'')==='offline' && ($recHome['diaDiem']??'')==='Tại nhà học viên','ShiftRecruitment reports Offline + Tại nhà học viên for offline session on online class');
    $campusClassHomeDate=(new DateTimeImmutable($homeOnOnlineDate))->modify('+7 days')->format('Y-m-d');
    $campusClassHomeId=requestOk('/api/academic/scheduling/admin-sessions','POST',[
        'lopId'=>$staffClass['id'],'ngay'=>$campusClassHomeDate,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00',
        'userId'=>$intakeTeacher2['userId'],'troGiangIds'=>[],'isOnline'=>false,'coSoId'=>null,'phongHoc'=>null,'repeatCount'=>1
    ],$token,201)['ids'][0];
    $campusHomeRow=Store::one('SELECT co_so_id,phong_hoc FROM buoi_hoc WHERE id=?',[$campusClassHomeId]);
    check($campusHomeRow['co_so_id']===null && $campusHomeRow['phong_hoc']==='Tại nhà học viên','POST student-home session on campus class persists co_so_id=NULL despite trg_buoi_bi default');
    $teacherHomeDetail=requestOk('/api/academic/attendance/sessions/'.$campusClassHomeId,'GET',null,$intakeTeacher2Token);
    check($teacherHomeDetail['tenCoSo']===null && $teacherHomeDetail['phongHoc']==='Tại nhà học viên','student-home session on campus class clears inherited campus and room on teaching portal');

    // 6. TV2 Regression Suite (2026-12-15):
    // 6a. Approving a teacher [Đổi lịch] request whose proposed date/time has already passed is rejected (409), and same-class time collision returns specific 409.
    $pastTargetSessionDate=(new DateTimeImmutable($campusClassHomeDate))->modify('+7 days')->format('Y-m-d');
    $pastTargetSession=requestOk('/api/academic/scheduling/operations-sessions','POST',array_replace($deleteBody,[
        'ngay'=>$pastTargetSessionDate,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00','phongHoc'=>'P-PAST-'.$suffix
    ]),$staffToken,201)['ids'][0];
    $stalePastDay=(new DateTimeImmutable('yesterday',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    $staleLeaveId=Store::insert('don_xin_nghi',[
        'buoi_hoc_id'=>$pastTargetSession,'doi_tuong'=>'day_chinh','nguoi_gui_id'=>$intakeTeacher2['userId'],
        'ly_do'=>'[Đổi lịch] Xin dời nhưng giáo vụ duyệt trễ · Đề xuất '.$stalePastDay.' 18:00:00–20:00:00'
    ]);
    $pendingList=requestOk('/api/academic/leave-requests/personal','GET',null,$staffToken);
    $preview=array_column($pendingList,null,'id')[$staleLeaveId];
    check($preview['ngay']===$pastTargetSessionDate && $preview['lichDeXuat']===['ngay'=>$stalePastDay,'gioBatDau'=>'18:00:00','gioKetThuc'=>'20:00:00'],'personal requests expose current and proposed schedules');
    [$staleStatus,$staleBody]=http('/api/academic/leave-requests/personal/'.$staleLeaveId.'/decide','POST',['trangThai'=>'da_duyet'],$staffToken);
    check($staleStatus===409 && str_contains($staleBody['message']??'','đã qua'),'approving reschedule to a past date/time is rejected with clear 409 message');
    $collideLeaveId=Store::insert('don_xin_nghi',[
        'buoi_hoc_id'=>$pastTargetSession,'doi_tuong'=>'day_chinh','nguoi_gui_id'=>$intakeTeacher2['userId'],
        'ly_do'=>'[Đổi lịch] Xin dời trùng lịch lớp · Đề xuất '.$campusClassHomeDate.' 18:30:00–20:30:00'
    ]);
    [$collideSt,$collideBody]=http('/api/academic/leave-requests/personal/'.$collideLeaveId.'/decide','POST',['trangThai'=>'da_duyet'],$staffToken);
    check($collideSt===409 && str_contains($collideBody['message']??'','trùng khung giờ') && ($collideBody['message']??'')!=='Dữ liệu đã tồn tại.',
        'approving reschedule overlapping another session of the same class returns specific 409 conflict message');

    // 6b. Giáo vụ operations-sessions scheduling "Tại nhà học viên" on online class & Parent Portal display accuracy.
    $staffOnlHomeDate=(new DateTimeImmutable($pastTargetSessionDate))->modify('+7 days')->format('Y-m-d');
    $staffParentEnr=requestOk('/api/academic/classes/'.$onlineTutorClass['id'].'/enrollments','POST',['hocVienId'=>$studentId],$token,201);
    check(is_array($staffParentEnr) && count($staffParentEnr)>=1,'admin enrolls student into online tutoring class');
    $staffOnlHomeId=requestOk('/api/academic/scheduling/operations-sessions','POST',[
        'lopId'=>$onlineTutorClass['id'],'ngay'=>$staffOnlHomeDate,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00',
        'userId'=>$intakeTeacher2['userId'],'troGiangIds'=>[],'isOnline'=>false,'coSoId'=>null,'phongHoc'=>null,'repeatCount'=>1
    ],$staffToken,201)['ids'][0];
    $parentPortalAfterHome=requestOk('/api/people/parents/portal','GET',null,$parentToken);
    $parentHomeSched=array_values(array_filter($parentPortalAfterHome['schedules'][(string)$studentId]??[],fn($s)=>(int)$s['buoiHocId']===$staffOnlHomeId))[0]??null;
    check($parentHomeSched!==null && str_contains($parentHomeSched['room'],'Offline') && str_contains($parentHomeSched['room'],'Tại nhà học viên') && !str_starts_with($parentHomeSched['room'],'Online'),
        'Parent portal displays Offline · Tại nhà học viên for offline home session on an online class');

    // 6c. Teacher session log endpoint rejects grading/rating an absent student over HTTP (400).
    $logDetail=requestOk('/api/academic/attendance/sessions/'.$origForMakeup,'GET',null,$intakeTeacher2Token);
    $absentLogStudents=array_map(fn($hv)=>[
        'hocVienId'=>(int)$hv['hocVienId'],'trangThaiDiemDanh'=>'vang_khong_phep','mucTiepThu'=>4,'thaiDo'=>'tot'
    ],$logDetail['hocViens']);
    check(http('/api/academic/attendance/sessions/'.$origForMakeup.'/log','PUT',[
        'revision'=>$logDetail['revision'],'chuDe'=>'Kiểm tra chặn chấm HV vắng','hocViens'=>$absentLogStudents
    ],$intakeTeacher2Token)[0]===400,'PUT session log rejects comprehension/attitude evaluation for absent student');

    // 7. UI/UX Audit Regression & Priority-2 Enhancements Suite:
    // 7a. UX-01: Admin cannot approve class leave if session already completed or has check-in/session logs (409).
    $lateClassLeave1=Store::insert('yeu_cau_nghi_lop',['buoi_hoc_id'=>$sessionId,'nguoi_gui_id'=>$staff,'ly_do'=>'Đơn nghỉ cả lớp trên buổi đã dạy']);
    [$ux01St1,$ux01Body1]=http('/api/academic/leave-requests/classes/'.$lateClassLeave1.'/decision','POST',['trangThai'=>'da_duyet'],$token);
    check($ux01St1===409 && ($ux01Body1['code']??'')==='SESSION_NOT_UPCOMING','UX-01 blocks approving class leave on completed session');
    check(Store::one('SELECT trang_thai FROM buoi_hoc WHERE id=?',[$sessionId])['trang_thai']==='da_day','UX-01 preserves completed session status after rejected approval');
    $lateClassLeave2=Store::insert('yeu_cau_nghi_lop',['buoi_hoc_id'=>$origForMakeup,'nguoi_gui_id'=>$staff,'ly_do'=>'Đơn nghỉ cả lớp trên buổi đã check-in']);
    [$ux01St2,$ux01Body2]=http('/api/academic/leave-requests/classes/'.$lateClassLeave2.'/decision','POST',['trangThai'=>'da_duyet'],$token);
    check($ux01St2===409 && in_array($ux01Body2['code']??'',['SESSION_NOT_UPCOMING','SESSION_HAS_ATTENDANCE'],true),'UX-01 blocks approving class leave on checked-in session');
    check(Store::one('SELECT trang_thai FROM buoi_hoc WHERE id=?',[$origForMakeup])['trang_thai']!=='huy','UX-01 keeps checked-in session active');

    // 7b. UX-03 & UX-04: Multiline [Đổi lịch] approves cleanly; identical date/time reschedule rejected at submit (400) & approve (409).
    $ux03Date=(new DateTimeImmutable($staffOnlHomeDate))->modify('+7 days')->format('Y-m-d');
    $ux03NewDate=(new DateTimeImmutable($ux03Date))->modify('+1 day')->format('Y-m-d');
    $ux03Session=requestOk('/api/academic/scheduling/operations-sessions','POST',[
        'lopId'=>$onlineTutorClass['id'],'ngay'=>$ux03Date,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00',
        'userId'=>$intakeTeacher2['userId'],'troGiangIds'=>[],'isOnline'=>true,'coSoId'=>null,'phongHoc'=>null,'repeatCount'=>1
    ],$staffToken,201)['ids'][0];
    check(http('/api/academic/attendance/requests','POST',[
        'loai'=>'doi_lich','buoiHocId'=>$ux03Session,'lyDo'=>'Thử đổi về đúng lịch cũ',
        'ngayMoi'=>$ux03Date,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'
    ],$intakeTeacher2Token)[0]===400,'UX-04 rejects submitting reschedule with identical date and time');
    $sameApproveLeave=Store::insert('don_xin_nghi',[
        'buoi_hoc_id'=>$ux03Session,'doi_tuong'=>'day_chinh','nguoi_gui_id'=>$intakeTeacher2['userId'],
        'ly_do'=>'[Đổi lịch] Trùng lịch cũ · Đề xuất '.$ux03Date.' 18:00:00–20:00:00'
    ]);
    check(http('/api/academic/leave-requests/personal/'.$sameApproveLeave.'/decide','POST',['trangThai'=>'da_duyet'],$staffToken)[0]===409,
        'UX-04 blocks approving reschedule whose target matches current session schedule');
    requestOk('/api/academic/leave-requests/personal/'.$sameApproveLeave.'/decide','POST',['trangThai'=>'tu_choi','lyDoTuChoi'=>'Trùng lịch cũ'],$staffToken);
    $multilineReq=requestOk('/api/academic/attendance/requests','POST',[
        'loai'=>'doi_lich','buoiHocId'=>$ux03Session,'lyDo'=>"Bận họp chuyên môn\nXin dời sang ngày hôm sau\nCảm ơn giáo vụ",
        'ngayMoi'=>$ux03NewDate,'gioBatDau'=>'15:00','gioKetThuc'=>'17:00'
    ],$intakeTeacher2Token,201);
    $personalAfterMulti=requestOk('/api/academic/leave-requests/personal','GET',null,$staffToken);
    $multiRow=array_column($personalAfterMulti,null,'id')[$multilineReq['id']]??null;
    check($multiRow!==null && ($multiRow['lichDeXuat']['ngay']??'')===$ux03NewDate,'UX-03 parses proposed schedule from multiline reschedule reason');
    requestOk('/api/academic/leave-requests/personal/'.$multilineReq['id'].'/decide','POST',['trangThai'=>'da_duyet'],$staffToken);
    $ux03After=Store::one('SELECT ngay,gio_bat_dau,gio_ket_thuc FROM buoi_hoc WHERE id=?',[$ux03Session]);
    check($ux03After['ngay']===$ux03NewDate && $ux03After['gio_bat_dau']==='15:00:00','UX-03 approves multiline reschedule and updates buoi_hoc');

    // 7c. UX-02 & Priority-2 #1: 55 future sessions do not truncate near-term calendar or earliest leaveEligibleSessions; learningNotes expose numeric scores.
    $bulkStart=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    $bulkEarliestId=null;
    for($i=0;$i<55;$i++){
        $d=(new DateTimeImmutable($bulkStart))->modify("+$i days")->format('Y-m-d');
        $bid=Store::insert('buoi_hoc',['lop_id'=>$onlineTutorClass['id'],'ngay'=>$d,'gio_bat_dau'=>'09:00:00','gio_ket_thuc'=>'10:30:00','loai'=>'thuong','trang_thai'=>'du_kien']);
        if($i===0) $bulkEarliestId=$bid;
    }
    $portalMany=requestOk('/api/people/parents/portal','GET',null,$parentToken);
    $childSchedulesMany=$portalMany['schedules'][(string)$studentId]??[];
    $childEligibleMany=$portalMany['leaveEligibleSessions'][(string)$studentId]??[];
    check(isset($portalMany['scheduleRange']['tuNgay'],$portalMany['scheduleRange']['denNgay']),'UX-02 portal returns explicit scheduleRange window');
    check(in_array($bulkEarliestId,array_column($childSchedulesMany,'buoiHocId'),true),'UX-02 near-term session is not truncated when student has >50 future sessions');
    check(count($childEligibleMany)>=55 && in_array($bulkEarliestId,array_column($childEligibleMany,'buoiHocId'),true),'UX-02 leaveEligibleSessions preserves earliest upcoming sessions');
    $farFrom=(new DateTimeImmutable($bulkStart))->modify('+40 days')->format('Y-m-d');
    $farTo=(new DateTimeImmutable($bulkStart))->modify('+54 days')->format('Y-m-d');
    $portalCustomRange=requestOk('/api/people/parents/portal?tuNgay='.$farFrom.'&denNgay='.$farTo,'GET',null,$parentToken);
    check(count($portalCustomRange['schedules'][(string)$studentId]??[])>=10,'UX-02 portal supports explicit tuNgay/denNgay window query');
    // Save a graded session log on $staffOnlHomeId (referencing homework from earlier session $homeOnOnlineId) and verify numeric fields for progress chart (Priority-2 #1).
    $prevHwId=Store::insert('bai_tap',['buoi_hoc_id'=>$homeOnOnlineId,'tieu_de'=>'Bài tập hàm số','nguoi_tao_id'=>$intakeTeacher2['userId']]);
    requestOk('/api/academic/attendance/sessions/'.$staffOnlHomeId.'/checkin','POST',[],$intakeTeacher2Token);
    $chartDetail=requestOk('/api/academic/attendance/sessions/'.$staffOnlHomeId,'GET',null,$intakeTeacher2Token);
    requestOk('/api/academic/attendance/sessions/'.$staffOnlHomeId.'/log','PUT',[
        'revision'=>$chartDetail['revision'],'chuDe'=>'Ôn tập hàm số','noiDung'=>'Làm 10 bài tập cơ bản','baiTapChamId'=>$prevHwId,
        'hocViens'=>[['hocVienId'=>$studentId,'trangThaiDiemDanh'=>'co_mat','diemBaiTapGiay'=>8.5,'mucTiepThu'=>4,'thaiDo'=>'tot','nhanXetBuoiHoc'=>'Tiến bộ rõ rệt']]
    ],$intakeTeacher2Token);
    $portalChart=requestOk('/api/people/parents/portal','GET',null,$parentToken);
    $chartNote=array_values(array_filter($portalChart['learningNotes'][(string)$studentId]??[],fn($n)=>(int)$n['buoiHocId']===$staffOnlHomeId))[0]??null;
    check($chartNote!==null && (float)$chartNote['diemSo']===8.5 && (int)$chartNote['mucTiepThuSo']===4,'Priority-2 #1 learningNotes exposes numeric diemSo and mucTiepThuSo for progress chart');

    // 7d. UX-09: Parent search supports PH-<id> code format.
    $phCodeSearch=requestOk('/api/people/parents?q='.urlencode('  ph-'.$parent.'  '),'GET',null,$staffToken);
    check(in_array((int)$parent,array_map('intval',array_column($phCodeSearch,'userId')),true),'UX-09 parent search matches PH-<id> case-insensitively');

    // 7e. UX-14: Duplicate course/subject/campus codes return specific 409 error codes.
    [$dupCourseSt,$dupCourseBody]=http($catalog.'/courses','POST',[
        'ma'=>$activeCourse['ma'],'ten'=>'Khóa trùng mã','hocPhi'=>1500000,'isActive'=>true
    ],$token);
    check($dupCourseSt===409 && ($dupCourseBody['code']??'')==='COURSE_CODE_EXISTS' && str_contains($dupCourseBody['message']??'',$activeCourse['ma']),
        'UX-14 duplicate course code returns 409 COURSE_CODE_EXISTS with explicit message');
    $subjUnique='SUB-UX14-'.$suffix;
    requestOk($catalog.'/subjects','POST',['ma'=>$subjUnique,'ten'=>'Môn kiểm thử UX14'],$token,201);
    [$dupSubjSt,$dupSubjBody]=http($catalog.'/subjects','POST',['ma'=>$subjUnique,'ten'=>'Môn trùng mã UX14'],$token);
    check($dupSubjSt===409 && ($dupSubjBody['code']??'')==='SUBJECT_CODE_EXISTS','UX-14 duplicate subject code returns 409 SUBJECT_CODE_EXISTS');

    // 7f. UX-15 & Priority-2 #6: Sunday formats as CN (not T8) and Admin controls teacher public visibility on Landing Page.
    Store::execute('INSERT INTO nhan_su_lich_ranh(nhan_su_id,thu,gio_bat_dau,gio_ket_thuc) VALUES(?,8,?,?)',[$intakeTeacher2['id'],'10:30:00','12:30:00']);
    $staffListUx15=requestOk('/api/administration/staff','GET',null,$token);
    $t2Row=array_values(array_filter($staffListUx15,fn($r)=>(int)$r['userId']===(int)$intakeTeacher2['userId']))[0]??null;
    check($t2Row!==null && str_contains((string)($t2Row['lichRanh']??''),'CN 10:30') && !str_contains((string)($t2Row['lichRanh']??''),'T8 '),
        'UX-15 formats Sunday availability as CN instead of T8');
    check(http('/api/administration/staff/'.$intakeTeacher2['userId'].'/public-visibility','PUT',['hienThiCongKhai'=>false],$staffToken)[0]===403,
        'Priority-2 #6 only Admin can toggle public teacher visibility');
    requestOk('/api/administration/staff/'.$intakeTeacher2['userId'].'/public-visibility','PUT',['hienThiCongKhai'=>false],$token);
    $landingHidden=requestOk('/api/people/parents/public/landing','GET');
    check(!in_array((int)$intakeTeacher2['id'],array_map('intval',array_column($landingHidden['teachers']??[],'id')),true),
        'Priority-2 #6 hiding a teacher removes them from public landing page');
    requestOk('/api/administration/staff/'.$intakeTeacher2['userId'].'/public-visibility','PUT',['hienThiCongKhai'=>true],$token);
    $landingVisible=requestOk('/api/people/parents/public/landing','GET');
    check(in_array((int)$intakeTeacher2['id'],array_map('intval',array_column($landingVisible['teachers']??[],'id')),true),
        'Priority-2 #6 restoring teacher visibility returns them to public landing page');

    // 7g. Priority-2 #2: Admissions candidates include 0-100 Matching Score, tier, reasons, and workload sorted DESC.
    $scoreReq=requestOk($admissions.'/requests','POST',[
        'hocVienId'=>$studentId,'monHocId'=>1,'capLopId'=>9,'khuVucId'=>1,'loaiLopMongMuon'=>'kem_1_1','hinhThuc'=>'ca_hai',
        'donViNganSach'=>'theo_khoa','nguon'=>'truc_tiep',
        'lichYeuCau'=>[['thu'=>8,'gioBatDau'=>'10:30','gioKetThuc'=>'12:00']]
    ],$staffToken,201);
    $scoredCandidates=requestOk($admissions.'/requests/'.$scoreReq['id'].'/candidates','GET',null,$staffToken);
    check(count($scoredCandidates)>=1 && isset($scoredCandidates[0]['diemPhuHop'],$scoredCandidates[0]['nhanPhuHop'],$scoredCandidates[0]['lyDoPhuHop'],$scoredCandidates[0]['soCaSapToi']),
        'Priority-2 #2 admissions candidates include matching score, tier, reasons, and workload');
    check((int)$scoredCandidates[0]['diemPhuHop']>=40 && (int)$scoredCandidates[0]['diemPhuHop']<=100,'Priority-2 #2 matching score stays within 40-100 for eligible candidates');
    for($k=1;$k<count($scoredCandidates);$k++){
        check((int)$scoredCandidates[$k-1]['diemPhuHop']>=(int)$scoredCandidates[$k]['diemPhuHop'],'Priority-2 #2 admissions candidates are sorted by diemPhuHop descending');
    }

    // 7h. Priority-2 #3 & #7: Landing courses expose monHocIds/monHocTens; Admin configures hotline_trung_tam & email_trung_tam.
    $landingCourseRow=array_values(array_filter($landingVisible['courses']??[],fn($c)=>(int)$c['id']===(int)$activeCourse['id']))[0]??null;
    check($landingCourseRow!==null && is_array($landingCourseRow['monHocIds']??null) && in_array(1,array_map('intval',$landingCourseRow['monHocIds']),true),
        'Priority-2 #3 public landing courses include linked monHocIds for subject filtering');
    check(http($catalog.'/settings/email_trung_tam','PUT',['giaTri'=>'khong-phai-email'],$token)[0]===400,
        'Priority-2 #7 rejects invalid center email format');
    requestOk($catalog.'/settings/hotline_trung_tam','PUT',['giaTri'=>'1900 6868'],$token);
    requestOk($catalog.'/settings/email_trung_tam','PUT',['giaTri'=>'tuvan@educenter.vn'],$token);
    $landingContact=requestOk('/api/people/parents/public/landing','GET');
    check(($landingContact['centerContact']['hotline']??'')==='1900 6868' && ($landingContact['centerContact']['email']??'')==='tuvan@educenter.vn',
        'Priority-2 #7 public landing exposes configured center hotline and email');

    // ── 8. Smart Operational Alerts, Admin Email Queue UI & Ctrl+K Quick Search ──
    // 8a. Smart Operational Alerts (access control + 4 live SQL detection buckets)
    check(http('/api/reporting/dashboard/alerts','GET',null,$parentToken)[0]===403,'Smart Alerts denies PHU_HUYNH');
    check(http('/api/reporting/dashboard/alerts','GET',null,$intakeTeacher2Token)[0]===403,'Smart Alerts denies GIAO_VIEN');
    // Seed 1 unassigned session within 24h, 1 overdue invoice, 1 forgot-checkout past session, and 1 low-score student log
    $alertTomorrow=(new DateTimeImmutable('+12 hours',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    $alertTomorrowHour=(new DateTimeImmutable('+12 hours',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('H:00:00');
    $alertTomorrowEnd=(new DateTimeImmutable('+13 hours',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('H:00:00');
    if($alertTomorrowEnd<=$alertTomorrowHour || $alertTomorrowHour==='09:00:00'){$alertTomorrow=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');$alertTomorrowHour='10:00:00';$alertTomorrowEnd='11:30:00';}
    $alertUnassignedId=Store::insert('buoi_hoc',['lop_id'=>$onlineTutorClass['id'],'ngay'=>$alertTomorrow,'gio_bat_dau'=>$alertTomorrowHour,'gio_ket_thuc'=>$alertTomorrowEnd,'loai'=>'thuong','trang_thai'=>'du_kien']);
    $alertYesterday=(new DateTimeImmutable('yesterday',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    $alertForgotSessId=Store::insert('buoi_hoc',['lop_id'=>$onlineTutorClass['id'],'ngay'=>$alertYesterday,'gio_bat_dau'=>'08:00:00','gio_ket_thuc'=>'09:30:00','loai'=>'thuong','trang_thai'=>'dang_day']);
    Store::execute('UPDATE lop_hoc_vien SET ngay_vao=? WHERE lop_id=? AND hoc_vien_id=?',[$alertYesterday,$onlineTutorClass['id'],$studentId]);
    Store::execute('INSERT INTO phan_cong_buoi_hoc(buoi_hoc_id,user_id,vai_tro,trang_thai,checkin_luc,checkout_luc) VALUES(?,?,"day_chinh","da_phan_cong",?,NULL)',[
        $alertForgotSessId,$intakeTeacher2['userId'],$alertYesterday.' 08:02:00'
    ]);
    Store::execute('INSERT INTO so_theo_doi_buoi_hoc(buoi_hoc_id,hoc_vien_id,trang_thai_diem_danh,bai_tap_id,diem_bai_tap_giay,nguoi_nhap_id) VALUES(?,?,"co_mat",?,9.0,?)',[
        $alertForgotSessId,$studentId,$prevHwId,$intakeTeacher2['userId']
    ]);
    Store::execute('UPDATE so_theo_doi_buoi_hoc SET diem_bai_tap_giay=4.5 WHERE buoi_hoc_id=? AND hoc_vien_id=?',[$staffOnlHomeId,$studentId]);
    $alertInvCode=(string)$staffInvoice['maHd'];
    Store::execute('UPDATE hoa_don SET han_thanh_toan=? WHERE id=?',[$alertYesterday,$staffInvoice['id']]);
    $alertPendingTxId=Store::insert('giao_dich_truc_tuyen',[
        'ma_yeu_cau'=>'GD-ALERT-'.$suffix,'hoa_don_id'=>$staffInvoice['id'],'phu_huynh_id'=>$parent,
        'nha_cung_cap'=>'VIETQR_NAPAS','so_tien'=>100000,'tien_te'=>'VND','trang_thai'=>'khoi_tao',
    ]);
    Store::execute("UPDATE giao_dich_truc_tuyen SET trang_thai='cho_xac_nhan' WHERE id=?",[$alertPendingTxId]);
    $adminAlerts=requestOk('/api/reporting/dashboard/alerts','GET',null,$token);
    $staffAlerts=requestOk('/api/reporting/dashboard/alerts','GET',null,$staffToken);
    $alertCats=array_column($adminAlerts['categories']??[],'items','key');
    $staffAlertCats=array_column($staffAlerts['categories']??[],'items','key');
    check(count($adminAlerts['categories']??[])===5 && ($adminAlerts['counts']['total']??0)>=5,'Smart Alerts returns all 5 operational categories for Admin');
    check(in_array('pay-'.$alertPendingTxId,array_column($alertCats['pendingPayments']??[],'id'),true),'Smart Alerts detects pending online transfer awaiting Admin reconciliation');
    check(count($alertCats['studentRisk']??[])>=1,'Smart Alerts detects at-risk student with low score');
    check(in_array('ses-'.$alertUnassignedId,array_column($alertCats['unassignedSessions']??[],'id'),true),'Smart Alerts detects upcoming 48h session missing main teacher');
    check(count(array_filter($alertCats['overdueInvoices']??[],fn($x)=>str_contains((string)($x['title']??''),$alertInvCode)))===1,'Smart Alerts detects overdue unpaid invoice');
    check(count(array_filter($alertCats['attendanceAndRequests']??[],fn($x)=>str_starts_with((string)($x['id']??''),'co-')))>=1,'Smart Alerts detects forgot check-out past session');
    check(count($staffAlerts['categories']??[])===4 && !isset($staffAlertCats['pendingPayments']),'Smart Alerts works for GIAO_VU without Admin-only pendingPayments');
    $alertsJson=json_encode($staffAlerts,JSON_UNESCAPED_UNICODE);
    check(!str_contains($alertsJson,'donGia') && !str_contains($alertsJson,'thucNhan'),'Smart Alerts never leaks salary/rate fields');

    // 8b. Admin Email Queue Overview & One-Click Run (Admin-only + no SMTP secret leak + audit log)
    check(http('/api/communication/notifications/email-queue','GET',null,$staffToken)[0]===403,'Email Queue GET denies GIAO_VU');
    check(http('/api/communication/notifications/email-queue','GET',null,$parentToken)[0]===403,'Email Queue GET denies PHU_HUYNH');
    check(http('/api/communication/notifications/email-queue/run','POST',['dryRun'=>true],$staffToken)[0]===403,'Email Queue RUN denies GIAO_VU');
    check(http('/api/communication/notifications/email-queue/run','POST',['unknownField'=>1],$token)[0]===400,'Email Queue RUN rejects unknown fields');
    $queuedNotifId=Store::insert('thong_bao',[
        'user_id'=>$parent,'tieu_de'=>'Thông báo test Email Queue '.$suffix,'noi_dung'=>'Nội dung kiểm thử hàng đợi email','loai'=>'hoa_don',
        'co_gui_email'=>1,'trang_thai_email'=>'chua_gui','so_lan_thu_email'=>0
    ]);
    $queueData=requestOk('/api/communication/notifications/email-queue','GET',null,$token);
    check(isset($queueData['summary']['pending'],$queueData['smtp']['configured']) && !isset($queueData['smtp']['SMTPPass'],$queueData['smtp']['password']),'Email Queue overview returns summary & sanitized SMTP metadata without secrets');
    check(in_array($queuedNotifId,array_map('intval',array_column($queueData['items']??[],'id')),true),'Email Queue overview lists pending email notifications');
    $queueRun=requestOk('/api/communication/notifications/email-queue/run','POST',['dryRun'=>true,'limit'=>5,'skipReminders'=>true],$token);
    check(($queueRun['run']['dryRun']??false)===true && (int)($queueRun['run']['readyCount']??0)>=1 && isset($queueRun['queue']['summary']),'Email Queue RUN dryRun reports ready count and returns refreshed queue');
    $emailAuditRow=Store::one("SELECT id FROM audit_log WHERE bang='thong_bao' AND du_lieu_moi LIKE '%chay_email_worker_ui%' ORDER BY id DESC LIMIT 1");
    check($emailAuditRow!==null,'Email Queue RUN records chay_email_worker_ui audit log entry');

    // 8c. Global Command Palette Quick Search (Ctrl + K)
    check(http('/api/reporting/dashboard/quick-search?q=test','GET',null,$parentToken)[0]===403,'Quick Search denies PHU_HUYNH');
    check(http('/api/reporting/dashboard/quick-search?q=test','GET',null,$intakeTeacher2Token)[0]===403,'Quick Search denies GIAO_VIEN');
    $emptyQs=requestOk('/api/reporting/dashboard/quick-search?q=','GET',null,$token);
    check(($emptyQs['items']??null)===[],'Quick Search returns empty items for blank query');
    $qsParent=requestOk('/api/reporting/dashboard/quick-search?q='.urlencode('PH-'.$parent),'GET',null,$token);
    check(count(array_filter($qsParent['items']??[],fn($x)=>$x['type']==='parent' && (int)$x['id']===(int)$parent))===1,'Quick Search matches parent by PH-<id>');
    $qsParentPrefix=requestOk('/api/reporting/dashboard/quick-search?q=PH-','GET',null,$token);
    check(count(array_filter($qsParentPrefix['items']??[],fn($x)=>$x['type']==='parent'))>=1,'Quick Search matches parents by PH- prefix');
    $qsInv=requestOk('/api/reporting/dashboard/quick-search?q='.urlencode($alertInvCode),'GET',null,$staffToken);
    check(count(array_filter($qsInv['items']??[],fn($x)=>$x['type']==='invoice' && str_contains((string)$x['title'],$alertInvCode)))===1,'Quick Search matches invoice by code for GIAO_VU');
    $t2Username=(string)(Store::one('SELECT username FROM account WHERE user_id=?',[$intakeTeacher2['userId']])['username']??'gv');
    $qsTeacherAdmin=requestOk('/api/reporting/dashboard/quick-search?q='.urlencode($t2Username),'GET',null,$token);
    $qsTeacherStaff=requestOk('/api/reporting/dashboard/quick-search?q='.urlencode($t2Username),'GET',null,$staffToken);
    check(count(array_filter($qsTeacherAdmin['items']??[],fn($x)=>$x['type']==='staff'))>=1,'Quick Search returns staff entries for ADMIN');
    check(count(array_filter($qsTeacherStaff['items']??[],fn($x)=>$x['type']==='staff'))===0,'Quick Search hides staff directory from GIAO_VU');
    $qsAdminJson=json_encode($qsTeacherAdmin,JSON_UNESCAPED_UNICODE);
    check(!str_contains($qsAdminJson,'donGia') && !str_contains($qsAdminJson,'don_gia'),'Quick Search never exposes hourly rates or salary fields');

    echo "PASS: $assertions administration HTTP/MySQL assertions.\n";
} catch(\Throwable $error) { fwrite(STDERR,$error->getMessage()."\n");$failed=true; }
finally { if(is_resource($server)) { proc_terminate($server);proc_close($server); } }
exit(isset($failed)?1:0);
