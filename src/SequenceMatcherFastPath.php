<?php

declare(strict_types=1);

namespace Jfcherng\Diff;

/**
 * @internal
 */
final class SequenceMatcherFastPath
{
    private const int HELPER_SUFFIX_MINIMUM = 8;

    /**
     * @param string[]                        $a
     * @param string[]                        $b
     * @param array<string,int[]>             $b2j
     * @param array<string,int>               $junk
     * @param \Closure(int,int,int,int):array $fallback
     *
     * @return null|int[]
     */
    public static function find(
        array $a,
        array $b,
        array $b2j,
        array $junk,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi,
        \Closure $fallback
    ): ?array {
        return self::beforeHelperSuffix($a, $b, $alo, $ahi, $blo, $bhi, $fallback)
            ?? self::uniformRange($a, $b, $b2j, $junk, $alo, $ahi, $blo, $bhi)
            ?? self::identicalRange($a, $b, $b2j, $junk, $alo, $ahi, $blo, $bhi)
            ?? self::singleInsertion($a, $b, $b2j, $junk, $alo, $ahi, $blo, $bhi);
    }

    /**
     * @param string[] $a
     * @param string[] $b
     * @param \Closure $fallback callback returning a [i, j, size] tuple
     *
     * @return null|int[]
     */
    private static function beforeHelperSuffix(
        array $a,
        array $b,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi,
        \Closure $fallback
    ): ?array {
        if (
            $alo >= $ahi
            || $blo >= $bhi
            || $a[$ahi - 1] !== SequenceMatcher::APPENDED_HELPER_LINE
            || $b[$bhi - 1] !== SequenceMatcher::APPENDED_HELPER_LINE
        ) {
            return null;
        }

        $suffixSize = self::commonSuffixSize($a, $b, $alo, $ahi, $blo, $bhi);
        $suffixI = $ahi - $suffixSize;
        $suffixJ = $bhi - $suffixSize;
        if ($suffixSize <= self::HELPER_SUFFIX_MINIMUM) {
            return $suffixI === $alo && $suffixJ === $blo ? [$alo, $blo, $suffixSize] : null;
        }
        if ($suffixI === $alo && $suffixJ === $blo) {
            return [$alo, $blo, $suffixSize];
        }

        $suffixI = self::firstOccurrence($a, $alo, $ahi, $b, $suffixJ, $bhi);
        $suffixJ = self::firstOccurrence($b, $blo, $bhi, $b, $suffixJ, $bhi);
        $prefix = $fallback($alo, $ahi - $suffixSize, $blo, $bhi - $suffixSize);

        return self::earlier($prefix, [$suffixI, $suffixJ, $suffixSize]);
    }

    /**
     * @param int[] $left
     * @param int[] $right
     *
     * @return int[]
     */
    private static function earlier(array $left, array $right): array
    {
        return $left[2] > $right[2]
            || ($left[2] === $right[2] && ($left[0] < $right[0] || ($left[0] === $right[0] && $left[1] < $right[1])))
                ? $left
                : $right;
    }

    /** @param string[] $a @param string[] $b */
    private static function commonSuffixSize(array $a, array $b, int $alo, int $ahi, int $blo, int $bhi): int
    {
        $size = 0;
        while ($ahi - $size > $alo && $bhi - $size > $blo && $a[$ahi - $size - 1] === $b[$bhi - $size - 1]) {
            ++$size;
        }

        return $size;
    }

    /** @param string[] $haystack @param string[] $needle */
    private static function firstOccurrence(
        array $haystack,
        int $haystackStart,
        int $haystackEnd,
        array $needle,
        int $needleStart,
        int $needleEnd
    ): int {
        $prefix = self::buildPrefixTable($needle, $needleStart, $needleEnd);
        $needleLength = $needleEnd - $needleStart;
        for ($index = $haystackStart, $matched = 0; $index < $haystackEnd; ++$index) {
            while ($matched > 0 && $haystack[$index] !== $needle[$needleStart + $matched]) {
                $matched = $prefix[$matched - 1];
            }
            if ($haystack[$index] === $needle[$needleStart + $matched]) {
                ++$matched;
            }
            if ($matched === $needleLength) {
                return $index - $needleLength + 1;
            }
        }

        throw new \LogicException('The helper suffix must occur in both constrained sequences.');
    }

    /** @param string[] $sequence @return int[] */
    private static function buildPrefixTable(array $sequence, int $start, int $end): array
    {
        $prefix = array_fill(0, $end - $start, 0);
        for ($index = 1, $length = 0; $index < $end - $start; ++$index) {
            while ($length > 0 && $sequence[$start + $index] !== $sequence[$start + $length]) {
                $length = $prefix[$length - 1];
            }
            if ($sequence[$start + $index] === $sequence[$start + $length]) {
                ++$length;
            }
            $prefix[$index] = $length;
        }

        return $prefix;
    }

    /**
     * @param string[]            $a
     * @param string[]            $b
     * @param array<string,int[]> $b2j
     * @param array<string,int>   $junk
     *
     * @return null|int[]
     */
    private static function uniformRange(
        array $a,
        array $b,
        array $b2j,
        array $junk,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi
    ): ?array {
        if (!empty($junk) || $alo >= $ahi || $blo >= $bhi) {
            return null;
        }

        $aElement = self::uniformElement($a, $alo, $ahi);
        if (isset($aElement)) {
            return self::matchRuns($aElement, $alo, $ahi, $b, $blo, $bhi, $b2j, $a, true);
        }

        $bElement = self::uniformElement($b, $blo, $bhi);

        return isset($bElement)
            ? self::matchRuns($bElement, $blo, $bhi, $a, $alo, $ahi, $b2j, $b, false)
            : null;
    }

