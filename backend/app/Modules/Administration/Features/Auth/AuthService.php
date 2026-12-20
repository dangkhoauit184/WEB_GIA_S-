<?php
namespace App\Modules\Administration\Features\Auth;

use App\Shared\{Access, ApiException, Input, RateLimiter, Store};
use Firebase\JWT\JWT;

final class AuthService
{
    private const MAX_REMEMBER_SECONDS = 604800; // 7 days hard cap

    private static function parseDuration(string $raw, string $envName): int
    {
        if (!preg_match('/^(\d+)([smhd])$/D', trim($raw), $match)) {
            throw new ApiException(503, $envName . ' không hợp lệ.', 'SERVER_NOT_CONFIGURED');
        }
        $seconds = (int)$match[1] * ['s'=>1,'m'=>60,'h'=>3600,'d'=>86400][$match[2]];
        if ($seconds <= 0) {
            throw new ApiException(503, $envName . ' phải lớn hơn 0.', 'SERVER_NOT_CONFIGURED');
        }
        return $seconds;
    }

    private static function issueSession(array $account, bool $rememberMe, string $method, array $auditExtra = []): array
    {
        if ($account['status'] !== 'active') {
            throw new ApiException(403, 'Tài khoản đang bị khóa hoặc chưa kích hoạt. Vui lòng liên hệ trung tâm.', 'ACCOUNT_INACTIVE');
        }
        $user = AuthModel::map($account, AuthRepository::permissions((int)$account['group_id']));
        $shortSeconds = self::parseDuration(getenv('JWT_EXPIRES_IN') ?: '8h', 'JWT_EXPIRES_IN');
        if ($rememberMe) {
            $rememberRaw = getenv('JWT_REMEMBER_EXPIRES_IN') ?: '7d';
            $seconds = min(self::parseDuration($rememberRaw, 'JWT_REMEMBER_EXPIRES_IN'), self::MAX_REMEMBER_SECONDS);
            $seconds = max($seconds, $shortSeconds);
        } else {
            $seconds = $shortSeconds;
        }
        $now = time();
        $claims = array_intersect_key($user, array_flip(['accountId','userId','groupId','groupName','role','username','nhanVienId','nhanSuId','phanLoai']));
        $claims += [
            'iss' => 'educenter-php',
            'iat' => $now,
            'exp' => $now + $seconds,
            'jti' => bin2hex(random_bytes(16)),
            'pwd' => Access::fingerprint($account),
            'rem' => $rememberMe,
        ];
        $token = JWT::encode($claims, Access::secret(), 'HS256');
        Store::audit((int)$user['userId'], 'dang_nhap', (int)$user['accountId'], array_merge([
            'username' => $user['username'],
            'role' => $user['role'],
            'method' => $method,
            'rememberMe' => $rememberMe,
            'expiresIn' => $seconds,
        ], $auditExtra));
        return [
            'token' => $token,
            'user' => $user,
            'rememberMe' => $rememberMe,
            'expiresIn' => $seconds,
        ];
    }

    public static function login(array $input): array
    {
        $ip = RateLimiter::clientIp();
        $identKey = strtolower(trim((string)($input['username'] ?? '')));
        $ipBucket = 'auth:login:ip:' . $ip;
        $acctBucket = 'auth:login:acct:' . $ip . ':' . $identKey;
        RateLimiter::assertAllowed($ipBucket, 50, 300, 'Quá nhiều lần đăng nhập thất bại từ địa chỉ này. Vui lòng thử lại sau 5 phút.');
        RateLimiter::assertAllowed($acctBucket, 10, 300, 'Tài khoản tạm thời bị giới hạn do đăng nhập sai nhiều lần. Vui lòng thử lại sau 5 phút.');

        $account = AuthRepository::username($input['username']);
        if (!$account || !password_verify($input['password'], $account['password_hash'])) {
            RateLimiter::record($ipBucket, 300);
            RateLimiter::record($acctBucket, 300);
            throw new ApiException(401, 'Tên đăng nhập hoặc mật khẩu không chính xác.', 'INVALID_CREDENTIALS');
        }
        RateLimiter::clear($acctBucket);
        return self::issueSession($account, (bool)($input['rememberMe'] ?? false), 'password');
    }

