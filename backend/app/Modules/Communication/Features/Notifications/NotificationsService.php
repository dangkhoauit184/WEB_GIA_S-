<?php
namespace App\Modules\Communication\Features\Notifications;

use App\Shared\{Access, ApiException};

final class NotificationsService
{
    public static function index(): array
    {
        $user = Access::user();
        return NotificationsRepository::forUser((int)$user['userId']);
    }

    public static function adminSummary(): array
    {
        \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        return NotificationsRepository::adminSummary();
    }

    public static function emailStats(): array
    {
        \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        return EmailWorkerService::stats();
    }

    public static function emailQueue(): array
    {
        \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        return EmailWorkerService::queueOverview();
    }

    public static function runEmailQueue(array $body): array
    {
        $actor = \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        $allowed = ['limit', 'skipReminders', 'dryRun'];
        if (array_diff(array_keys($body), $allowed)) {
            \App\Shared\Input::fail('fields');
        }
        $data = \App\Shared\Input::validate($body, [
            'limit' => ['integer', false],
            'skipReminders' => ['bool', false],
            'dryRun' => ['bool', false],
        ], false);
        $limit = max(1, min(30, (int)($data['limit'] ?? 15)));
        $skipReminders = (bool)($data['skipReminders'] ?? false);
        $dryRun = (bool)($data['dryRun'] ?? false);

        $run = EmailWorkerService::processBatch([
            'limit' => $limit,
            'skipReminders' => $skipReminders,
            'dryRun' => $dryRun,
            'failFastOnConnectError' => true,
        ]);
        \App\Shared\Store::recordAudit((int)$actor['userId'], 'sua', 'thong_bao', null, null, [
            'thao_tac' => 'chay_email_worker_ui',
            'dryRun' => $dryRun,
            'claimed' => $run['claimed'] ?? 0,
            'sent' => $run['sent'] ?? 0,
            'retried' => $run['retried'] ?? 0,
            'permanentFailed' => $run['permanentFailed'] ?? 0,
            'enqueuedReminders' => $run['reminders']['enqueuedTotal'] ?? 0,
        ]);

        return [
            'run' => $run,
            'queue' => EmailWorkerService::queueOverview(),
        ];
    }

    public static function markRead(int $id): array
    {
        $user = Access::user();
        NotificationsRepository::markRead($id, (int)$user['userId']);
        return ['id' => $id, 'daDoc' => true];
    }

    public static function readAll(): array
    {
        $user = Access::user();
        $updated = NotificationsRepository::markAllRead((int)$user['userId']);
        return ['updated' => $updated, 'daDoc' => true];
    }

    public static function create(array $body): array
    {
        $user = Access::user();
        if (!Access::staff($user)) {
            throw new ApiException(403, 'Chỉ nhân sự trung tâm hoặc Admin được tạo thông báo hệ thống.', 'FORBIDDEN');
        }
        $data = NotificationsValidator::create($body);
        return NotificationsRepository::create($data);
    }
}
