<?php
namespace App\Modules\Administration\Features\Staff;

use App\Modules\Administration\Features\Permissions\PermissionsFilter;
use App\Modules\People\Features\Teachers\{TeachersService,TeachersValidator,TeachersRepository};

final class StaffService
{
    public static function all(): array
    {
        PermissionsFilter::administer();
        return StaffRepository::all();
    }
    public static function create(array $body): array
    {
        $actor=PermissionsFilter::administer();
        $id=StaffRepository::create(StaffValidator::create($body),$actor);
        return self::profile($id);
    }
    public static function profile(int $id): array
    {
        PermissionsFilter::administer();
        $person=StaffRepository::find($id);
        return ['user'=>array_intersect_key($person,array_flip(['user_id','hoten','email','sdt'])) + ['avatar_url'=>StaffRepository::avatarUrl($id)],
            'professional'=>$person['nhan_su_id']?TeachersService::detail((int)$person['nhan_su_id']):null];
    }
    public static function updateProfile(int $id,array $body): array
    {
        $actor=PermissionsFilter::administer();
        $person=StaffRepository::find($id);
        if(!$person['nhan_su_id']) throw new \App\Shared\ApiException(400,'Nhân sự này không có hồ sơ người dạy.');
        $allowed=['hoTen','email','sdt','gioiThieu','nganHang','soTaiKhoan','chuTaiKhoan','monDays','khuVucIds','lichRanhs'];
        if(array_diff(array_keys($body),$allowed)) \App\Shared\Input::fail('fields');
        TeachersRepository::update((int)$person['nhan_su_id'],$id,TeachersValidator::validate($body,false),(int)$actor['userId']);
        return self::profile($id);
    }
    public static function setPublicVisibility(int $id, array $body): array
    {
        $actor = PermissionsFilter::administer();
        if (array_diff(array_keys($body), ['hienThiCongKhai']) || !array_key_exists('hienThiCongKhai', $body)) {
            \App\Shared\Input::fail('fields');
        }
        $data = \App\Shared\Input::validate($body, ['hienThiCongKhai' => ['bool', true]]);
        return StaffRepository::setPublicVisibility($id, (bool)$data['hienThiCongKhai'], $actor);
    }

    public static function uploadAvatar(int $id, ?\CodeIgniter\HTTP\Files\UploadedFile $file): array
    {
        $actor = PermissionsFilter::administer();
        $person = StaffRepository::find($id);
        if (!$person['nhan_su_id']) {
            throw new \App\Shared\ApiException(400, 'Chỉ hồ sơ giáo viên, gia sư hoặc trợ giảng mới hỗ trợ ảnh đại diện.');
        }
        if (!$file || !$file->isValid() || $file->hasMoved()) {
            throw new \App\Shared\ApiException(400, 'Vui lòng chọn tệp ảnh hợp lệ (PNG, JPG, WEBP dưới 2 MB).');
        }
        $tmp = $file->getTempName();
        $size = (int)@filesize($tmp);
        $info = @getimagesize($tmp);
        $allowedTypes = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF];
        if (defined('IMAGETYPE_WEBP')) {
            $allowedTypes[] = IMAGETYPE_WEBP;
        }
        if (!$info || !in_array($info[2], $allowedTypes, true) || $size <= 0 || $size > 2097152
            || $info[0] > 4096 || $info[1] > 4096 || ($info[0] * $info[1]) > 16000000) {
            throw new \App\Shared\ApiException(400, 'Chọn ảnh PNG/JPG/WEBP dưới 2 MB, kích thước tối đa 4096×4096 px.');
        }
        $raw = @file_get_contents($tmp);
        $source = $raw !== false ? @imagecreatefromstring($raw) : false;
        if (!$source) {
            throw new \App\Shared\ApiException(400, 'Tệp ảnh bị lỗi hoặc không đọc được. Vui lòng chọn ảnh khác.');
        }
        $sw = imagesx($source);
        $sh = imagesy($source);
        $side = min($sw, $sh);
        $sx = (int)floor(($sw - $side) / 2);
        $sy = (int)floor(($sh - $side) / 2);
        $dstSize = min(256, max(64, $side));
        $canvas = imagecreatetruecolor($dstSize, $dstSize);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, $sx, $sy, $dstSize, $dstSize, $side, $side);
        ob_start();
        imagejpeg($canvas, null, 86);
        $bytes = (string)ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);
        if ($bytes === '') {
            throw new \App\Shared\ApiException(500, 'Không xử lý được ảnh đại diện. Vui lòng thử lại.');
        }
        $hash = hash('sha256', $bytes);
        $path = StaffRepository::avatarFilePath($hash);
        if ($path === null) {
            throw new \App\Shared\ApiException(500, 'Đường dẫn ảnh không hợp lệ.');
        }
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        if (!is_file($path) && file_put_contents($path, $bytes, LOCK_EX) === false) {
            throw new \App\Shared\ApiException(503, 'Không lưu được ảnh đại diện trên máy chủ.');
        }
        return StaffRepository::saveAvatar($id, $hash, $actor);
    }

    public static function deleteAvatar(int $id): array
    {
        $actor = PermissionsFilter::administer();
        return StaffRepository::deleteAvatar($id, $actor);
    }
}
