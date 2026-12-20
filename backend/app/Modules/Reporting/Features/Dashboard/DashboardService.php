<?php
namespace App\Modules\Reporting\Features\Dashboard;

use App\Shared\{Access, ApiException, Input};

final class DashboardService
{
    public static function summary(array $query): array
    {
        DashboardFilter::read();
        return DashboardRepository::summary(DashboardValidator::month($query));
    }

    public static function alerts(): array
    {
        $actor = Access::user();
        if (!Access::staff($actor)) {
            throw new ApiException(403, 'Chỉ Admin hoặc Giáo vụ được xem cảnh báo vận hành.', 'FORBIDDEN');
        }
        return DashboardRepository::smartAlerts($actor);
    }

    public static function quickSearch(array $query): array
    {
        $actor = Access::user();
        if (!Access::staff($actor)) {
            throw new ApiException(403, 'Chỉ Admin hoặc Giáo vụ được sử dụng tìm nhanh toàn hệ thống.', 'FORBIDDEN');
        }
        $data = Input::validate($query, ['q' => ['string', false]], false);
        $q = trim((string)($data['q'] ?? ''));
        if (mb_strlen($q) > 100) {
            Input::fail('q');
        }
        return DashboardRepository::quickSearch($q, $actor);
    }
}
