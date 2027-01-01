<?php

namespace Tests\Feature;

use App\Models\User;
use Mockery;
use Modules\Protocol\Authorization\ProtocolRequestAccess;
use Modules\Protocol\Entities\ProtocolRequest;
use Tests\TestCase;

class ProtocolRequestViewRuleTest extends TestCase
{
    public function test_only_owner_and_approver_see_a_request_without_staff_permission(): void
    {
        $request = (new ProtocolRequest())->forceFill(['user_id' => 1, 'recommended_to_id' => 2, 'request_type' => 'vehicle']);

        foreach ([1 => true, 2 => true, 3 => false] as $id => $expected) {
            $user = Mockery::mock(User::class);
            $user->shouldReceive('getKey')->andReturn($id);
            $user->shouldReceive('getAttribute')->with('user_id')->andReturn(null);
            $user->shouldReceive('getAttribute')->with('user_category')->andReturn('E');
            $user->shouldReceive('can')->andReturn(false);

            $this->assertSame($expected, ProtocolRequestAccess::canView($user, $request));
        }
    }
}
