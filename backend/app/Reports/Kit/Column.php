<?php

namespace App\Reports\Kit;

/** One column of a report table: what it holds decides its alignment, number format and width in both files. */
final class Column
{
    public const TEXT = 'text';

    public const MONEY = 'money';

    public const INT = 'int';

    public const PERCENT = 'percent';

    public const DATE = 'date';

    /** Phones, codes and SKUs: text (so Excel keeps the leading zero), always read left to right. */
    public const CODE = 'code';

    /**
     * @param  int  $width  relative width; also the Excel column width in characters
     * @param  bool  $total  add this column up in the totals row
     * @param  bool  $pdf  false keeps a long column (address, notes) for Excel only
     * @param  int|null  $most  how many names of a «، » list the PDF shows: a row taller than its page would shrink the whole table
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = self::TEXT,
        public readonly int $width = 14,
        public readonly bool $total = false,
        public readonly bool $pdf = true,
        public readonly ?int $most = null,
    ) {}

    /** The value as the PDF shows it. */
    public function shown(mixed $value): mixed
    {
        $names = $this->most === null || ! is_string($value) ? [] : explode('، ', $value);
        $left = count($names) - (int) $this->most;

        return $names !== [] && $left > 0
            ? implode('، ', array_slice($names, 0, $this->most)).' '.str_replace(':n', number_format($left), Brand::current()->label('more'))
            : $value;
    }

    public function isNumber(): bool
    {
        return in_array($this->type, [self::MONEY, self::INT, self::PERCENT], true);
    }
}
