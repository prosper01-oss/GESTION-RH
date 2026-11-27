<?php

namespace App\Services\Pointage;

use InvalidArgumentException;

/**
 * Encodeur QR code autonome (ISO/IEC 18004) : mode octet, correction d'erreur M, versions 1 à 10.
 * Suffisant pour le contenu d'un badge (préfixe + jeton de 40 caractères), sans dépendance externe.
 */
class QrCode
{
    /**
     * Par version : [codewords de correction par bloc, [nombre de blocs, codewords de données par bloc]...] (niveau M).
     *
     * @var array<int, array{0: int, 1: list<array{0: int, 1: int}>}>
     */
    private const BLOCKS = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    /**
     * @var array<int, list<int>>
     */
    private const ALIGNMENT_POSITIONS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /** @var list<int> */
    private static array $exp = [];

    /** @var list<int> */
    private static array $log = [];

    private int $size;

    /** @var list<list<bool>> */
    private array $modules = [];

    /** @var list<list<bool>> */
    private array $reserved = [];

    /**
     * Matrice des modules (true = noir), indexée [ligne][colonne].
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $data): array
    {
        return (new self)->encode($data);
    }

    /**
     * Image SVG du QR code, zone de silence de 4 modules comprise.
     */
    public static function svg(string $data, int $pixelSize = 240): string
    {
        $matrix = self::matrix($data);
        $count = count($matrix);
        $viewBox = $count + 8;
        $path = '';

        foreach ($matrix as $row => $cells) {
            foreach ($cells as $column => $dark) {
                if ($dark) {
                    $path .= 'M'.($column + 4).' '.($row + 4).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$pixelSize.'" height="'.$pixelSize.'" viewBox="0 0 '.$viewBox.' '.$viewBox.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    /**
     * Image PNG (GD) du QR code, pour les documents PDF.
     */
    public static function png(string $data, int $moduleSize = 8): string
    {
        $matrix = self::matrix($data);
        $side = (count($matrix) + 8) * $moduleSize;
        $image = imagecreate($side, $side);
        imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);

        foreach ($matrix as $row => $cells) {
            foreach ($cells as $column => $dark) {
                if ($dark) {
                    $x = ($column + 4) * $moduleSize;
                    $y = ($row + 4) * $moduleSize;
                    imagefilledrectangle($image, $x, $y, $x + $moduleSize - 1, $y + $moduleSize - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * Codewords de correction Reed-Solomon (exposé pour les tests).
     *
     * @param  list<int>  $data
     * @return list<int>
     */
    public static function reedSolomon(array $data, int $degree): array
    {
        self::initGaloisField();

        $generator = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($generator) + 1, 0);
            foreach ($generator as $j => $coefficient) {
                $next[$j] ^= $coefficient;
                $next[$j + 1] ^= self::multiply($coefficient, self::$exp[$i]);
            }
            $generator = $next;
        }

        $remainder = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;
            for ($j = 0; $j < $degree; $j++) {
                $remainder[$j] ^= self::multiply($generator[$j + 1], $factor);
            }
        }

        return $remainder;
    }

    /**
     * @return list<list<bool>>
     */
    private function encode(string $data): array
    {
        $version = $this->chooseVersion(strlen($data));
        $this->size = $version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->reserved = $this->modules;

        $this->drawFunctionPatterns($version);
        $this->placeData($this->codewords($data, $version), $version);

        $best = null;
        $bestPenalty = PHP_INT_MAX;
        $unmasked = $this->modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $this->modules = $unmasked;
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $penalty = $this->penalty();

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $this->modules;
            }
        }

        return $best;
    }

    private function chooseVersion(int $length): int
    {
        foreach (self::BLOCKS as $version => [, $groups]) {
            $capacity = array_sum(array_map(fn (array $group): int => $group[0] * $group[1], $groups));
            $headerBits = 4 + ($version < 10 ? 8 : 16);

            if ($headerBits + $length * 8 <= $capacity * 8) {
                return $version;
            }
        }

        throw new InvalidArgumentException('Contenu trop long pour un QR code de version 10.');
    }

    /**
     * Données, bourrage, correction d'erreur et entrelacement des blocs.
     *
     * @return list<int>
     */
    private function codewords(string $data, int $version): array
    {
        [$eccPerBlock, $groups] = self::BLOCKS[$version];
        $capacity = array_sum(array_map(fn (array $group): int => $group[0] * $group[1], $groups));

        $bits = '0100'.str_pad(decbin(strlen($data)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($data) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);

        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0; count($bytes) < $capacity; $pad++) {
            $bytes[] = $pad % 2 === 0 ? 0xEC : 0x11;
        }

        $dataBlocks = [];
        $eccBlocks = [];
        $offset = 0;
        foreach ($groups as [$blockCount, $blockLength]) {
            for ($i = 0; $i < $blockCount; $i++) {
                $block = array_slice($bytes, $offset, $blockLength);
                $offset += $blockLength;
                $dataBlocks[] = $block;
                $eccBlocks[] = self::reedSolomon($block, $eccPerBlock);
            }
        }

        $result = [];
        $longest = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $longest; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            foreach ($eccBlocks as $block) {
                $result[] = $block[$i];
            }
        }

        return $result;
    }

    private function drawFunctionPatterns(int $version): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }

        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);

