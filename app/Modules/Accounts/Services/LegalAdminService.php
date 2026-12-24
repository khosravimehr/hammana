<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Models\LegalDocument;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Versioned editing of the terms and privacy policy (legal.manage). A new version
 * starts as a draft copy of the current text; publishing freezes it for good, so
 * every consent keeps pointing at the exact text that was accepted.
 */
class LegalAdminService
{
    public const TYPES = [LegalDocument::TERMS => 'قوانین و شرایط استفاده', LegalDocument::PRIVACY => 'سیاست حریم خصوصی'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws AuthorizationException */
    public function draft(string $type, User $actor): LegalDocument
    {
        $this->authorize($actor);
        if (! array_key_exists($type, self::TYPES)) {
            throw new InvalidArgumentException('type');
        }

        return DB::transaction(function () use ($type, $actor) {
            $existing = LegalDocument::where('type', $type)->whereNull('published_at')->lockForUpdate()->first();
            if ($existing) {
                return $existing;   // one draft per type
            }
            $current = LegalDocument::current($type);
            $doc = LegalDocument::create([
                'type' => $type,
                'version' => (int) LegalDocument::where('type', $type)->max('version') + 1,
                'title' => $current?->title ?? self::TYPES[$type],
                'body' => $current?->body ?? '',
                'created_by' => $actor->id,
            ]);
            $this->audit->log('legal.draft_created', $doc, ['type' => $type, 'version' => $doc->version], $actor);

            return $doc;
        });
    }

    /**
     * @param  array{title: string, body: string, change_summary: ?string, requires_reconsent: bool}  $data
     *
     * @throws AuthorizationException
     */
    public function save(LegalDocument $doc, array $data, User $actor): void
    {
        $this->authorize($actor);
        $this->assertDraft($doc);

        $doc->forceFill([
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'change_summary' => filled($data['change_summary'] ?? null) ? trim($data['change_summary']) : null,
            'requires_reconsent' => (bool) $data['requires_reconsent'],
        ])->save();
    }

    /** @throws AuthorizationException */
    public function publish(LegalDocument $doc, User $actor): void
    {
        $this->authorize($actor);
        $this->assertDraft($doc);
        if (mb_strlen(trim($doc->body)) < 200 || trim($doc->title) === '') {
            throw new InvalidArgumentException('too_short');
        }
        if ($doc->requires_reconsent && blank($doc->change_summary)) {
            throw new InvalidArgumentException('summary_required');
        }

        $doc->forceFill(['published_at' => now()])->save();
        Cache::forget(LegalService::REQUIRED_CACHE_KEY);
        $this->audit->log('legal.published', $doc, ['type' => $doc->type, 'version' => $doc->version, 'requires_reconsent' => $doc->requires_reconsent], $actor);
    }

    /** @throws AuthorizationException */
    public function discard(LegalDocument $doc, User $actor): void
    {
        $this->authorize($actor);
        $this->assertDraft($doc);
        $this->audit->log('legal.draft_discarded', $doc, ['type' => $doc->type, 'version' => $doc->version], $actor);
        $doc->delete();
    }

    private function assertDraft(LegalDocument $doc): void
    {
        if ($doc->published_at !== null) {
            throw new InvalidArgumentException('published');   // published versions are frozen
        }
    }

    /** @throws AuthorizationException */
    private function authorize(User $actor): void
    {
        if (! $actor->can('legal.manage')) {
            throw new AuthorizationException;
        }
    }
}