    /** @param string[] $sequence */
    private static function uniformElement(array $sequence, int $start, int $end): ?string
    {
        $element = $sequence[$start];
        for ($index = $start + 1; $index < $end; ++$index) {
            if ($sequence[$index] !== $element) {
                return null;
            }
        }

        return $element;
    }

    /**
     * @param string[]            $sequence
     * @param array<string,int[]> $b2j
     * @param string[]            $aligned
     *
     * @return int[]
     */
    private static function matchRuns(
        string $element,
        int $uniformStart,
        int $uniformEnd,
        array $sequence,
        int $start,
        int $end,
        array $b2j,
        array $aligned,
        bool $uniformIsA
    ): array {
        [$runStart, $runSize] = self::bestRun($sequence, $start, $end, $element, $uniformEnd - $uniformStart);
        if (!isset($b2j[$element])) {
            $prefixSize = self::alignedPrefixSize($aligned, $uniformStart, $uniformEnd, $sequence, $start, $end);

            return $uniformIsA
                ? [$uniformStart, $start, $prefixSize]
                : [$start, $uniformStart, $prefixSize];
        }

        return $uniformIsA
            ? [$uniformStart, $runStart, $runSize]
            : [$runStart, $uniformStart, $runSize];
    }

    /** @param string[] $sequence @return int[] */
    private static function bestRun(array $sequence, int $start, int $end, string $element, int $maxSize): array
    {
        $bestStart = $start;
        $bestSize = 0;
        $runStart = $start;
        for ($index = $start; $index < $end; ++$index) {
            if ($sequence[$index] !== $element) {
                $size = min($maxSize, $index - $runStart);
                if ($size > $bestSize) {
                    $bestStart = $runStart;
                    $bestSize = $size;
                }
                $runStart = $index + 1;
            }
        }
        $size = min($maxSize, $end - $runStart);

        return $size > $bestSize ? [$runStart, $size] : [$bestStart, $bestSize];
    }

    /** @param string[] $a @param string[] $b */
    private static function alignedPrefixSize(array $a, int $alo, int $ahi, array $b, int $blo, int $bhi): int
    {
        $size = 0;
        while ($size < min($ahi - $alo, $bhi - $blo) && $a[$alo + $size] === $b[$blo + $size]) {
            ++$size;
        }

        return $size;
    }

    /**
     * @param string[]            $a
     * @param string[]            $b
     * @param array<string,int[]> $b2j
     * @param array<string,int>   $junk
     *
     * @return null|int[]
     */
    private static function identicalRange(
        array $a,
        array $b,
        array $b2j,
        array $junk,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi
    ): ?array {
        $size = $ahi - $alo;
        if ($size <= 0 || $size !== $bhi - $blo) {
            return null;
        }
        for ($offset = 0; $offset < $size; ++$offset) {
            $element = $a[$alo + $offset];
            if ($element !== $b[$blo + $offset] || (!isset($b2j[$element]) && !isset($junk[$element]))) {
                return null;
            }
        }

        return [$alo, $blo, $size];
    }

    /**
     * @param string[]            $a
     * @param string[]            $b
     * @param array<string,int[]> $b2j
     * @param array<string,int>   $junk
     *
     * @return null|int[]
     */
    private static function singleInsertion(
        array $a,
        array $b,
        array $b2j,
        array $junk,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi
    ): ?array {
        $aSize = $ahi - $alo;
        $bSize = $bhi - $blo;
        if (abs($aSize - $bSize) !== 1) {
            return null;
        }

        $aIsShort = $aSize < $bSize;
        $short = $aIsShort ? $a : $b;
        $long = $aIsShort ? $b : $a;
        $shortStart = $aIsShort ? $alo : $blo;
        $longStart = $aIsShort ? $blo : $alo;
        $size = min($aSize, $bSize);
        $longOffset = self::singleInsertionOffset($short, $shortStart, $long, $longStart, $size, $b2j, $junk);

        return isset($longOffset)
            ? [$alo + ($aIsShort ? 0 : $longOffset), $blo + ($aIsShort ? $longOffset : 0), $size]
            : null;
    }

    /**
     * @param string[]            $short
     * @param string[]            $long
     * @param array<string,int[]> $b2j
     * @param array<string,int>   $junk
     */
    private static function singleInsertionOffset(
        array $short,
        int $shortStart,
        array $long,
        int $longStart,
        int $size,
        array $b2j,
        array $junk
    ): ?int {
        foreach ([0, 1] as $longOffset) {
            $matches = true;
            for ($index = 0; $index < $size; ++$index) {
                $element = $short[$shortStart + $index];
                if (
                    $element !== $long[$longStart + $index + $longOffset]
                    || (!isset($b2j[$element]) && !isset($junk[$element]))
                ) {
                    $matches = false;

                    break;
                }
            }
            if ($matches) {
                return $longOffset;
            }
        }

        return null;
    }
}
