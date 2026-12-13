<?php

namespace App\Services;

class CodeGenerator
{
    /**
     * Generate next sequential code based on the highest existing code number.
     *
     * @param  string|object  $modelClass  Eloquent Model Class or query instance
     * @param  string  $column  Column name storing the document code (e.g. 'so_number')
     * @param  string  $prefix  Code prefix (e.g. 'ODM-', 'PEM-', 'SQ-')
     * @param  int  $padLength  Number of padded zero digits (default 4)
     */
    public static function generateNextCode($modelClass, string $column, string $prefix, int $padLength = 4): string
    {
        $escapedPrefix = str_replace(['%', '_'], ['\%', '\_'], $prefix);

        $query = is_string($modelClass) ? $modelClass::query() : clone $modelClass;

        $existingCodes = $query->where($column, 'like', $escapedPrefix.'%')
            ->pluck($column)
            ->filter(fn ($code) => is_string($code) && $code !== '')
            ->values()
            ->all();

        $maxNumber = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)/';

        foreach ($existingCodes as $code) {
            if (preg_match($pattern, $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        $nextNumber = $maxNumber + 1;
        $existingMap = array_flip($existingCodes);

        do {
            $candidate = $prefix.str_pad((string) $nextNumber, $padLength, '0', STR_PAD_LEFT);
            $nextNumber++;
        } while (isset($existingMap[$candidate]));

        return $candidate;
    }
}
