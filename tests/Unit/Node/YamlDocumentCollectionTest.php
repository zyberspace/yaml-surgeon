<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Format\DocumentCollectionFormat;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlString;

/**
 * @internal
 */
#[CoversClass(YamlDocumentCollection::class)]
#[UsesClass(YamlDocument::class)]
#[UsesClass(YamlString::class)]
final class YamlDocumentCollectionTest extends TestCase
{
    public function testCollectionIsAlwaysTheRootElement(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->assertNull($collection->parent, 'A YamlDocumentCollection can never have a parent.');
    }

    public function testChangingTheFormatMarksTheCollectionAsChanged(): void
    {
        $format = $this->createStub(DocumentCollectionFormat::class);
        $newFormat = $this->createStub(DocumentCollectionFormat::class);

        $collection = new YamlDocumentCollection(format: $format);

        $this->assertSame($format, $collection->format, 'The collection should keep the format it was parsed with.');
        $this->assertFalse($collection->wasChanged, 'A freshly parsed collection is not changed.');

        $collection->format = $newFormat;

        $this->assertSame($newFormat, $collection->format, 'Writing the format should store the new format.');
        $this->assertTrue($collection->wasChanged, 'Writing the format should mark the collection as changed.');
    }

    public function testInvalidDataThrowsError(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlDocumentCollection data must be a non-associative array of YamlDocument elements.',
        );

        $collection->data = 'not an array';
    }

    public function testAssociativeArrayThrowsError(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlDocumentCollection data must be a non-associative array of YamlDocument elements.',
        );

        $collection->data = ['first' => $this->createStub(YamlDocument::class)];
    }

    public function testNonDocumentElementThrowsError(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'YamlDocumentCollection data must be a non-associative array of YamlDocument elements.',
        );

        $collection->data = [$this->createStub(YamlString::class)];
    }

    public function testOffsetExists(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $collection[] = $this->createStub(YamlDocument::class);

        $this->assertTrue(isset($collection[0]));
        $this->assertFalse(isset($collection[1]));
    }

    public function testOffsetExistsThrowsErrorOnNonIntegerOffset(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlDocumentCollection keys have to be integers.');

        $collection->offsetExists('nope'); // @phpstan-ignore argument.type
    }

    public function testOffsetGetThrowsErrorOnUnknownOffset(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unknown offset "0" in YamlDocumentCollection.');

        $collection->offsetGet(0);
    }

    public function testOffsetSetAppendsWithoutAKey(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $first = $this->createStub(YamlDocument::class);
        $second = $this->createStub(YamlDocument::class);

        $collection[] = $first;
        $collection[] = $second;

        $this->assertCount(2, $collection);
        $this->assertSame($first, $collection[0]);
        $this->assertSame($second, $collection[1]);
    }

    public function testOffsetSetReplacesAnExistingDocument(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $collection[] = $this->createStub(YamlDocument::class);

        $replacement = $this->createStub(YamlDocument::class);
        $collection[0] = $replacement;

        $this->assertCount(1, $collection);
        $this->assertSame($replacement, $collection[0]);
    }

    public function testOffsetSetThrowsErrorOnNonIntegerOffset(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlDocumentCollection keys have to be integers.');

        $collection->offsetSet(
            'nope', // @phpstan-ignore argument.type
            $this->createStub(YamlDocument::class),
        );
    }

    public function testOffsetSetThrowsErrorOnNonDocumentValue(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlDocumentCollection only allows YamlDocuments as value.');

        $collection->offsetSet(null, $this->createStub(YamlString::class)); // @phpstan-ignore argument.type
    }

    public function testOffsetSetThrowsErrorOnAGapCreatingOffset(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $collection[] = $this->createStub(YamlDocument::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'Can not set offset "5" in YamlDocumentCollection. Offsets have to be consecutive, so the highest '
            .'allowed offset is 1.',
        );

        $collection[5] = $this->createStub(YamlDocument::class);
    }

    public function testOffsetSetThrowsErrorOnANegativeOffset(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'Can not set offset "-1" in YamlDocumentCollection. Offsets have to be consecutive, so the highest '
            .'allowed offset is 0.',
        );

        $collection[-1] = $this->createStub(YamlDocument::class);
    }

    public function testOffsetUnsetKeepsTheRemainingDocumentsAList(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $first = $this->createStub(YamlDocument::class);
        $second = $this->createStub(YamlDocument::class);
        $third = $this->createStub(YamlDocument::class);
        $collection[] = $first;
        $collection[] = $second;
        $collection[] = $third;

        unset($collection[0]);

        $this->assertCount(2, $collection);
        $this->assertSame($second, $collection[0]);
        $this->assertSame($third, $collection[1]);
    }

    public function testOffsetUnsetThrowsErrorOnUnknownOffset(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unknown offset "0" in YamlDocumentCollection.');

        unset($collection[0]);
    }

    public function testCount(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->assertCount(0, $collection);

        $collection[] = $this->createStub(YamlDocument::class);
        $this->assertCount(1, $collection);
    }

    public function testIteration(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $first = $this->createStub(YamlDocument::class);
        $second = $this->createStub(YamlDocument::class);
        $collection[] = $first;
        $collection[] = $second;

        $seen = [];
        foreach ($collection as $index => $document) {
            $seen[$index] = $document;
        }

        $this->assertSame([0 => $first, 1 => $second], $seen);
    }

    public function testAddingADocumentMarksTheCollectionAsChanged(): void
    {
        $collection = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->assertFalse($collection->wasChanged);

        $collection[] = $this->createStub(YamlDocument::class);

        $this->assertTrue($collection->wasChanged);
    }

    public function testRemovingADocumentMarksTheCollectionAsChanged(): void
    {
        $collection = new YamlDocumentCollection(
            [$this->createStub(YamlDocument::class)],
            format: $this->createStub(DocumentCollectionFormat::class),
        );

        $this->assertFalse($collection->wasChanged, 'A freshly parsed collection is not changed.');

        unset($collection[0]);

        $this->assertTrue($collection->wasChanged);
    }

    public function testDataOnlyIsAListOfThePlainDataOfItsDocuments(): void
    {
        $document1 = $this->createMock(YamlDocument::class);
        $document1->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['a' => 1]);
        $document2 = $this->createMock(YamlDocument::class);
        $document2->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['b' => 2]);

        $collection = new YamlDocumentCollection(
            [$document1, $document2],
            format: $this->createStub(DocumentCollectionFormat::class),
        );

        $this->assertSame(
            [['a' => 1], ['b' => 2]],
            $collection->dataOnly,
            'The documents should come out as a list, in the order they hold in the file.',
        );
    }

    public function testSettingTheDataMakesTheNodeTheParentOfEveryEntry(): void
    {
        $node = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));
        $entry = $this->createStub(YamlDocument::class);

        $node->data = [$entry];

        $this->assertSame($node, $entry->parent, 'The node should become the parent of every new entry.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlDocumentCollection(format: $this->createStub(DocumentCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlDocumentCollection format must be a DocumentCollectionFormat.');

        $node->format = new \stdClass();
    }
}
