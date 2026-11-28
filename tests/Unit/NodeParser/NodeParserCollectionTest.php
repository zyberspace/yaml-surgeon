<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\NodeParserCollectionException;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlAliasParser;
use YamlSurgeon\NodeParser\YamlBooleanParser;
use YamlSurgeon\NodeParser\YamlDocumentCollectionParser;
use YamlSurgeon\NodeParser\YamlDocumentParser;
use YamlSurgeon\NodeParser\YamlFlowMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\YamlFlowMappingMergeKeyParser;
use YamlSurgeon\NodeParser\YamlFlowMappingParser;
use YamlSurgeon\NodeParser\YamlFlowSequenceItemParser;
use YamlSurgeon\NodeParser\YamlFlowSequenceParser;
use YamlSurgeon\NodeParser\YamlMappingKeyValuePairParser;
use YamlSurgeon\NodeParser\YamlMappingMergeKeyParser;
use YamlSurgeon\NodeParser\YamlMappingParser;
use YamlSurgeon\NodeParser\YamlNullParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlSequenceItemParser;
use YamlSurgeon\NodeParser\YamlSequenceParser;
use YamlSurgeon\NodeParser\YamlStringParser;

/**
 * @internal
 */
#[CoversClass(NodeParserCollection::class)]
#[CoversClass(NodeParserCollectionException::class)]
#[UsesClass(YamlDocumentCollectionParser::class)]
#[UsesClass(YamlDocumentParser::class)]
#[UsesClass(YamlNullParser::class)]
#[UsesClass(YamlBooleanParser::class)]
#[UsesClass(YamlNumberParser::class)]
#[UsesClass(YamlStringParser::class)]
#[UsesClass(YamlAliasParser::class)]
#[UsesClass(YamlMappingParser::class)]
#[UsesClass(YamlMappingKeyValuePairParser::class)]
#[UsesClass(YamlMappingMergeKeyParser::class)]
#[UsesClass(YamlSequenceParser::class)]
#[UsesClass(YamlSequenceItemParser::class)]
#[UsesClass(YamlFlowSequenceParser::class)]
#[UsesClass(YamlFlowSequenceItemParser::class)]
#[UsesClass(YamlFlowMappingParser::class)]
#[UsesClass(YamlFlowMappingKeyValuePairParser::class)]
#[UsesClass(YamlFlowMappingMergeKeyParser::class)]
final class NodeParserCollectionTest extends TestCase
{
    public function testAddDefaultParsersAddsAtLeastOneParser(): void
    {
        $collection = new NodeParserCollection();
        $reflection = new \ReflectionClass(NodeParserCollection::class);

        $this->assertEmpty(
            $reflection->getProperty('parsers')->getValue($collection),
            'Parser list should be empty by default',
        );

        $sameInstance = $collection->addDefaultParsers($this->createStub(BlockParserInterface::class));

        $this->assertSame($collection, $sameInstance, 'addDefaultParsers() should return the same instance');

        $this->assertNotEmpty(
            $reflection->getProperty('parsers')->getValue($collection),
            'Parser list should not be empty after adding default parsers',
        );

        // Check actual parser count for infection test
        $this->assertCount(17, $collection, 'Parser list should contain 17 parsers after adding default parsers');
    }

    public function testAddParser(): void
    {
        $parser = $this->createStub(NodeParserInterface::class);

        $collection = new NodeParserCollection();
        $reflection = new \ReflectionClass(NodeParserCollection::class);

        $this->assertEmpty(
            $reflection->getProperty('parsers')->getValue($collection),
            'Parser list should be empty by default',
        );

        $sameInstance = $collection->addParser($parser);
        $this->assertSame($collection, $sameInstance, 'addParser() should return the same instance');

        /** @var array<class-string<YamlNode<mixed>>, NodeParserInterface<YamlNode<mixed>>> $parsers */
        $parsers = $reflection->getProperty('parsers')->getValue($collection);
        $this->assertCount(1, $parsers, 'Parser list should contain one parser after adding a parser');

        $this->assertSame($parser, array_values($parsers)[0]);
    }

    public function testAddParserReplacesAPreviouslyAddedParserForTheSameNodeClass(): void
    {
        $parser = $this->createStub(NodeParserInterface::class);
        $parser->method('getPriority')->willReturn(100);
        $parser->method('willReturn')->willReturn(YamlString::class);
        $replacement = $this->createStub(NodeParserInterface::class);
        $replacement->method('getPriority')->willReturn(210);
        $replacement->method('willReturn')->willReturn(YamlString::class);

        $collection = new NodeParserCollection()->addParser($parser);

        $this->assertCount(1, $collection, 'The collection holds the first parser.');
        $this->assertSame(
            $parser,
            $collection->getParser(YamlString::class),
            'The first parser is the one registered for the node class.',
        );

        $collection->addParser($replacement);

        $this->assertCount(
            1,
            $collection,
            'A parser for an already registered node class replaces the previous one instead of being added.',
        );
        $this->assertSame(
            $replacement,
            $collection->getParser(YamlString::class),
            'The parser added last is the one kept for a node class.',
        );
    }

