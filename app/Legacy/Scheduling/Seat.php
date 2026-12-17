<?php

namespace App\Legacy\Scheduling;

use App\Enums\ShiftAudience;

/**
 * One Legacy seat row, as every Group's scheduling import hands it to the {@see ScheduleWriter}
 * (#1129). Legacy stores a Shift for three people as three rows; v2 stores one Shift with a
 * capacity of three (ADR-0021 §2). The writer folds the seats that agree on Schedule, date,
 * start, length and kind into one Shift, and makes a Sign-up for each Member who holds one.
 */
final readonly class Seat
{
    /**
     * @param  int|string  $id  the Legacy row's id, for the run's report
     * @param  int|string|null  $schedule  the Legacy key of its Schedule, as given to {@see ScheduleWriter::schedule()}, or null when Legacy has no Schedule for it
     * @param  ?string  $date  the day, `Y-m-d`, on the museum's wall clock
     * @param  ?string  $time  the start, `H:i` or `H:i:s`, on the museum's wall clock
     * @param  int  $minutes  the length. Work it out from what the Group's own screens show; never copy `Count`, which means hours in one Group and tours in another (ADR-0021)
     * @param  int|string|null  $kind  the Legacy key of its shift kind, as given to {@see ScheduleWriter::kind()}, or null for none
     * @param  ?string  $unknownKind  for a seat that names its kind by a text the Group's list of kinds does not have: that text. The Shift imports with no kind and the run warns once per text
     * @param  ?int  $member  the Legacy MemberID of who holds the seat, or null for a free seat
     * @param  ?string  $lostHolder  for a seat somebody holds whom Legacy can no longer name (a roster row that is gone): what the row says, such as `VgID 26`. The seat imports free and the run reports it
     * @param  array<string, mixed>  $record  what the holder recorded after the shift: any of {@see ScheduleWriter::SIGN_UP_OWNED} but the Shift and the Member (`visitor_count`, `tour_id`, ...). The rest stay null
     * @param  ShiftAudience  $audience  who the Shift is offered to
     * @param  list<int>  $audienceGroups  for a `chosen` audience: the v2 ids of the Groups it is offered to
     * @param  ?string  $apart  for a Group whose Shifts can agree on Schedule, day, start, end and kind and still be two (Wayfinders' roles): what keeps them apart. Part of the Shift's key
     */
    public function __construct(
        public int|string $id,
        public int|string|null $schedule,
        public ?string $date,
        public ?string $time,
        public int $minutes,
        public int|string|null $kind = null,
        public ?string $unknownKind = null,
        public ?int $member = null,
        public ?string $lostHolder = null,
        public array $record = [],
        public ShiftAudience $audience = ShiftAudience::Group,
        public array $audienceGroups = [],
        public ?string $apart = null,
    ) {}
}
