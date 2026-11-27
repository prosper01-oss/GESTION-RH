<?php

namespace Tests\Unit;

use App\Services\Pointage\QrCode;
use PHPUnit\Framework\TestCase;

class QrCodeTest extends TestCase
{
    /**
     * Chaînes de format normalisées du niveau M, indexées par masque (ISO/IEC 18004, tableau C.1).
     */
    private const FORMAT_M = [
        '101010000010010', '101000100100101', '101111001111100', '101101101001011',
        '100010111111001', '100000011001110', '100111110010111', '100101010100000',
    ];

    public function test_reed_solomon_matches_the_reference_example(): void
    {
        $data = [32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17];

        $this->assertSame([196, 35, 39, 119, 235, 215, 231, 226, 93, 23], QrCode::reedSolomon($data, 10));
    }

    public function test_a_badge_payload_fits_in_a_version_4_symbol(): void
    {
        $matrix = QrCode::matrix('OMIT-B1:'.str_repeat('a', 40));

        $this->assertCount(33, $matrix);
        $this->assertCount(33, $matrix[0]);
    }

    public function test_finder_patterns_and_both_format_copies_are_valid(): void
    {
        $matrix = QrCode::matrix('OMIT-B1:Zq8x3LmP0aB7cD9eF2gH4iJ6kL8mN0pQ2rS4tU6v');
        $size = count($matrix);

        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$centerX, $centerY]) {
            for ($dy = -3; $dy <= 3; $dy++) {
                for ($dx = -3; $dx <= 3; $dx++) {
                    $this->assertSame(max(abs($dx), abs($dy)) !== 2, $matrix[$centerY + $dy][$centerX + $dx]);
                }
            }
        }

        $bit = fn (bool $dark): string => $dark ? '1' : '0';
        $first = implode('', array_map(fn (int $column) => $bit($matrix[8][$column]), [0, 1, 2, 3, 4, 5, 7, 8]))
            .implode('', array_map(fn (int $row) => $bit($matrix[$row][8]), [7, 5, 4, 3, 2, 1, 0]));
        $second = implode('', array_map(fn (int $row) => $bit($matrix[$row][8]), range($size - 1, $size - 7)))
            .implode('', array_map(fn (int $column) => $bit($matrix[8][$column]), range($size - 8, $size - 1)));

        $this->assertContains($first, self::FORMAT_M);
        $this->assertSame($first, $second);
        $this->assertTrue($matrix[$size - 8][8], 'Module sombre fixe');
    }

    public function test_svg_and_png_outputs_are_images(): void
    {
        $this->assertStringStartsWith('<svg', QrCode::svg('OMIT-B1:test'));
        $this->assertStringStartsWith("\x89PNG", QrCode::png('OMIT-B1:test'));
    }
}
