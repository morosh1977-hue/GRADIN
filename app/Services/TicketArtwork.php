<?php

namespace App\Services;

/*
 * Dessin du billet : photo du sport à gauche, talon siège / QR / code-barres à droite.
 * Le PNG est ensuite posé dans le PDF téléchargé.
 */
class TicketArtwork
{
    private const WIDTH = 1600;

    private const HEIGHT = 620;

    public function __construct(private TicketQr $qr) {}

    /**
     * @param  array{
     *     sport: string,
     *     title: string,
     *     subtitle: string,
     *     match: string,
     *     date: string,
     *     time: string,
     *     place: string,
     *     seat: string,
     *     row: string,
     *     gate: string,
     *     code: string,
     *     photo: string
     * }  $ticket
     */
    public function png(array $ticket): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($image, true);
        $page = imagecolorallocate($image, 18, 16, 14);
        imagefilledrectangle($image, 0, 0, self::WIDTH - 1, self::HEIGHT - 1, $page);

        $left = 36;
        $top = 28;
        $right = self::WIDTH - 36;
        $bottom = self::HEIGHT - 28;
        $stub = $right - 292;
        $accent = $this->accent($ticket['sport']);

        $this->paintPhoto($image, $ticket['photo'], $left, $top, $stub, $bottom);
        $this->shade($image, $left, $top, $stub, $bottom);
        $this->stripe($image, $left, $top, $bottom, $accent);
        $this->cornerMask($image, $left, $top, $right, $bottom, $page);
        $this->paintCopy($image, $ticket, $accent);
        $this->paintStub($image, $ticket, $stub, $top, $right, $bottom, $page);

        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    /** @return array{0:int,1:int,2:int} */
    private function accent(string $sport): array
    {
        return match ($sport) {
            'basket' => [241, 90, 34],
            'tennis' => [156, 204, 62],
            'ufc' => [214, 32, 39],
            default => [212, 175, 55],
        };
    }

