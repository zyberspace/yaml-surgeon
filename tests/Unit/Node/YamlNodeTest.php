<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlNode;

/**
 * @internal
 */
#[CoversClass(YamlNode::class)]
#[UsesClass(Comment::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(Tag::class)]
final class YamlNodeTest extends TestCase
{
    public function testConstructorGuardsDataType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid data on construct');

        new class('initial data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                throw new \InvalidArgumentException('Invalid data on construct');
            }
        };
    }

    public function testDataPropertyGuardsDataType(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                if ($data === 'invalid data') {
                    throw new \InvalidArgumentException('Invalid data on change');
                }
            }
        };

        $this->assertSame('initial data', $node->data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid data on change');

        $node->data = 'invalid data';
    }

    public function testChangingDataMarksNodeAsChanged(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertSame($node->data, 'initial data');
        $this->assertFalse($node->wasChanged);

        $node->data = 'new data';
        $this->assertSame($node->data, 'new data');
        $this->assertTrue($node->wasChanged);
    }

    public function testChangingChildDataMarksParentAsChanged(): void
    {
        $parent = new class(null, null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };
        $child = new class('initial data', $parent) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertSame('initial data', $child->data);
        $this->assertFalse($child->wasChanged);
        $this->assertFalse($parent->wasChanged);

        $child->data = 'new data';
        $this->assertSame('new data', $child->data);
        $this->assertTrue($child->wasChanged);
        $this->assertTrue($parent->wasChanged);
    }

    public function testCommentsDefaultToNull(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertNull($node->lineComment, 'A node without a line comment has none.');
        $this->assertNull($node->trailingComment, 'A node without a trailing comment has none.');
    }

    public function testConstructorTakesTheCommentsWithoutMarkingTheNodeAsChanged(): void
    {
        $lineComment = $this->createStub(Comment::class);
        $trailingComment = $this->createStub(Comment::class);

        $node = new class('initial data', null, null, $lineComment, $trailingComment) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertSame($lineComment, $node->lineComment, 'The line comment should be the one passed in.');
        $this->assertSame($trailingComment, $node->trailingComment, 'The trailing comment should be the one passed in.');
        $this->assertSame($node, $lineComment->parent, 'The constructor should set itself as the line comment parent.');
        $this->assertSame(
            $node,
            $trailingComment->parent,
            'The constructor should set itself as the trailing comment parent.',
        );
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');
    }

    public function testSettingTheLineCommentMarksTheNodeAsChangedAndTakesTheComment(): void
    {
        $comment = $this->createStub(Comment::class);
        $node = new class('initial data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $node->lineComment = $comment;

        $this->assertSame($comment, $node->lineComment, 'The line comment should hold the new value.');
        $this->assertSame($node, $comment->parent, 'Setting a line comment should set the node as its parent.');
        $this->assertTrue($node->wasChanged, 'Setting a line comment marks the node as changed.');
    }

    public function testSettingTheTrailingCommentMarksTheNodeAsChangedAndTakesTheComment(): void
    {
        $comment = $this->createStub(Comment::class);
        $node = new class('initial data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $node->trailingComment = $comment;

        $this->assertSame($comment, $node->trailingComment, 'The trailing comment should hold the new value.');
        $this->assertSame($node, $comment->parent, 'Setting a trailing comment should set the node as its parent.');
        $this->assertTrue($node->wasChanged, 'Setting a trailing comment marks the node as changed.');
    }

    public function testChangingAnAttachedCommentMarksTheNodeAsChanged(): void
    {
        $comment = new Comment('A comment', 0, 1);
        $node = new class('initial data', null, null, $comment) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $comment->comment = 'Another comment';

        $this->assertTrue($node->wasChanged, 'A comment reaches markAsChanged() from outside the node hierarchy.');
    }

    public function testRemovingACommentMarksTheNodeAsChanged(): void
    {
        $node = new class('initial data', null, null, $this->createStub(Comment::class)) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }
        };

        $node->lineComment = null;

        $this->assertNull($node->lineComment, 'The line comment should be gone.');
        $this->assertTrue($node->wasChanged, 'Removing a line comment marks the node as changed.');
    }

    public function testChangingDataCallsOnDataChangedHook(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public int $onDataChangedHookCalls = 0;

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function onDataChanged(mixed $oldData, mixed $newData): void
            {
                $this->onDataChangedHookCalls++;
            }
        };

        $this->assertSame('initial data', $node->data);
        $this->assertSame(0, $node->onDataChangedHookCalls);

        $node->data = 'new data';
        $this->assertSame('new data', $node->data);
        $this->assertSame(1, $node->onDataChangedHookCalls);
    }

    public function testOnDataChangedHookReceivesOldAndNewData(): void
    {
        $node = new class('initial data', null) extends YamlNode {
            public int $_hookCalls = 0;

            /**
             * @var mixed[]
             */
            public array $_oldData = [];

            /**
             * @var mixed[]
             */
            public array $_newData = [];

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function onDataChanged(mixed $oldData, mixed $newData): void
            {
                $this->_hookCalls++;
                $this->_oldData[] = $oldData;
                $this->_newData[] = $newData;
            }
        };

        $this->assertSame('initial data', $node->data);
        $this->assertSame(0, $node->_hookCalls);
        $this->assertCount(0, $node->_oldData);
        $this->assertCount(0, $node->_newData);

        $node->data = 'new data';
        $this->assertSame('new data', $node->data);
        $this->assertSame(1, $node->_hookCalls);
        $this->assertCount(1, $node->_oldData);
        $this->assertCount(1, $node->_newData);
        $this->assertSame('initial data', $node->_oldData[0]);
        $this->assertSame('new data', $node->_newData[0]);
    }

    public function testTheAnchorDefaultsToNull(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $this->assertNull($node->anchor, 'A node carries no anchor until the parser that cut one hands it over.');
    }

    public function testSettingTheAnchorMarksTheNodeAsChangedAndTakesTheAnchor(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        $anchor = new Anchor('base', ' ', 10);

        $node->anchor = $anchor;

        $this->assertSame($anchor, $node->anchor, 'The node should hold the anchor it was given.');
        $this->assertTrue($node->wasChanged, 'Setting an anchor marks the node as changed.');
    }

    public function testTakingAnAnchorDropsItsNameFromTheDocumentIndex(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('base');
        // A mock is built without its constructor, which is what usually sets the parent a change bubbles into
        new \ReflectionObject($document)->getProperty('parent')->setRawValue($document, null);
        $node = new class('data', $document) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $node->anchor = new Anchor('base', ' ', 10);
    }

    public function testReplacingAnAnchorDropsBothNamesFromTheDocumentIndex(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('base', 'other');
        // A mock is built without its constructor, which is what usually sets the parent a change bubbles into
        new \ReflectionObject($document)->getProperty('parent')->setRawValue($document, null);
        $node = new class('data', $document) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('anchor')->setRawValue($node, new Anchor('base', ' ', 10));

        $node->anchor = new Anchor('other', ' ', 10);
    }

    public function testDroppingAnAnchorDropsItsNameFromTheDocumentIndex(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('base');
        // A mock is built without its constructor, which is what usually sets the parent a change bubbles into
        new \ReflectionObject($document)->getProperty('parent')->setRawValue($document, null);
        $node = new class('data', $document) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('anchor')->setRawValue($node, new Anchor('base', ' ', 10));

        $node->anchor = null;
    }

    public function testTakingAnAnchorOutsideOfADocumentIndexesNothing(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        $anchor = new Anchor('base', ' ', 10);

        $node->anchor = $anchor;

        $this->assertSame($anchor, $node->anchor, 'A node that is in no document still takes an anchor.');
    }

    public function testRemovingTheAnchorMarksTheNodeAsChanged(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $node->anchor = null;

        $this->assertNull($node->anchor, 'The node should hold no anchor.');
        $this->assertTrue($node->wasChanged, 'Dropping an anchor marks the node as changed.');
    }

    public function testTheTagDefaultsToNull(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $this->assertNull($node->tag, 'A node carries no tag until the parser that cut one hands it over.');
    }

    public function testSettingTheTagMarksTheNodeAsChangedAndTakesTheTag(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        $tag = new Tag('!!str', ' ', 10);

        $node->tag = $tag;

        $this->assertSame($tag, $node->tag, 'The node should hold the tag it was given.');
        $this->assertTrue($node->wasChanged, 'Setting a tag marks the node as changed.');
    }

    public function testReplacingTheTagMarksTheNodeAsChanged(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('tag')->setRawValue($node, new Tag('!!str', ' ', 10));

        $node->tag = new Tag('!Foo', ' ', 10);

        $this->assertSame('!Foo', $node->tag?->name, 'The node should hold the tag it was given last.');
        $this->assertTrue($node->wasChanged, 'Replacing a tag marks the node as changed.');
    }

    public function testRemovingTheTagMarksTheNodeAsChanged(): void
    {
        $node = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('tag')->setRawValue($node, new Tag('!!str', ' ', 10));

        $node->tag = null;

        $this->assertNull($node->tag, 'The node should hold no tag.');
        $this->assertTrue($node->wasChanged, 'Dropping a tag marks the node as changed.');
    }

    public function testTheOriginalParentIsTheParentTheNodeWasCreatedBelow(): void
    {
        $parent = $this->createStub(YamlNode::class);

        $node = new class('data', $parent) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $this->assertSame($parent, $node->originalParent, 'The original parent should be the constructor parent.');
    }

    public function testAdoptingAChildMakesTheNodeItsParentAndKeepsItsOriginalParent(): void
    {
        $originalParent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($originalParent, null);

        $child = new class('data', $originalParent) extends YamlNode {
            public int $parentChanges = 0;

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function onParentChanged(): void
            {
                $this->parentChanges++;
            }
        };

        $adopter = new class('data', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            /**
             * @param YamlNode<mixed> $child
             */
            public function adopt(YamlNode $child): void
            {
                $this->adoptChild($child);
            }

            protected function guardData(mixed $data): void
            {
            }
        };

        $adopter->adopt($child);

        $this->assertSame($adopter, $child->parent, 'The adopting node should be the new parent of the child.');
        $this->assertSame($originalParent, $child->originalParent, 'The child should keep its original parent.');
        $this->assertSame(1, $child->parentChanges, 'The child should be told once that its parent changed.');

        $child->data = 'changed';

        $this->assertTrue($adopter->wasChanged, 'An edit of the child should mark its new parent as changed.');
        $this->assertFalse($originalParent->wasChanged, 'An edit of the child should leave its old parent alone.');
    }
}
