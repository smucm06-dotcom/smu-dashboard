<?php

namespace App\Models\Initiatives\SpecializedHealthcare;

use App\Models\InitiativeFile;
use App\Models\Initiatives\HigherEducation\HonhaarCall;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One row of the call center's feedback files for the tertiary hospitals.
class TertiaryHospitalCall extends Model
{
    protected $table = 'shcme_tertiary_hospitals_feedback';

    protected $guarded = ['id'];

    protected $casts = [
        'sr_no' => 'integer',
    ];

    // What a Call Status means. The files write it short (C, NC, W) or in full (Connected, Not connected,
    // Wrong number); both mean the same.
    public const RESULTS = [
        'connected' => 'Connected',
        'not_connected' => 'Not connected',
        'wrong_number' => 'Wrong number',
        'powered_off' => 'Powered off',
        'person_not_available' => 'Concerned person not available',
        'did_not_visit' => 'Patient did not go to the hospital on this date',
        'other' => 'Other status',
    ];

    // The Call Status's meaning (a RESULTS key), or null when it is blank.
    public static function result(?string $status): ?string
    {
        if ($status === null) {
            return null;
        }

        $key = (string) preg_replace('/[^a-z]+/', '', strtolower($status));

        return match (true) {
            $key === '' => null,
            in_array($key, ['c', 'connected', 'callconnected'], true) => 'connected',
            in_array($key, ['nc', 'notconnected', 'callnotconnected', 'notanswered', 'noanswer', 'noresponse', 'notresponding'], true) => 'not_connected',
            in_array($key, ['w', 'wn', 'wrong', 'wrongnumber', 'wrongno', 'invalidnumber'], true) => 'wrong_number',
            in_array($key, ['poweredoff', 'poweroff', 'switchedoff', 'switchoff', 'phoneswitchedoff', 'phonepoweredoff'], true) => 'powered_off',
            str_contains($key, 'notavailable') => 'person_not_available',
            str_contains($key, 'notgo') || str_contains($key, 'didntgo') || str_contains($key, 'notvisit') => 'did_not_visit',
            default => 'other',
        };
    }

    // The visit's day (Y-m-d) from DATE as saved, for the date filter, or null when it is not a day:
    // 13-02-2026 (an Excel date, day first), 20260213, or text such as 2/13/2026 0:11, read month first as the
    // files are typed, unless its first part is over 12 (29/1/2025).
    public static function visitDay(?string $date): ?string
    {
        $date = trim((string) $date);

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $date, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $date, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^[a-z]*\s*(\d{1,2})\/(\d{1,2})\/(\d{4})\b/i', $date, $m)) {
            [$month, $day, $year] = (int) $m[1] > 12 ? [(int) $m[2], (int) $m[1], (int) $m[3]] : [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($month, $day, $year) && $year >= 2000 && $year <= 2100 ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(InitiativeFile::class, 'initiative_file_id');
    }

    // Shown partly hidden on screen and in downloads, as on the other call center pages.
    public function getPhoneShownAttribute(): ?string
    {
        return HonhaarCall::hide($this->phone, 4, 2);
    }

    public function getCallResultTextAttribute(): ?string
    {
        return self::RESULTS[$this->call_result] ?? null;
    }

    public function getFileNameAttribute(): ?string
    {
        return $this->relationLoaded('file') ? $this->file?->original_name : $this->file()->value('original_name');
    }
}
