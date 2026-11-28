<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\CommentParserTrait;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\ReadScalarSourceTrait;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversTrait(ReadScalarSourceTrait::class)]
#[UsesTrait(CommentParserTrait::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class ReadScalarSourceTraitTest extends TestCase
{
    use CreateYamlTrait;

    public function testReadScalarSourceReadsAScalarOnOneLine(): void
    {
        $reader = new class {
            use ReadScalarSourceTrait;

            /**
             * @param array<string, mixed> $options
             *
             * @return array{0: string, 1: null|LineComment, 2: null|TrailingComment, 3: null|StringFormat}
             */
            public function read(YamlReference $yaml, array $options): array
            {
                return $this->readScalarSource($yaml, $options);
            }
        };

        $yaml = <<<'YAML'
            # c
            1.5 # t

            YAML;
        [$text, $lineComment, $trailingComment, $blockScalar] = $reader->read($this->createYaml($yaml, true), []);

        $this->assertSame('1.5', $text, 'The text should come without the comments and the spaces around it.');
        $this->assertSame('c', $lineComment?->text, 'The comment line above the scalar should be its line comment.');
        $this->assertSame('t', $trailingComment?->text, 'The comment behind the scalar should be its trailing comment.');
        $this->assertNull($blockScalar, 'A scalar on one line should have no block scalar format.');
    }

    #[DataProvider('provideReadScalarSourceReadsABlockScalarThroughTheStringParserCases')]
    public function testReadScalarSourceReadsABlockScalarThroughTheStringParser(string $yaml): void
    {
        $yamlReference = $this->createYaml($yaml, true);
        $options = ['option' => 'value'];

        $lineComment = $this->createStub(LineComment::class);
        $trailingComment = $this->createStub(TrailingComment::class);
        $format = $this->createStub(StringFormat::class);

        $blockScalar = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($blockScalar);
        $reflection->getProperty('data')->setRawValue($blockScalar, "1.5\n");
        $reflection->getProperty('lineComment')->setRawValue($blockScalar, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($blockScalar, $trailingComment);
        $reflection->getProperty('format')->setRawValue($blockScalar, $format);

        $stringParser = $this->createMock(NodeParserInterface::class);
        $stringParser->expects($this->once())
            ->method('parse')
            ->with($yamlReference, null, $options)
            ->willReturn($blockScalar)
        ;

        $nodeParsers = $this->createMock(NodeParserCollection::class);
        $nodeParsers->expects($this->once())->method('getParser')->with(YamlString::class)->willReturn($stringParser);

        $reader = new class {
            use ReadScalarSourceTrait;

            /**
             * @param array<string, mixed> $options
             *
             * @return array{0: string, 1: null|LineComment, 2: null|TrailingComment, 3: null|StringFormat}
             */
            public function read(YamlReference $yaml, array $options): array
            {
                return $this->readScalarSource($yaml, $options);
            }
        };

        $this->assertSame(
            ['1.5', $lineComment, $trailingComment, $format],
            $reader->setNodeParsers($nodeParsers)->read($yamlReference, $options),
            'The text, the comments and the format should come from the block scalar the string parser read.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideReadScalarSourceReadsABlockScalarThroughTheStringParserCases(): iterable
    {
        yield 'literal' => [
            'yaml' => "|\n  1.5\n",
        ];

        yield 'folded' => [
            'yaml' => ">\n  1.5\n",
        ];

        yield 'header with a chomping indicator' => [
            'yaml' => "|-\n  1.5\n",
        ];

        yield 'header behind spaces' => [
            'yaml' => "  |\n    1.5\n",
        ];

        yield 'header below a comment line' => [
            'yaml' => <<<'YAML'
                # c
                |
                  1.5

                YAML,
        ];
    }

    public function testReadScalarSourceThrowsOnABlockScalarWithoutTheCollection(): void
    {
        $reader = new class {
            use ReadScalarSourceTrait;

            public function read(YamlReference $yaml): void
            {
                $this->readScalarSource($yaml, []);
            }
        };

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            new \ReflectionClass($reader)->getShortName().' requires the node parser collection to be set.',
        );

        $reader->read($this->createYaml("|\n  1.5\n", true));
    }

    public function testSetNodeParsersReturnsTheParser(): void
    {
        $reader = new class {
            use ReadScalarSourceTrait;
        };

        $this->assertSame(
            $reader,
            $reader->setNodeParsers($this->createStub(NodeParserCollection::class)),
            'The parser should return itself, so the call can be chained.',
        );
    }
}
