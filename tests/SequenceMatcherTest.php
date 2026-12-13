<?php

// @php-cs-fixer-ignore heredoc_indentation

declare(strict_types=1);

namespace Jfcherng\Diff\Test;

use Jfcherng\Diff\SequenceMatcher;
use Jfcherng\Diff\SequenceMatcherOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 *
 * @internal
 */
final class SequenceMatcherTest extends TestCase
{
    /**
     * The SequenceMatcher object.
     *
     * @var SequenceMatcher
     */
    protected $sm;

    /**
     * Set up the test environment.
     */
    protected function setUp(): void
    {
        $this->sm = new SequenceMatcher([], []);
    }

    /**
     * Test the SequenceMatcher::getGroupedOpcodes.
     *
     * @covers       \Jfcherng\Diff\SequenceMatcher::getGroupedOpcodes
     *
     * @param string $old      the old
     * @param string $new      the new
     * @param array  $expected the expected
     */
    #[DataProvider('provideGetGroupedOpcodesCases')]
    public function testGetGroupedOpcodes(string $old, string $new, array $expected): void
    {
        $this->sm->setSequences(explode("\n", $old), explode("\n", $new));

        self::assertSame($expected, $this->sm->getGroupedOpcodes());
    }

    /**
     * Data provider for SequenceMatcher::getGroupedOpcodes.
     *
     * @return array the data provider
     */
    public static function provideGetGroupedOpcodesCases(): iterable
    {
        return [
            [
                <<<'EOT'
A
B
C
D
EOT,
                <<<'EOT'
A
B
C
D
EOT,
                [],
            ],
            [
                <<<'EOT'
apples
oranges
kiwis
carrots
EOT,
                <<<'EOT'
apples
kiwis
carrots
grapefruits
EOT,
                [
                    [
                        [SequenceMatcher::OP_EQ, 0, 1, 0, 1],
                        [SequenceMatcher::OP_DEL, 1, 2, 1, 1],
                        [SequenceMatcher::OP_EQ, 2, 4, 1, 3],
                        [SequenceMatcher::OP_INS, 4, 4, 3, 4],
                    ],
                ],
            ],
        ];
    }

    /**
     * Test the SequenceMatcher::getGroupedOpcodes.
     *
     * @covers       \Jfcherng\Diff\SequenceMatcher::getGroupedOpcodes
     *
     * @param string $old      the old
     * @param string $new      the new
     * @param array  $expected the expected
     */
    #[DataProvider('provideGetGroupedOpcodesWithZeroContextCases')]
    public function testGetGroupedOpcodesWithZeroContext(string $old, string $new, array $expected): void
    {
        $this->sm->setSequences(
            explode("\n", $old),
            explode("\n", $new),
        );

        self::assertSame($expected, $this->sm->getGroupedOpcodes(0));
    }

    /**
     * Data provider for SequenceMatcher::getGroupedOpcodes.
     *
     * @return array the data provider
     */
    public static function provideGetGroupedOpcodesWithZeroContextCases(): iterable
    {
        return [
            [
                <<<'EOT'
A
B
C
D
EOT,
                <<<'EOT'
A
B
C
D
EOT,
                [],
            ],
            [
                <<<'EOT'
A
B
C
D
EOT,
                <<<'EOT'
A
B
X
D
EOT,
                [
                    [
                        [SequenceMatcher::OP_REP, 2, 3, 2, 3],
                    ],
                ],
            ],
        ];
    }

    /**
     * Test the SequenceMatcher::getOpcodes.
     *
     * @covers       \Jfcherng\Diff\SequenceMatcher::getOpcodes
     *
     * @param string[] $old      the old
     * @param string[] $new      the new
     * @param array    $expected the expected
     */
    #[DataProvider('provideGetOpcodesCases')]
    public function testGetOpcodes(array $old, array $new, array $expected): void
    {
        $this->sm->setSequences($old, $new);

        self::assertSame($expected, $this->sm->getOpcodes());
    }

