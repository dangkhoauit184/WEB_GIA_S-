<?php
require __DIR__.'/bootstrap.php';

use App\Shared\{Access,Input,ApiException,ApiController};
use App\Modules\People\Features\Students\StudentsValidator;
use App\Modules\People\Features\Parents\ParentsValidator;
use App\Modules\People\Features\Teachers\TeachersValidator;
use App\Modules\Academic\Features\Scheduling\SchedulingValidator;
use App\Modules\Academic\Features\Classes\ClassesValidator;
use App\Modules\Academic\Features\Attendance\AttendanceValidator;
use App\Modules\Administration\Features\Auth\AuthValidator;

try {
    foreach(['Admin'=>'ADMIN','NhanVien'=>'GIAO_VU','TroGiang'=>'TRO_GIANG','PhuHuynh'=>'PHU_HUYNH'] as $group=>$role) check(Access::role($group)===$role,'role '.$group);
    check(Access::role('GiangVien','giao_vien,gia_su')==='GIAO_VIEN','teacher role');
    check(Access::role('GiangVien','gia_su')==='GIA_SU','tutor role');
    check(Access::role('unknown')===null,'unknown role denied');
    check(\App\Modules\Finance\Features\Tuition\TuitionModel::vietQrPayload('970416','257678859',1000,'Chuyen tien') === '00020101021238530010A0000007270123000697041601092576788590208QRIBFTTA5303704540410005802VN62150811Chuyen tien6304BBB8','NAPAS QR matches independent published vector including CRC');
    rejects(fn()=>\App\Modules\Finance\Features\Tuition\TuitionValidator::bank(['bankBin'=>'970436','bankName'=>'Demo','accountNo'=>'DEMOEDU01','accountName'=>'Demo','active'=>true,'isDemo'=>false]),'demo account cannot be marked as a real payment recipient');
    $parsed=\App\Modules\Finance\Features\Tuition\TuitionModel::readVietQr('00020101021238530010A0000007270123000697041601092576788590208QRIBFTTA5303704540410005802VN62150811Chuyen tien6304BBB8');
    check($parsed===['bankBin'=>'970416','accountNo'=>'257678859','amount'=>'1000','memo'=>'Chuyen tien'],'uploaded QR parser reads independent NAPAS vector');
    rejects(fn()=>\App\Modules\Finance\Features\Tuition\TuitionModel::readVietQr('https://malicious.example/'),'URL QR is not a bank transfer QR');
    rejects(fn()=>\App\Modules\Finance\Features\Tuition\TuitionModel::readVietQr(substr(\App\Modules\Finance\Features\Tuition\TuitionModel::vietQrPayload('970436','1234567890',1000,'TEST'),0,-4).'0000'),'QR checksum required');
    rejects(fn()=>StudentsValidator::validate(['maHv'=>'HV','hoTen'=>'A','phuHuynhUserId'=>-1]),'invalid parent id');
    rejects(fn()=>StudentsValidator::validate(['maHv'=>'HV','hoTen'=>'A','phuHuynhUserId'=>1,'ngaySinh'=>'2026-02-30']),'invalid calendar date');
    rejects(fn()=>StudentsValidator::validate(['hoTen'=>'  '],false),'blank update');
    rejects(fn()=>ParentsValidator::validate(['hoTen'=>'A','email'=>'bad']),'invalid email');
    rejects(fn()=>ParentsValidator::validate(['hoTen'=>'A','email'=>'a@example.com','username'=>'foo']),'unpaired credentials');
    rejects(fn()=>TeachersValidator::validate(['maNs'=>'NS','hoTen'=>'A','email'=>'a@example.com','monDays'=>[null]]),'invalid nested subjects');
    rejects(fn()=>TeachersValidator::match(['monHocId'=>1,'capLopId'=>9,'thu'=>3]),'incomplete availability');
    try {
        TeachersValidator::validate(['lichRanhs'=>[['thu'=>6,'gioBatDau'=>'11:00','gioKetThuc'=>'10:00']]],false);
        check(false,'invalid availability range must fail');
    } catch(ApiException $error) {
        check($error->status===400 && str_contains($error->getMessage(),'Khung giờ 1') && str_contains($error->getMessage(),'kết thúc'),
            'availability range error identifies the row in Vietnamese');
    }
    try {
        TeachersValidator::validate(['lichRanhs'=>[
            ['thu'=>2,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],
            ['thu'=>2,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],
        ]],false);
        check(false,'duplicate availability slot on profile update must fail');
    } catch(ApiException $error) {
        check($error->status===400 && str_contains($error->getMessage(),'trùng'),'duplicate availability slot rejected on profile update');
    }
    try {
        TeachersValidator::validate(['maNs'=>'NS-OV','hoTen'=>'A','email'=>'a@example.com','lichRanhs'=>[
            ['thu'=>3,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],
            ['thu'=>3,'gioBatDau'=>'19:00','gioKetThuc'=>'21:00'],
        ]],true);
        check(false,'overlapping availability slot on create must fail');
    } catch(ApiException $error) {
        check($error->status===400 && str_contains($error->getMessage(),'trùng'),'overlapping availability slot rejected on teacher create');
    }
    check(count(TeachersValidator::validate(['lichRanhs'=>[
        ['thu'=>2,'gioBatDau'=>'16:00','gioKetThuc'=>'18:00'],
        ['thu'=>2,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00'],
    ]],false)['lichRanhs'])===2,'adjacent non-overlapping availability slots allowed');
    rejects(fn()=>AuthValidator::register(['hoTen'=>'PH Test','sdt'=>'0901234567','username'=>'ph_test','password'=>'Pass@123','confirmPassword'=>'Pass@123']),'parent registration requires real email');
    $regValid=AuthValidator::register(['hoTen'=>'PH Test','sdt'=>'0901234567','email'=>'PH.Test@Gmail.com','username'=>'ph_test','password'=>'Pass@123','confirmPassword'=>'Pass@123']);
    check($regValid['email']==='ph.test@gmail.com' && !str_ends_with($regValid['email'],'@phuhuynh.educenter.local'),'parent registration normalizes real email');
    check(\App\Modules\Administration\Features\Catalog\RoomCatalog::isVirtualRoom('Tại nhà học viên')===true,'student home marker excluded from physical room catalog');
    rejects(fn()=>SchedulingValidator::weekly(['lopId'=>1,'thu'=>9,'gioBatDau'=>'18:00','gioKetThuc'=>'20:00','hieuLucTu'=>'2026-11-01']),'invalid weekday');
    rejects(fn()=>SchedulingValidator::weekly(['lopId'=>1,'thu'=>3,'gioBatDau'=>'21:00','gioKetThuc'=>'20:00','hieuLucTu'=>'2026-11-01']),'inverted time');
    rejects(fn()=>SchedulingValidator::generate(['lopId'=>1,'tuNgay'=>'2026-12-01','denNgay'=>'2026-11-01']),'inverted generation range');
    rejects(fn()=>ClassesValidator::enrollment(['hocVienId'=>0]),'invalid enrollment');
    check(StudentsValidator::validate(['ghiChu'=>null],false)===['ghiChu'=>null],'explicit null update');
    check(StudentsValidator::validate([],false)===[],'missing fields not overwritten');
    check(Input::validate(['password'=>'  Abcd123  '],['password'=>['password',true]])['password']==='  Abcd123  ','password spaces preserved');
    check(AuthValidator::login(['username'=>'demo','password'=>'      '])['password']==='      ','login preserves all password bytes');
    check(AuthValidator::password(['currentPassword'=>'      ','newPassword'=>'  Abcd123  ','confirmPassword'=>'  Abcd123  '])===['currentPassword'=>'      ','newPassword'=>'  Abcd123  '],'change-password preserves password bytes');
    rejects(fn()=>AuthValidator::password(['currentPassword'=>'old','newPassword'=>'abcdef','confirmPassword'=>'abcdef ']),'confirmation compares exact bytes');
    rejects(fn()=>AuthValidator::password(['currentPassword'=>'old','newPassword'=>str_repeat('á',37)]),'password byte length validated');
    rejects(fn()=>AuthValidator::password(['currentPassword'=>'old','newPassword'=>"abc\0def"]),'password null byte validated');
    check(AttendanceValidator::url('/uploads/de-bai.pdf')==='/uploads/de-bai.pdf','legacy local coursework links preserved');
    rejects(fn()=>AttendanceValidator::url('//example.test/file.pdf'),'protocol-relative coursework links refused');
    rejects(fn()=>AttendanceValidator::url('javascript:alert(1)'),'script coursework links refused');
    rejects(fn()=>AttendanceValidator::url('/\\example.test/file.pdf'),'backslash coursework links refused');
    check(AttendanceValidator::dateTime('2028-02-29T18:10')==='2028-02-29 18:10:00','local datetime normalized');
    $noon=Input::validate(['gioBatDau'=>'11:00','gioKetThuc'=>'12:00'],['gioBatDau'=>['time',true],'gioKetThuc'=>['time',true]]);
    Input::pair($noon,'gioBatDau','gioKetThuc');
    check($noon['gioKetThuc']==='12:00:00','24 hour noon remains noon');
    try {
        Input::pair(['gioBatDau'=>'11:00:00','gioKetThuc'=>'00:00:00'],'gioBatDau','gioKetThuc');
        check(false,'midnight before start must fail');
    } catch(ApiException $error) {
        check(str_contains($error->getMessage(),'Giờ kết thúc phải sau giờ bắt đầu') && !str_contains($error->getMessage(),'gioKetThuc'),'time range error uses the visible field name');
    }
    try {
        Input::validate(['gioKetThuc'=>'25:00'],['gioKetThuc'=>['time',true]]);
        check(false,'invalid hour must fail');
    } catch(ApiException $error) {
        check(str_starts_with($error->getMessage(),'Giờ kết thúc'),'invalid hour error uses Vietnamese');
    }
    rejects(fn()=>AttendanceValidator::dateTime('2026-02-30T18:10'),'impossible correction date refused');
    rejects(fn()=>AttendanceValidator::fields(['donGia'=>1],[]),'unapproved teacher fields refused');
    $logInput=['revision'=>'version','chuDe'=>'Bài học','hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'co_mat','diemBaiTapGiay'=>11]]];
    rejects(fn()=>AttendanceValidator::log($logInput),'teacher score above ten refused');
    $logInput['hocViens'][0]['diemBaiTapGiay']=8;
    $logInput['hocViens'][]=$logInput['hocViens'][0];
    rejects(fn()=>AttendanceValidator::log($logInput),'duplicate student in teacher log refused');
    rejects(fn()=>AttendanceValidator::log(['revision'=>'v1','chuDe'=>'Bài học','baiTap'=>['tieuDe'=>'Giao mới'],'hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'co_mat']]]),'teacher log refuses creating new homework');
    // TV2-GV 2.2a: Absent students (vang_co_phep / vang_khong_phep) cannot receive homework score, comprehension level, or attitude rating
    rejects(fn()=>AttendanceValidator::log(['revision'=>'v1','chuDe'=>'Bài học','hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'vang_khong_phep','diemBaiTapGiay'=>8]]]),'absent student cannot be graded on homework in teacher/tutor log');
    rejects(fn()=>AttendanceValidator::log(['revision'=>'v1','chuDe'=>'Bài học','hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'vang_co_phep','mucTiepThu'=>4]]]),'absent student cannot receive comprehension score in teacher/tutor log');
    rejects(fn()=>AttendanceValidator::log(['revision'=>'v1','chuDe'=>'Bài học','hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'vang_khong_phep','thaiDo'=>'tot']]]),'absent student cannot receive attitude evaluation in teacher/tutor log');
    rejects(fn()=>\App\Modules\People\Features\Assistants\AssistantsValidator::log(['revision'=>'v1','chuDe'=>'Bài học','hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'vang_khong_phep','diemBaiTapGiay'=>7]]]),'absent student cannot be graded in assistant log');
    check(AttendanceValidator::log(['revision'=>'v1','chuDe'=>'Bài học','hocViens'=>[['hocVienId'=>1,'trangThaiDiemDanh'=>'vang_khong_phep','nhanXetBuoiHoc'=>'Nghỉ chưa báo trước']]])['hocViens'][0]['trangThaiDiemDanh']==='vang_khong_phep','absent student allows attendance note without grading');
    // ShiftRequestPolicy state machine unit checks
    $now = '2026-11-23 19:45:00';
    $capUp = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'day_chinh','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'du_kien',
        'ngay'=>'2026-11-24','gio_bat_dau'=>'18:00:00','gio_ket_thuc'=>'20:00:00','checkin_luc'=>null,'checkout_luc'=>null
    ], $now, 'day_chinh');
    check($capUp['co_the_doi_lich']===true && $capUp['co_the_chinh_cong']===false,'upcoming shift allows only reschedule');
    $capRun = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'day_chinh','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'dang_day',
        'ngay'=>'2026-11-23','gio_bat_dau'=>'19:30:00','gio_ket_thuc'=>'21:30:00','checkin_luc'=>'2026-11-23 19:40:00','checkout_luc'=>null
    ], $now, 'day_chinh');
    check($capRun['co_the_doi_lich']===false && $capRun['co_the_chinh_cong']===false,'in-progress shift hides both requests');
    $capDone = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'tro_giang','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'da_day',
        'ngay'=>'2026-11-20','gio_bat_dau'=>'18:00:00','gio_ket_thuc'=>'20:00:00','checkin_luc'=>'2026-11-20 18:00:00','checkout_luc'=>'2026-11-20 20:00:00'
    ], $now, 'tro_giang');
    check($capDone['co_the_doi_lich']===false && $capDone['co_the_chinh_cong']===true,'completed shift allows only time adjustment');
    $capTaIndep = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'tro_giang','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'da_day',
        'ngay'=>'2026-11-24','gio_bat_dau'=>'18:00:00','gio_ket_thuc'=>'20:00:00','checkin_luc'=>null,'checkout_luc'=>null
    ], $now, 'tro_giang');
    check($capTaIndep['co_the_doi_lich']===true && $capTaIndep['co_the_chinh_cong']===false,'future TA shift stays upcoming even if teacher marked session da_day');
    $capCancel = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'day_chinh','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'huy',
        'ngay'=>'2026-11-24','gio_bat_dau'=>'18:00:00','gio_ket_thuc'=>'20:00:00','checkin_luc'=>null,'checkout_luc'=>null
    ], $now, 'day_chinh');
    check($capCancel['co_the_doi_lich']===false && $capCancel['co_the_chinh_cong']===false,'cancelled shift hides both requests');
    $capClosedFuture = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'day_chinh','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'du_kien','ky_cong'=>'da_chot',
        'ngay'=>'2026-11-24','gio_bat_dau'=>'18:00:00','gio_ket_thuc'=>'20:00:00','checkin_luc'=>null,'checkout_luc'=>null
    ], $now, 'day_chinh');
    check($capClosedFuture['co_the_doi_lich']===false && $capClosedFuture['co_the_chinh_cong']===false && str_contains(mb_strtolower((string)$capClosedFuture['ly_do_khoa']),'kỳ công'),
        'closed payroll period locks reschedule on upcoming shift with clear explanation');
    $capClosedInWindow = \App\Modules\Academic\Features\Attendance\ShiftRequestPolicy::capabilities([
        'vai_tro'=>'day_chinh','phan_cong_trang_thai'=>'da_phan_cong','trang_thai'=>'du_kien','ky_cong'=>'da_chot',
        'ngay'=>'2026-11-23','gio_bat_dau'=>'18:00:00','gio_ket_thuc'=>'20:00:00','checkin_luc'=>null,'checkout_luc'=>null
    ], $now, 'day_chinh');
    check($capClosedInWindow['co_the_doi_lich']===false && $capClosedInWindow['co_the_chinh_cong']===true
        && !str_contains((string)$capClosedInWindow['ly_do_khoa'],'Vui lòng thực hiện Check-in trực tiếp')
        && str_contains(mb_strtolower((string)$capClosedInWindow['ly_do_khoa']),'kỳ công'),
        'closed payroll period never tells tutor to Check-in directly and allows adjustment request');
    foreach([1644=>[400,'BUSINESS_RULE_VIOLATION'],1062=>[409,'DUPLICATE_ENTRY'],1452=>[400,'DATA_CONSTRAINT_ERROR']] as $number=>[$status,$code]) {
        $response=ApiController::error(new \RuntimeException('test',$number));
        check($response->getStatusCode()===$status && json_decode($response->getBody(),true)['code']===$code,'SQL error mapping '.$number);
    }
    // Google Identity Services RS256 ID token & validator checks (pure local crypto, no network).
    rejects(fn()=>AuthValidator::googleLogin(['credential'=>'abc','email'=>'spoof@example.com']),'google login rejects client email field');
    rejects(fn()=>AuthValidator::googleLogin(['credential'=>'abc','role'=>'ADMIN']),'google login rejects client role field');
    check(AuthValidator::googleLogin(['credential'=>'a.b.c','rememberMe'=>true])===['credential'=>'a.b.c','rememberMe'=>true],'google login accepts credential + rememberMe');
    check(AuthValidator::login(['username'=>'demo','password'=>'secret','rememberMe'=>true])['rememberMe']===true,'password login accepts rememberMe');
    $rejectsStatus=static function(callable $work,int $status,string $label): void {
        try { $work(); } catch(\App\Shared\ApiException $error) {
            check($error->status===$status,$label); return;
        }
        check(false,$label);
    };
    $prevGoogleClient=getenv('GOOGLE_CLIENT_ID');
    putenv('GOOGLE_CLIENT_ID=');
    check(\App\Modules\Administration\Features\Auth\GoogleIdentity::config()===['enabled'=>false,'clientId'=>null],'google disabled when GOOGLE_CLIENT_ID empty');
    $rejectsStatus(fn()=>\App\Modules\Administration\Features\Auth\GoogleIdentity::verify('a.b.c'),503,'google verify fails cleanly with 503 when unconfigured');
    $rsa=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($rsa,$privatePem);
    $rsaDetails=openssl_pkey_get_details($rsa)['rsa'];
    $b64u=static fn(string $bin)=>rtrim(strtr(base64_encode($bin),'+/','-_'),'=');
    $testJwks=['keys'=>[['kty'=>'RSA','alg'=>'RS256','use'=>'sig','kid'=>'test-kid-1','n'=>$b64u($rsaDetails['n']),'e'=>$b64u($rsaDetails['e'])]]];
    $loaderProp=new ReflectionProperty(\App\Modules\Administration\Features\Auth\GoogleIdentity::class,'jwksLoader');
    $loaderProp->setValue(null,static fn(bool $refresh)=>$testJwks);
    putenv('GOOGLE_CLIENT_ID=test-google-client-id.apps.googleusercontent.com');
    try {
        $signGoogle=static fn(array $claims)=>\Firebase\JWT\JWT::encode($claims,$privatePem,'RS256','test-kid-1');
        $validToken=$signGoogle(['iss'=>'https://accounts.google.com','aud'=>'test-google-client-id.apps.googleusercontent.com','sub'=>'g-sub-1','email'=>'User.Test@Gmail.com','email_verified'=>true,'name'=>'Test User','iat'=>time(),'exp'=>time()+600]);
        $verified=\App\Modules\Administration\Features\Auth\GoogleIdentity::verify($validToken);
        check($verified['email']==='user.test@gmail.com' && $verified['sub']==='g-sub-1' && $verified['emailVerified']===true,'valid RS256 Google token verified');
        $wrongAud=$signGoogle(['iss'=>'https://accounts.google.com','aud'=>'other-client.apps.googleusercontent.com','sub'=>'g-sub-1','email'=>'a@gmail.com','email_verified'=>true,'iat'=>time(),'exp'=>time()+600]);
        $rejectsStatus(fn()=>\App\Modules\Administration\Features\Auth\GoogleIdentity::verify($wrongAud),401,'wrong Google audience rejected');
        $wrongIss=$signGoogle(['iss'=>'https://evil.example','aud'=>'test-google-client-id.apps.googleusercontent.com','sub'=>'g-sub-1','email'=>'a@gmail.com','email_verified'=>true,'iat'=>time(),'exp'=>time()+600]);
        $rejectsStatus(fn()=>\App\Modules\Administration\Features\Auth\GoogleIdentity::verify($wrongIss),401,'wrong Google issuer rejected');
        $expired=$signGoogle(['iss'=>'https://accounts.google.com','aud'=>'test-google-client-id.apps.googleusercontent.com','sub'=>'g-sub-1','email'=>'a@gmail.com','email_verified'=>true,'iat'=>time()-900,'exp'=>time()-120]);
        $rejectsStatus(fn()=>\App\Modules\Administration\Features\Auth\GoogleIdentity::verify($expired),401,'expired Google token rejected');
        $unverified=$signGoogle(['iss'=>'https://accounts.google.com','aud'=>'test-google-client-id.apps.googleusercontent.com','sub'=>'g-sub-1','email'=>'a@gmail.com','email_verified'=>false,'iat'=>time(),'exp'=>time()+600]);
        $rejectsStatus(fn()=>\App\Modules\Administration\Features\Auth\GoogleIdentity::verify($unverified),403,'unverified Google email rejected');
        $hs256Fake=\Firebase\JWT\JWT::encode(['iss'=>'https://accounts.google.com','aud'=>'test-google-client-id.apps.googleusercontent.com','sub'=>'g-sub-1','email'=>'a@gmail.com','email_verified'=>true,'iat'=>time(),'exp'=>time()+600],'secret-key-for-hs256-attack-123456','HS256');
        $rejectsStatus(fn()=>\App\Modules\Administration\Features\Auth\GoogleIdentity::verify($hs256Fake),401,'HS256 algorithm confusion rejected');
    } finally {
        $loaderProp->setValue(null,null);
        putenv($prevGoogleClient===false?'GOOGLE_CLIENT_ID':'GOOGLE_CLIENT_ID='.$prevGoogleClient);
    }
    [$server]=startServer();
    try {
        $modules=json_decode(file_get_contents(ROOTPATH.'../shared/modules.json'),true);
        foreach($modules as $module=>$features) foreach($features as $feature) {
            $data=requestOk("/api/$module/$feature/status");
            check($data['module']===$module && $data['feature']===$feature,'feature route');
        }
        $googleCfg=requestOk('/api/auth/google/config');
        check(is_bool($googleCfg['enabled']) && array_key_exists('clientId',$googleCfg),'google config endpoint');
        check(http('/api/not-found')[0]===404,'API 404');
        check(http('/api/auth/me')[0]===401,'missing bearer');
        check(http('/api/auth/me','GET',null,'invalid.jwt.token')[0]===401,'invalid bearer');
        check(http('/api/auth/login','POST',null,null,'{broken')[0]===400,'malformed JSON');
        [$status,,$html]=http('/');
        check($status===200 && str_contains($html,'EduCenter'),'public MVC page');
        [$status,,$html]=http('/login');
        check($status===200 && str_contains($html,'id="loginForm"') && str_contains($html,'id="googleBtnContainer"') && str_contains($html,'id="rememberMe"') && str_contains($html,'id="regEmail"'),'shared login page includes Google, rememberMe, and regEmail');
        // P2.3 Static asset ETag & 304 Not Modified without no-store
        [$assetStatus,,,$assetHeaders]=http('/frontend/src/config/app.config.js');
        $etagHeader=''; $cacheHeader='';
        foreach($assetHeaders as $h) {
            if(stripos($h,'etag:')===0) $etagHeader=trim(substr($h,5));
            if(stripos($h,'cache-control:')===0) $cacheHeader=strtolower(trim(substr($h,14)));
        }
        check($assetStatus===200 && $etagHeader!=='' && !str_contains($cacheHeader,'no-store'),'static JS asset returns ETag and cacheable Cache-Control');
        [$notModStatus]=http('/frontend/src/config/app.config.js','GET',null,null,null,['If-None-Match: '.$etagHeader]);
        check($notModStatus===304,'static JS asset returns 304 on matching If-None-Match');
    } finally { proc_terminate($server); proc_close($server); }
    // P1.3 RateLimiter sliding-window & cleanup unit check
    $rlKey='core_test_'.bin2hex(random_bytes(4));
    try {
        \App\Shared\RateLimiter::clear($rlKey);
        \App\Shared\RateLimiter::record($rlKey, 60);
        \App\Shared\RateLimiter::hit($rlKey, 2, 60, 'Quá giới hạn');
        check(true,'rate limiter allows requests up to threshold');
        $rejectsStatus(fn()=>\App\Shared\RateLimiter::assertAllowed($rlKey, 2, 60, 'Quá giới hạn'),429,'rate limiter blocks once threshold reached');
        $rejectsStatus(fn()=>\App\Shared\RateLimiter::hit($rlKey, 2, 60, 'Quá giới hạn'),429,'rate limiter hit throws 429 on overflow');
        \App\Shared\RateLimiter::clear($rlKey);
        \App\Shared\RateLimiter::assertAllowed($rlKey, 1, 60, 'Quá giới hạn');
        check(true,'rate limiter clear resets bucket');
    } finally { \App\Shared\RateLimiter::clear($rlKey); }
    // P1.2 AuthRepository::isTokenRevoked unit check
    $revHash=hash('sha256','revoked-sample');
    $expHash=hash('sha256','expired-sample');
    $acctSample=['revoked_tokens_json'=>json_encode([$revHash=>time()+300,$expHash=>time()-10])];
    check(\App\Modules\Administration\Features\Auth\AuthRepository::isTokenRevoked($acctSample,$revHash)===true,'active revoked token hash rejected');
    check(\App\Modules\Administration\Features\Auth\AuthRepository::isTokenRevoked($acctSample,$expHash)===false,'expired revoked token entry ignored');
    check(\App\Modules\Administration\Features\Auth\AuthRepository::isTokenRevoked($acctSample,hash('sha256','other'))===false,'unrevoked token allowed');
    // P1.4 Strict origin normalization & trusted proxy IP checks
    $normOrigin=new ReflectionMethod(\App\Shared\Access::class,'normalizeOrigin');
    $normOrigin->setAccessible(true);
    check($normOrigin->invoke(null,'http://example.com:80')==='http://example.com','normalizeOrigin strips default http port');
    check($normOrigin->invoke(null,'https://example.com:443')==='https://example.com','normalizeOrigin strips default https port');
    check($normOrigin->invoke(null,'http://example.com')!==$normOrigin->invoke(null,'https://example.com'),'normalizeOrigin distinguishes scheme');
    check($normOrigin->invoke(null,'http://example.com:8080')!==$normOrigin->invoke(null,'http://example.com'),'normalizeOrigin distinguishes non-default port');
    $trustedProxy=new ReflectionMethod(\App\Shared\Access::class,'isTrustedProxyIp');
    $trustedProxy->setAccessible(true);
    check($trustedProxy->invoke(null,'127.0.0.1')===true && $trustedProxy->invoke(null,'172.18.0.1')===true,'loopback and RFC1918 proxies trusted');
    check($trustedProxy->invoke(null,'100.64.0.5')===true && $trustedProxy->invoke(null,'100.128.0.1')===false,'RFC6598 100.64.0.0/10 trusted for Railway edge proxy while outside range rejected');
    check($trustedProxy->invoke(null,'8.8.8.8')===false,'public IP not trusted for X-Forwarded-Proto');
    // Cloudflare Tunnel real client IP resolution (trusted vs untrusted proxy)
    $cfReq = new \CodeIgniter\HTTP\IncomingRequest(new \Config\App(), new \CodeIgniter\HTTP\URI('http://localhost/api/health'), null, new \CodeIgniter\HTTP\UserAgent());
    $cfReq->setGlobal('server', ['REMOTE_ADDR' => '172.18.0.5']);
    $cfReq->setHeader('CF-Connecting-IP', '203.0.113.45');
    check(\App\Shared\Access::clientIp($cfReq) === '203.0.113.45', 'clientIp reads CF-Connecting-IP from trusted Docker proxy');
    $xffReq = new \CodeIgniter\HTTP\IncomingRequest(new \Config\App(), new \CodeIgniter\HTTP\URI('http://localhost/api/health'), null, new \CodeIgniter\HTTP\UserAgent());
    $xffReq->setGlobal('server', ['REMOTE_ADDR' => '172.18.0.5']);
    $xffReq->setHeader('X-Forwarded-For', '198.51.100.12, 172.18.0.5');
    check(\App\Shared\Access::clientIp($xffReq) === '198.51.100.12', 'clientIp reads first X-Forwarded-For IP from trusted proxy');
    $spoofReq = new \CodeIgniter\HTTP\IncomingRequest(new \Config\App(), new \CodeIgniter\HTTP\URI('http://localhost/api/health'), null, new \CodeIgniter\HTTP\UserAgent());
    $spoofReq->setGlobal('server', ['REMOTE_ADDR' => '198.51.100.99']);
    $spoofReq->setHeader('CF-Connecting-IP', '10.0.0.1');
    check(\App\Shared\Access::clientIp($spoofReq) === '198.51.100.99', 'clientIp ignores forged CF-Connecting-IP from untrusted public IP');
    // AI Session Comment Advisor unit tests (Gemini Interactions API v1 + smart fallback, no network/DB)
    $advisor = \App\Modules\Academic\Features\Attendance\SessionCommentAdvisor::class;
    rejects(fn()=>$advisor::validateInput(['hocVienId'=>1,'extraField'=>'x']),'ai advisor rejects unknown field');
    rejects(fn()=>$advisor::validateInput(['hocVienId'=>1,'diemBaiTapGiay'=>10.5]),'ai advisor rejects score > 10');
    rejects(fn()=>$advisor::validateInput(['hocVienId'=>1,'mucTiepThu'=>6]),'ai advisor rejects level > 5');
    rejects(fn()=>$advisor::validateInput(['hocVienId'=>1,'tone'=>'casual']),'ai advisor rejects unsupported tone');
    $validAiIn = $advisor::validateInput(['hocVienId'=>7,'diemBaiTapGiay'=>8.5,'mucTiepThu'=>4,'thaiDo'=>'tot','coBaiTapTruoc'=>true]);
    check($validAiIn['hocVienId']===7 && $validAiIn['tone']==='chuan' && $validAiIn['coBaiTapTruoc']===true,'ai advisor validates input and defaults tone');
    $baseCtx = [
        'hocVienId'=>7,'hoTen'=>'[SQLDEMO] Nguyễn Minh An','tenGoi'=>'Minh An',
        'monHoc'=>'Toán','capLop'=>'Lớp 9','tenLop'=>'Toán 9A','ngay'=>'2026-12-20',
        'chuDe'=>'Hệ phương trình bậc nhất','noiDung'=>'Giải bài tập thực tế',
        'trangThaiDiemDanh'=>'co_mat','absent'=>false,'diemBaiTapGiay'=>8.5,
        'mucTiepThu'=>4,'thaiDo'=>'tot','tone'=>'khich_le','coBaiTapTruoc'=>true,
        'history'=>[['ngay'=>'2026-12-18','trang_thai_diem_danh'=>'co_mat','diem_bai_tap_giay'=>7.0,'muc_tiep_thu'=>3]],
        'historyMeta'=>['prevScore'=>7.0,'scoreDelta'=>1.5,'recentAbsences'=>0],
    ];
    $reqPayload = $advisor::buildGeminiRequestPayload($baseCtx, $advisor::DEFAULT_MODEL);
    check($reqPayload['model']==='gemini-4-hydrogen' && $reqPayload['store']===false && ($reqPayload['response_format']['mime_type']??'')==='application/json','gemini interactions v1 payload uses gemini-4-hydrogen and JSON schema');
    $parsedV1 = $advisor::extractGeminiJson(json_encode([
        'steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>json_encode([
            'nhanXetBuoiHoc'=>'Minh An học tập rất tập trung trong buổi học.',
            'huongCaiThien'=>'Tiếp tục ôn luyện các bài toán thực tế.',
            'nhanXetBaiTap'=>'Bài tập đạt 8.5/10, tiến bộ rõ rệt.',
        ], JSON_UNESCAPED_UNICODE)]]]],
    ]));
    check($parsedV1 !== null && str_contains($parsedV1['nhanXetBuoiHoc'],'Minh An'),'extractGeminiJson parses Interactions v1 steps payload');
    $parsedFence = $advisor::extractGeminiJson(json_encode([
        'outputs'=>[['type'=>'text','text'=>"```json\n{\"nhanXetBuoiHoc\":\"Tốt\",\"huongCaiThien\":\"Ôn thêm\",\"nhanXetBaiTap\":null}\n```"]],
    ]));
    check($parsedFence !== null && $parsedFence['nhanXetBuoiHoc']==='Tốt' && $parsedFence['nhanXetBaiTap']===null,'extractGeminiJson strips markdown json fence');
    check($advisor::extractGeminiJson('{broken')===null,'extractGeminiJson handles invalid json safely');
    $prevGemKey = getenv('GEMINI_API_KEY');
    $prevGoogKey = getenv('GOOGLE_API_KEY');
    $prevGemModel = getenv('GEMINI_MODEL');
    try {
        putenv('GEMINI_API_KEY=');
        putenv('GOOGLE_API_KEY=');
        putenv('GEMINI_MODEL=gemini-2.5-flash');
        $fbRes = $advisor::generateFromContext($baseCtx);
        check($fbRes['source']==='smart_template' && $fbRes['fallbackReason']==='no_api_key' && str_contains($fbRes['nhanXetBuoiHoc'],'Minh An') && $fbRes['nhanXetBaiTap']!==null && mb_strlen($fbRes['nhanXetBaiTap'])<=255 && $fbRes['contextUsed']['chenhLechDiem']===1.5,'ai advisor smart fallback works cleanly without API key');
        $absentRes = $advisor::generateFromContext(array_merge($baseCtx,['trangThaiDiemDanh'=>'vang_khong_phep','absent'=>true,'diemBaiTapGiay'=>null,'mucTiepThu'=>null,'thaiDo'=>null,'tone'=>'chi_tiet']));
        check($absentRes['nhanXetBaiTap']===null && str_contains(mb_strtolower($absentRes['nhanXetBuoiHoc']),'vắng'),'ai advisor handles absent student with null homework comment');
        $hintBuckets = $advisor::parseTeacherHint('nắm chắc lý thuyết nhưng hay nhầm dấu trừ, cần luyện thêm phương trình');
        check(count($hintBuckets['strengths'])===1 && count($hintBuckets['weaknesses'])===1 && count($hintBuckets['actions'])===1,'parseTeacherHint classifies strengths, weaknesses, and actions cleanly');
        $hintedRes = $advisor::generateFromContext(array_merge($baseCtx,['ghiChuGiaoVien'=>'nắm chắc lý thuyết, hay nhầm dấu trừ, cần luyện thêm phương trình']));
        check($hintedRes['contextUsed']['coGhiChuGiaoVien']===true && str_contains($hintedRes['nhanXetBuoiHoc'],'nắm chắc lý thuyết') && str_contains($hintedRes['nhanXetBuoiHoc'],'hay nhầm dấu trừ') && str_contains($hintedRes['huongCaiThien'],'luyện thêm phương trình'),'ai advisor expands teacher quick hint into detailed session feedback and improvement plan');
        $severeHintRes = $advisor::generateFromContext(array_merge($baseCtx,['diemBaiTapGiay'=>9.0,'mucTiepThu'=>5,'thaiDo'=>'tot','tone'=>'chi_tiet','ghiChuGiaoVien'=>'hoc ngu']));
        check($severeHintRes['contextUsed']['coGhiChuGiaoVien']===true
            && !str_contains(mb_strtolower($severeHintRes['nhanXetBuoiHoc']),'hoc ngu')
            && !str_contains($severeHintRes['nhanXetBuoiHoc'],'xuất sắc')
            && !str_contains($severeHintRes['huongCaiThien'],'nâng cao')
            && str_contains($severeHintRes['nhanXetBuoiHoc'],'khó khăn')
            && str_contains($severeHintRes['huongCaiThien'],'nền tảng')
            && str_contains((string)$severeHintRes['nhanXetBaiTap'],'nền'),'ai advisor overrides generic praise and politely rewrites unaccented blunt negative teacher note');
        $unaccentedMulti = $advisor::generateFromContext(array_merge($baseCtx,['ghiChuGiaoVien'=>'lam tot dai so nhung hay quen dau tru, can luyen them hinh hoc']));
        check(str_contains($unaccentedMulti['nhanXetBuoiHoc'],'làm tốt đại số')
            && str_contains($unaccentedMulti['nhanXetBuoiHoc'],'hay quên dấu trừ')
            && str_contains($unaccentedMulti['huongCaiThien'],'luyện thêm hình học'),'ai advisor classifies and restores unaccented multi-clause Vietnamese hints');
        $homographPositive = $advisor::parseTeacherHint('chăm chỉ, trả lời tốt, ghi chép cẩn thận');
        check(count($homographPositive['strengths'])===3 && empty($homographPositive['weaknesses']) && empty($homographPositive['actions']),'parseTeacherHint protects Vietnamese homographs chăm chỉ / trả lời / cẩn thận');
        $sleepyRes = $advisor::generateFromContext(array_merge($baseCtx,['ghiChuGiaoVien'=>'ngủ gật']));
        check(str_contains($sleepyRes['nhanXetBuoiHoc'],'buồn ngủ') && !str_contains($sleepyRes['nhanXetBuoiHoc'],'hổng một số kiến thức'),'parseTeacherHint distinguishes ngủ gật from blunt slang');
        $worksheetFiles = ['toan9-btvn-00.pdf','toan9-btvn-01.pdf','toan9-btvn-02.pdf','toan9-btvn-03.pdf','toan9-btvn-04.pdf','anh9-unit3.pdf','anh9-unit4.pdf','anh9-unit5.pdf'];
        $wsOk = true;
        foreach ($worksheetFiles as $wf) {
            $wp = ROOTPATH.'../frontend/src/shared/worksheets/'.$wf;
            if (!is_file($wp) || !str_starts_with((string)file_get_contents($wp, false, null, 0, 5), '%PDF-')) { $wsOk = false; break; }
        }
        check($wsOk, 'all 8 black-and-white worksheet PDF files exist with valid PDF magic header');
        $hintedPayload = $advisor::buildGeminiRequestPayload(array_merge($baseCtx,['ghiChuGiaoVien'=>'hay nhầm dấu trừ']), $advisor::DEFAULT_MODEL);
        check(str_contains($hintedPayload['input'],'hay nhầm dấu trừ'),'gemini request payload embeds teacher quick hint');
        putenv('GEMINI_API_KEY=test-gemini-key');
        $capturedModel = null;
        $okClient = static function(string $url, array $payload, string $key) use (&$capturedModel): array {
            $capturedModel = $payload['model'];
            return ['status'=>200,'body'=>json_encode(['steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>json_encode([
                'nhanXetBuoiHoc'=>'Minh An tiến bộ vượt bậc ở chủ đề Hệ phương trình.',
                'huongCaiThien'=>'Ôn thêm dạng bài lập hệ từ đề toán thực tế.',
                'nhanXetBaiTap'=>'Điểm 8.5/10, tăng 1.5 điểm so với buổi trước.',
            ], JSON_UNESCAPED_UNICODE)]]]]])];
        };
        $gemRes = $advisor::generateFromContext($baseCtx, $okClient);
        check($gemRes['source']==='gemini' && $gemRes['model']==='gemini-4-hydrogen' && $capturedModel==='gemini-4-hydrogen' && $gemRes['fallbackReason']===null,'ai advisor upgrades legacy 2.5 model and uses live gemini response when available');
        $failClient = static fn(string $u, array $p, string $k): array => ['status'=>503,'body'=>'unavailable'];
        $degraded = $advisor::generateFromContext($baseCtx, $failClient);
        check($degraded['source']==='smart_template' && $degraded['fallbackReason']==='api_unavailable' && $degraded['nhanXetBuoiHoc']!=='','ai advisor degrades cleanly to smart fallback on Gemini HTTP error');
    } finally {
        putenv($prevGemKey===false?'GEMINI_API_KEY':'GEMINI_API_KEY='.$prevGemKey);
        putenv($prevGoogKey===false?'GOOGLE_API_KEY':'GOOGLE_API_KEY='.$prevGoogKey);
        putenv($prevGemModel===false?'GEMINI_MODEL':'GEMINI_MODEL='.$prevGemModel);
    }
    echo "PASS: $assertions PHP core assertions (no database writes).\n";
} catch(\Throwable $error) { fwrite(STDERR,$error->getMessage()."\n"); exit(1); }
