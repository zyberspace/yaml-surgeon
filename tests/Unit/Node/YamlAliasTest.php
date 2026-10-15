<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\AliasFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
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
        $alias = new YamlAlias('base');

        $this->assertSame('base', $alias->name, 'The name should be the one passed to the constructor.');
    }

    public function testTheFormatDefaultsToAnEmptyFormat(): void
    {
        $alias = new YamlAlias('base');

        $this->assertEquals(new AliasFormat(), $alias->format, 'An alias should carry the empty alias format.');
    }

    public function testConstructorTakesTheFormatWithoutMarkingTheAliasAsChanged(): void
    {
        $format = $this->createStub(AliasFormat::class);

        $alias = new YamlAlias('base', format: $format);

        $this->assertSame($format, $alias->format, 'The alias should keep the format it was parsed with.');
        $this->assertFalse($alias->wasChanged, 'A freshly parsed alias is not changed.');
    }

    public function testConstructorDoesNotMarkTheAliasAsChanged(): void
    {
        $alias = new YamlAlias('base');

        $this->assertFalse($alias->wasChanged, 'A freshly parsed alias is not changed.');
    }

    public function testConstructorTakesTheComments(): void
    {
        $lineComment = new Comment(comment: 'above')->withSpacesBefore(0);
        $trailingComment = new Comment(comment: 'behind');

        $alias = new YamlAlias('base', lineComment: $lineComment, trailingComment: $trailingComment);

        $this->assertSame($lineComment, $alias->lineComment, 'The line comment should be the one passed in.');
        $this->assertSame($trailingComment, $alias->trailingComment, 'The trailing comment should be the one in.');
    }

    public function testConstructorResolvesNothing(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->never())->method('findAnchoredNode');

        $alias = new YamlAlias('base', parent: $document);

        $this->assertSame('base', $alias->name, 'An alias that was never read carries its name and nothing else.');
    }

    public function testDataIsTheAnchoredNodeTheDocumentHandsBack(): void
    {
        $anchoredNode = $this->createStub(YamlString::class);
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('findAnchoredNode')->willReturn($anchoredNode);

        $alias = new YamlAlias('base', parent: $document);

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

        $alias = new YamlAlias('base', parent: $pair);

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

        new YamlAlias('base', parent: $document, yaml: $yaml)->data;
    }

    public function testDataOfAnAliasThatWasBuiltByHandSeesTheWholeDocument(): void
    {
        $document = $this->createMock(YamlDocument::class);
        $document->expects($this->once())->method('findAnchoredNode')
            ->with('base', PHP_INT_MAX)
            ->willReturn($this->createStub(YamlString::class))
        ;

        new YamlAlias('base', parent: $document)->data;
    }

    public function testDataThrowsOutsideOfADocument(): void
    {
        $alias = new YamlAlias('base');

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Can not resolve alias "*base" outside of a document.');

        $alias->data; // @phpstan-ignore expr.resultUnused
    }

    public function testDataThrowsOnAnUndefinedName(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn(null);

        $alias = new YamlAlias('base', parent: $document);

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

        $alias = new YamlAlias('base', parent: $document);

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

        $alias = new YamlAlias('base', parent: $document);
        $this->assertSame($first, $alias->data, 'The alias should point at what its first name resolved to.');

        $alias->name = 'other';

        $this->assertSame('other', $alias->name, 'The name should hold the new value.');
        $this->assertSame($second, $alias->data, 'A renamed alias points at what its new name resolves to.');
        $this->assertTrue($alias->wasChanged, 'Changing the name marks the alias as changed.');
    }

    #[DataProvider('provideConstructorThrowsOnAnInvalidNameCases')]
    public function testConstructorThrowsOnAnInvalidName(string $name, string $expectedMessage): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new YamlAlias($name);
    }

    /**
     * @return iterable<string, array{name: string, expectedMessage: string}>
     */
    public static function provideConstructorThrowsOnAnInvalidNameCases(): iterable
    {
        yield 'no name at all' => [
            'name' => '',
            'expectedMessage' => 'Alias $name must not be empty.',
        ];

        yield 'a name broken by a space' => [
            'name' => 'base other',
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a line break' => [
            'name' => "base\nother",
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name broken by a carriage return' => [
            'name' => "base\rother",
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence opener' => [
            'name' => 'base[',
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow sequence closer' => [
            'name' => 'base]',
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping opener' => [
            'name' => 'base{',
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a flow mapping closer' => [
            'name' => 'base}',
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];

        yield 'a name carrying a comma' => [
            'name' => 'base,other',
            'expectedMessage' => 'Alias $name must not contain whitespace or any of "[]{},".',
        ];
    }

    public function testChangingTheNameGuardsTheNewName(): void
    {
        $alias = new YamlAlias('base');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Alias $name must not contain whitespace or any of "[]{},".');

        $alias->name = 'a b';
    }

    public function testChangingTheNameToAnInvalidNameKeepsTheOldName(): void
    {
        $alias = new YamlAlias('base');

        try {
            $alias->name = 'a b';
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame('base', $alias->name, 'A rejected name should leave the old name in place.');
        $this->assertFalse($alias->wasChanged, 'A rejected name does not mark the alias as changed.');
    }

    public function testDataOnlyIsTheOneOfTheAnchoredNode(): void
    {
        $anchoredNode = new class('value', new \stdClass()) extends YamlNode {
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

        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($anchoredNode);

        $alias = new YamlAlias('base', parent: $document);

        $this->assertSame('value', $alias->dataOnly, 'An alias reads as the node it points at.');
    }

    public function testDataOnlyThrowsOnACycle(): void
    {
        // `a: &x [*x]` is a legal representation graph, but no plain PHP value can hold one
        $cyclicNode = new class(null, new \stdClass()) extends YamlNode {
            public ?YamlAlias $alias = null;

            public mixed $dataOnly {
                get => $this->alias?->dataOnly;
            }

            protected function guardData(mixed $data): void
            {
                // The node guards are tested in YamlNodeTest
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($cyclicNode);

        $alias = new YamlAlias('base', parent: $document);
        $cyclicNode->alias = $alias;

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Circular reference detected for alias "*base".');

        $alias->dataOnly; // @phpstan-ignore expr.resultUnused
    }

    public function testDataOnlyCanBeReadAgainAfterACycleWasReported(): void
    {
        $cyclicNode = new class(null, new \stdClass()) extends YamlNode {
            public ?YamlAlias $alias = null;

            public mixed $dataOnly {
                get => $this->alias?->dataOnly;
            }

            protected function guardData(mixed $data): void
            {
                // The node guards are tested in YamlNodeTest
            }

            protected function guardFormat(object $format): void
            {
            }
        };

        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($cyclicNode);

        $alias = new YamlAlias('base', parent: $document);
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
        $alias = new YamlAlias('base');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlAlias data must be the YamlNode it points at.');

        $alias->data = 'base'; // @phpstan-ignore assign.propertyType
    }

    public function testIssetAsksTheAnchoredNode(): void
    {
        $mapping = $this->createMock(YamlMapping::class);
        $mapping->expects($this->once())->method('offsetExists')->with('title')->willReturn(true);
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($mapping);

        $alias = new YamlAlias('base', parent: $document);

        $this->assertTrue(isset($alias['title']), 'An alias should ask the anchored node whether a key exists.');
    }

    public function testIssetIsFalseForAScalarAnchoredNode(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($this->createStub(YamlString::class));

        $alias = new YamlAlias('base', parent: $document);

        $this->assertFalse(isset($alias['title']), 'An alias that points at a scalar holds no keys.');
    }

    public function testOffsetGetReturnsTheNodeOfTheAnchoredNode(): void
    {
        $node = $this->createStub(YamlNode::class);
        $mapping = $this->createMock(YamlMapping::class);
        $mapping->expects($this->once())->method('offsetGet')->with('title')->willReturn($node);
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($mapping);

        $alias = new YamlAlias('base', parent: $document);

        $this->assertSame($node, $alias['title'], 'An alias should hand out the node the anchored node holds.');
    }

    public function testOffsetGetThrowsForAScalarAnchoredNode(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($this->createStub(YamlString::class));

        $alias = new YamlAlias('base', parent: $document);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'YamlAlias can only be used as an array when its data is a mapping or a sequence.',
        );

        $alias->offsetGet('title');
    }

    public function testOffsetSetSetsTheNodeOnTheAnchoredNode(): void
    {
        $node = $this->createStub(YamlNode::class);
        $mapping = $this->createMock(YamlMapping::class);
        $mapping->expects($this->once())->method('offsetSet')->with('title', $node);
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($mapping);

        $alias = new YamlAlias('base', parent: $document);

        $alias['title'] = $node; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetWithoutKeyAppendsToTheAnchoredNode(): void
    {
        $node = $this->createStub(YamlNode::class);
        $sequence = $this->createMock(YamlSequence::class);
        $sequence->expects($this->once())->method('offsetSet')->with(null, $node);
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($sequence);

        $alias = new YamlAlias('base', parent: $document);

        $alias[] = $node; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetThrowsForAScalarAnchoredNode(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($this->createStub(YamlString::class));

        $alias = new YamlAlias('base', parent: $document);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'YamlAlias can only be used as an array when its data is a mapping or a sequence.',
        );

        $alias['title'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetUnsetRemovesTheKeyFromTheAnchoredNode(): void
    {
        $mapping = $this->createMock(YamlMapping::class);
        $mapping->expects($this->once())->method('offsetUnset')->with('title');
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($mapping);

        $alias = new YamlAlias('base', parent: $document);

        unset($alias['title']);
    }

    public function testOffsetUnsetThrowsForAScalarAnchoredNode(): void
    {
        $document = $this->createStub(YamlDocument::class);
        $document->method('findAnchoredNode')->willReturn($this->createStub(YamlString::class));

        $alias = new YamlAlias('base', parent: $document);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'YamlAlias can only be used as an array when its data is a mapping or a sequence.',
        );

        unset($alias['title']);
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlAlias('base');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlAlias format must be an AliasFormat.');

        $node->format = new \stdClass();
    }
}
