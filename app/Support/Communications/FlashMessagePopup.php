<?php

namespace App\Support\Communications;

use App\Features\Communications;
use App\Http\Controllers\ImpersonationController;
use App\Models\FlashMessage;
use App\Models\Member;
use App\Support\Posts\PostAudienceOption;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * The Flash Message pop-up (#1162, ADR-0043 §5). A sign-in marks the visit due in the session; the
 * next Inertia page takes the Member's live, unhidden messages and clears the mark, so the dialog
 * shows once a visit. Impersonation neither shows the dialog nor uses up the Member's visit.
 */
final class FlashMessagePopup
{
    /** Session key: the id of the Member whose visit has not shown its pop-up yet. */
    public const SESSION_KEY = 'flash_messages_due';

    public static function markDue(Request $request, Member $member): void
    {
        $request->session()->put(self::SESSION_KEY, $member->id);
    }

    /**
     * The messages for this page, once a visit: empty unless a sign-in marked the visit due.
     *
     * @return list<array{id: int, to: string, from: string|null, body: string}>
     */
    public static function take(Request $request): array
    {
        $member = $request->user();

        if (! $member instanceof Member || $request->session()->has(ImpersonationController::OPERATOR_KEY)) {
            return [];
        }

        if ($request->session()->pull(self::SESSION_KEY) !== $member->id) {
            return [];
        }

        if (! Feature::for($member)->active(Communications::class)) {
            return [];
        }

        return FlashMessage::query()
            ->live()
            ->shownTo($member)
            ->with(['author', 'group.parent'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (FlashMessage $message): array => [
                'id' => $message->id,
                'to' => $message->group === null ? (string) __('audience.all_members') : PostAudienceOption::groupLabel($message->group),
                // An imported Legacy message has no author (#1136): it goes unsigned.
                'from' => $message->author?->fullName(),
                'body' => $message->body,
            ])
            ->values()
            ->all();
    }
}