    public function testHasParser(): void
    {
        $parser = $this->createStub(NodeParserInterface::class);

        $collection = new NodeParserCollection();

        $this->assertFalse($collection->hasParser($parser->willReturn()));

        $collection->addParser($parser);

        $this->assertTrue($collection->hasParser($parser->willReturn()));

        // @phpstan-ignore argument.type
        $this->assertFalse($collection->hasParser('Not\Existing\Parser'));
    }

    public function testGetParser(): void
    {
        $parser = $this->createStub(NodeParserInterface::class);
        $parser->method('willReturn')->willReturn(YamlString::class);

        $collection = new NodeParserCollection();
        $collection->addParser($parser);

        $this->assertSame($parser, $collection->getParser(YamlString::class));
    }

    public function testGetParserThrowsError(): void
    {
        $collection = new NodeParserCollection();

        $this->expectException(NodeParserCollectionException::class);
        $this->expectExceptionMessageIs('No parser registered for Not\Existing\Parser.');

        // @phpstan-ignore argument.type, argument.templateType
        $collection->getParser('Not\Existing\Parser');
    }

    public function testCollectionIsIterable(): void
    {
        $parser1 = $this->createMock(NodeParserInterface::class);
        $parser1->expects($this->once())->method('willReturn')->willReturn('Parser1');
        $parser2 = $this->createMock(NodeParserInterface::class);
        $parser2->expects($this->once())->method('willReturn')->willReturn('Parser2');
        $parser3 = $this->createMock(NodeParserInterface::class);
        $parser3->expects($this->once())->method('willReturn')->willReturn('Parser3');

        $collection = new NodeParserCollection()
            ->addParser($parser1)
            ->addParser($parser2)
            ->addParser($parser3)
        ;

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertIsIterable($collection);
        $this->assertCount(3, $collection);
        $this->assertContains($parser1, $collection);
        $this->assertContains($parser2, $collection);
        $this->assertContains($parser3, $collection);
    }

    public function testParsersAreSortedByPriority(): void
    {
        $parser1 = $this->createStub(NodeParserInterface::class);
        $parser1->method('getPriority')->willReturn(100);
        $parser1->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser2 = $this->createStub(NodeParserInterface::class);
        $parser2->method('getPriority')->willReturn(-50);
        $parser2->method('willReturn')->willReturn('App\Parser\Parser2');
        $parser3 = $this->createStub(NodeParserInterface::class);
        $parser3->method('getPriority')->willReturn(200);
        $parser3->method('willReturn')->willReturn('App\Parser\Parser3');

        $collection = new NodeParserCollection()
            ->addParser($parser1)
            ->addParser($parser2)
            ->addParser($parser3)
        ;

        $this->assertSame([
            $parser3->willReturn() => $parser3,
            $parser1->willReturn() => $parser1,
            $parser2->willReturn() => $parser2,
        ], iterator_to_array($collection));
    }

    public function testParsersAreSortedByPriorityEvenForTheMostExtremePriorities(): void
    {
        $parser1 = $this->createStub(NodeParserInterface::class);
        $parser1->method('getPriority')->willReturn(PHP_INT_MAX);
        $parser1->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser2 = $this->createStub(NodeParserInterface::class);
        $parser2->method('getPriority')->willReturn(PHP_INT_MIN);
        $parser2->method('willReturn')->willReturn('App\Parser\Parser2');
        $parser3 = $this->createStub(NodeParserInterface::class);
        $parser3->method('getPriority')->willReturn(0);
        $parser3->method('willReturn')->willReturn('App\Parser\Parser3');
        $parser4 = $this->createStub(NodeParserInterface::class);
        $parser4->method('getPriority')->willReturn(100);
        $parser4->method('willReturn')->willReturn('App\Parser\Parser4');

        $collection = new NodeParserCollection()
            ->addParser($parser1)
            ->addParser($parser2)
            ->addParser($parser3)
            ->addParser($parser4)
        ;

        $this->assertSame([
            $parser1->willReturn() => $parser1,
            $parser4->willReturn() => $parser4,
            $parser3->willReturn() => $parser3,
            $parser2->willReturn() => $parser2,
        ], iterator_to_array($collection), 'Priorities far apart must not overflow the comparison.');
    }

