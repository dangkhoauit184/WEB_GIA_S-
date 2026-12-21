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

    public static function sendEmailItem(int $id): array
    {
        $actor = \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        $res = EmailWorkerService::sendSingle($id);
        \App\Shared\Store::recordAudit((int)$actor['userId'], 'sua', 'thong_bao', $id, null, [
            'thao_tac' => 'gui_email_don_le_ui',
            'sent' => $res['sent'] ?? false,
            'email' => $res['email'] ?? null,
        ]);
        return [
            'item' => $res,
            'queue' => EmailWorkerService::queueOverview(),
        ];
    }

    public static function removeEmailItem(int $id): array
    {
        $actor = \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        $removed = EmailWorkerService::removeFromQueue($id);
        \App\Shared\Store::recordAudit((int)$actor['userId'], 'xoa', 'thong_bao', $id, null, [
            'thao_tac' => 'xoa_hang_doi_email',
            'removed' => $removed,
        ]);
        return [
            'removed' => $removed,
            'queue' => EmailWorkerService::queueOverview(),
        ];
    }

    public static function pruneVirtualEmails(): array
    {
        $actor = \App\Modules\Administration\Features\Permissions\PermissionsFilter::administer();
        $removed = EmailWorkerService::pruneVirtualEmails();
        \App\Shared\Store::recordAudit((int)$actor['userId'], 'xoa', 'thong_bao', null, null, [
            'thao_tac' => 'don_email_ao_hang_doi',
            'removed' => $removed,
        ]);
        return [
            'removed' => $removed,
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
