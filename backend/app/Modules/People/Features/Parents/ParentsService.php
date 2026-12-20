<?php
namespace App\Modules\People\Features\Parents;

use App\Shared\{Access,ApiException};

final class ParentsService
{
    private static function reader(): array
    {
        $user=ParentsFilter::check();
        if (!Access::staff($user) && $user['role']!=='PHU_HUYNH') Access::forbidden();
        return $user;
    }
    public static function all(array $filters): array
    {
        return array_map(fn($row)=>ParentsModel::map($row),ParentsRepository::all($filters,self::reader()));
    }
    public static function detail(int $id): array
    {
        $row=ParentsRepository::all([],self::reader(),$id)[0]??null;
        if (!$row) throw new ApiException(404,'Không tìm thấy phụ huynh.','PARENT_NOT_FOUND');
        return ParentsModel::map($row,['hocViens'=>ParentsRepository::children($id,self::reader())]);
    }
    public static function create(array $data): array
    {
        $actor=ParentsFilter::check('add',true);
        if ($actor['role']!=='ADMIN' && (isset($data['username']) || isset($data['password']))) Access::forbidden();
        return self::detail(ParentsRepository::create(ParentsValidator::validate($data),(int)$actor['userId']));
    }
    public static function update(int $id,array $data): array
    {
        ParentsFilter::check('edit',true); self::detail($id);
        ParentsRepository::update($id,ParentsValidator::validate($data,false));
        return self::detail($id);
    }

    public static function publicLanding(): array
    {
        return ParentsRepository::publicLanding();
    }

    public static function createPublicConsultation(array $body): array
    {
        \App\Shared\RateLimiter::hit('public:consultation:' . \App\Shared\RateLimiter::clientIp(), 10, 600, 'Quá nhiều yêu cầu đăng ký tư vấn từ địa chỉ này. Vui lòng thử lại sau ít phút.');
        $data = ParentsValidator::consultation($body);
        return ParentsRepository::createPublicConsultation($data);
    }

    public static function parentUser(): array
    {
        $user = Access::user();
        if (($user['role'] ?? '') !== 'PHU_HUYNH') {
            Access::forbidden();
        }
        return $user;
    }

    public static function portal(array $query = []): array
    {
        $user = self::parentUser();
        $fromDate = null;
        $toDate = null;
        if (!empty($query['tuNgay']) || !empty($query['denNgay'])) {
            $validated = \App\Shared\Input::validate([
                'tuNgay' => $query['tuNgay'] ?? null,
                'denNgay' => $query['denNgay'] ?? null,
            ], ['tuNgay' => ['date', true], 'denNgay' => ['date', true]]);
            if ($validated['denNgay'] < $validated['tuNgay']) {
                throw new ApiException(400, 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.');
            }
            $fromDate = $validated['tuNgay'];
            $toDate = $validated['denNgay'];
        }
        return ParentsRepository::portalData((int)$user['userId'], $fromDate, $toDate);
    }

    public static function createEnrollment(array $body): array
    {
        $user = self::parentUser();
        $data = ParentsValidator::enrollment($body);
        return ParentsRepository::createEnrollment((int)$user['userId'], $data);
    }

    public static function createLeaveRequest(array $body): array
    {
        $user = self::parentUser();
        $data = ParentsValidator::leaveRequest($body);
        return ParentsRepository::createLeaveRequest((int)$user['userId'], $data);
    }

    public static function createOnlinePayment(array $body): array
    {
        $user = self::parentUser();
        $data = ParentsValidator::onlinePayment($body);
        return ParentsRepository::createOnlinePayment((int)$user['userId'], $data);
    }
}
