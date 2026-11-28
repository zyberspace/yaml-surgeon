<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\AbstractNodeDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlNullDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNullDumper::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(AbstractNodeDumper::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlNode::class)]
#[UsesClass(YamlString::class)]
final class YamlNullDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlNull::class, new YamlNullDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedNullFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["~ # c\n"]);

        $node = $this->createStub(YamlNull::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  ~ # c\n"],
            iterator_to_array(new YamlNullDumper()->dump($node, new DumpOptions(), 2), false),
            'An unchanged null should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  ~ # c\n"]);

        $node = $this->createStub(YamlNull::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  ~ # c\n"],
            iterator_to_array(new YamlNullDumper()->dump($node, new DumpOptions()), false),
            'Without a position, an unchanged null should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheNullCases')]
    public function testDumpRegeneratesTheNull(NullFormat $format, string $expectedYaml): void
    {
        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, $format);

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlNullDumper()->dump($node, new DumpOptions()), false),
            'A null without a source should be written in the spelling of its format.',
        );
    }

    /**
     * @return iterable<string, array{format: NullFormat, expectedYaml: string}>
     */
    public static function provideDumpRegeneratesTheNullCases(): iterable
    {
        yield 'empty' => ['format' => new NullFormat()
            ->asEmpty()
            ->withLetterCase(null), 'expectedYaml' => ''];

        yield 'tilde' => ['format' => new NullFormat()
            ->asTilde()
            ->withLetterCase(null), 'expectedYaml' => '~'];

        yield 'lowercase word' => [
            'format' => new NullFormat(),
            'expectedYaml' => 'null',
        ];

        yield 'capitalized word' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::CAPITALIZED),
            'expectedYaml' => 'Null',
        ];

        yield 'uppercase word' => [
            'format' => new NullFormat()->withLetterCase(LetterCase::UPPERCASE),
            'expectedYaml' => 'NULL',
        ];
    }

    public function testDumpRegeneratesAChangedNull(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, new NullFormat()
            ->asTilde()
            ->withLetterCase(null));

        $this->assertSame(
            ['~'],
            iterator_to_array(new YamlNullDumper()->dump($node, new DumpOptions()), false),
            'A changed null should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedNullWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue($node, new NullFormat()
            ->asTilde()
            ->withLetterCase(null));

        $this->assertSame(
            ['~'],
            iterator_to_array(new YamlNullDumper()->dump($node, new DumpOptions(forceRecreate: true)), false),
            'A forced dump should regenerate an unchanged null.',
        );
    }

    public function testDumpLeavesTheCommentsToTheNodeAroundIt(): void
    {
        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($node, $this->createStub(TrailingComment::class));
        $reflection->getProperty('format')->setRawValue($node, new NullFormat()
            ->asTilde()
            ->withLetterCase(null));

        $this->assertSame(
            ['~'],
            iterator_to_array(new YamlNullDumper()->dump($node, new DumpOptions()), false),
            'A null should be written without its comments, because the pair, the item or the document around it '
                .'writes them.',
        );
    }

    public function testDumpWritesABlockScalarThroughTheStringDumper(): void
    {
        $node = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, null);
        $reflection->getProperty('format')->setRawValue(
            $node,
            new NullFormat()->withBlockScalar(new StringFormat()->asLiteral()),
        );

        $stringDumper = $this->createMock(NodeDumperInterface::class);
        $stringDumper->expects($this->once())
            ->method('dump')
            ->with(
                $this->callback(static fn (YamlNode $string): bool => $string->data === "null\n"),
                new DumpOptions(),
                2,
                5,
            )
            ->willReturn(['|', "\n    null"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with(YamlString::class)->willReturn($stringDumper);

        $this->assertSame(
            ['|', "\n    null"],
            iterator_to_array(
                new YamlNullDumper()->setNodeDumpers($nodeDumpers)->dump($node, new DumpOptions(), 2, 5),
                false,
            ),
            'A null written as a block scalar should be written by the string dumper.',
        );
    }
}
