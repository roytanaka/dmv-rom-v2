<?php

namespace App\Support\Communications;

use App\Enums\AudienceKey;
use App\Models\Member;
use App\Support\Audiences\Audience;
use App\Support\Audiences\AudienceContext;
use App\Support\Audiences\AudienceResolver;
use Illuminate\Support\Collection;

/**
 * The To list of Communications › Post or email (ADR-0043 §2): the org-wide Audiences the
 * Directory composer offers this sender, without the hand-pick (the page has no picker). One
 * place for the page's options and the send's check, so the two never disagree.
 */
final class CommunicationAudiences
{
    public function __construct(private readonly AudienceResolver $resolver) {}

    /**
     * @return list<array{key: string, parameter: ?string, label: string}>
     */
    public function for(Member $actor): array
    {
        return $this->available($actor)
            ->map(fn (Audience $audience): array => [
                'key' => $audience->key->value,
                'parameter' => $audience->parameter,
                'label' => $audience->label,
            ])
            ->values()
            ->all();
    }

    /** Whether the sender may pick this Audience here. */
    public function offers(Member $actor, ?AudienceKey $key, ?string $parameter): bool
    {
        return $key !== null && $this->available($actor)->contains(
            fn (Audience $audience): bool => $audience->key === $key && $audience->parameter === $parameter,
        );
    }

    /** @return Collection<int, Audience> */
    private function available(Member $actor): Collection
    {
        return $this->resolver->available($actor, AudienceContext::directory())
            ->reject(fn (Audience $audience): bool => $audience->key === AudienceKey::HandPicked)
            ->values();
    }
}
