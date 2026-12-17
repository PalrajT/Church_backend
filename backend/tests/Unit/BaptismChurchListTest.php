<?php

namespace Tests\Unit;

use App\Models\Settings\BaptismChurchList;
use PHPUnit\Framework\TestCase;

class BaptismChurchListTest extends TestCase
{
    public function test_parse_churches_ids_supports_array_and_csv_string(): void
    {
        $this->assertSame([2, 3, 4], BaptismChurchList::parseChurchesIds([2, 3, 4]));
        $this->assertSame([2, 3, 4], BaptismChurchList::parseChurchesIds('2, 3, 4'));
        $this->assertSame([2, 3, 4], BaptismChurchList::parseChurchesIds('2,3,4,2,0,-1'));
        $this->assertSame([], BaptismChurchList::parseChurchesIds(null));
        $this->assertSame([], BaptismChurchList::parseChurchesIds(''));
    }
}
