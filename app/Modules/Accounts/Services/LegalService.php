<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Models\LegalDocument;
use App\Modules\Accounts\Models\UserConsent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class LegalService
{
    public const REQUIRED_CACHE_KEY = 'zaryab.legal.required.v1';

    /**
     * Published versions that ask existing members to accept again: per type, the
     * newest published version flagged requires_reconsent (cleared on publish).
     *
     * @return array<string, int> type => legal_documents.id
     */
    public function reconsentVersions(): array
    {
        return Cache::rememberForever(self::REQUIRED_CACHE_KEY, function () {
            $ids = [];
            foreach ([LegalDocument::TERMS, LegalDocument::PRIVACY] as $type) {
                $doc = LegalDocument::published()->where('type', $type)->where('requires_reconsent', true)
                    ->where('published_at', '<=', now())->orderByDesc('version')->first();
                if ($doc) {
                    $ids[$type] = $doc->id;
                }
            }

            return $ids;
        });
    }

    /**
     * Documents the user still has to accept: a version flagged for re-consent that
     * neither it nor a later version of the same type has been accepted by the user.
     *
     * @return Collection<int, LegalDocument>
     */
    public function pendingFor(User $user): Collection
    {
        $required = $this->reconsentVersions();
        if ($required === []) {
            return collect();
        }

        $pending = collect();
        foreach ($required as $type => $id) {
            $doc = LegalDocument::find($id);
            $accepted = UserConsent::where('user_id', $user->id)
                ->whereHas('document', fn ($q) => $q->where('type', $type)->where('version', '>=', $doc->version))
                ->exists();
            if (! $accepted) {
                $pending->push(LegalDocument::current($type));
            }
        }

        return $pending->filter()->values();
    }

    /** @return array{terms: LegalDocument, privacy: LegalDocument} */
    public function currentDocuments(): array
    {
        $terms = LegalDocument::current(LegalDocument::TERMS);
        $privacy = LegalDocument::current(LegalDocument::PRIVACY);

        if ($terms === null || $privacy === null) {
            throw new RuntimeException('Terms of service and privacy policy must be published before registration.');
        }

        return ['terms' => $terms, 'privacy' => $privacy];
    }

    /** Records acceptance of the currently published terms and privacy policy. */
    public function recordAcceptance(User $user, ?string $ip, ?string $userAgent): void
    {
        foreach ($this->currentDocuments() as $document) {
            UserConsent::firstOrCreate(
                ['user_id' => $user->id, 'legal_document_id' => $document->id],
                ['accepted_at' => now(), 'ip' => $ip, 'user_agent' => $userAgent ? Str::limit($userAgent, 250, '') : null],
            );
        }
    }
}
