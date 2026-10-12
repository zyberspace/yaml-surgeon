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
use YamlSurgeon\YamlReference;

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

        new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                throw new \InvalidArgumentException('Invalid data on construct');
            }

            protected function guardFormat(object $format): void
            {
            }
        };
    }

    public function testDataPropertyGuardsDataType(): void
    {
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                if ($data === 'invalid data') {
                    throw new \InvalidArgumentException('Invalid data on change');
                }
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertSame('initial data', $node->data);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid data on change');

        $node->data = 'invalid data';
    }

    public function testChangingDataMarksNodeAsChanged(): void
    {
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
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
        $parent = new class(null, new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        $child = new class('initial data', new \stdClass(), parent: $parent) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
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

    public function testConstructorGuardsTheFormat(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid format on construct');

        new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
                throw new \InvalidArgumentException('Invalid format on construct');
            }
        };
    }

    public function testFormatPropertyGuardsTheFormat(): void
    {
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
                if ($format instanceof \ArrayObject) {
                    throw new \InvalidArgumentException('Invalid format on change');
                }
            }
        };

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid format on change');

        $node->format = new \ArrayObject();
    }

    public function testConstructorTakesTheFormatWithoutMarkingTheNodeAsChanged(): void
    {
        $format = new \stdClass();

        $node = new class('initial data', $format) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertSame($format, $node->format, 'The node should keep the format it was constructed with.');
        $this->assertFalse($node->wasChanged, 'A freshly constructed node is not changed.');
    }

    public function testChangingTheFormatMarksTheNodeAsChangedAndTakesTheFormat(): void
    {
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        $newFormat = new \stdClass();

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'Writing the format should store the new format.');
        $this->assertTrue($node->wasChanged, 'Writing the format should mark the node as changed.');
    }

    public function testCommentsDefaultToNull(): void
    {
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertNull($node->lineComment, 'A node without a line comment has none.');
        $this->assertNull($node->trailingComment, 'A node without a trailing comment has none.');
    }

    public function testConstructorTakesTheCommentsWithoutMarkingTheNodeAsChanged(): void
    {
        $line = $this->createStub(Comment::class);
        $trailing = $this->createStub(Comment::class);
        $format = new \stdClass();

        $node = new class('initial data', $format, lineComment: $line, trailingComment: $trailing) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertSame($line, $node->lineComment, 'The line comment should be the one passed in.');
        $this->assertSame($trailing, $node->trailingComment, 'The trailing comment should be the one passed in.');
        $this->assertSame($node, $line->parent, 'The constructor should set itself as the line comment parent.');
        $this->assertSame(
            $node,
            $trailing->parent,
            'The constructor should set itself as the trailing comment parent.',
        );
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');
    }

    public function testSettingTheLineCommentMarksTheNodeAsChangedAndTakesTheComment(): void
    {
        $comment = $this->createStub(Comment::class);
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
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
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $node->trailingComment = $comment;

        $this->assertSame($comment, $node->trailingComment, 'The trailing comment should hold the new value.');
        $this->assertSame($node, $comment->parent, 'Setting a trailing comment should set the node as its parent.');
        $this->assertTrue($node->wasChanged, 'Setting a trailing comment marks the node as changed.');
    }

    public function testChangingAnAttachedCommentMarksTheNodeAsChanged(): void
    {
        $comment = new Comment(comment: 'A comment', spacesBefore: 0);
        $node = new class('initial data', new \stdClass(), lineComment: $comment) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $comment->comment = 'Another comment';

        $this->assertTrue($node->wasChanged, 'A comment reaches markAsChanged() from outside the node hierarchy.');
    }

    public function testRemovingACommentMarksTheNodeAsChanged(): void
    {
        $comment = $this->createStub(Comment::class);

        $node = new class('initial data', new \stdClass(), lineComment: $comment) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $node->lineComment = null;

        $this->assertNull($node->lineComment, 'The line comment should be gone.');
        $this->assertTrue($node->wasChanged, 'Removing a line comment marks the node as changed.');
    }

    public function testChangingDataCallsOnDataChangedHook(): void
    {
        $yaml = $this->createStub(YamlReference::class);

        $node = new class('initial data', new \stdClass(), yaml: $yaml) extends YamlNode {
            public int $onDataChangedHookCalls = 0;

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // Guard check is done in a separate test
            }

            protected function guardFormat(object $format): void
            {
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
        $yaml = $this->createStub(YamlReference::class);

        $node = new class('initial data', new \stdClass(), yaml: $yaml) extends YamlNode {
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

            protected function guardFormat(object $format): void
            {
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

    public function testANodeBuiltInCodeHandsItsDataToTheFitFormatToDataHookOnly(): void
    {
        $node = new class('initial data', new \stdClass()) extends YamlNode {
            /**
             * @var list<array{0: string, 1: mixed, 2: mixed}>
             */
            public array $hookCalls = [];

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }

            protected function fitFormatToData(mixed $oldData, mixed $newData): void
            {
                $this->hookCalls[] = ['fitFormatToData', $oldData, $newData];
            }

            protected function onDataChanged(mixed $oldData, mixed $newData): void
            {
                $this->hookCalls[] = ['onDataChanged', $oldData, $newData];
            }
        };

        $this->assertSame(
            [['fitFormatToData', null, 'initial data']],
            $node->hookCalls,
            'A node without source should hand its data to the fit once, with null as the old data.',
        );
        $this->assertFalse($node->wasChanged, 'A node built in code is not changed.');

        $node->data = 'new data';

        $this->assertSame(
            [
                ['fitFormatToData', null, 'initial data'],
                ['fitFormatToData', 'initial data', 'new data'],
                ['onDataChanged', 'initial data', 'new data'],
            ],
            $node->hookCalls,
            'A data change should fit the format before it calls onDataChanged().',
        );
    }

    public function testTheAnchorDefaultsToNull(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertNull($node->anchor, 'A node carries no anchor until the parser that cut one hands it over.');
    }

    public function testSettingTheAnchorMarksTheNodeAsChangedAndTakesTheAnchor(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        $anchor = new Anchor(name: 'base', start: 10);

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
        $node = new class('data', new \stdClass(), parent: $document) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $node->anchor = new Anchor(name: 'base', start: 10);
    }

    public function testReplacingAnAnchorDropsBothNamesFromTheDocumentIndex(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('base', 'other');
        // A mock is built without its constructor, which is what usually sets the parent a change bubbles into
        new \ReflectionObject($document)->getProperty('parent')->setRawValue($document, null);
        $node = new class('data', new \stdClass(), parent: $document) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('anchor')->setRawValue($node, new Anchor(name: 'base', start: 10));

        $node->anchor = new Anchor(name: 'other', start: 10);
    }

    public function testDroppingAnAnchorDropsItsNameFromTheDocumentIndex(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('forgetAnchors')->with('base');
        // A mock is built without its constructor, which is what usually sets the parent a change bubbles into
        new \ReflectionObject($document)->getProperty('parent')->setRawValue($document, null);
        $node = new class('data', new \stdClass(), parent: $document) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('anchor')->setRawValue($node, new Anchor(name: 'base', start: 10));

        $node->anchor = null;
    }

    public function testTakingAnAnchorOutsideOfADocumentIndexesNothing(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        $anchor = new Anchor(name: 'base', start: 10);

        $node->anchor = $anchor;

        $this->assertSame($anchor, $node->anchor, 'A node that is in no document still takes an anchor.');
    }

    public function testRemovingTheAnchorMarksTheNodeAsChanged(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $node->anchor = null;

        $this->assertNull($node->anchor, 'The node should hold no anchor.');
        $this->assertTrue($node->wasChanged, 'Dropping an anchor marks the node as changed.');
    }

    public function testTheTagDefaultsToNull(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertNull($node->tag, 'A node carries no tag until the parser that cut one hands it over.');
    }

    public function testSettingTheTagMarksTheNodeAsChangedAndTakesTheTag(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        $tag = new Tag(name: '!!str', start: 10);

        $node->tag = $tag;

        $this->assertSame($tag, $node->tag, 'The node should hold the tag it was given.');
        $this->assertTrue($node->wasChanged, 'Setting a tag marks the node as changed.');
    }

    public function testReplacingTheTagMarksTheNodeAsChanged(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('tag')->setRawValue($node, new Tag(name: '!!str', start: 10));

        $node->tag = new Tag(name: '!Foo', start: 10);

        $this->assertSame('!Foo', $node->tag?->name, 'The node should hold the tag it was given last.');
        $this->assertTrue($node->wasChanged, 'Replacing a tag marks the node as changed.');
    }

    public function testRemovingTheTagMarksTheNodeAsChanged(): void
    {
        $node = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };
        new \ReflectionObject($node)->getProperty('tag')->setRawValue($node, new Tag(name: '!!str', start: 10));

        $node->tag = null;

        $this->assertNull($node->tag, 'The node should hold no tag.');
        $this->assertTrue($node->wasChanged, 'Dropping a tag marks the node as changed.');
    }

    public function testTheOriginalParentIsTheParentTheNodeWasCreatedBelow(): void
    {
        $parent = $this->createStub(YamlNode::class);

        $node = new class('data', new \stdClass(), parent: $parent) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $this->assertSame($parent, $node->originalParent, 'The original parent should be the constructor parent.');
    }

    public function testAdoptingAChildMakesTheNodeItsParentAndKeepsItsOriginalParent(): void
    {
        $originalParent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($originalParent, null);

        $child = new class('data', new \stdClass(), parent: $originalParent) extends YamlNode {
            public int $parentChanges = 0;

            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }

            protected function onParentChanged(): void
            {
                $this->parentChanges++;
            }
        };

        $adopter = new class('data', new \stdClass()) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $adopter->adoptChild($child);

        $this->assertSame($adopter, $child->parent, 'The adopting node should be the new parent of the child.');
        $this->assertSame($originalParent, $child->originalParent, 'The child should keep its original parent.');
        $this->assertSame(1, $child->parentChanges, 'The child should be told once that its parent changed.');

        $child->data = 'changed';

        $this->assertTrue($adopter->wasChanged, 'An edit of the child should mark its new parent as changed.');
        $this->assertFalse($originalParent->wasChanged, 'An edit of the child should leave its old parent alone.');
    }
}
