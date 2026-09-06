<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlAlias::class)]
#[UsesClass(YamlNode::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
final class YamlAliasTest extends TestCase
{
    public function testConstructorSetsTheGivenValues(): void
    {
        $alias = new YamlAlias('base', null);

        $this->assertSame('base', $alias->name, 'The name should be the one passed to the constructor.');
    }

    public function testConstructorDoesNotMarkTheAliasAsChanged(): void
    {
        $alias = new YamlAlias('base', null);

        $this->assertFalse($alias->wasChanged, 'A freshly parsed alias is not changed.');
    }

    public function testConstructorTakesTheComments(): void
    {
        $lineComment = new Comment('above', 0, 1);
        $trailingComment = new Comment('behind', 1, 1);

        $alias = new YamlAlias('base', null, null, $lineComment, $trailingComment);

        $this->assertSame($lineComment, $alias->lineComment, 'The line comment should be the one passed in.');
        $this->assertSame($trailingComment, $alias->trailingComment, 'The trailing comment should be the one in.');
    }

    public function testConstructorResolvesNothing(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->never())->method('findAnchoredNode');

        $alias = new YamlAlias('base', $document);

        $this->assertSame('base', $alias->name, 'An alias that was never read carries its name and nothing else.');
    }

    public function testDataIsTheAnchoredNodeTheDocumentHandsBack(): void
    {
        $anchoredNode = $this->createStub(YamlString::class);
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('findAnchoredNode')->willReturn($anchoredNode);

        $alias = new YamlAlias('base', $document);

        $this->assertSame($anchoredNode, $alias->data, 'The alias should point at the node the document found.');
        $this->assertSame($anchoredNode, $alias->data, 'The second read should be answered without a second walk.');
    }

    public function testDataIsLookedUpInTheDocumentAboveEveryParent(): void
    {
        $anchoredNode = $this->createStub(YamlString::class);
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($anchoredNode);

        $mapping = $this->createStub(YamlNode::class);
        new \ReflectionObject($mapping)->getProperty('parent')->setRawValue($mapping, $document);
        $pair = $this->createStub(YamlNode::class);
        new \ReflectionObject($pair)->getProperty('parent')->setRawValue($pair, $mapping);

        $alias = new YamlAlias('base', $pair);

        $this->assertSame($anchoredNode, $alias->data, 'The lookup should walk up until it reaches the document.');
    }

    public function testDataIsBoundedByTheOffsetOfTheAlias(): void
    {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionObject($yaml)->getProperty('start')->setRawValue($yaml, 42);

        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('findAnchoredNode')
            ->with('base', 42)
            ->willReturn($this->createStub(YamlString::class))
        ;

        new YamlAlias('base', $document, $yaml)->data;
    }

    public function testDataOfAnAliasThatWasBuiltByHandSeesTheWholeDocument(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('findAnchoredNode')
            ->with('base', PHP_INT_MAX)
            ->willReturn($this->createStub(YamlString::class))
        ;

        new YamlAlias('base', $document)->data;
    }

    public function testDataThrowsOutsideOfADocument(): void
    {
        $alias = new YamlAlias('base', null);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Can not resolve alias "*base" outside of a document.');

        $alias->data; // @phpstan-ignore expr.resultUnused
    }

    public function testDataThrowsOnAnUndefinedName(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn(null);

        $alias = new YamlAlias('base', $document);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Reference "base" does not exist.');

        $alias->data; // @phpstan-ignore expr.resultUnused
    }

    public function testDataWrapsAParseErrorFromTheBranchTheLookupWalkedInto(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willThrowException(
            new ParserException('Complex mappings are not supported.'),
        );

        $alias = new YamlAlias('base', $document);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Can not resolve alias "*base": Complex mappings are not supported.');

        $alias->data; // @phpstan-ignore expr.resultUnused
    }

    public function testChangingTheNameLooksTheAnchoredNodeUpAgain(): void
    {
        $first = $this->createStub(YamlString::class);
        $second = $this->createStub(YamlString::class);
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($first, $second);
        // A double is built without its constructor, which is what usually sets the parent a change bubbles into
        new \ReflectionObject($document)->getProperty('parent')->setRawValue($document, null);

        $alias = new YamlAlias('base', $document);
        $this->assertSame($first, $alias->data, 'The alias should point at what its first name resolved to.');

        $alias->name = 'other';

        $this->assertSame('other', $alias->name, 'The name should hold the new value.');
        $this->assertSame($second, $alias->data, 'A renamed alias points at what its new name resolves to.');
        $this->assertTrue($alias->wasChanged, 'Changing the name marks the alias as changed.');
    }

    public function testDataOnlyIsTheOneOfTheAnchoredNode(): void
    {
        $anchoredNode = new class('value', null) extends YamlNode {
            public mixed $dataOnly {
                get => $this->data;
            }

            protected function guardData(mixed $data): void
            {
                // The node guards are tested in YamlNodeTest
            }
        };

        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($anchoredNode);

        $alias = new YamlAlias('base', $document);

        $this->assertSame('value', $alias->dataOnly, 'An alias reads as the node it points at.');
    }

    public function testDataOnlyThrowsOnACycle(): void
    {
        // `a: &x [*x]` is a legal representation graph, but no plain PHP value can hold one
        $cyclicNode = new class(null, null) extends YamlNode {
            public ?YamlAlias $alias = null;

            public mixed $dataOnly {
                get => $this->alias?->dataOnly;
            }

            protected function guardData(mixed $data): void
            {
                // The node guards are tested in YamlNodeTest
            }
        };

        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($cyclicNode);

        $alias = new YamlAlias('base', $document);
        $cyclicNode->alias = $alias;

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Circular reference detected for alias "*base".');

        $alias->dataOnly; // @phpstan-ignore expr.resultUnused
    }

    public function testDataOnlyCanBeReadAgainAfterACycleWasReported(): void
    {
        $cyclicNode = new class(null, null) extends YamlNode {
            public ?YamlAlias $alias = null;

            public mixed $dataOnly {
                get => $this->alias?->dataOnly;
            }

            protected function guardData(mixed $data): void
            {
                // The node guards are tested in YamlNodeTest
            }
        };

        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($cyclicNode);

        $alias = new YamlAlias('base', $document);
        $cyclicNode->alias = $alias;

        try {
            $alias->dataOnly; // @phpstan-ignore expr.resultUnused
        } catch (ParserException) {
            $cyclicNode->alias = null;
        }

        $this->assertNull($alias->dataOnly, 'The cycle guard is lifted again once the read is over.');
    }

    public function testGuardDataRejectsAnythingButANode(): void
    {
        $alias = new YamlAlias('base', null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlAlias data must be the YamlNode it points at.');

        $alias->data = 'base'; // @phpstan-ignore assign.propertyType
    }
}
