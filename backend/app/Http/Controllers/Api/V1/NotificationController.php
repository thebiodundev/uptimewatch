<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SendTestEmailRequest;
use App\Http\Requests\Api\V1\SendTestTelegramRequest;
use App\Http\Requests\Api\V1\UpdateNotificationSettingsRequest;
use App\Http\Resources\NotificationLogResource;
use App\Http\Resources\NotificationSettingResource;
use App\Models\NotificationLog;
use App\Models\NotificationSetting;
use App\Services\Notifications\NotificationDispatcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcherService $dispatcher,
    ) {}

    public function settings(): JsonResponse
    {
        $setting = NotificationSetting::current();

        return response()->json([
            'data' => NotificationSettingResource::make($setting)->resolve(),
        ]);
    }

    public function updateSettings(UpdateNotificationSettingsRequest $request): JsonResponse
    {
        $setting = NotificationSetting::current();
        $validated = $request->validated();

        $setting->update([
            'email_enabled' => (bool) $validated['email_enabled'],
            'email_recipient' => $validated['email_recipient'] ?? null,
            'email_notify_down' => (bool) $validated['email_notify_down'],
            'email_notify_recovered' => (bool) $validated['email_notify_recovered'],
            'telegram_enabled' => (bool) $validated['telegram_enabled'],
            'telegram_chat_id' => $validated['telegram_chat_id'] ?? null,
            'telegram_notify_down' => (bool) $validated['telegram_notify_down'],
            'telegram_notify_recovered' => (bool) $validated['telegram_notify_recovered'],
            'notify_on_down' => array_key_exists('notify_on_down', $validated)
                ? (bool) $validated['notify_on_down']
                : $setting->notify_on_down,
            'notify_on_recovery' => array_key_exists('notify_on_recovery', $validated)
                ? (bool) $validated['notify_on_recovery']
                : $setting->notify_on_recovery,
            'max_retry_attempts' => array_key_exists('max_retry_attempts', $validated)
                ? (int) $validated['max_retry_attempts']
                : $setting->max_retry_attempts,
            'retry_backoff_seconds' => array_key_exists('retry_backoff_seconds', $validated)
                ? (int) $validated['retry_backoff_seconds']
                : $setting->retry_backoff_seconds,
        ]);

        return response()->json([
            'message' => 'Notification settings saved successfully.',
            'data' => NotificationSettingResource::make($setting->fresh())->resolve(),
        ]);
    }

    public function testEmail(SendTestEmailRequest $request): JsonResponse
    {
        $setting = NotificationSetting::current();
        $recipient = $request->validated('recipient') ?? $setting->email_recipient;

        if (! is_string($recipient) || trim($recipient) === '' || filter_var(trim($recipient), FILTER_VALIDATE_EMAIL) === false) {
            return response()->json([
                'message' => 'Configure a valid email recipient address before sending a test email.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $log = $this->dispatcher->dispatchTestEmail(trim($recipient), $setting);

        return response()->json([
            'message' => 'Test email notification has been queued for delivery.',
            'data' => NotificationLogResource::make($log)->resolve(),
        ], Response::HTTP_ACCEPTED);
    }

    public function testTelegram(SendTestTelegramRequest $request): JsonResponse
    {
        $botToken = config('services.telegram.bot_token');
        if (! is_string($botToken) || trim($botToken) === '') {
            return response()->json([
                'message' => 'Telegram bot token is not configured on the server. Set TELEGRAM_BOT_TOKEN in backend/.env and restart the queue worker.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $setting = NotificationSetting::current();
        $chatId = $request->validated('chat_id') ?? $setting->resolvedTelegramChatId();

        if (! is_string($chatId) || trim($chatId) === '') {
            return response()->json([
                'message' => 'Configure a valid Telegram chat ID before sending a test message.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $log = $this->dispatcher->dispatchTestTelegram(trim($chatId), $setting);

        return response()->json([
            'message' => 'Test Telegram notification has been queued for delivery.',
            'data' => NotificationLogResource::make($log)->resolve(),
        ], Response::HTTP_ACCEPTED);
    }

    public function logs(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 15)));
        $channel = (string) $request->query('channel', 'all');
        $status = (string) $request->query('status', 'all');
        $eventType = (string) $request->query('event_type', 'all');
        $search = trim((string) $request->query('search', ''));

        $query = NotificationLog::query()
            ->with(['monitor', 'heartbeatMonitor'])
            ->latest('created_at')
            ->latest('id');

        if (in_array($channel, [NotificationLog::CHANNEL_EMAIL, NotificationLog::CHANNEL_TELEGRAM], true)) {
            $query->where('channel', $channel);
        }

        if (in_array($status, [NotificationLog::STATUS_PENDING, NotificationLog::STATUS_SENT, NotificationLog::STATUS_FAILED], true)) {
            $query->where('status', $status);
        }

        if (in_array($eventType, [
            NotificationLog::EVENT_MONITOR_DOWN,
            NotificationLog::EVENT_MONITOR_RECOVERED,
            NotificationLog::EVENT_TEST,
            NotificationLog::EVENT_SECURITY_ALERT,
            NotificationLog::EVENT_ADVANCED_ALERT,
        ], true)) {
            $query->where('event_type', $eventType);
        }

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($subQuery) use ($escaped): void {
                $subQuery
                    ->where('recipient', 'like', "%{$escaped}%")
                    ->orWhere('subject', 'like', "%{$escaped}%")
                    ->orWhere('message', 'like', "%{$escaped}%")
                    ->orWhereHas('monitor', function ($monitorQuery) use ($escaped): void {
                        $monitorQuery->where('name', 'like', "%{$escaped}%");
                    })
                    ->orWhereHas('heartbeatMonitor', function ($hbQuery) use ($escaped): void {
                        $hbQuery->where('name', 'like', "%{$escaped}%");
                    });
            });
        }

        $paginator = $query->paginate($perPage);

        $statusCounts = NotificationLog::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $sentCount = (int) ($statusCounts[NotificationLog::STATUS_SENT] ?? 0);
        $failedCount = (int) ($statusCounts[NotificationLog::STATUS_FAILED] ?? 0);
        $pendingCount = (int) ($statusCounts[NotificationLog::STATUS_PENDING] ?? 0);

        return response()->json([
            'data' => NotificationLogResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'sent_count' => $sentCount,
                'failed_count' => $failedCount,
                'pending_count' => $pendingCount,
            ],
        ]);
    }

    public function showLog(NotificationLog $log): JsonResponse
    {
        $log->load(['monitor', 'heartbeatMonitor']);

        return response()->json([
            'data' => NotificationLogResource::make($log)->resolve(),
        ]);
    }
}
