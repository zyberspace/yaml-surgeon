<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\AbstractNodeDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlBooleanDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlBooleanDumper::class)]
#[UsesClass(BooleanFormat::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(AbstractNodeDumper::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlNode::class)]
#[UsesClass(YamlString::class)]
final class YamlBooleanDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlBoolean::class, new YamlBooleanDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedBooleanFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["True # c\n"]);

        $node = $this->createStub(YamlBoolean::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  True # c\n"],
            iterator_to_array(new YamlBooleanDumper()->dump($node, new DumpOptions(), 2), false),
            'An unchanged boolean should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  True # c\n"]);

        $node = $this->createStub(YamlBoolean::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  True # c\n"],
            iterator_to_array(new YamlBooleanDumper()->dump($node, new DumpOptions()), false),
            'Without a position, an unchanged boolean should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheBooleanCases')]
    public function testDumpRegeneratesTheBoolean(bool $data, LetterCase $letterCase, string $expectedYaml): void
    {
        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, $data);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat()->withLetterCase($letterCase));

        $this->assertSame(
            [$expectedYaml],
            iterator_to_array(new YamlBooleanDumper()->dump($node, new DumpOptions()), false),
            'A boolean without a source should be written in the casing of its format.',
        );
    }

    /**
     * @return iterable<string, array{data: bool, letterCase: LetterCase, expectedYaml: string}>
     */
    public static function provideDumpRegeneratesTheBooleanCases(): iterable
    {
        yield 'lowercase true' => [
            'data' => true,
            'letterCase' => LetterCase::LOWERCASE,
            'expectedYaml' => 'true',
        ];

        yield 'capitalized true' => [
            'data' => true,
            'letterCase' => LetterCase::CAPITALIZED,
            'expectedYaml' => 'True',
        ];

        yield 'uppercase true' => [
            'data' => true,
            'letterCase' => LetterCase::UPPERCASE,
            'expectedYaml' => 'TRUE',
        ];

        yield 'lowercase false' => [
            'data' => false,
            'letterCase' => LetterCase::LOWERCASE,
            'expectedYaml' => 'false',
        ];

        yield 'capitalized false' => [
            'data' => false,
            'letterCase' => LetterCase::CAPITALIZED,
            'expectedYaml' => 'False',
        ];

        yield 'uppercase false' => [
            'data' => false,
            'letterCase' => LetterCase::UPPERCASE,
            'expectedYaml' => 'FALSE',
        ];
    }

    public function testDumpRegeneratesAChangedBoolean(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, true);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat());

        $this->assertSame(
            ['true'],
            iterator_to_array(new YamlBooleanDumper()->dump($node, new DumpOptions()), false),
            'A changed boolean should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedBooleanWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat());

        $this->assertSame(
            ['true'],
            iterator_to_array(new YamlBooleanDumper()->dump($node, new DumpOptions(forceRecreate: true)), false),
            'A forced dump should regenerate an unchanged boolean.',
        );
    }

    public function testDumpLeavesTheCommentsToTheNodeAroundIt(): void
    {
        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($node, $this->createStub(TrailingComment::class));
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue($node, new BooleanFormat());

        $this->assertSame(
            ['true'],
            iterator_to_array(new YamlBooleanDumper()->dump($node, new DumpOptions()), false),
            'A boolean should be written without its comments, because the pair, the item or the document around it '
                .'writes them.',
        );
    }

    public function testDumpWritesABlockScalarThroughTheStringDumper(): void
    {
        $node = $this->createStub(YamlBoolean::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('data')->setRawValue($node, true);
        $reflection->getProperty('format')->setRawValue(
            $node,
            new BooleanFormat()->withBlockScalar(new StringFormat()->asLiteral()),
        );

        $stringDumper = $this->createMock(NodeDumperInterface::class);
        $stringDumper->expects($this->once())
            ->method('dump')
            ->with(
                $this->callback(static fn (YamlNode $string): bool => $string->data === "true\n"),
                new DumpOptions(),
                2,
                5,
            )
            ->willReturn(['|', "\n    true"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with(YamlString::class)->willReturn($stringDumper);

        $this->assertSame(
            ['|', "\n    true"],
            iterator_to_array(
                new YamlBooleanDumper()->setNodeDumpers($nodeDumpers)->dump($node, new DumpOptions(), 2, 5),
                false,
            ),
            'A boolean written as a block scalar should be written by the string dumper.',
        );
    }
}
