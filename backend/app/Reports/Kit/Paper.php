<?php

namespace App\Reports\Kit;

/** The paper a PDF is made for: ?paper=<one of these>, A4 when it says nothing or something else. */
final class Paper
{
    /** A3 has room for every column, also those a smaller page leaves for Excel. */
    public const REPORT = ['a4', 'a5', 'a3'];

    /** r80 and r58: the rolls of a receipt printer, by their width in millimetres. */
    public const INVOICE = ['a4', 'a5', 'r80', 'r58'];

    /** @param  list<string>  $of  self::REPORT or self::INVOICE */
    public static function asked(array $of): string
    {
        $paper = request()->query('paper');

        return is_string($paper) && in_array($paper, $of, true) ? $paper : 'a4';
    }

    /** The width of a roll in millimetres, null for a sheet. */
    public static function roll(string $paper): ?int
    {
        return $paper[0] === 'r' ? (int) substr($paper, 1) : null;
    }
}
