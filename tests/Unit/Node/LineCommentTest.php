<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\LineComment;

/**
 * @internal
 */
#[CoversClass(LineComment::class)]
final class LineCommentTest extends TestCase
{
    public function testConstructorSetsTheText(): void
    {
        $comment = new LineComment("a\nb");

        $this->assertSame("a\nb", $comment->text, 'The comment should be the one passed to the constructor.');
    }

    public function testDefaultValues(): void
    {
        $comment = new LineComment('A comment');

        $this->assertFalse($comment->isAtLineStart, 'A new comment should not be at the start of its line.');
        $this->assertSame(0, $comment->indentation, 'A new comment should stand at the indentation of the line below.');
        $this->assertSame(1, $comment->leadingSpaces, 'A new comment should have one space behind the \'#\' sign.');
        $this->assertSame([], $comment->blankLines, 'A new comment should have no blank lines.');
    }

    public function testAsLineStartClearsTheIndentation(): void
    {
        $comment = new LineComment("a\nb")->withIndentation(2)->withLeadingSpaces(0)->withBlankLines([1 => 1]);

        $changed = $comment->asLineStart();

        $this->assertTrue($changed->isAtLineStart, 'The new comment should be at the start of its line.');
        $this->assertSame(0, $changed->indentation, 'A comment at the start of its line should have no indentation.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive the move to the start of the line.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive the move.');
        $this->assertSame([1 => 1], $changed->blankLines, 'The blank lines should survive the move.');
        $this->assertFalse($comment->isAtLineStart, 'The comment that was changed should be left alone.');
    }

    public function testAsIndentedKeepsEverythingElse(): void
    {
        $comment = new LineComment("a\nb")->withLeadingSpaces(0)->withBlankLines([1 => 1])->asLineStart();

        $changed = $comment->asIndented();

        $this->assertFalse($changed->isAtLineStart, 'The new comment should count from the line below.');
        $this->assertSame(0, $changed->indentation, 'The new comment should align with the line below.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive the move.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive the move.');
        $this->assertSame([1 => 1], $changed->blankLines, 'The blank lines should survive the move.');
        $this->assertTrue($comment->isAtLineStart, 'The comment that was changed should be left alone.');
    }

    public function testWithTextKeepsEverythingElse(): void
    {
        $comment = new LineComment("a\nb")->withIndentation(2)->withLeadingSpaces(0)->withBlankLines([1 => 1]);

        $changed = $comment->withText("c\nd");

        $this->assertSame("c\nd", $changed->text, 'The new comment should carry the new text.');
        $this->assertSame(2, $changed->indentation, 'The indentation should survive a new text.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive a new text.');
        $this->assertSame([1 => 1], $changed->blankLines, 'The blank lines should survive a new text.');
        $this->assertSame("a\nb", $comment->text, 'The comment that was changed should be left alone.');
    }

    public function testWithIndentationKeepsEverythingElse(): void
    {
        $comment = new LineComment("a\nb")->withIndentation(2)->withLeadingSpaces(0)->withBlankLines([1 => 1]);

        $changed = $comment->withIndentation(-2);

        $this->assertSame(-2, $changed->indentation, 'The new comment should carry the new indentation.');
        $this->assertFalse($changed->isAtLineStart, 'The new comment should still count from the line below.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive a new indentation.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive a new indentation.');
        $this->assertSame([1 => 1], $changed->blankLines, 'The blank lines should survive a new indentation.');
        $this->assertSame(2, $comment->indentation, 'The comment that was changed should be left alone.');
    }

    public function testWithIndentationAcceptsZeroAtTheStartOfTheLine(): void
    {
        $comment = new LineComment('c')->asLineStart()->withIndentation(0);

        $this->assertSame(0, $comment->indentation, 'A comment at the start of its line should accept no indentation.');
    }

    public function testWithIndentationThrowsAtTheStartOfTheLine(): void
    {
        $comment = new LineComment('c')->asLineStart();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'LineComment $indentation must be 0 when the comment is at the start of its line.',
        );

        $comment->withIndentation(1);
    }

    public function testWithLeadingSpacesKeepsEverythingElse(): void
    {
        $comment = new LineComment("a\nb")->withIndentation(2)->withLeadingSpaces(0)->withBlankLines([1 => 1]);

        $changed = $comment->withLeadingSpaces(3);

        $this->assertSame(3, $changed->leadingSpaces, 'The new comment should carry the new leading spaces.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive new leading spaces.');
        $this->assertSame(2, $changed->indentation, 'The indentation should survive new leading spaces.');
        $this->assertSame([1 => 1], $changed->blankLines, 'The blank lines should survive new leading spaces.');
        $this->assertSame(0, $comment->leadingSpaces, 'The comment that was changed should be left alone.');
    }

    public function testWithBlankLinesKeepsEverythingElse(): void
    {
        $comment = new LineComment("a\nb")->withIndentation(2)->withLeadingSpaces(0)->withBlankLines([1 => 1]);

        $changed = $comment->withBlankLines([2 => 2]);

        $this->assertSame([2 => 2], $changed->blankLines, 'The new comment should carry the new blank lines.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive new blank lines.');
        $this->assertSame(2, $changed->indentation, 'The indentation should survive new blank lines.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive new blank lines.');
        $this->assertSame([1 => 1], $comment->blankLines, 'The comment that was changed should be left alone.');
    }

    public function testWithBlankLinesAcceptsZero(): void
    {
        $comment = new LineComment("a\nb")->withBlankLines([1 => 0]);

        $this->assertSame([1 => 0], $comment->blankLines, 'A comment should accept no blank lines in front of a line.');
    }

    public function testWithBlankLinesThrowsOnANegativeNumber(): void
    {
        $comment = new LineComment("a\nb");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('LineComment $blankLines must not hold a negative number.');

        $comment->withBlankLines([0 => 1, 1 => -1]);
    }
}