    public static function googleConfig(): array
    {
        return GoogleIdentity::config();
    }

    public static function googleLogin(array $input): array
    {
        $verified = GoogleIdentity::verify($input['credential']);
        $account = AuthRepository::email($verified['email']);
        if (!$account) {
            throw new ApiException(
                403,
                'Email Google (' . $verified['email'] . ') chưa được liên kết với tài khoản nào trong hệ thống. Nếu bạn là Phụ huynh mới, vui lòng bấm "Tạo tài khoản Phụ huynh mới" với email này trước; nhân sự nội bộ vui lòng liên hệ quản trị viên trung tâm.',
                'GOOGLE_ACCOUNT_NOT_LINKED'
            );
        }
        return self::issueSession($account, (bool)($input['rememberMe'] ?? false), 'google', [
            'googleSub' => $verified['sub'],
            'email' => $verified['email'],
        ]);
    }

    public static function changePassword(array $input): array
    {
        $user = AuthFilter::user();
        Store::transaction(function () use ($input, $user) {
            $account = Store::one('SELECT account_id,password_hash FROM account WHERE account_id=? AND is_deleted=0 FOR UPDATE', [$user['accountId']]);
            if (!$account || !password_verify($input['currentPassword'], $account['password_hash'])) {
                throw new ApiException(400, 'Mật khẩu hiện tại không chính xác.', 'INVALID_CURRENT_PASSWORD');
            }
            if (password_verify($input['newPassword'], $account['password_hash'])) {
                throw new ApiException(400, 'Mật khẩu mới không được trùng với mật khẩu hiện tại.', 'SAME_PASSWORD');
            }
            Store::execute('UPDATE account SET password_hash=?, session_version=session_version+1 WHERE account_id=?', [password_hash($input['newPassword'], PASSWORD_BCRYPT), $account['account_id']]);
            Store::audit((int)$user['userId'], 'sua', (int)$user['accountId'], ['action'=>'doi_mat_khau']);
        });
        return ['updated'=>true, 'requiresLogin'=>true];
    }

    public static function profile(): array
    {
        $actor = AuthFilter::user();
        $profile = Store::one('SELECT hoten AS hoTen,email,sdt,ngaysinh AS ngaySinh,diachi AS diaChi,nghe_nghiep AS ngheNghiep FROM users WHERE user_id=? AND is_deleted=0', [$actor['userId']]);
        if (!$profile) throw new ApiException(404, 'Không tìm thấy hồ sơ cá nhân.');
        $profile += ['username'=>$actor['username'], 'role'=>$actor['role']];
        if ($actor['role'] === 'GIAO_VU') {
            $profile['staff'] = Store::one('SELECT nv.ma_nv AS maNv,nv.chuc_vu AS chucVu,nv.ngay_vao_lam AS ngayVaoLam,nv.trang_thai AS trangThai,cs.ten_co_so AS tenCoSo FROM nhan_vien nv LEFT JOIN co_so cs ON cs.id=nv.co_so_id WHERE nv.user_id=?', [$actor['userId']]);
        } elseif (in_array($actor['role'], ['GIAO_VIEN','GIA_SU','TRO_GIANG'], true)) {
            // Select public professional fields explicitly. Rates and banking data stay out of this endpoint.
            $professional = Store::one('SELECT id,ma_ns AS maNs,gioi_tinh AS gioiTinh,don_vi_cong_tac AS donViCongTac,gioi_thieu AS gioiThieu,kinh_nghiem_nam AS kinhNghiemNam,hinh_thuc_day AS hinhThucDay,trang_thai AS trangThai FROM nhan_su_chuyen_mon WHERE user_id=? AND deleted_at IS NULL', [$actor['userId']]);
            if ($professional) {
                $extras = \App\Modules\People\Features\Teachers\TeachersRepository::extras((int)$professional['id']);
                $professional['monDays'] = array_map(static fn($row)=>array_intersect_key($row, array_flip(['tenMon','capLopTu','capLopDen'])), $extras['monDays']);
                $professional['khuVucs'] = $extras['khuVucs'];
                $professional['lichRanhs'] = $extras['lichRanhs'];
            }
            $profile['professional'] = $professional;
        } elseif ($actor['role'] === 'PHU_HUYNH') {
            $profile['children'] = Store::rows('SELECT ma_hv AS maHv,ho_ten AS hoTen FROM hoc_vien WHERE phu_huynh_user_id=? AND deleted_at IS NULL ORDER BY ho_ten,id', [$actor['userId']]);
        }
        return $profile;
    }

