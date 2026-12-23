<?php

namespace App\Support;

/** The two writing rules staff may use in long texts: "## " starts a heading, "Label: value" lines are facts. */
class Prose
{
    /** @return array<int, array{string, string}> ['h' or 'p', text] */
    public static function blocks(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R{2,}|\R(?=## )/u', trim($text)) as $block) {
            if (str_starts_with($block, '## ')) {
                [$title, $rest] = array_pad(preg_split('/\R/u', $block, 2), 2, '');
                $out[] = ['h', trim(substr($title, 3))];
                $block = $rest;
            }
            if (trim($block) !== '') {
                $out[] = ['p', trim($block)];
            }
        }

        return $out;
    }

    /** Splits short "Label: value" lines from the rest. @return array{array<int, array{string, string}>, string} */
    public static function factsAndText(string $text): array
    {
        $facts = $rest = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (preg_match('/^([^:：]{2,40})[:：]\s+(\S.{0,140})$/u', trim($line), $m)) {
                $facts[] = [trim($m[1]), trim($m[2])];
            } else {
                $rest[] = $line;
            }
        }

        return [$facts, trim(implode("\n", $rest))];
    }
}