    private function paintPhoto(\GdImage $image, string $path, int $left, int $top, int $right, int $bottom): void
    {
        $boxW = $right - $left;
        $boxH = $bottom - $top;
        $fallback = imagecolorallocate($image, 28, 32, 40);
        imagefilledrectangle($image, $left, $top, $right, $bottom, $fallback);
        if (! is_file($path)) {
            return;
        }

        $source = @imagecreatefromjpeg($path);
        if ($source === false) {
            return;
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $scale = max($boxW / $srcW, $boxH / $srcH);
        $cropW = (int) round($boxW / $scale);
        $cropH = (int) round($boxH / $scale);
        $srcX = (int) max(0, ($srcW - $cropW) * 0.62);
        $srcY = (int) max(0, ($srcH - $cropH) / 2);
        imagecopyresampled($image, $source, $left, $top, $srcX, $srcY, $boxW, $boxH, $cropW, $cropH);
        imagedestroy($source);
    }

    private function shade(\GdImage $image, int $left, int $top, int $right, int $bottom): void
    {
        $width = $right - $left;
        for ($x = 0; $x < $width; $x++) {
            $t = $x / max(1, $width - 1);
            $opacity = 0.78 - (0.42 * $t);
            $alpha = (int) round(127 * (1 - $opacity));
            $color = imagecolorallocatealpha($image, 8, 10, 14, max(0, min(127, $alpha)));
            imageline($image, $left + $x, $top, $left + $x, $bottom, $color);
        }
    }

    /** @param  array{0:int,1:int,2:int}  $accent */
    private function stripe(\GdImage $image, int $left, int $top, int $bottom, array $accent): void
    {
        $color = imagecolorallocate($image, $accent[0], $accent[1], $accent[2]);
        $deep = imagecolorallocate($image, (int) ($accent[0] * 0.55), (int) ($accent[1] * 0.55), (int) ($accent[2] * 0.55));
        imagefilledpolygon($image, [
            $left, $top,
            $left + 78, $top,
            $left + 18, $bottom,
            $left, $bottom,
        ], $color);
        imagefilledpolygon($image, [
            $left + 78, $top,
            $left + 104, $top,
            $left + 44, $bottom,
            $left + 18, $bottom,
        ], $deep);
    }

    private function cornerMask(\GdImage $image, int $left, int $top, int $right, int $bottom, int $page): void
    {
        $radius = 28;
        foreach ([[$left, $top, 1, 1], [$right, $top, -1, 1], [$left, $bottom, 1, -1], [$right, $bottom, -1, -1]] as [$cx, $cy, $sx, $sy]) {
            for ($y = 0; $y <= $radius; $y++) {
                for ($x = 0; $x <= $radius; $x++) {
                    if (($x * $x) + ($y * $y) <= $radius * $radius) {
                        continue;
                    }
                    imagesetpixel($image, $cx + ($sx * $x) - ($sx < 0 ? 1 : 0), $cy + ($sy * $y) - ($sy < 0 ? 1 : 0), $page);
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $ticket
     * @param  array{0:int,1:int,2:int}  $accent
     */
    private function paintCopy(\GdImage $image, array $ticket, array $accent): void
    {
        $white = imagecolorallocate($image, 255, 255, 255);
        $muted = imagecolorallocate($image, 214, 214, 210);
        $gold = imagecolorallocate($image, $accent[0], $accent[1], $accent[2]);
        $bold = $this->font(true);
        $regular = $this->font(false);

        $this->mark($image, $ticket['sport'], 168, 92, $gold);
        imagettftext($image, 54, 0, 156, 188, $white, $bold, $ticket['title']);
        imagettftext($image, 16, 0, 160, 222, $muted, $regular, $ticket['subtitle']);
        imagettftext($image, 18, 0, 160, 268, $white, $bold, $this->fit($ticket['match'], $bold, 18, 760));

        $date = $this->fit($ticket['date'], $bold, 18, 520);
        $this->meta($image, 160, 330, 'DATE', $date, $bold, $regular, $white, $muted);
        $timeX = 160 + max(250, $this->textWidth($date, $bold, 18) + 48);
        $this->meta($image, $timeX, 330, 'HEURE', $ticket['time'] !== '' ? $ticket['time'] : '—', $bold, $regular, $white, $muted);
        $this->meta($image, 160, 430, 'LIEU', $this->fit($ticket['place'], $bold, 18, 700), $bold, $regular, $white, $muted);
        imagettftext($image, 13, 0, 160, 530, $muted, $regular, 'GRADIN  ·  '.$ticket['code']);
    }

    private function mark(\GdImage $image, string $sport, int $cx, int $cy, int $color): void
    {
        imageellipse($image, $cx, $cy, 46, 46, $color);
        imageellipse($image, $cx, $cy, 44, 44, $color);
        if ($sport === 'basket') {
            imageline($image, $cx - 16, $cy, $cx + 16, $cy, $color);
            imageline($image, $cx, $cy - 16, $cx, $cy + 16, $color);
            imagearc($image, $cx, $cy, 28, 28, 200, 340, $color);
        } elseif ($sport === 'tennis') {
            imagearc($image, $cx - 4, $cy, 22, 30, 40, 320, $color);
            imagearc($image, $cx + 4, $cy, 22, 30, 220, 140, $color);
        } elseif ($sport === 'ufc') {
            imagefilledpolygon($image, [$cx, $cy - 14, $cx + 14, $cy, $cx, $cy + 14, $cx - 14, $cy], $color);
        } else {
            imageellipse($image, $cx, $cy, 18, 18, $color);
            imageline($image, $cx - 18, $cy, $cx + 18, $cy, $color);
            imageline($image, $cx, $cy - 18, $cx, $cy + 18, $color);
        }
    }

    private function meta(\GdImage $image, int $x, int $y, string $label, string $value, string $bold, string $regular, int $white, int $muted): void
    {
        imagettftext($image, 11, 0, $x, $y, $muted, $regular, $label);
        imagettftext($image, 18, 0, $x, $y + 32, $white, $bold, $value);
    }

    /**
     * @param  array<string, string>  $ticket
     */
    private function paintStub(\GdImage $image, array $ticket, int $stub, int $top, int $right, int $bottom, int $page): void
    {
        $cream = imagecolorallocate($image, 244, 240, 232);
        $ink = imagecolorallocate($image, 28, 26, 24);
        $muted = imagecolorallocate($image, 110, 104, 96);
        $line = imagecolorallocate($image, 196, 188, 176);
        imagefilledrectangle($image, $stub, $top, $right, $bottom, $cream);

        $bold = $this->font(true);
        $regular = $this->font(false);
        $cx = (int) (($stub + $right) / 2);

        imagettftext($image, 12, 0, $stub + 78, $top + 48, $muted, $regular, 'SIÈGE');
        $this->centered($image, 42, $top + 104, $ticket['seat'], $ink, $bold, $cx);

        imagettftext($image, 11, 0, $stub + 42, $top + 150, $muted, $regular, 'RANG');
        imagettftext($image, 11, 0, $stub + 168, $top + 150, $muted, $regular, 'PORTE');
        imagettftext($image, 22, 0, $stub + 42, $top + 180, $ink, $bold, $ticket['row']);
        imagettftext($image, 22, 0, $stub + 168, $top + 180, $ink, $bold, $ticket['gate']);

        $qr = imagecreatefromstring($this->qr->png('GRADIN|'.$ticket['code'].'|'.$ticket['seat'].'|'.$ticket['row'].'|'.$ticket['gate'], 5, 2));
        if ($qr !== false) {
            $qw = imagesx($qr);
            imagecopy($image, $qr, $cx - (int) ($qw / 2), $top + 206, 0, 0, $qw, imagesy($qr));
            imagedestroy($qr);
        }

        $this->barcode($image, $ticket['code'], $stub + 28, $bottom - 78, $right - $stub - 56, 42, $ink);
        $this->centered($image, 11, $bottom - 22, $ticket['code'], $muted, $regular, $cx);

        imageline($image, $stub, $top + 18, $stub, $bottom - 18, $line);
        for ($y = $top + 28; $y < $bottom - 16; $y += 16) {
            imagefilledellipse($image, $stub, $y, 7, 7, $page);
        }
        imagefilledellipse($image, $stub, $top, 34, 34, $page);
        imagefilledellipse($image, $stub, $bottom, 34, 34, $page);
    }

    /* Police embarquée, pour que le billet se dessine aussi hors Linux. */
    private function font(bool $bold): string
    {
        $name = $bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf';
        $bundled = resource_path('fonts/'.$name);
        if (is_file($bundled)) {
            return $bundled;
        }

        $system = '/usr/share/fonts/truetype/dejavu/'.$name;
        if (is_file($system)) {
            return $system;
        }

        throw new \RuntimeException('Police du billet introuvable : '.$name);
    }

    private function centered(\GdImage $image, int $size, int $y, string $text, int $color, string $font, int $cx): void
    {
        $box = imagettfbbox($size, 0, $font, $text);
        $width = abs(($box[2] ?? 0) - ($box[0] ?? 0));
        imagettftext($image, $size, 0, $cx - (int) ($width / 2), $y, $color, $font, $text);
    }

    private function fit(string $text, string $font, int $size, int $max): string
    {
        if ($this->textWidth($text, $font, $size) <= $max) {
            return $text;
        }
        $cut = $text;
        while ($cut !== '' && $this->textWidth($cut.'…', $font, $size) > $max) {
            $cut = mb_substr($cut, 0, -1);
        }

        return $cut.'…';
    }

    private function textWidth(string $text, string $font, int $size): int
    {
        $box = imagettfbbox($size, 0, $font, $text);

        return abs(($box[2] ?? 0) - ($box[0] ?? 0));
    }

    /* Code-barres Code 128 B du code billet, lisible à l'entrée. */
    private function barcode(\GdImage $image, string $text, int $x, int $y, int $width, int $height, int $ink): void
    {
        $patterns = $this->code128();
        $codes = [104];
        $sum = 104;
        $chars = str_split($text);
        foreach ($chars as $i => $char) {
            $value = ord($char) - 32;
            if ($value < 0 || $value > 95) {
                $value = 0;
            }
            $codes[] = $value;
            $sum += $value * ($i + 1);
        }
        $codes[] = $sum % 103;
        $codes[] = 106;

        $widths = '';
        foreach ($codes as $code) {
            $widths .= $patterns[$code];
        }

        $modules = 0;
        foreach (str_split($widths) as $widthDigit) {
            $modules += (int) $widthDigit;
        }
        $unit = max(1, intdiv($width, max(1, $modules)));
        $cursor = $x + (int) (($width - ($modules * $unit)) / 2);
        foreach (str_split($widths) as $index => $widthDigit) {
            $bar = (int) $widthDigit * $unit;
            if ($index % 2 === 0) {
                imagefilledrectangle($image, $cursor, $y, $cursor + $bar - 1, $y + $height, $ink);
            }
            $cursor += $bar;
        }
    }

    /** @return list<string> */
    private function code128(): array
    {
        return [
            '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
            '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
            '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
            '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
            '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
            '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
            '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
            '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
            '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
            '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
            '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
        ];
    }
}
