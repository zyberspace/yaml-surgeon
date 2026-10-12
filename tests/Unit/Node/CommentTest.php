<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(Comment::class)]
#[UsesClass(YamlNode::class)]
final class CommentTest extends TestCase
{
    public function testConstructorSetsTheGivenValues(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 2, leadingSpaces: 0);

        $this->assertSame('A comment', $comment->comment, 'The comment should be the one passed to the constructor.');
        $this->assertSame(2, $comment->spacesBefore, 'The spaces before should be the ones passed in.');
        $this->assertSame(0, $comment->leadingSpaces, 'The leading spaces should be the ones passed in.');
    }

    public function testDefaultValues(): void
    {
        $comment = new Comment(comment: 'A comment');

        $this->assertSame(1, $comment->spacesBefore, 'A new comment should have one space in front of the \'#\' sign.');
        $this->assertSame(1, $comment->leadingSpaces, 'A new comment should have one space behind the \'#\' sign.');
        $this->assertSame([], $comment->blankLines, 'A new comment should have no blank lines.');
    }

    public function testConstructorDoesNotMarkTheCommentAsChanged(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 2);

        $this->assertFalse($comment->wasChanged, 'A freshly parsed comment is not changed.');
    }

    public function testConstructorLeavesTheParentUnset(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 2);

        $this->assertNull($comment->parent, 'A comment has no parent before a node takes it.');
    }

    public function testChangingTheCommentMarksItAsChanged(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 2);

        $comment->comment = 'Another comment';

        $this->assertSame('Another comment', $comment->comment, 'The comment should hold the new value.');
        $this->assertTrue($comment->wasChanged, 'Changing the comment marks it as changed.');
    }

    public function testChangingTheSpacesBeforeMarksItAsChanged(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 2);

        $comment->spacesBefore = 4;

        $this->assertSame(4, $comment->spacesBefore, 'The spaces before should hold the new value.');
        $this->assertTrue($comment->wasChanged, 'Changing the spaces before marks the comment as changed.');
    }

    public function testChangingTheLeadingSpacesMarksItAsChanged(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 2);

        $comment->leadingSpaces = 3;

        $this->assertSame(3, $comment->leadingSpaces, 'The leading spaces should hold the new value.');
        $this->assertTrue($comment->wasChanged, 'Changing the leading spaces marks the comment as changed.');
    }

    public function testChangingTheCommentMarksTheParentNodeAsChanged(): void
    {
        $parent = new class(null, new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // The node guards are tested in YamlNodeTest
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $comment = new Comment(comment: 'A comment', spacesBefore: 2);
        $comment->parent = $parent;
        $this->assertFalse($parent->wasChanged, 'Attaching a comment does not change the node.');

        $comment->comment = 'Another comment';

        $this->assertTrue($parent->wasChanged, 'Changing a comment marks the node holding it as changed.');
    }

    public function testConstructorSetsTheGivenBlankLines(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 0, blankLines: [1 => "\n", 2 => "\n\n"]);

        $this->assertSame(
            [1 => "\n", 2 => "\n\n"],
            $comment->blankLines,
            'The blank lines should be the ones passed to the constructor.',
        );
        $this->assertFalse($comment->wasChanged, 'A freshly parsed comment is not changed.');
    }

    public function testChangingTheBlankLinesMarksItAsChanged(): void
    {
        $comment = new Comment(comment: "a\nb", spacesBefore: 0);

        $comment->blankLines = [1 => "\n"];

        $this->assertSame([1 => "\n"], $comment->blankLines, 'The blank lines should hold the new value.');
        $this->assertTrue($comment->wasChanged, 'Changing the blank lines marks the comment as changed.');
    }
}
