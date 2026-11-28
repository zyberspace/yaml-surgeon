<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\TrailingComment;

/**
 * @internal
 */
#[CoversClass(TrailingComment::class)]
final class TrailingCommentTest extends TestCase
{
    public function testConstructorSetsTheText(): void
    {
        $comment = new TrailingComment("a\nb");

        $this->assertSame("a\nb", $comment->text, 'The comment should be the one passed to the constructor.');
    }

    public function testDefaultValues(): void
    {
        $comment = new TrailingComment('A comment');

        $this->assertSame(1, $comment->spacesBefore, 'A new comment should have one space in front of the \'#\' sign.');
        $this->assertSame(1, $comment->leadingSpaces, 'A new comment should have one space behind the \'#\' sign.');
    }

    public function testWithTextKeepsEverythingElse(): void
    {
        $comment = new TrailingComment("a\nb")->withSpacesBefore(2)->withLeadingSpaces(0);

        $changed = $comment->withText("c\nd");

        $this->assertSame("c\nd", $changed->text, 'The new comment should carry the new text.');
        $this->assertSame(2, $changed->spacesBefore, 'The spaces before should survive a new text.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive a new text.');
        $this->assertSame("a\nb", $comment->text, 'The comment that was changed should be left alone.');
    }

    public function testWithSpacesBeforeKeepsEverythingElse(): void
    {
        $comment = new TrailingComment("a\nb")->withSpacesBefore(2)->withLeadingSpaces(0);

        $changed = $comment->withSpacesBefore(1);

        $this->assertSame(1, $changed->spacesBefore, 'The new comment should carry the new spaces before.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive new spaces before.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive new spaces before.');
        $this->assertSame(2, $comment->spacesBefore, 'The comment that was changed should be left alone.');
    }

    public function testWithSpacesBeforeThrowsWithoutASpace(): void
    {
        $comment = new TrailingComment('c');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('TrailingComment $spacesBefore must be at least 1.');

        $comment->withSpacesBefore(0);
    }

    public function testWithLeadingSpacesKeepsEverythingElse(): void
    {
        $comment = new TrailingComment("a\nb")->withSpacesBefore(2)->withLeadingSpaces(0);

        $changed = $comment->withLeadingSpaces(3);

        $this->assertSame(3, $changed->leadingSpaces, 'The new comment should carry the new leading spaces.');
        $this->assertSame("a\nb", $changed->text, 'The text should survive new leading spaces.');
        $this->assertSame(2, $changed->spacesBefore, 'The spaces before should survive new leading spaces.');
        $this->assertSame(0, $comment->leadingSpaces, 'The comment that was changed should be left alone.');
    }
}
