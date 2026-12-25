<?php

namespace App\Services;

/*
 * QR code du billet, en mode octet, correction M.
 * Assez pour le code d'accès GRD-xxxx, sans bibliothèque externe.
 */
class TicketQr
{
    /* Capacités version 1 à 6, niveau M : données, blocs, octets de correction. */
    private const VERSIONS = [
        1 => ['data' => 16, 'blocks' => [[1, 16, 10]]],
        2 => ['data' => 28, 'blocks' => [[1, 28, 16]]],
        3 => ['data' => 44, 'blocks' => [[1, 44, 26]]],
        4 => ['data' => 64, 'blocks' => [[2, 32, 18]]],
        5 => ['data' => 86, 'blocks' => [[2, 43, 24]]],
        6 => ['data' => 108, 'blocks' => [[4, 27, 16]]],
    ];

    /* Centres des motifs d'alignement, à partir de la version 2. */
    private const ALIGN = [
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
    ];

    /** @var list<int> */
    private array $exp = [];

    /** @var list<int> */
    private array $log = [];

    public function __construct()
    {
        $this->buildGalois();
    }

    /* Image PNG du QR, modules noirs sur fond blanc. */
    public function png(string $text, int $scale = 8, int $margin = 2): string
    {
        $matrix = $this->matrix($text);
        $size = count($matrix);
        $side = ($size + $margin * 2) * $scale;
        $image = imagecreatetruecolor($side, $side);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 17, 17, 17);
        imagefilledrectangle($image, 0, 0, $side - 1, $side - 1, $white);

        for ($row = 0; $row < $size; $row++) {
            for ($col = 0; $col < $size; $col++) {
                if ($matrix[$row][$col] !== 1) {
                    continue;
                }
                $x = ($col + $margin) * $scale;
                $y = ($row + $margin) * $scale;
                imagefilledrectangle($image, $x, $y, $x + $scale - 1, $y + $scale - 1, $black);
            }
        }

        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    /**
     * Matrice du QR : 1 = module sombre.
     *
     * @return list<list<int>>
     */
    public function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = $this->versionFor(count($bytes));
        $data = $this->dataCodewords($bytes, self::VERSIONS[$version]['data']);
        $codewords = $this->interleave($data, self::VERSIONS[$version]['blocks']);
        $size = 21 + 4 * ($version - 1);

