<?php

namespace Tests\Unit;

use App\Dashboards\Initiatives\SchoolEducation\AdditionalClassroomsClassifier;
use PHPUnit\Framework\TestCase;

class AdditionalClassroomsClassifierTest extends TestCase
{
    private function items(?string $remark, ?string $response): array
    {
        return AdditionalClassroomsClassifier::items([['remark' => $remark, 'response' => $response]]);
    }

    public function test_numbered_points_are_paired_with_the_answer_of_the_same_number(): void
    {
        $items = $this->items(
            '1. A portion of the boundary wall was found damaged. 2. Washrooms were dirty. 3. No fire safety equipment was available.',
            '1. The damaged corner of the wall has been repaired. 2. Washrooms have been cleaned. 3. A fire extinguisher is now available.'
        );

        $this->assertCount(3, $items);
        $this->assertSame('A portion of the boundary wall was found damaged.', $items[0]['i']);
        $this->assertSame('The damaged corner of the wall has been repaired.', $items[0]['x']);
        $this->assertSame('Washrooms were dirty.', $items[1]['i']);
        $this->assertSame('Washrooms have been cleaned.', $items[1]['x']);
        $this->assertSame('A fire extinguisher is now available.', $items[2]['x']);
        $this->assertSame(['fixed', 'fixed', 'fixed'], array_column($items, 't'));
        $this->assertSame(['wall', 'clean', 'safety'], array_column($items, 'c'));
    }

    public function test_a_point_without_an_answer_of_its_number_is_not_answered(): void
    {
        $items = $this->items(
            '1. Construction was ongoing. 2. Washrooms were dirty. 3. One teacher was absent during the visit.',
            '1. The DEO has been directed to monitor the site. 2. Washrooms have been cleaned.'
        );

        $this->assertSame(['disputed', 'fixed', 'notans'], array_column($items, 't'));
        $this->assertNull($items[2]['x']);
    }

    public function test_a_response_that_is_not_numbered_is_shown_under_each_point(): void
    {
        $reply = 'The contractor has stopped working and the project was given to another contractor.';
        $items = $this->items('1. Work had stopped. 2. No labour was present.', $reply);

        $this->assertCount(2, $items);
        $this->assertSame([$reply, $reply], array_column($items, 'x'));
    }

    public function test_answers_numbered_past_the_last_point_stay_with_the_last_one(): void
    {
        $items = $this->items('1. Washrooms were dirty. 2. Classrooms were dirty.', '1. Cleaned daily. 2. Classrooms have been cleaned. 3. Photos attached.');

        $this->assertCount(2, $items);
        $this->assertSame('Classrooms have been cleaned. 3. Photos attached.', $items[1]['x']);
    }

    public function test_a_figure_inside_a_point_does_not_start_a_new_one(): void
    {
        $items = $this->items(
            '1. Work had been ongoing for 2.5 months but was slow. 2. Washrooms were dirty.',
            '1. Work has resumed. 2. Washrooms have been cleaned.'
        );

        $this->assertCount(2, $items);
        $this->assertSame('Work had been ongoing for 2.5 months but was slow.', $items[0]['i']);
    }

    public function test_a_remark_that_is_not_numbered_is_read_as_before(): void
    {
        $items = $this->items('Construction work had stopped.', 'Physical construction work has commenced.');

        $this->assertCount(1, $items);
        $this->assertSame('fixed', $items[0]['t']);
    }

    public function test_only_finished_work_counts_as_fixed(): void
    {
        $type = fn (string $reply) => $this->items('Washrooms were dirty.', $reply)[0]['t'];

        $this->assertSame('fixed', $type('The drain has been covered with concrete slabs.'));
        $this->assertSame('fixed', $type('Furniture has been arranged for all students.'));
        $this->assertSame('fixed', $type('The school boundary walls have been completed.'));
        $this->assertSame('fixed', $type('Classrooms have been thoroughly cleaned.'));
        $this->assertSame('disputed', $type('Cleanliness was reported as satisfactory. Materials remain in the construction area, which has been cordoned off.'));
        $this->assertSame('disputed', $type('The Head of School has been directed to ensure cleaning.'));
        $this->assertSame('disputed', $type('The missing boundary wall will be proposed for the next scheme.'));
        $this->assertSame('disputed', $type('Construction quality is being monitored by the consultant.'));
    }

    public function test_a_short_point_about_dirt_is_about_cleanliness(): void
    {
        $this->assertSame('clean', AdditionalClassroomsClassifier::topic('Classrooms were dirty.'));
    }
}