    public function testParsersShouldOnlyBeSortedOnce(): void
    {
        $parser1 = $this->createStub(NodeParserInterface::class);
        $parser1->method('getPriority')->willReturn(100);
        $parser1->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser2 = $this->createStub(NodeParserInterface::class);
        $parser2->method('getPriority')->willReturn(200);
        $parser2->method('willReturn')->willReturn('App\Parser\Parser2');
        $parser3 = $this->createStub(NodeParserInterface::class);
        $parser3->method('getPriority')->willReturn(-50);
        $parser3->method('willReturn')->willReturn('App\Parser\Parser3');

        $collection = new class extends NodeParserCollection {
            public int $sortCount = 0;

            protected function sort(): void
            {
                $requiresSorting = $this->requiresSorting;

                parent::sort();

                if ($requiresSorting) {
                    $this->sortCount++;
                }
            }
        };
        $reflection = new \ReflectionClass($collection);

        $this->assertFalse(
            $reflection->getProperty('requiresSorting')->getValue($collection),
            'Empty collection should not require sorting.',
        );
        $this->assertSame(0, $collection->sortCount, 'Sort count should be 0 before adding parsers.');

        $collection->addParser($parser1);
        $this->assertTrue(
            $reflection->getProperty('requiresSorting')->getValue($collection),
            'Collection should require sorting after adding at least one parsers.',
        );
        $this->assertSame(
            0,
            $collection->sortCount,
            'Sort should be done at parser retrieval, so should be 0 after adding parsers.',
        );

        $collection->addParser($parser2);
        $this->assertSame(
            [
                $parser2->willReturn() => $parser2,
                $parser1->willReturn() => $parser1,
            ],
            iterator_to_array($collection),
        );
        $this->assertFalse(
            $reflection->getProperty('requiresSorting')->getValue($collection),
            'After parser retrieval, the collection should not require sorting anymore.',
        );

        iterator_to_array($collection);
        $this->assertSame(
            1,
            $collection->sortCount,
            'Collection should have been sorted exactly once after retrieval without changing the parser list.',
        );

        $collection->addParser($parser3);
        $this->assertTrue(
            $reflection->getProperty('requiresSorting')->getValue($collection),
            'Collection should require sorting after adding a new parser.',
        );
        $this->assertSame(
            [
                $parser2->willReturn() => $parser2,
                $parser1->willReturn() => $parser1,
                $parser3->willReturn() => $parser3,
            ],
            iterator_to_array($collection),
        );
        $this->assertSame(
            2,
            $collection->sortCount,
            'Collection should have been resorted after adding a new parser and retrieving the new list.',
        );
    }

    public function testSortShouldBeSkippedIfNoSortingIsRequired(): void
    {
        $parser1 = $this->createStub(NodeParserInterface::class);
        $parser1->method('getPriority')->willReturn(100);
        $parser1->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser2 = $this->createStub(NodeParserInterface::class);
        $parser2->method('getPriority')->willReturn(200);
        $parser2->method('willReturn')->willReturn('App\Parser\Parser2');
        $parser3 = $this->createStub(NodeParserInterface::class);
        $parser3->method('getPriority')->willReturn(-50);
        $parser3->method('willReturn')->willReturn('App\Parser\Parser3');

        $collection = new NodeParserCollection();
        $collection
            ->addParser($parser1)
            ->addParser($parser2)
            ->addParser($parser3)
        ;
        $reflection = new \ReflectionObject($collection);

        $this->assertSame(
            [
                $parser1->willReturn() => $parser1,
                $parser2->willReturn() => $parser2,
                $parser3->willReturn() => $parser3,
            ],
            $reflection->getProperty('parsers')->getValue($collection),
            'Parsers should not be sorted.'
        );
        $this->assertTrue(
            $reflection->getProperty('requiresSorting')->getValue($collection),
            'Parsers should require sorting.',
        );

        // Manually set requires sorting to false
        $reflection->getProperty('requiresSorting')->setValue($collection, false);
        $this->assertFalse(
            $reflection->getProperty('requiresSorting')->getValue($collection),
            'Parsers should not require sorting.',
        );

        // Even calling sort manually should not sort the parsers now
        $reflection->getMethod('sort')->getClosure($collection)();
        $this->assertSame(
            [
                $parser1->willReturn() => $parser1,
                $parser2->willReturn() => $parser2,
                $parser3->willReturn() => $parser3,
            ],
            $reflection->getProperty('parsers')->getValue($collection),
            'Parsers should not be sorted.'
        );
    }

    public function testGetParsersForTagFindsTheParsersClaimingATag(): void
    {
        $parser = $this->createStub(NodeParserInterface::class);
        $parser->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser->method('getTags')->willReturn(['!!str', '!Foo']);

        $collection = new NodeParserCollection()->addParser($parser);

        $this->assertSame([$parser], $collection->getParsersForTag('!!str'), 'A claimed tag finds its parser.');
        $this->assertSame([$parser], $collection->getParsersForTag('!Foo'), 'Every tag of a parser is claimed.');
    }

