<?php

namespace Tests\Unit;

use App\Support\IndustrySectorTree;
use PHPUnit\Framework\TestCase;

class IndustrySectorTreeTest extends TestCase
{
    private function dataset(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../../datafiles/industry_sectors.json'), true);
    }

    public function test_dataset_is_a_complete_five_level_tree(): void
    {
        $data = $this->dataset();

        $this->assertSame([], IndustrySectorTree::errors($data));
        // Dòng tổng của Phụ lục QĐ 36/2025/QĐ-TTg.
        $this->assertEquals(
            [1 => 22, 2 => 87, 3 => 259, 4 => 495, 5 => 743],
            array_count_values(array_column($data, 'level')),
        );
    }

    public function test_detects_missing_level_wrong_prefix_and_duplicate(): void
    {
        $data = $this->dataset();

        $withoutLevel4 = array_values(array_filter($data, fn ($s) => $s['code'] !== '0111'));
        $this->assertNotEmpty(IndustrySectorTree::errors($withoutLevel4));

        $skipsLevel = array_map(fn ($s) => $s['code'] === '01110' ? [...$s, 'parent_code' => '011'] : $s, $data);
        $this->assertStringContainsString('nhảy cấp', implode(' ', IndustrySectorTree::errors($skipsLevel)));

        $wrongPrefix = array_map(fn ($s) => $s['code'] === '01110' ? [...$s, 'parent_code' => '0112'] : $s, $data);
        $this->assertStringContainsString('không bắt đầu bằng mã cha', implode(' ', IndustrySectorTree::errors($wrongPrefix)));

        $this->assertStringContainsString('bị trùng', implode(' ', IndustrySectorTree::errors([...$data, $data[0]])));
    }
}
