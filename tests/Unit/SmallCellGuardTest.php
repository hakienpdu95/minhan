<?php

namespace Tests\Unit;

use App\Support\SmallCellGuard;
use PHPUnit\Framework\TestCase;

class SmallCellGuardTest extends TestCase
{
    public function test_hides_small_cells_and_blocks_subtraction(): void
    {
        $p = fn (array $c) => SmallCellGuard::protect($c, 5);

        $this->assertSame(['a' => 9, 'b' => 0], $p(['a' => 9, 'b' => 0]));
        $this->assertSame(['a' => 20, 'b' => null, 'c' => null], $p(['a' => 20, 'b' => 3, 'c' => 9]));      // ẩn thêm c
        $this->assertSame(['a' => 20, 'b' => null, 'c' => null], $p(['a' => 20, 'b' => 3, 'c' => 2]));      // tổng ẩn đủ 5
        $this->assertSame(['a' => null, 'b' => null, 'c' => null], $p(['a' => 20, 'b' => 1, 'c' => 1]));    // 1+1 lộ cả hai
        $this->assertSame([25 => null, 52 => null, 75 => 8], $p([25 => 4, 52 => 7, 75 => 8]));
        $this->assertSame([], $p([]));
    }
}