    public function testGetParsersForTagIsEmptyForATagNobodyClaims(): void
    {
        $parser = $this->createStub(NodeParserInterface::class);
        $parser->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser->method('getTags')->willReturn(['!!str']);

        $collection = new NodeParserCollection()->addParser($parser);

        $this->assertSame([], $collection->getParsersForTag('!Foo'), 'An unclaimed tag finds no parser at all.');
    }

    public function testGetParsersForTagHandsBackTheLatestRegistrationFirst(): void
    {
        $parser1 = $this->createStub(NodeParserInterface::class);
        $parser1->method('willReturn')->willReturn('App\Parser\Parser1');
        $parser1->method('getTags')->willReturn(['!!seq']);
        $parser2 = $this->createStub(NodeParserInterface::class);
        $parser2->method('willReturn')->willReturn('App\Parser\Parser2');
        $parser2->method('getTags')->willReturn(['!!seq']);

        $collection = new NodeParserCollection()->addParser($parser1)->addParser($parser2);

        $this->assertSame(
            [$parser2, $parser1],
            $collection->getParsersForTag('!!seq'),
            'Two parsers claiming one tag come back latest registration first, so a custom parser overrides.',
        );
    }

    public function testReplacingAParserDropsItFromEveryTagList(): void
    {
        $replacedParser = $this->createStub(NodeParserInterface::class);
        $replacedParser->method('willReturn')->willReturn('App\Parser\Parser1');
        $replacedParser->method('getTags')->willReturn(['!!str', '!Foo']);
        $replacementParser = $this->createStub(NodeParserInterface::class);
        $replacementParser->method('willReturn')->willReturn('App\Parser\Parser1');
        $replacementParser->method('getTags')->willReturn(['!!str']);

        $collection = new NodeParserCollection()->addParser($replacedParser)->addParser($replacementParser);

        $this->assertSame(
            [$replacementParser],
            $collection->getParsersForTag('!!str'),
            'The parser that left the collection should be gone from the tag it shared with its replacement.',
        );
        $this->assertSame(
            [],
            $collection->getParsersForTag('!Foo'),
            'The parser that left the collection should be gone from the tag its replacement does not claim.',
        );
    }

    public function testATagListStaysAListWhenTheParserInFrontOfItLeaves(): void
    {
        $leavingParser = $this->createStub(NodeParserInterface::class);
        $leavingParser->method('willReturn')->willReturn('App\Parser\Parser1');
        $leavingParser->method('getTags')->willReturn(['!!seq']);
        $stayingParser = $this->createStub(NodeParserInterface::class);
        $stayingParser->method('willReturn')->willReturn('App\Parser\Parser2');
        $stayingParser->method('getTags')->willReturn(['!!seq']);
        // This parser replaces the one that registered last and so sits in front of the list. It claims no tag of its
        // own.
        $replacementParser = $this->createStub(NodeParserInterface::class);
        $replacementParser->method('willReturn')->willReturn('App\Parser\Parser2');
        $replacementParser->method('getTags')->willReturn([]);

        $collection = new NodeParserCollection()
            ->addParser($leavingParser)
            ->addParser($stayingParser)
            ->addParser($replacementParser)
        ;

        $this->assertSame(
            [$leavingParser],
            $collection->getParsersForTag('!!seq'),
            'A tag list is handed out as a list, whatever position the parser that left it held.',
        );
    }

    public function testDefaultParsersClaimTheBuiltInTags(): void
    {
        $collection = new NodeParserCollection()
            ->addDefaultParsers($this->createStub(BlockParserInterface::class))
        ;

        $this->assertSame(
            [YamlString::class],
            array_map(
                static fn (NodeParserInterface $parser): string => $parser->willReturn(),
                $collection->getParsersForTag('!!str'),
            ),
            'The string parser is the one claimant of "!!str".',
        );
        $this->assertSame(
            [YamlSequence::class, YamlFlowSequence::class],
            array_map(
                static fn (NodeParserInterface $parser): string => $parser->willReturn(),
                $collection->getParsersForTag('!!seq'),
            ),
            'Both sequence spellings claim "!!seq", the block one first because it registers last, so a "!!seq" '
                .'whose content decides nothing is a block sequence.',
        );
        $this->assertSame(
            [YamlMapping::class, YamlFlowMapping::class],
            array_map(
                static fn (NodeParserInterface $parser): string => $parser->willReturn(),
                $collection->getParsersForTag('!!map'),
            ),
            'Both mapping spellings claim "!!map", the block one first because it registers last, so a "!!map" '
                .'whose content decides nothing is a block mapping.',
        );
    }
}
