<?php

namespace App\Services;

/**
 * Perhitungan warna tema panel: menurunkan warna mode gelap dari warna mode terang.
 *
 * Dihitung di ruang warna OKLCH (perseptual) supaya warna terang maupun gelap meredup
 * dengan rasa yang sama: kecerahan (L) diturunkan sebesar intensitas, kepekatan (C)
 * diredam setengahnya agar warna tidak menyala di latar gelap, dan rona (h) tetap.
 */
class WarnaTema
{
    /**
     * Warna mode gelap dalam hex `#rrggbb`, `null` bila warna asal tidak dikenali.
     *
     * @param  string  $warna  Kode hex (`#rgb`/`#rrggbb`) atau `oklch(L C h)` seperti palet Filament.
     * @param  int  $intensitas  0 = sama dengan mode terang, 100 = hitam.
     */
    public static function modeGelap(string $warna, int $intensitas): ?string
    {
        $oklch = static::keOklch($warna);

        if ($oklch === null) {
            return null;
        }

        $faktor = max(0, min(100, $intensitas)) / 100;
        [$l, $c, $h] = $oklch;

        return static::oklchKeHex($l * (1 - $faktor), $c * (1 - $faktor / 2), $h);
    }

    /**
     * Warna apa pun yang dikenali, dinormalkan ke hex `#rrggbb`.
     */
    public static function keHex(string $warna): ?string
    {
        $oklch = static::keOklch($warna);

        return $oklch === null ? null : static::oklchKeHex(...$oklch);
    }

    /**
     * @return array{0: float, 1: float, 2: float}|null [L 0–1, C, h derajat]
     */
    protected static function keOklch(string $warna): ?array
    {
        $warna = strtolower(trim($warna));

        if (preg_match('/^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)/', $warna, $cocok) === 1) {
            $l = (float) $cocok[1];

            return [$cocok[2] === '%' ? $l / 100 : $l, (float) $cocok[3], (float) $cocok[4]];
        }

        if (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/', $warna, $cocok) !== 1) {
            return null;
        }

        $digit = strlen($cocok[1]) === 3
            ? $cocok[1][0].$cocok[1][0].$cocok[1][1].$cocok[1][1].$cocok[1][2].$cocok[1][2]
            : $cocok[1];

        [$r, $g, $b] = array_map(
            static function (string $pasangan): float {
                $nilai = hexdec($pasangan) / 255;

                return $nilai <= 0.04045 ? $nilai / 12.92 : (($nilai + 0.055) / 1.055) ** 2.4;
            },
            str_split($digit, 2),
        );

        $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
        $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
        $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;

        [$l, $m, $s] = [$l ** (1 / 3), $m ** (1 / 3), $s ** (1 / 3)];

        $terang = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        $hue = rad2deg(atan2($bb, $a));

        return [$terang, sqrt($a ** 2 + $bb ** 2), $hue < 0 ? $hue + 360 : $hue];
    }

    /**
     * OKLCH ke hex. Warna di luar gamut sRGB (sering terjadi pada warna gelap yang pekat)
     * kepekatannya diturunkan sampai muat, bukan dipotong per kanal — pemotongan per kanal
     * menggeser rona, mis. biru gelap berubah keunguan.
     */
    protected static function oklchKeHex(float $l, float $c, float $h): string
    {
        $l = max(0.0, min(1.0, $l));
        $linear = static::oklchKeLinear($l, $c, $h);

        if (! static::dalamGamut($linear)) {
            [$bawah, $atas] = [0.0, $c];

            for ($i = 0; $i < 20; $i++) {
                $tengah = ($bawah + $atas) / 2;
                static::dalamGamut(static::oklchKeLinear($l, $tengah, $h)) ? $bawah = $tengah : $atas = $tengah;
            }

            $linear = static::oklchKeLinear($l, $bawah, $h);
        }

        return '#'.implode('', array_map(
            static function (float $kanal): string {
                $kanal = max(0.0, min(1.0, $kanal));
                $srgb = $kanal <= 0.0031308 ? 12.92 * $kanal : 1.055 * ($kanal ** (1 / 2.4)) - 0.055;

                return str_pad(dechex((int) round(max(0.0, min(1.0, $srgb)) * 255)), 2, '0', STR_PAD_LEFT);
            },
            $linear,
        ));
    }

    /**
     * @return array{0: float, 1: float, 2: float} kanal sRGB linear (belum dibatasi)
     */
    protected static function oklchKeLinear(float $l, float $c, float $h): array
    {
        $a = $c * cos(deg2rad($h));
        $b = $c * sin(deg2rad($h));

        $l1 = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m1 = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s1 = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l1 - 3.3077115913 * $m1 + 0.2309699292 * $s1,
            -1.2684380046 * $l1 + 2.6097574011 * $m1 - 0.3413193965 * $s1,
            -0.0041960863 * $l1 - 0.7034186147 * $m1 + 1.7076147010 * $s1,
        ];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $linear
     */
    protected static function dalamGamut(array $linear): bool
    {
        foreach ($linear as $kanal) {
            if ($kanal < -0.0001 || $kanal > 1.0001) {
                return false;
            }
        }

        return true;
    }
}
