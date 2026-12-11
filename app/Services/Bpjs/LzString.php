<?php

namespace App\Services\Bpjs;

/**
 * Port LZString (pieroxy/lz-string) untuk varian "EncodedURIComponent",
 * format kompresi yang dipakai BPJS pada respons terenkripsi.
 *
 * String diproses sebagai unit UTF-16 (seperti JavaScript) dalam bentuk
 * biner UTF-16BE (2 byte per unit), lalu dikonversi ke UTF-8 di akhir.
 */
class LzString
{
    protected const KEY_URI_SAFE = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+-$';

    public static function decompressFromEncodedURIComponent(?string $input): ?string
    {
        if ($input === null) {
            return '';
        }

        if ($input === '') {
            return null;
        }

        $input = str_replace(' ', '+', $input);
        $map = array_flip(str_split(self::KEY_URI_SAFE));
        $length = strlen($input);

        $result = self::decompress($length, 32, fn (int $i) => $i < $length ? ($map[$input[$i]] ?? 0) : 0);

        return $result === null ? null : mb_convert_encoding($result, 'UTF-8', 'UTF-16BE');
    }

    public static function compressToEncodedURIComponent(string $input): string
    {
        $units = mb_convert_encoding($input, 'UTF-16BE', 'UTF-8');

        return self::compress($units, 6, fn (int $v) => self::KEY_URI_SAFE[$v]);
    }

    /**
     * @param  callable(int):int  $next
     */
    protected static function decompress(int $length, int $resetValue, callable $next): ?string
    {
        $dictionary = [0 => 0, 1 => 1, 2 => 2];
        $enlargeIn = 4;
        $dictSize = 4;
        $numBits = 3;
        $result = '';

        $val = $next(0);
        $position = $resetValue;
        $index = 1;

        $read = function (int $bitCount) use (&$val, &$position, &$index, $resetValue, $next): int {
            $bits = 0;
            $power = 1;
            $maxpower = 1 << $bitCount;

            while ($power !== $maxpower) {
                $resb = $val & $position;
                $position >>= 1;

                if ($position === 0) {
                    $position = $resetValue;
                    $val = $next($index++);
                }

                $bits |= ($resb > 0 ? 1 : 0) * $power;
                $power <<= 1;
            }

            return $bits;
        };

        switch ($read(2)) {
            case 0:
                $c = pack('n', $read(8));
                break;
            case 1:
                $c = pack('n', $read(16));
                break;
            default:
                return '';
        }

        $dictionary[3] = $c;
        $w = $c;
        $result .= $c;

        while (true) {
            if ($index > $length) {
                return '';
            }

            $c = $read($numBits);

            switch ($c) {
                case 0:
                case 1:
                    $dictionary[$dictSize++] = pack('n', $read($c === 0 ? 8 : 16));
                    $c = $dictSize - 1;
                    $enlargeIn--;
                    break;
                case 2:
                    return $result;
            }

            if ($enlargeIn === 0) {
                $enlargeIn = 1 << $numBits;
                $numBits++;
            }

            if (isset($dictionary[$c]) && $c > 2) {
                $entry = $dictionary[$c];
            } elseif ($c === $dictSize) {
                $entry = $w.substr($w, 0, 2);
            } else {
                return null;
            }

            $result .= $entry;
            $dictionary[$dictSize++] = $w.substr($entry, 0, 2);
            $enlargeIn--;
            $w = $entry;

            if ($enlargeIn === 0) {
                $enlargeIn = 1 << $numBits;
                $numBits++;
            }
        }
    }

    /**
     * @param  string  $units  string biner UTF-16BE
     * @param  callable(int):string  $charFor
     */
    protected static function compress(string $units, int $bitsPerChar, callable $charFor): string
    {
        $dictionary = [];
        $toCreate = [];
        $w = '';
        $enlargeIn = 2;
        $dictSize = 3;
        $numBits = 2;
        $data = '';
        $dataVal = 0;
        $dataPos = 0;

        $write = function (int $bit) use (&$data, &$dataVal, &$dataPos, $bitsPerChar, $charFor): void {
            $dataVal = ($dataVal << 1) | $bit;

            if ($dataPos === $bitsPerChar - 1) {
                $dataPos = 0;
                $data .= $charFor($dataVal);
                $dataVal = 0;
            } else {
                $dataPos++;
            }
        };

        $writeValue = function (int $value, int $bits) use ($write): void {
            for ($i = 0; $i < $bits; $i++) {
                $write($value & 1);
                $value >>= 1;
            }
        };

        $emit = function () use (&$w, &$toCreate, &$dictionary, &$enlargeIn, &$numBits, $writeValue): void {
            if (isset($toCreate[$w])) {
                $code = unpack('n', $w)[1];

                if ($code < 256) {
                    $writeValue(0, $numBits);
                    $writeValue($code, 8);
                } else {
                    $writeValue(1, $numBits);
                    $writeValue($code, 16);
                }

                $enlargeIn--;
                if ($enlargeIn === 0) {
                    $enlargeIn = 1 << $numBits;
                    $numBits++;
                }

                unset($toCreate[$w]);
            } else {
                $writeValue($dictionary[$w], $numBits);
            }

            $enlargeIn--;
            if ($enlargeIn === 0) {
                $enlargeIn = 1 << $numBits;
                $numBits++;
            }
        };

        $count = intdiv(strlen($units), 2);

        for ($i = 0; $i < $count; $i++) {
            $c = substr($units, $i * 2, 2);

            if (! isset($dictionary[$c])) {
                $dictionary[$c] = $dictSize++;
                $toCreate[$c] = true;
            }

            $wc = $w.$c;

            if (isset($dictionary[$wc])) {
                $w = $wc;
            } else {
                $emit();
                $dictionary[$wc] = $dictSize++;
                $w = $c;
            }
        }

        if ($w !== '') {
            $emit();
        }

        $writeValue(2, $numBits);

        while (true) {
            $dataVal <<= 1;

            if ($dataPos === $bitsPerChar - 1) {
                $data .= $charFor($dataVal);
                break;
            }

            $dataPos++;
        }

        return $data;
    }
}
