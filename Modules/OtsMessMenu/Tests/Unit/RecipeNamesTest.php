<?php

namespace Modules\OtsMessMenu\Tests\Unit;

use Modules\OtsMessMenu\Support\RecipeNames;
use PHPUnit\Framework\TestCase;

class RecipeNamesTest extends TestCase
{
    public function test_it_reads_tagify_json(): void
    {
        $this->assertSame(['Poha', 'Tea'], RecipeNames::parse('[{"value":"Poha"},{"value":"Tea"}]')->all());
    }

    public function test_it_reads_comma_separated_text(): void
    {
        $this->assertSame(['Rice [Jain]', 'Dal'], RecipeNames::parse('Rice [Jain], Dal')->all());
    }
}
