<?php

declare(strict_types=1);

namespace Jfcherng\Diff;

/**
 * @internal
 */
final class SequenceMatcherFastPath
{
    private const int HELPER_SUFFIX_MINIMUM = 8;

    /** Minimal length of the aligned prefix/suffix for the certified shortcut. */
    private const int CERTIFIED_MIN_ALIGNED_SIZE = 12;

    /** Maximal size of the non-aligned (changed) middle for the certified shortcut. */
    private const int CERTIFIED_MAX_NON_ALIGNED_SIZE = 64;

    /** Maximal number of differing elements in the non-aligned middle. */
    private const int CERTIFIED_MAX_MISMATCHES = 8;

    /**
     * @param string[]                        $a
     * @param string[]                        $b
     * @param array<string,int[]>             $b2j
     * @param array<string,int>               $junk
     * @param bool                            $b2jComplete whether $b2j contains every element of $b
     * @param \Closure(int,int,int,int):array $fallback
     *
     * @return null|int[]
     */
    public static function find(
        array $a,
        array $b,
        array $b2j,
        array $junk,
        bool $b2jComplete,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi,
        \Closure $fallback
    ): ?array {
        return self::beforeHelperSuffix($a, $b, $alo, $ahi, $blo, $bhi, $fallback)
            ?? self::uniformRange($a, $b, $b2j, $junk, $alo, $ahi, $blo, $bhi)
            ?? self::identicalRange($a, $b, $b2j, $junk, $alo, $ahi, $blo, $bhi)
            ?? self::certifiedAlignedRange($a, $b, $junk, $b2jComplete, $alo, $ahi, $blo, $bhi)
            ?? self::singleInsertion($a, $b, $b2j, $junk, $alo, $ahi, $blo, $bhi);
    }

    /**
     * @param string[]                        $a
     * @param string[]                        $b
     * @param \Closure(int,int,int,int):array $fallback callback returning a [i, j, size] tuple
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
        // The helper lines only trail the complete sequences, so only the
        // initial range can end with them. Restricting the shortcut to that
        // range keeps recursive calls on the plain scan, which is cheaper for
        // them than searching the helper suffix again.
        if (
            $alo !== 0
            || $blo !== 0
            || $alo >= $ahi
            || $blo >= $bhi
            || $a[$ahi - 1] !== SequenceMatcher::APPENDED_HELPER_LINE
            || $b[$bhi - 1] !== SequenceMatcher::APPENDED_HELPER_LINE
        ) {
            return null;
        }

        // For common non-pathological cases, helper-only suffixes are short.
        // Probe one token beyond the threshold first to avoid a full backward scan.
        $probeSize = self::HELPER_SUFFIX_MINIMUM + 1;
        if (
            $ahi - $alo < $probeSize
            || $bhi - $blo < $probeSize
            || $a[$ahi - $probeSize] !== $b[$bhi - $probeSize]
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
     * Find the longest match when the two ranges are mostly aligned-identical.
     *
     * This is the common real-world case: two lines which differ by only a few
     * characters. Scanning every occurrence pair, as the general algorithm does,
     * is needlessly expensive there.
     *
     * The shortcut is only taken when it can be proven that no common substring
     * longer than the aligned prefix/suffix exists:
     *
     * 1. Every element of $b outside the aligned prefix/suffix must not occur
     *    anywhere in $a. Hence no common substring can cover such an element,
     *    so every common substring lies inside a run of aligned-equal elements.
     * 2. Every such run is no longer than the aligned prefix/suffix.
     *
     * The general algorithm then picks the aligned prefix (earliest possible $a
     * index) or suffix (latest $a index, given the tie-breaking checks here).
     *
     * @param string[]          $a
     * @param string[]          $b
     * @param array<string,int> $junk
     *
     * @return null|int[]
     */
    private static function certifiedAlignedRange(
        array $a,
        array $b,
        array $junk,
        bool $b2jComplete,
        int $alo,
        int $ahi,
        int $blo,
        int $bhi
    ): ?array {
        if (!$b2jComplete || !empty($junk)) {
            return null;
        }

        $aSize = $ahi - $alo;
        $bSize = $bhi - $blo;
        if ($aSize !== $bSize || $aSize < self::CERTIFIED_MIN_ALIGNED_SIZE) {
            return null;
        }
        $minSize = $aSize;

        $prefix = 0;
        while ($prefix < $minSize && $a[$alo + $prefix] === $b[$blo + $prefix]) {
            ++$prefix;
        }

        $suffix = 0;
        $suffixMax = $minSize - $prefix;
        while ($suffix < $suffixMax && $a[$ahi - $suffix - 1] === $b[$bhi - $suffix - 1]) {
            ++$suffix;
        }

        $longest = max($prefix, $suffix);
        if (
            $longest < self::CERTIFIED_MIN_ALIGNED_SIZE
            || $minSize - $prefix - $suffix > self::CERTIFIED_MAX_NON_ALIGNED_SIZE
        ) {
            return null;
        }

        // The aligned elements between the prefix and the suffix which differ.
        $mismatches = [];
        for ($offset = $prefix; $offset < $minSize - $suffix; ++$offset) {
            if ($a[$alo + $offset] !== $b[$blo + $offset]) {
                if (\count($mismatches) >= self::CERTIFIED_MAX_MISMATCHES) {
                    return null;
                }

                $mismatches[] = $offset;
            }
        }

        // Differing $b elements must not be matchable anywhere in $a, otherwise
        // a common substring could cover (and cross) them.
        foreach ($mismatches as $offset) {
            if (\in_array($b[$blo + $offset], $a, true)) {
                return null;
            }
        }

        // Every aligned-equal run must be no longer than the wanted match.
        $previous = $prefix - 1;
        foreach ($mismatches as $offset) {
            if ($offset - $previous - 1 > $longest) {
                return null;
            }
            $previous = $offset;
        }
        if ($minSize - $suffix - $previous - 1 > $longest) {
            return null;
        }

        if ($suffix <= $prefix) {
            // The prefix starts at the earliest possible $a index, and at the
            // earliest possible $b index as well.
            return [$alo, $blo, $prefix];
        }

        // The suffix is the wanted match only if no same-size block starts
        // earlier in $a, nor earlier in $b for that same $a start.
        $aSuffixStart = $aSize - $suffix;
        if (\in_array($a[$alo + $aSuffixStart], \array_slice($a, $alo, $aSuffixStart), true)) {
            return null;
        }

        $bSuffixStart = $bSize - $suffix;
        if (\in_array($b[$blo + $bSuffixStart], \array_slice($b, $blo, $bSuffixStart), true)) {
            return null;
        }

        return [$ahi - $suffix, $bhi - $suffix, $suffix];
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
