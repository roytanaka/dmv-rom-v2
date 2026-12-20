<?php

namespace App\Enums;

/**
 * The kind of a meeting file (#1195, ADR-0044 §4). A meeting has at most one agenda and at most
 * one minutes file, and any number of named reports. The label is chrome
 * (`group.meetings.file.*`); a report's name is content.
 */
enum MeetingFileKind: string
{
    case Agenda = 'agenda';
    case Minutes = 'minutes';
    case Report = 'report';

    /**
     * Whether a meeting holds only one file of this kind, so a new upload replaces the old.
     */
    public function isSingle(): bool
    {
        return $this !== self::Report;
    }

    /**
     * Where files of this kind come in a meeting's list: agenda, then minutes, then reports.
     */
    public function order(): int
    {
        return match ($this) {
            self::Agenda => 0,
            self::Minutes => 1,
            self::Report => 2,
        };
    }
}