    public static function updateProfile(array $body): array
    {
        $actor = AuthFilter::user();
        $data = AuthValidator::profile($body, $actor['role']);
        if (in_array($actor['role'], ['GIAO_VIEN','GIA_SU','TRO_GIANG'], true)) {
            \App\Modules\People\Features\Teachers\TeachersService::updateProfile($data);
        } else {
            Store::transaction(function () use ($actor, $data) {
                $before = Store::one('SELECT hoten,email,sdt,ngaysinh,diachi,nghe_nghiep FROM users WHERE user_id=? AND is_deleted=0 FOR UPDATE', [$actor['userId']]);
                if (!$before) throw new ApiException(404, 'Không tìm thấy hồ sơ cá nhân.');
                $columns = ['hoTen'=>'hoten','email'=>'email','sdt'=>'sdt','ngaySinh'=>'ngaysinh','diaChi'=>'diachi','ngheNghiep'=>'nghe_nghiep'];
                $after = $before;
                foreach ($data as $key=>$value) $after[$columns[$key]] = $value;
                Store::update('users', 'user_id', $actor['userId'], $data, $columns);
                Store::recordAudit($actor['userId'], 'sua', 'users', $actor['userId'], $before, $after);
            });
        }
        return self::profile();
    }

    public static function logout(): array
    {
        $user = AuthFilter::user();
        $tokenHash = hash('sha256', Access::$token);
        AuthRepository::revokeToken((int)$user['accountId'], $tokenHash, (int)Access::$claims->exp);
        Store::audit((int)$user['userId'], 'khac', (int)$user['accountId'], [
            'action'=>'dang_xuat', 'tokenHash'=>$tokenHash, 'expiresAt'=>Access::$claims->exp,
        ]);
        return ['loggedOut'=>true];
    }

    public static function register(array $data): array
    {
        RateLimiter::hit('auth:register:' . RateLimiter::clientIp(), 15, 600, 'Quá nhiều yêu cầu đăng ký từ địa chỉ này. Vui lòng thử lại sau ít phút.');
        return Store::transaction(function () use ($data) {
            if (Store::one('SELECT account_id FROM account WHERE username=? FOR UPDATE', [$data['username']])) {
                throw new ApiException(409, 'Tên đăng nhập này đã được sử dụng. Vui lòng chọn tên khác.', 'USERNAME_EXISTS');
            }
            if (Store::one('SELECT user_id FROM users WHERE sdt=? FOR UPDATE', [$data['sdt']])) {
                throw new ApiException(409, 'Số điện thoại này đã được đăng ký trong hệ thống.', 'PHONE_EXISTS');
            }
            if (Store::one('SELECT user_id FROM users WHERE email=? FOR UPDATE', [$data['email']])) {
                throw new ApiException(409, 'Địa chỉ Email này đã được đăng ký trong hệ thống.', 'EMAIL_EXISTS');
            }
            $group = Store::one("SELECT group_id FROM role_group WHERE group_name='PhuHuynh' AND is_deleted=0");
            if (!$group) {
                throw new ApiException(400, 'Nhóm quyền Phụ huynh chưa được khởi tạo trong CSDL.');
            }
            $userId = Store::insert('users', [
                'hoten' => $data['hoTen'],
                'sdt' => $data['sdt'],
                'email' => $data['email'],
                'nghe_nghiep' => 'Phụ huynh',
            ]);
            $accountId = Store::insert('account', [
                'user_id' => $userId,
                'group_id' => $group['group_id'],
                'username' => $data['username'],
                'password_hash' => password_hash($data['password'], PASSWORD_BCRYPT),
                'status' => 'active',
            ]);
            Store::recordAudit($userId, 'them', 'users', $userId, null, [
                'action' => 'parent_profile_created',
                'hoTen' => $data['hoTen'],
                'source' => 'self_register',
            ]);
            return [
                'registered' => true,
                'userId' => $userId,
                'accountId' => $accountId,
                'username' => $data['username'],
                'hoTen' => $data['hoTen'],
                'email' => $data['email'],
            ];
        });
    }