    /**
     * Data provider for SequenceMatcher::getOpcodes.
     *
     * @return array the data provider
     */
    public static function provideGetOpcodesCases(): iterable
    {
        return [
            [
                ['foo'],
                [],
                [
                    [SequenceMatcher::OP_DEL, 0, 1, 0, 0],
                ],
            ],
            [
                ['foo'],
                [''],
                [
                    [SequenceMatcher::OP_REP, 0, 1, 0, 1],
                ],
            ],
            [
                ['I', 'Am', 'the', 'best'],
                ['I', 'am', 'almost', 'the', 'best', 'one'],
                [
                    [SequenceMatcher::OP_EQ, 0, 1, 0, 1],
                    [SequenceMatcher::OP_REP, 1, 2, 1, 3],
                    [SequenceMatcher::OP_EQ, 2, 4, 3, 5],
                    [SequenceMatcher::OP_INS, 4, 4, 5, 6],
                ],
            ],
            [
                ['Who', 'has', 'been', 'read', 'the', 'book'],
                ['Who', 'read', 'the', 'book', 'today'],
                [
                    [SequenceMatcher::OP_EQ, 0, 1, 0, 1],
                    [SequenceMatcher::OP_DEL, 1, 3, 1, 1],
                    [SequenceMatcher::OP_EQ, 3, 6, 1, 4],
                    [SequenceMatcher::OP_INS, 6, 6, 4, 5],
                ],
            ],
        ];
    }

    /**
     * Test the SequenceMatcher::getOpcodes with "ignoreWhitespace".
     *
     * @covers       \Jfcherng\Diff\SequenceMatcher::getOpcodes
     *
     * @param string $old      the old
     * @param string $new      the new
     * @param array  $expected the expected
     */
    #[DataProvider('provideGetOpcodesIgnoreWhitespacesCases')]
    public function testGetOpcodesIgnoreWhitespaces(string $old, string $new, array $expected): void
    {
        $this->sm->setSequences(explode("\n", $old), explode("\n", $new));
        $this->sm->setOptions(new SequenceMatcherOptions(ignoreWhitespace: true));

        self::assertSame($expected, $this->sm->getGroupedOpcodes(0));
    }

    /**
     * Data provider for SequenceMatcher::getGroupedOpcodes with "ignoreWhitespace".
     *
     * @return array the data provider
     */
    public static function provideGetOpcodesIgnoreWhitespacesCases(): iterable
    {
        return [
            [
                <<<'OLD'
<?php

function foo(\DateTimeImmutable $date)
{
    if ($date) {
        echo 'foo';
    } else {
        echo 'bar';
    }
}

OLD,
                <<<'NEW'
<?php

function foo(\DateTimeImmutable $date)
{
    echo 'foo';
}

NEW,
                [
                    [
                        [SequenceMatcher::OP_DEL, 4, 5, 4, 4],
                    ],
                    [
                        [SequenceMatcher::OP_DEL, 6, 9, 5, 5],
                    ],
                ],
            ],
            [
                <<<'OLD'
<?php

class Foo
{
    function foo()
    {
        echo 'haha';
        return;

        echo 'blabla';
        if (false) {

        }
    }

}

OLD,
                <<<'NEW'
<?php

class Foo
{
    function foo()
    {
        echo 'haha';
        return;
    }

}

NEW,
                [
                    [
                        [SequenceMatcher::OP_DEL, 8, 13, 8, 8],
                    ],
                ],
            ],
            [
                file_get_contents(__DIR__ . '/data/ignore_whitespace/old_1.php'),
                file_get_contents(__DIR__ . '/data/ignore_whitespace/new_1.php'),
                [
                    [
                        [SequenceMatcher::OP_DEL, 217, 222, 217, 217],
                    ],
                ],
            ],
        ];
    }

    /**
     * Test the SequenceMatcher::getOpcodes with "ignoreLineEnding".
     *
     * @covers       \Jfcherng\Diff\SequenceMatcher::getOpcodes
     *
     * @dataProvider provideGetOpcodesIgnoreLineEndingCases
     *
     * @param string $old              the old
     * @param string $new              the new
     * @param array  $expected         the expected
     * @param bool   $ignoreLineEnding should ignore line ending
     */
    #[DataProvider('provideGetOpcodesIgnoreLineEndingCases')]
    public function testGetOpcodesIgnoreLineEnding(
        string $old,
        string $new,
        array $expected,
        bool $ignoreLineEnding
    ): void {
        $this->sm->setSequences(explode("\n", $old), explode("\n", $new));
        $this->sm->setOptions(new SequenceMatcherOptions(ignoreLineEnding: $ignoreLineEnding));

        self::assertSame($expected, $this->sm->getGroupedOpcodes(0));
    }

