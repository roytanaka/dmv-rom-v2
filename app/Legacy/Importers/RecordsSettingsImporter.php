<?php

namespace App\Legacy\Importers;

use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Models\ApplicantCode;
use App\Models\RenewalSetting;
use Illuminate\Database\Eloquent\Model;

/**
 * The Records office's two settings rows (spec #1114, #1126): the applicant code
 * (`ApplicantsControl`, ADR-0038 §8) and the renewal settings (`MembersRenewalControl`, §9).
 *
 * Each is a single row in v2, read through `current()`. The Legacy row Legacy itself reads is
 * imported: the first `ApplicantsControl` row, and the first `MembersRenewalControl` row with
 * `Active = 1`. The first time, it takes over the row v2 already has, so the settings keep their
 * id and a seeded row does not trip the deletion brake.
 *
 * v2-only: the renewal settings' external addresses (ADR-0038 §14.5) and its Sustaining
 * attachment, which is a file v2 uploads; who last saved either row.
 */
final class RecordsSettingsImporter implements Importer
{
    public const CODE_OWNED = ['code', 'published', 'expires_on'];

    public const RENEWAL_OWNED = [
        'show_renewal', 'renewal_year', 'active_send_date', 'sustaining_send_date',
        'active_message_1', 'active_message_2', 'sustaining_message_1', 'sustaining_message_2',
    ];

    private Run $run;

    public function import(Run $run): void
    {
        $this->run = $run;

        $control = $run->legacy->rows($run->legacy->table('ApplicantsControl')->orderBy('ID')->limit(1))->first();

        if ($control !== null) {
            $this->put(ApplicantCode::class, self::CODE_OWNED, 'ApplicantsControl', $control->ID, [
                'code' => self::text($control->promocode),
                'published' => (int) $control->publish === 1,
                'expires_on' => DateText::isBlank((string) $control->Expiry_Date) ? null : DateText::date(substr((string) $control->Expiry_Date, 0, 10)),
            ]);
        }

        $renewal = $run->legacy->rows($run->legacy->table('MembersRenewalControl')->where('Active', 1)->orderBy('ID')->limit(1))->first();

        if ($renewal !== null) {
            $this->put(RenewalSetting::class, self::RENEWAL_OWNED, 'MembersRenewalControl', $renewal->ID, [
                'show_renewal' => (int) $renewal->{'Show_Renewal_(1/0)'} === 1,
                'renewal_year' => (int) $renewal->Year_Starting_In > 0 ? (int) $renewal->Year_Starting_In : null,
                'active_send_date' => $this->date($renewal, 'Active_Sent_(Y-M-D)'),
                'sustaining_send_date' => $this->date($renewal, 'Sustaining_Sent'),
                'active_message_1' => self::text($renewal->Active_Message_1),
                'active_message_2' => self::text($renewal->Active_Message_2),
                'sustaining_message_1' => self::text($renewal->Sustaining_Message_1),
                'sustaining_message_2' => self::text($renewal->Sustaining_Message_2),
            ]);
        }
    }

    /**
     * Write the settings row, taking over v2's own row the first time.
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $ownedColumns
     * @param  array<string, mixed>  $owned
     */
    private function put(string $model, array $ownedColumns, string $source, int $key, array $owned): void
    {
        $sync = $this->run->sync($model, $ownedColumns);

        if (! $sync->has($source, $key)) {
            $existing = $model::query()->orderBy('id')->pluck('id')
                ->first(fn (int $id) => ! $sync->isKeyed($id));

            if ($existing !== null) {
                $sync->adopt($source, $key, $existing, $owned);

                return;
            }
        }

        $sync->put($source, $key, $owned);
    }

    private function date(object $row, string $field): ?string
    {
        $text = (string) $row->{$field};

        if (DateText::isBlank($text)) {
            return null;
        }

        $date = DateText::date($text);

        if ($date === null) {
            $this->run->warn('renewal_settings', "Renewal settings {$row->ID}: {$field} \"".trim($text).'" is not a date: left empty.');
        }

        return $date;
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
