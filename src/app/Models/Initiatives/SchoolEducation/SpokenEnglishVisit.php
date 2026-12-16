<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

// One row of our visit file for the Spoken English Programme: a school's training sessions, students registered
// and present, and their average English score. A school listed twice in the file has two rows (entry 1 and 2).
class SpokenEnglishVisit extends Model
{
    protected $table = 'spoken_english_initiative_pef';

    protected function casts(): array
    {
        return [
            'entry' => 'integer',
            'source_sr' => 'integer',
            'training_sessions_completed' => 'integer',
            'registered_students' => 'integer',
            'present_students' => 'integer',
            'visited_at' => 'date',
        ];
    }

    // The share present is kept as the file has it (0.39 for 39%). These show it the way people read it.

    // 39.25, for the records table and the map's Excel download (shown there as 39%).
    protected function presentStudentsPercent(): Attribute
    {
        return Attribute::get(fn () => $this->present_students_share === null ? null : (float) $this->present_students_share * 100);
    }

    // "39.2%", for a visit's details.
    protected function presentStudentsPercentText(): Attribute
    {
        return Attribute::get(fn () => $this->present_students_share === null ? null : number_format((float) $this->present_students_share * 100, 1).'%');
    }

    // "39.247312%", for the records CSV: uploaded again, it reads back as the same share.
    protected function presentStudentsShareCsv(): Attribute
    {
        return Attribute::get(fn () => $this->present_students_share === null ? null : self::plain((float) $this->present_students_share * 100).'%');
    }

    // "9.58", the average score without the table's trailing zeros.
    protected function averageScoreText(): Attribute
    {
        return Attribute::get(fn () => $this->average_score === null ? null : self::plain((float) $this->average_score));
    }

    private static function plain(float $value): string
    {
        return rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');
    }
}
