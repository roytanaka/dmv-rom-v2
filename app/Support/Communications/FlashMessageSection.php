<?php

namespace App\Support\Communications;

use App\Enums\PostAudience;
use App\Models\FlashMessage;
use App\Models\Member;
use App\Policies\FlashMessagePolicy;
use App\Support\OrgTime;
use App\Support\Posts\PostAudienceOption;
use App\Support\Posts\PostAudiences;
use Illuminate\Support\Str;

/**
 * The Flash Messages section of Communications (#1161, ADR-0043 §4): the To options a sender may
 * use, the live messages they may change, the default end date and the name they sign with. Every
 * option and row is re-asked of {@see FlashMessagePolicy}, so the page never offers what a write
 * would refuse.
 */
final class FlashMessageSection
{
    /** Days a new message shows unless the sender changes it, as in the Legacy app. */
    public const DEFAULT_DAYS = 10;

    /**
     * @return array{audiences: list<array{key: string, audience: string, group_id: int|null, label: string}>, messages: list<array<string, mixed>>, defaultEndsOn: string, signedAs: string}
     */
    public function for(Member $member): array
    {
        return [
            'audiences' => $this->audiences($member),
            'messages' => $this->messages($member),
            'defaultEndsOn' => OrgTime::today()->addDays(self::DEFAULT_DAYS)->toDateString(),
            'signedAs' => $member->fullName(),
        ];
    }

    /**
     * All Members, then each Group where the sender is an Officer, by name.
     *
     * @return list<array{key: string, audience: string, group_id: int|null, label: string}>
     */
    private function audiences(Member $member): array
    {
        $options = [];

        if ($member->can('create', [FlashMessage::class, null])) {
            $options[] = PostAudienceOption::of(PostAudience::AllMembers);
        }

        foreach (PostAudiences::candidateGroups($member) as $group) {
            if ($member->can('create', [FlashMessage::class, $group])) {
                $options[] = PostAudienceOption::of($group);
            }
        }

        return $options;
    }

    /**
     * The live messages the viewer may change, ending soonest first.
     *
     * @return list<array{id: int, to: string, excerpt: string, body: string, author: string|null, endsOn: string}>
     */
    private function messages(Member $member): array
    {
        return FlashMessage::query()
            ->live()
            ->with(['author', 'group.parent'])
            ->orderBy('ends_on')
            ->orderBy('id')
            ->get()
            ->filter(fn (FlashMessage $message): bool => $member->can('update', $message))
            ->map(fn (FlashMessage $message): array => [
                'id' => $message->id,
                'to' => $message->group === null ? (string) __('audience.all_members') : PostAudienceOption::groupLabel($message->group),
                'excerpt' => Str::limit(trim(html_entity_decode(strip_tags($message->body))), 80),
                'body' => $message->body,
                'author' => $message->author?->fullName(),
                'endsOn' => $message->ends_on->toDateString(),
            ])
            ->values()
            ->all();
    }
}
