<?php

namespace Tests\Unit;

use App\Support\AfghanistanPlaces;
use PHPUnit\Framework\TestCase;

class AfghanistanPlacesTest extends TestCase
{
    public function test_provinces_districts_and_villages_follow_each_other(): void
    {
        $this->assertCount(34, AfghanistanPlaces::provinces());
        $this->assertArrayHasKey('کابل', AfghanistanPlaces::provinces());
        $this->assertArrayHasKey('پغمان', AfghanistanPlaces::districts('کابل'));
        $this->assertArrayHasKey('بادام قول', AfghanistanPlaces::villages('کابل', 'پغمان'));
        $this->assertSame([], AfghanistanPlaces::districts('nowhere'));
        $this->assertSame([], AfghanistanPlaces::villages('کابل', null));
        $this->assertArrayNotHasKey('پغمان', AfghanistanPlaces::districts('هرات'));
    }
}
