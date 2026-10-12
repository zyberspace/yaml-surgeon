<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Comment;

/**
 * @internal
 */
#[CoversClass(Comment::class)]
final class CommentTest extends TestCase
{
    public function testConstructorSetsTheGivenValues(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 2, leadingSpaces: 0, blankLines: [1 => "\n"]);

        $this->assertSame("a\nb", $comment->comment, 'The comment should be the one passed to the constructor.');
        $this->assertSame(2, $comment->spacesBefore, 'The spaces before should be the ones passed in.');
        $this->assertSame(0, $comment->leadingSpaces, 'The leading spaces should be the ones passed in.');
        $this->assertSame([1 => "\n"], $comment->blankLines, 'The blank lines should be the ones passed in.');
    }

    public function testDefaultValues(): void
    {
        $comment = new Comment(comment: 'A comment');

        $this->assertSame(1, $comment->spacesBefore, 'A new comment should have one space in front of the \'#\' sign.');
        $this->assertSame(1, $comment->leadingSpaces, 'A new comment should have one space behind the \'#\' sign.');
        $this->assertSame([], $comment->blankLines, 'A new comment should have no blank lines.');
    }

    public function testWithCommentKeepsEverythingElse(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 2, leadingSpaces: 0, blankLines: [1 => "\n"]);

        $changed = $comment->withComment("c\nd");

        $this->assertSame("c\nd", $changed->comment, 'The new comment should carry the new text.');
        $this->assertSame(2, $changed->spacesBefore, 'The spaces before should survive a new text.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive a new text.');
        $this->assertSame([1 => "\n"], $changed->blankLines, 'The blank lines should survive a new text.');
        $this->assertSame("a\nb", $comment->comment, 'The comment that was changed should be left alone.');
    }

    public function testWithSpacesBeforeKeepsEverythingElse(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 2, leadingSpaces: 0, blankLines: [1 => "\n"]);

        $changed = $comment->withSpacesBefore(4);

        $this->assertSame(4, $changed->spacesBefore, 'The new comment should carry the new spaces before.');
        $this->assertSame("a\nb", $changed->comment, 'The text should survive new spaces before.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive new spaces before.');
        $this->assertSame([1 => "\n"], $changed->blankLines, 'The blank lines should survive new spaces before.');
        $this->assertSame(2, $comment->spacesBefore, 'The comment that was changed should be left alone.');
    }

    public function testWithLeadingSpacesKeepsEverythingElse(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 2, leadingSpaces: 0, blankLines: [1 => "\n"]);

        $changed = $comment->withLeadingSpaces(3);

        $this->assertSame(3, $changed->leadingSpaces, 'The new comment should carry the new leading spaces.');
        $this->assertSame("a\nb", $changed->comment, 'The text should survive new leading spaces.');
        $this->assertSame(2, $changed->spacesBefore, 'The spaces before should survive new leading spaces.');
        $this->assertSame([1 => "\n"], $changed->blankLines, 'The blank lines should survive new leading spaces.');
        $this->assertSame(0, $comment->leadingSpaces, 'The comment that was changed should be left alone.');
    }

    public function testWithBlankLinesKeepsEverythingElse(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 2, leadingSpaces: 0, blankLines: [1 => "\n"]);

        $changed = $comment->withBlankLines([2 => "\n\n"]);

        $this->assertSame([2 => "\n\n"], $changed->blankLines, 'The new comment should carry the new blank lines.');
        $this->assertSame("a\nb", $changed->comment, 'The text should survive new blank lines.');
        $this->assertSame(2, $changed->spacesBefore, 'The spaces before should survive new blank lines.');
        $this->assertSame(0, $changed->leadingSpaces, 'The leading spaces should survive new blank lines.');
        $this->assertSame([1 => "\n"], $comment->blankLines, 'The comment that was changed should be left alone.');
    }
}
