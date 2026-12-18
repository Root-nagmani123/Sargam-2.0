<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolRequest;
use Tests\TestCase;

class ProtocolRoomOverlapTest extends TestCase
{
    use DatabaseTransactions;

    public static function stays(): array
    {
        $day = fn (int $d, string $t = '00:00') => "2030-01-{$d} {$t}:00";

        return [
            'legacy shared day' => [[$day(10), $day(12)], [$day(12), $day(14)], true],
            'legacy apart' => [[$day(10), $day(12)], [$day(13), $day(14)], false],
            'timed on legacy day' => [[$day(10), $day(12)], [$day(12, '09:00'), $day(12, '18:00')], true],
            'timed after legacy' => [[$day(10), $day(12)], [$day(13, '09:00'), $day(13, '18:00')], false],
            'timed same day apart' => [[$day(10, '09:00'), $day(10, '12:00')], [$day(10, '14:00'), $day(10, '18:00')], false],
            'timed overlapping' => [[$day(10, '09:00'), $day(12, '12:00')], [$day(11, '09:00'), $day(13, '12:00')], true],
            'legacy on timed day' => [[$day(10, '09:00'), $day(10, '12:00')], [$day(10), $day(10)], true],
            'timed touching' => [[$day(10, '09:00'), $day(10, '12:00')], [$day(10, '12:00'), $day(10, '15:00')], true],
        ];
    }

    /** @dataProvider stays */
    public function test_room_overlap(array $existing, array $new, bool $booked): void
    {
        $room = DB::table('building_floor_room_mapping')->value('pk');
        if ($room === null) {
            $this->markTestSkipped('Needs one building_floor_room_mapping row.');
        }
        $first = $this->stay($existing);
        DB::table('protocol_guest_house_request_rooms')->insert([
            'guest_house_request_id' => $first->getKey(), 'building_floor_room_mapping_pk' => $room,
        ]);

        $this->assertSame($booked, in_array((int) $room, $this->stay($new)->bookedRoomIds(), true));
    }

    private function stay(array $dates): GuestHouseRequest
    {
        $id = DB::table('protocol_guest_houses')->insertGetId([
            'date_from' => $dates[0], 'date_to' => $dates[1], 'no_of_rooms' => 1,
        ]);
        $batch = DB::table('protocol_request_batches')->insertGetId(['employee_id' => 1]);
        DB::table('protocol_requests')->insert([
            'request_number' => uniqid('T'), 'batch_id' => $batch, 'request_type' => 'guesthouse',
            'requestable_id' => $id, 'requestable_type' => GuestHouseRequest::class,
            'employee_id' => 1, 'status' => ProtocolRequest::STATUS_APPROVED,
        ]);

        return GuestHouseRequest::findOrFail($id);
    }
}
