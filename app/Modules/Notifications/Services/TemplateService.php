<?php

namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Admin-editable SMS texts. Defaults come from config/zaryab-sms.php; an override row
 * replaces the text. OTP templates sent through the provider's verification line keep
 * their text at the provider and are not editable here.
 */
class TemplateService
{
    private const CACHE_KEY = 'zaryab.sms-templates.v1';

    public const LABELS = [
        'account_suspended' => 'تعلیق حساب',
        'account_reactivated' => 'فعال‌سازی دوباره حساب',
        'password_changed' => 'تغییر رمز عبور',
        'intro_received' => 'دریافت درخواست آشنایی',
        'intro_accepted' => 'پذیرش درخواست آشنایی',
        'message_received' => 'پیام تازه در گفت‌وگو',
        'membership_expiring' => 'نزدیک شدن پایان عضویت',
        'family_invite' => 'دعوت عضو خانواده',
        'counseling_update' => 'به‌روزرسانی پرونده مشاوره',
        'counselor_account' => 'ساخت حساب مشاور',
        'center_account' => 'ساخت حساب کاربر مرکز مشاوره',
        'center_application_update' => 'تغییر وضعیت درخواست مرکز مشاوره',
        'center_counselor_update' => 'تغییر وضعیت بررسی مشاور',
        'center_new_booking' => 'نوبت مشاوره تازه برای مرکز',
        'appointment_update' => 'تغییر وضعیت نوبت مشاوره (عضو)',
        'member_warning' => 'ثبت اخطار برای عضو',
        'account_restricted' => 'محدود شدن حساب',
        'deletion_requested' => 'ثبت درخواست حذف حساب',
        'deletion_cancelled' => 'لغو درخواست حذف حساب',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** The SMS text for a template: admin override, else the config default. */
    public function text(string $key): ?string
    {
        $overrides = Cache::rememberForever(self::CACHE_KEY, fn () => NotificationTemplate::pluck('sms_text', 'key')->all());

        $text = $overrides[$key] ?? config("zaryab-sms.templates.{$key}.text");

        return $text === null ? null : branded_text($text);
    }

    /** @return list<array{key: string, label: string, default: string, text: string, overridden: bool, placeholders: list<string>}> */
    public function editable(): array
    {
        $rows = [];
        foreach (self::LABELS as $key => $label) {
            $default = (string) config("zaryab-sms.templates.{$key}.text");
            $text = (string) $this->text($key);
            $rows[] = [
                'key' => $key, 'label' => $label, 'default' => $default, 'text' => $text,
                'overridden' => $text !== $default, 'placeholders' => $this->placeholders($default),
            ];
        }

        return $rows;
    }

    public function save(string $key, string $text, User $actor): void
    {
        $this->authorize($actor);
        if (! array_key_exists($key, self::LABELS)) {
            throw new InvalidArgumentException('unknown');
        }

        $text = trim($text);
        $allowed = $this->placeholders((string) config("zaryab-sms.templates.{$key}.text"));
        if ($text === '' || mb_strlen($text) > 300) {
            throw new InvalidArgumentException('length');
        }
        if (array_diff($this->placeholders($text), $allowed) !== []) {
            throw new InvalidArgumentException('placeholders');
        }

        NotificationTemplate::updateOrCreate(['key' => $key], ['sms_text' => $text, 'updated_by' => $actor->id]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->log('notification_template.updated', null, ['key' => $key], $actor);
    }

    public function reset(string $key, User $actor): void
    {
        $this->authorize($actor);
        NotificationTemplate::whereKey($key)->delete();
        Cache::forget(self::CACHE_KEY);
        $this->audit->log('notification_template.reset', null, ['key' => $key], $actor);
    }

    /** @return list<string> e.g. [":name"] */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/', $text, $m);

        return array_values(array_unique($m[0]));
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('notifications.manage')) {
            throw new AuthorizationException;
        }
    }
}