        $positions = self::ALIGNMENT_POSITIONS[$version];
        $last = count($positions) - 1;
        foreach ($positions as $i => $x) {
            foreach ($positions as $j => $y) {
                $overlapsFinder = ($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0);
                if (! $overlapsFinder) {
                    $this->drawAlignment($x, $y);
                }
            }
        }

        // Zones du format réservées ; elles sont écrites après le choix du masque.
        $this->drawFormatBits(0);

        if ($version >= 7) {
            $remainder = $version;
            for ($i = 0; $i < 12; $i++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
            }
            $bits = ($version << 12) | $remainder;

            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $this->size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->setFunction($a, $b, $dark);
                $this->setFunction($b, $a, $dark);
            }
        }
    }

    private function drawFinder(int $centerX, int $centerY): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $centerX + $dx;
                $y = $centerY + $dy;
                if ($x < 0 || $y < 0 || $x >= $this->size || $y >= $this->size) {
                    continue;
                }
                $distance = max(abs($dx), abs($dy));
                $this->setFunction($x, $y, $distance !== 2 && $distance !== 4);
            }
        }
    }

    private function drawAlignment(int $centerX, int $centerY): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunction($centerX + $dx, $centerY + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    /**
     * Niveau M (bits 00) et masque, protégés par un code BCH, en deux exemplaires.
     */
    private function drawFormatBits(int $mask): void
    {
        $data = (0b00 << 3) | $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }

        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $this->size - 8, true);
    }

    /**
     * Placement en zigzag par paires de colonnes, de droite à gauche, en sautant la colonne de synchronisation.
     *
     * @param  list<int>  $codewords
     */
    private function placeData(array $codewords, int $version): void
    {
        $totalBits = count($codewords) * 8;
        $index = 0;

        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vertical : $vertical;

                    if ($this->reserved[$y][$x]) {
                        continue;
                    }

                    // Les bits de reste (versions 2 à 6) sont laissés à 0.
                    if ($index < $totalBits) {
                        $this->modules[$y][$x] = (($codewords[$index >> 3] >> (7 - ($index & 7))) & 1) === 1;
                        $index++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->reserved[$y][$x]) {
                    continue;
                }

                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
                };

                if ($invert) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    /**
     * Pénalités de la norme (suites, blocs 2×2, motifs de repérage, équilibre noir/blanc).
     */
    private function penalty(): int
    {
        $penalty = 0;
        $size = $this->size;
        $columns = [];
        for ($x = 0; $x < $size; $x++) {
            $columns[] = array_column($this->modules, $x);
        }

        foreach ([$this->modules, $columns] as $lines) {
            foreach ($lines as $line) {
                $run = 1;
                for ($i = 1; $i <= $size; $i++) {
                    if ($i < $size && $line[$i] === $line[$i - 1]) {
                        $run++;

                        continue;
                    }
                    if ($run >= 5) {
                        $penalty += 3 + ($run - 5);
                    }
                    $run = 1;
                }

                $pattern = implode('', array_map(fn (bool $dark): string => $dark ? '1' : '0', $line));
                $penalty += 40 * (substr_count($pattern, '10111010000') + substr_count($pattern, '00001011101'));
            }
        }

        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $dark += $this->modules[$y][$x] ? 1 : 0;
                if ($x < $size - 1 && $y < $size - 1
                    && $this->modules[$y][$x] === $this->modules[$y][$x + 1]
                    && $this->modules[$y][$x] === $this->modules[$y + 1][$x]
                    && $this->modules[$y][$x] === $this->modules[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        $percent = $dark * 100 / ($size * $size);

        return $penalty + 10 * (int) floor(abs($percent - 50) / 5);
    }

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->reserved[$y][$x] = true;
    }

    private static function initGaloisField(): void
    {
        if (self::$exp !== []) {
            return;
        }

        $value = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $value;
            self::$log[$value] = $i;
            $value <<= 1;
            if ($value & 0x100) {
                $value ^= 0x11D;
            }
        }
    }

    private static function multiply(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return self::$exp[(self::$log[$a] + self::$log[$b]) % 255];
    }
}