    private static function lockRecoveryAccount(string $identifier): ?array
    {
        $account = AuthRepository::username($identifier);
        if (!$account) {
            return null;
        }
        Store::one('SELECT account_id FROM account WHERE account_id=? FOR UPDATE', [$account['account_id']]);
        $account = AuthRepository::account((int)$account['account_id']);
        if (!$account || $account['status'] !== 'active') {
            return null;
        }
        return $account;
    }

    public static function sendOtp(array $data): array
    {
        RateLimiter::hit('auth:otp:ip:' . RateLimiter::clientIp(), 20, 600, 'Quá nhiều yêu cầu gửi mã OTP từ địa chỉ này. Vui lòng thử lại sau ít phút.');
        $generic = [
            'sent' => true,
            'expiresInSeconds' => 600,
            'message' => 'Nếu tài khoản hợp lệ và đã đăng ký email, mã OTP đã được gửi đến hộp thư của bạn.',
        ];
        return Store::transaction(function () use ($data, $generic) {
            $account = self::lockRecoveryAccount($data['identifier']);
            if (!$account || !filter_var($account['email'], FILTER_VALIDATE_EMAIL)) {
                // Uniform response prevents unauthenticated username/email enumeration.
                return $generic;
            }
            if (str_ends_with(strtolower((string)$account['email']), '@phuhuynh.educenter.local')) {
                throw new ApiException(
                    400,
                    'Tài khoản này chưa đăng ký địa chỉ Email thật nên không thể nhận mã OTP. Vui lòng liên hệ quản trị viên trung tâm để cập nhật email hoặc hỗ trợ đặt lại mật khẩu.',
                    'ACCOUNT_NO_RECOVERY_EMAIL'
                );
            }
            $previous = AuthRepository::latestOtp((int)$account['account_id']);
            if ((int)($previous['sentAt'] ?? 0) > time() - 60) {
                throw new ApiException(429, 'Vui lòng chờ 60 giây trước khi gửi lại mã OTP.', 'OTP_RATE_LIMITED');
            }
            $otp = (string)random_int(100000, 999999);
            $record = [
                'action'=>'forgot_password_otp', 'version'=>2,
                'otpHash'=>hash_hmac('sha256', $otp, Access::secret()),
                'passwordVersion'=>Access::fingerprint($account),
                'sentAt'=>time(), 'expiresAt'=>time()+600, 'attempts'=>0, 'used'=>false,
            ];
            Store::audit((int)$account['user_id'], 'khac', (int)$account['account_id'], $record);
            $mail = service('email');
            $mail->clear(true);
            $config = config('Email');
            $mail->setFrom($config->fromEmail, $config->fromName);
            $mail->setTo($account['email']);
            $mail->setSubject('EduCenter - Mã xác nhận đặt lại mật khẩu');
            $mail->setMailType('text');
            $mail->setMessage("Mã OTP của bạn là {$otp}. Mã có hiệu lực 10 phút và chỉ dùng một lần. Nếu bạn không yêu cầu đặt lại mật khẩu, hãy bỏ qua email này.");
            if (!$mail->send()) {
                throw new ApiException(503, 'Chưa gửi được email OTP. Vui lòng thử lại sau hoặc liên hệ quản trị viên.', 'EMAIL_UNAVAILABLE');
            }
            return $generic;
        });
    }