        $best = null;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $grid = $this->blank($size);
            $reserved = $this->blank($size);
            $this->drawFunctionPatterns($grid, $reserved, $version);
            $this->placeData($grid, $reserved, $codewords, $mask);
            $this->drawFormat($grid, $mask);
            $score = $this->penalty($grid);
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $grid;
            }
        }

        return $best ?? [];
    }

    /* Plus petite version qui contient le texte, terminateur et remplissage compris. */
    private function versionFor(int $length): int
    {
        foreach (self::VERSIONS as $version => $spec) {
            $needed = 4 + 8 + ($length * 8);
            if ($needed <= $spec['data'] * 8) {
                return $version;
            }
        }

        throw new \InvalidArgumentException('Le contenu du QR dépasse la capacité du billet.');
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function dataCodewords(array $bytes, int $capacity): array
    {
        $bits = '0100'.str_pad(decbin(count($bytes)), 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $byte) {
            $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }
        $limit = $capacity * 8;
        $bits .= str_repeat('0', min(4, $limit - strlen($bits)));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $words = [];
        foreach (str_split($bits, 8) as $chunk) {
            $words[] = bindec($chunk);
        }
        $pad = [0xEC, 0x11];
        $i = 0;
        while (count($words) < $capacity) {
            $words[] = $pad[$i % 2];
            $i++;
        }

        return $words;
    }

    /**
     * @param  list<int>  $data
     * @param  list<array{0:int,1:int,2:int}>  $blocks
     * @return list<int>
     */
    private function interleave(array $data, array $blocks): array
    {
        $groups = [];
        $offset = 0;
        foreach ($blocks as [$count, $dataCount, $ecCount]) {
            for ($n = 0; $n < $count; $n++) {
                $slice = array_slice($data, $offset, $dataCount);
                $offset += $dataCount;
                $groups[] = ['data' => $slice, 'ec' => $this->reedSolomon($slice, $ecCount)];
            }
        }

        $out = [];
        $maxData = max(array_map(fn (array $group) => count($group['data']), $groups));
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($groups as $group) {
                if (isset($group['data'][$i])) {
                    $out[] = $group['data'][$i];
                }
            }
        }
        $ecCount = count($groups[0]['ec']);
        for ($i = 0; $i < $ecCount; $i++) {
            foreach ($groups as $group) {
                $out[] = $group['ec'][$i];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    private function reedSolomon(array $data, int $ecCount): array
    {
        $generator = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $generator = $this->polyMul($generator, [1, $this->exp[$i]]);
        }

        $ecc = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $ecc[0];
            array_shift($ecc);
            $ecc[] = 0;
            if ($factor === 0) {
                continue;
            }
            for ($i = 0; $i < $ecCount; $i++) {
                $ecc[$i] ^= $this->mul($generator[$i + 1], $factor);
            }
        }

        return $ecc;
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return list<int>
     */
    private function polyMul(array $a, array $b): array
    {
        $out = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $av) {
            foreach ($b as $j => $bv) {
                $out[$i + $j] ^= $this->mul($av, $bv);
            }
        }

        return $out;
    }

    private function mul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return $this->exp[($this->log[$a] + $this->log[$b]) % 255];
    }

    private function buildGalois(): void
    {
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $this->exp[$i] = $x;
            $this->log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        $this->exp[255] = $this->exp[0];
    }

    /** @return list<list<int>> */
    private function blank(int $size): array
    {
        return array_fill(0, $size, array_fill(0, $size, 0));
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<int>>  $reserved
     */
    private function drawFunctionPatterns(array &$grid, array &$reserved, int $version): void
    {
        $size = count($grid);
        $this->finder($grid, $reserved, 0, 0);
        $this->finder($grid, $reserved, 0, $size - 7);
        $this->finder($grid, $reserved, $size - 7, 0);

        for ($i = 8; $i < $size - 8; $i++) {
            $bit = $i % 2 === 0 ? 1 : 0;
            $grid[6][$i] = $bit;
            $grid[$i][6] = $bit;
            $reserved[6][$i] = 1;
            $reserved[$i][6] = 1;
        }

        foreach (self::ALIGN[$version] ?? [] as $row) {
            foreach (self::ALIGN[$version] ?? [] as $col) {
                if ($reserved[$row][$col] === 1) {
                    continue;
                }
                $this->alignment($grid, $reserved, $row, $col);
            }
        }

        $grid[$size - 8][8] = 1;
        $reserved[$size - 8][8] = 1;

        for ($i = 0; $i < 9; $i++) {
            $reserved[8][$i] = 1;
            $reserved[$i][8] = 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = 1;
            $reserved[$size - 1 - $i][8] = 1;
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<int>>  $reserved
     */
    private function finder(array &$grid, array &$reserved, int $top, int $left): void
    {
        $size = count($grid);
        for ($row = -1; $row <= 7; $row++) {
            for ($col = -1; $col <= 7; $col++) {
                $r = $top + $row;
                $c = $left + $col;
                if ($r < 0 || $c < 0 || $r >= $size || $c >= $size) {
                    continue;
                }
                $onBorder = $row === -1 || $row === 7 || $col === -1 || $col === 7;
                $inRing = $row === 0 || $row === 6 || $col === 0 || $col === 6;
                $inCore = $row >= 2 && $row <= 4 && $col >= 2 && $col <= 4;
                $grid[$r][$c] = (! $onBorder && ($inRing || $inCore)) ? 1 : 0;
                $reserved[$r][$c] = 1;
            }
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<int>>  $reserved
     */
    private function alignment(array &$grid, array &$reserved, int $row, int $col): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $ring = max(abs($dy), abs($dx));
                $grid[$row + $dy][$col + $dx] = $ring !== 1 ? 1 : 0;
                $reserved[$row + $dy][$col + $dx] = 1;
            }
        }
    }

    /**
     * @param  list<list<int>>  $grid
     * @param  list<list<int>>  $reserved
     * @param  list<int>  $codewords
     */
    private function placeData(array &$grid, array $reserved, array $codewords, int $mask): void
    {
        $bits = '';
        foreach ($codewords as $word) {
            $bits .= str_pad(decbin($word), 8, '0', STR_PAD_LEFT);
        }
        $size = count($grid);
        $index = 0;
        $length = strlen($bits);
        $up = true;

        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $up ? $size - 1 - $step : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if ($reserved[$row][$c] === 1) {
                        continue;
                    }
                    $bit = $index < $length ? (int) $bits[$index] : 0;
                    $index++;
                    if ($this->maskBit($mask, $row, $c)) {
                        $bit ^= 1;
                    }
                    $grid[$row][$c] = $bit;
                }
            }
            $up = ! $up;
        }
    }

    private function maskBit(int $mask, int $row, int $col): bool
    {
        return match ($mask) {
            0 => ($row + $col) % 2 === 0,
            1 => $row % 2 === 0,
            2 => $col % 3 === 0,
            3 => ($row + $col) % 3 === 0,
            4 => (intdiv($row, 2) + intdiv($col, 3)) % 2 === 0,
            5 => (($row * $col) % 2) + (($row * $col) % 3) === 0,
            6 => (((($row * $col) % 2) + (($row * $col) % 3)) % 2) === 0,
            default => (((($row + $col) % 2) + (($row * $col) % 3)) % 2) === 0,
        };
    }

    /** @param  list<list<int>>  $grid */
    private function drawFormat(array &$grid, int $mask): void
    {
        $bits = $this->formatBits($mask);
        $size = count($grid);
        $positions = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        foreach ($positions as $i => [$row, $col]) {
            $grid[$row][$col] = (int) $bits[$i];
        }
        for ($i = 0; $i < 8; $i++) {
            $grid[$size - 1 - $i][8] = (int) $bits[$i];
        }
        for ($i = 8; $i < 15; $i++) {
            $grid[8][$size - 15 + $i] = (int) $bits[$i];
        }
    }

    /* 15 bits de format : niveau M (00) et masque, protégés par BCH. */
    private function formatBits(int $mask): string
    {
        $data = $mask; // niveau M = 00, donc les 2 bits hauts restent à 0
        $bits = $data << 10;
        $generator = 0x537;
        for ($i = 4; $i >= 0; $i--) {
            if (($bits >> ($i + 10)) & 1) {
                $bits ^= $generator << $i;
            }
        }
        $value = (($data << 10) | $bits) ^ 0x5412;

        return str_pad(decbin($value), 15, '0', STR_PAD_LEFT);
    }

    /** @param  list<list<int>>  $grid */
    private function penalty(array $grid): int
    {
        $size = count($grid);
        $score = 0;

        for ($row = 0; $row < $size; $row++) {
            $score += $this->runPenalty($grid[$row]);
            $column = [];
            for ($col = 0; $col < $size; $col++) {
                $column[] = $grid[$col][$row];
            }
            $score += $this->runPenalty($column);
        }

        for ($row = 0; $row < $size - 1; $row++) {
            for ($col = 0; $col < $size - 1; $col++) {
                $sum = $grid[$row][$col] + $grid[$row][$col + 1] + $grid[$row + 1][$col] + $grid[$row + 1][$col + 1];
                if ($sum === 0 || $sum === 4) {
                    $score += 3;
                }
            }
        }

        $dark = 0;
        foreach ($grid as $row) {
            $dark += array_sum($row);
        }
        $percent = ($dark * 100) / ($size * $size);
        $score += (int) (abs($percent - 50) / 5) * 10;

        return $score;
    }

    /** @param  list<int>  $line */
    private function runPenalty(array $line): int
    {
        $score = 0;
        $run = 1;
        $length = count($line);
        for ($i = 1; $i <= $length; $i++) {
            if ($i < $length && $line[$i] === $line[$i - 1]) {
                $run++;

                continue;
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
            $run = 1;
        }

        $pattern = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
        $reverse = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
        for ($i = 0; $i <= $length - 11; $i++) {
            $slice = array_slice($line, $i, 11);
            if ($slice === $pattern || $slice === $reverse) {
                $score += 40;
            }
        }

        return $score;
    }
}
