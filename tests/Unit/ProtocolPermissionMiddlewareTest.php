<?php

namespace Tests\Unit;

use App\Http\Kernel;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class ProtocolPermissionMiddlewareTest extends TestCase
{
    public function test_permission_route_middleware_alias_is_registered(): void
    {
        $kernel = app(Kernel::class);

        $property = new \ReflectionProperty($kernel, 'routeMiddleware');
        $property->setAccessible(true);
        $aliases = $property->getValue($kernel);

        $this->assertSame(PermissionMiddleware::class, $aliases['permission']);
    }
}
