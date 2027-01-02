<?php

namespace App\Http\Resources;

use App\Models\BoardPosition;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\MemberLanguage;
use App\Support\OrgTime;
use App\Support\Renewal\RenewalPlacements;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The single centralized member payload (#154, ADR-0017 §field-level visibility).
 * Every member sent to the frontend routes through here — no controller hand-builds
 * a member array, so contact PII can never leak via a forgotten payload.
 *
 * The shape is an allowlist, least-privilege by default:
 *
 * - Always public to any logged-in member: id, first/last name, photo (if
 *   uploaded and not kept from peers), DMV-wide standing, and the member's Groups + roles — enough for a
 *   useful directory.
 * - Gated behind the `viewContact` ability (peer-visible tier): email and the
 *   three phone numbers. A field not added to a gated block is simply absent —
 *   so a newly added column is private until deliberately exposed.
 * - Gated behind the `viewAddress` ability (Records-only tier): the home address.
 *   Never present in a peer-visible payload, even when `viewContact` is granted
 *   (#232, ADR-0017 §field-level visibility).
 * - Gated behind the `viewNoEmailFlag` ability (Records-only, stricter still): the
 *   no-email flag — Records / super-tier only, never the member themself (#483).
 * - Gated behind the `viewRecordsFields` ability (Records-only): the Records office's
 *   fields (ADR-0038 §3), and only on a payload built {@see withRecordsFields()}, so a
 *   roster row never carries a Member's notes even to a member admin.
 *
 * @property Member $resource
 */
class MemberResource extends JsonResource
{
    /**
     * Drop the default `data` wrapper so the member resolves as a flat object when
     * passed straight into an Inertia prop.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Whether this instance may carry contact PII at all. The directory list flips
     * it off ({@see directoryCollection()}) so the roster never carries email/phone
     * and never even asks `viewContact` per row — contact is a profile-only concern.
     */
    protected bool $includeContact = true;

    /**
     * Whether this instance carries the Records-only fields, for a viewer allowed them. Off
     * unless asked for: only a single Member's page wants them.
     */
    protected bool $includeRecordsFields = false;

    /**
     * Build the directory-list collection: contact PII is suppressed for every row
     * up front, so the ~500-row roster never carries email/phone for any viewer and
     * the gate is never evaluated per row (#169, ADR-0017).
     *
     * @param  iterable<Member>  $resource
     */
    public static function directoryCollection(iterable $resource): AnonymousResourceCollection
    {
        $collection = static::collection($resource);
        $collection->collection->each(function (self $member): void {
            $member->includeContact = false;
        });

        return $collection;
    }

    /**
     * Carry the Records-only fields ({@see Member::RECORDS_FIELDS}) for a viewer allowed them.
     * The Member must be freshly loaded: strict mode refuses an unhydrated column.
     */
    public function withRecordsFields(): static
    {
        $this->includeRecordsFields = true;

        return $this;
    }

    /**
     * One row of a Member list (ADR-0038 §5). Its page is gated on member administration as a
     * whole, so the row skips the per-Member gates and carries only what the list shows.
     *
     * @return array<string, mixed>
     */
    public function recordsListRow(): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'standing' => $this->category->value,
            'email' => $this->email,
            'phone' => $this->phone,
            'last_update' => $this->updated_at === null ? null : OrgTime::toLocal($this->updated_at)->toDateString(),
            // For the Photo action (#922): the list's viewer is member administration.
            'photo' => $this->photo_url,
            'photo_public' => (bool) $this->photo_public,
        ];
    }

    /**
     * One row of the Emergency information page (#1208, ADR-0038 §4). The page is gated on
     * `viewEmergencyInformation` as a whole, so the row skips the per-Member gates, the
     * Records-only `viewAddress` tier included: Security sees the home address and every photo here by
     * decision (ADR-0038 §4). The emergency contact leaves the server only here.
     *
     * @return array<string, mixed>
     */
    public function emergencyInformationRow(): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'phone' => $this->phone,
            'alternate_phone' => $this->alternate_phone,
            'business_phone' => $this->business_phone,
            'emergency_contact' => $this->emergency_contact,
            'emergency_contact_number' => $this->emergency_contact_number,
            // The home address (ADR-0038 §4 amendment, 2026-12-20): a deliberate v2 addition the
            // Legacy page never had, so the desk can tell responders where a Member lives. The
            // mailing label's lines without the name, blanks dropped; empty when none is on file.
            // The photo, private ones too (ADR-0038 §4 amendment): the desk matches a face to a name.
            'photo' => $this->photo_url,
            'address' => array_values(array_filter(array_slice($this->resource->mailingLabel(), 1), 'filled')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewContact = $this->includeContact
            && (bool) $request->user()?->can('viewContact', $this->resource);

        // The home address is a stricter, Records-only tier than the peer-gated
        // contact block: never present in a peer-visible payload, even a gated one
        // (#232, ADR-0017). Suppressed on the directory list like the rest of
        // contact, then gated behind `viewAddress` (self / Records / super-tier).
        $canViewAddress = $this->includeContact
            && (bool) $request->user()?->can('viewAddress', $this->resource);

        // The no-email flag is a Records-only member-administration field (#483,
        // ADR-0024 §9): present only for Records / super-tier, never for a peer and
        // never on the member's own profile — stricter even than the address, which
        // the member may see about themselves.
        $canViewNoEmailFlag = $this->includeContact
            && (bool) $request->user()?->can('viewNoEmailFlag', $this->resource);

        $canViewRecordsFields = $this->includeRecordsFields
            && (bool) $request->user()?->can('viewRecordsFields', $this->resource);

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            // Public avatar URL (#233), or null when the member has uploaded none, or keeps
            // it from peers and this viewer is one (#922, ADR-0038 §3).
            'photo' => $this->resource->photoUrlFor($request->user()),
            // DMV-wide standing (the Member's Category, glossary-named "standing").
            // Not PII — drives the directory/profile standing badge. The raw enum
            // attribute stays absent; the frontend maps this value to a chrome label.
            'standing' => $this->category->value,
            'groups' => $this->whenLoaded('memberships', fn () => $this->memberships
                ->map(fn (GroupMember $membership) => [
                    'name' => $membership->group->name,
                    'slug' => $membership->group->slug,
                    'roles' => $membership->roles
                        ->map(fn (GroupMemberRole $role) => $role->role->value)
                        ->all(),
                ])
                ->values()
                ->all()),
            // Absent (not null) when unauthorized — mergeWhen omits the key entirely.
            // The three phones are peer-gated contact PII; primary plus the two
            // optional secondary numbers (#232).
            $this->mergeWhen($canViewContact, fn () => [
                'email' => $this->email,
                'phone' => $this->phone,
                'alternate_phone' => $this->alternate_phone,
                'business_phone' => $this->business_phone,
            ]),
            // Records-only tier: the address key itself is absent for anyone but the
            // member, Records, or super-tier — never leaked to a peer viewer (#232).
            $this->mergeWhen($canViewAddress, fn () => [
                'address' => [
                    'street' => $this->address_street,
                    'city' => $this->address_city,
                    'province' => $this->address_province,
                    'postal_code' => $this->address_postal_code,
                    'country' => $this->address_country,
                ],
            ]),
            // Records-only: the key is absent for anyone but Records or super-tier —
            // never leaked to a peer or to the member themself (#483, ADR-0024 §9).
            $this->mergeWhen($canViewNoEmailFlag, fn () => [
                'no_email' => (bool) $this->no_email,
            ]),
            // Records-only: absent for anyone but the Member, Records, or super-tier —
            // never leaked to a peer or a Group officer (ADR-0038 §3).
            $this->mergeWhen($canViewRecordsFields, fn () => [
                // The renewal placements are stored markup; the Member record reads them itself (#1283).
                ...$this->resource->only(array_values(array_diff(Member::RECORDS_FIELDS, RenewalPlacements::FIELDS))),
                'membership_expiry' => $this->membership_expiry?->toDateString(),
                'status_date' => $this->status_date?->toDateString(),
                'departure_reason' => $this->departure_reason?->value,
                'languages' => $this->whenLoaded('languages', fn () => $this->languages
                    ->map(fn (MemberLanguage $language) => $language->only('id', 'language_code', 'speaks', 'reads', 'writes'))
                    ->all()),
                'board_positions' => $this->whenLoaded('boardPositions', fn () => $this->boardPositions
                    ->map(fn (BoardPosition $position) => $position->only('id', 'position', 'years'))
                    ->all()),
            ]),
        ];
    }
}
