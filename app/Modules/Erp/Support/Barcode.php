<?php

namespace App\Modules\Erp\Support;

/**
 * 极简 Code 39 条码渲染（纯 SVG，无外部依赖，离线可用）。
 *
 * 输入只保留大写字母、数字和 - . 空格 $ / + %，其余字符直接丢弃；
 * 输出一段 <svg>，宽度按字符数自动计算，供标签打印直接内联。
 */
class Barcode
{
    /** 每个字符 12 位：1 = 条，0 = 空。 */
    protected const PATTERNS = [
        '0' => '101001101101', '1' => '110100101011', '2' => '101100101011', '3' => '110110010101',
        '4' => '101001101011', '5' => '110100110101', '6' => '101100110101', '7' => '101001011011',
        '8' => '110100101101', '9' => '101100101101',
        'A' => '110101001011', 'B' => '101101001011', 'C' => '110110100101', 'D' => '101011001011',
        'E' => '110101100101', 'F' => '101101100101', 'G' => '101010011011', 'H' => '110101001101',
        'I' => '101101001101', 'J' => '101011001101', 'K' => '110101010011', 'L' => '101101010011',
        'M' => '110110101001', 'N' => '101011010011', 'O' => '110101101001', 'P' => '101101101001',
        'Q' => '101010110011', 'R' => '110101011001', 'S' => '101101011001', 'T' => '101011011001',
        'U' => '110010101011', 'V' => '100110101011', 'W' => '110011010101', 'X' => '100101101011',
        'Y' => '110010110101', 'Z' => '100110110101',
        '-' => '100101011011', '.' => '110010101101', ' ' => '100110101101',
        '$' => '100100100101', '/' => '100100101001', '+' => '100101001001', '%' => '101001001001',
        '*' => '100101101101',
    ];

    public static function sanitize(string $text): string
    {
        $text = strtoupper($text);

        return (string) preg_replace('/[^A-Z0-9\-\. \$\/\+%]/', '', $text);
    }

    public static function svg(string $text, int $height = 44, int $narrow = 2): string
    {
        $text = self::sanitize($text);

        if ($text === '') {
            return '';
        }

        $sequence = '*' . $text . '*';
        $x = 0;
        $bars = [];

        foreach (str_split($sequence) as $character) {
            $pattern = self::PATTERNS[$character] ?? null;
            if ($pattern === null) {
                continue;
            }

            foreach (str_split($pattern) as $bit) {
                $width = $bit === '1' ? $narrow * 2 : $narrow;
                if ($bit === '1') {
                    $bars[] = sprintf('<rect x="%d" y="0" width="%d" height="%d"/>', $x, $width, $height);
                }
                $x += $width;
            }

            // 字符间隔
            $x += $narrow;
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" fill="#000" role="img" aria-label="%s">%s</svg>',
            $x,
            $height,
            $x,
            $height,
            e($text),
            implode('', $bars)
        );
    }
}