    /**
     * Data provider for SequenceMatcher::getGroupedOpcodes with "ignoreLineEnding".
     *
     * @return array the data provider
     */
    public static function provideGetOpcodesIgnoreLineEndingCases(): iterable
    {
        return [
            [
                file_get_contents(__DIR__ . '/data/ignore_line_ending/old_1.txt'),
                file_get_contents(__DIR__ . '/data/ignore_line_ending/new_1.txt'),
                [],
                true,
            ],
            [
                file_get_contents(__DIR__ . '/data/ignore_line_ending/old_1.txt'),
                file_get_contents(__DIR__ . '/data/ignore_line_ending/new_1.txt'),
                [
                    [
                        [SequenceMatcher::OP_REP, 0, 2, 0, 2],
                    ],
                ],
                false,
            ],
        ];
    }

    /**
     * @covers \Jfcherng\Diff\SequenceMatcher::findLongestMatch
     * @covers \Jfcherng\Diff\SequenceMatcher::getOpcodes
     * @covers \Jfcherng\Diff\SequenceMatcherFastPath
     */
    public function testDenseRepeatedSequenceFastPathsPreserveOpcodes(): void
    {
        $old = array_fill(0, 100, 'a');
        $new = $old;
        $new[50] = 'b';

        $this->sm->setSequences($old, $new);

        self::assertSame([
            [SequenceMatcher::OP_EQ, 0, 50, 0, 50],
            [SequenceMatcher::OP_INS, 50, 50, 50, 51],
            [SequenceMatcher::OP_EQ, 50, 99, 51, 100],
            [SequenceMatcher::OP_DEL, 99, 100, 100, 100],
        ], $this->sm->getOpcodes());
    }

    /**
     * @covers \Jfcherng\Diff\SequenceMatcher::findLongestMatch
     * @covers \Jfcherng\Diff\SequenceMatcher::getOpcodes
     * @covers \Jfcherng\Diff\SequenceMatcherFastPath
     */
    public function testHelperSuffixFastPathPreservesOpcodes(): void
    {
        $old = array_fill(0, 100, 'a');
        array_push($old, ...array_fill(0, 4, SequenceMatcher::APPENDED_HELPER_LINE));
        $new = $old;
        $new[50] = 'b';

        $this->sm->setSequences($old, $new);

        self::assertSame([
            [SequenceMatcher::OP_EQ, 0, 50, 0, 50],
            [SequenceMatcher::OP_REP, 50, 51, 50, 51],
            [SequenceMatcher::OP_EQ, 51, 104, 51, 104],
        ], $this->sm->getOpcodes());
    }

    /**
     * @covers \Jfcherng\Diff\SequenceMatcher::findLongestMatch
     * @covers \Jfcherng\Diff\SequenceMatcher::getOpcodes
     * @covers \Jfcherng\Diff\SequenceMatcherFastPath
     */
    public function testSingleInsertionFastPathPreservesTieBreaking(): void
    {
        $this->sm->setSequences(['a', 'a'], ['b', 'a', 'a']);

        self::assertSame([
            [SequenceMatcher::OP_INS, 0, 0, 0, 1],
            [SequenceMatcher::OP_EQ, 0, 2, 1, 3],
        ], $this->sm->getOpcodes());
    }

    /**
     * @see https://github.com/jfcherng/php-sequence-matcher/issues/2
     */
    public function testCachingBugIssue2(): void
    {
        $old = ['a'];
        $new = ['a', 'b', 'c'];
        $this->sm->setSeq1($old)->setSeq2($new);

        $old = ['a', 'b'];
        $new = ['a', 'b', 'c'];
        $this->sm->setSeq1($old)->setSeq2($new);

        try {
            // Throws ErrorException: "Undefined array key 1"
            $this->sm->getOpcodes();
        } catch (\Exception $e) {
            self::fail((string) $e);
        }

        self::assertTrue(true);
    }

    /**
     * @covers \Jfcherng\Diff\SequenceMatcher::opIntToStr
     * @covers \Jfcherng\Diff\SequenceMatcher::opStrToInt
     */
    public function testOpConversionRoundTrip(): void
    {
        foreach (SequenceMatcher::OP_INT_TO_STR_MAP as $int => $str) {
            self::assertSame($str, SequenceMatcher::opIntToStr($int));
            self::assertSame($int, SequenceMatcher::opStrToInt($str));
        }
    }

    /**
     * @covers \Jfcherng\Diff\SequenceMatcher::opIntToStr
     */
    public function testOpIntToStrThrowsOnInvalidInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid OP: 999');

        SequenceMatcher::opIntToStr(999);
    }

    /**
     * @covers \Jfcherng\Diff\SequenceMatcher::opStrToInt
     */
    public function testOpStrToIntThrowsOnInvalidInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid OP: bad');

        SequenceMatcher::opStrToInt('bad');
    }
}