    public static function resetPassword(array $data): array
    {
        RateLimiter::hit('auth:reset:ip:' . RateLimiter::clientIp(), 30, 600, 'Quá nhiều yêu cầu đặt lại mật khẩu từ địa chỉ này. Vui lòng thử lại sau ít phút.');
        $result = Store::transaction(function () use ($data) {
            $account = self::lockRecoveryAccount($data['identifier']);
            if (!$account) {
                throw new ApiException(400, 'Mã xác nhận OTP không chính xác hoặc đã hết hạn.', 'INVALID_OTP');
            }
            $record = AuthRepository::latestOtp((int)$account['account_id']);
            if (!$record || ($record['version'] ?? 0) !== 2 || !empty($record['used'])
                || !hash_equals((string)($record['passwordVersion'] ?? ''), Access::fingerprint($account))) {
                throw new ApiException(400, 'Vui lòng lấy mã OTP mới trước khi đặt lại mật khẩu.', 'OTP_NOT_FOUND');
            }
            if ((int)$record['expiresAt'] <= time()) {
                throw new ApiException(400, 'Mã OTP đã hết hạn. Vui lòng lấy mã mới.', 'OTP_EXPIRED');
            }
            if ((int)$record['attempts'] >= 5) {
                throw new ApiException(429, 'Mã OTP đã bị khóa do nhập sai nhiều lần. Vui lòng lấy mã mới.', 'OTP_ATTEMPTS_EXCEEDED');
            }
            unset($record['auditId']);
            if (!hash_equals($record['otpHash'], hash_hmac('sha256', trim($data['otp']), Access::secret()))) {
                $record['attempts']++;
                Store::audit((int)$account['user_id'], 'khac', (int)$account['account_id'], $record);
                // Commit the failed attempt before returning the validation error.
                return ['invalidOtp'=>true];
            }
            if (password_verify($data['newPassword'], $account['password_hash'])) {
                throw new ApiException(400, 'Mật khẩu mới không được trùng với mật khẩu hiện tại.', 'SAME_PASSWORD');
            }
            Store::execute('UPDATE account SET password_hash=?, session_version=session_version+1 WHERE account_id=?', [
                password_hash($data['newPassword'], PASSWORD_BCRYPT), $account['account_id'],
            ]);
            $record['used'] = true;
            Store::audit((int)$account['user_id'], 'khac', (int)$account['account_id'], $record);
            Store::audit((int)$account['user_id'], 'sua', (int)$account['account_id'], [
                'action'=>'account_status_changed', 'reason'=>'reset_password_by_otp',
            ]);
            return ['reset'=>true, 'username'=>$account['username'],
                'message'=>'Đặt lại mật khẩu thành công! Bạn có thể đăng nhập bằng mật khẩu mới.'];
        });
        if (!empty($result['invalidOtp'])) throw new ApiException(400, 'Mã xác nhận OTP không chính xác.', 'INVALID_OTP');
        return $result;
    }

    public static function bootstrap(array $input, bool $reset = false): array
    {
        $data = Input::validate($input, ['username'=>['string',true], 'password'=>['password',true],
            'hoTen'=>['string',true], 'email'=>['email',true], 'sdt'=>['string',false]]);
        return Store::transaction(function () use ($data, $reset) {
            $existing = Store::one('SELECT account_id, user_id FROM account WHERE username=? FOR UPDATE', [$data['username']]);
            if ($existing && !$reset) throw new ApiException(409, 'Tài khoản đã tồn tại. Chỉ dùng --reset nếu chủ động đổi mật khẩu.', 'ACCOUNT_EXISTS');
            $group = Store::one("SELECT group_id FROM role_group WHERE group_name='Admin' AND is_deleted=0");
            if (!$group) throw new ApiException(400, 'Cần chạy seed-reference trước.');
            $hash = password_hash($data['password'], PASSWORD_BCRYPT);
            if ($existing) {
                Store::execute("UPDATE account SET password_hash=?, group_id=?, status='active', is_deleted=0 WHERE account_id=?", [$hash,$group['group_id'],$existing['account_id']]);
                return ['created'=>false, 'username'=>$data['username']];
            }
            $userId = Store::insert('users', ['hoten'=>$data['hoTen'], 'email'=>$data['email'], 'sdt'=>$data['sdt'], 'nghe_nghiep'=>'Quản trị hệ thống']);
            Store::insert('account', ['user_id'=>$userId,'group_id'=>$group['group_id'],'username'=>$data['username'],'password_hash'=>$hash,'status'=>'active']);
            return ['created'=>true, 'username'=>$data['username']];
        });
    }
}
