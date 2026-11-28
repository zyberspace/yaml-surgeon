<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\AbstractNodeDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\WriteBlockScalarTrait;

/**
 * @internal
 */
#[CoversTrait(WriteBlockScalarTrait::class)]
#[UsesClass(AbstractNodeDumper::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlNode::class)]
#[UsesClass(YamlString::class)]
final class WriteBlockScalarTraitTest extends TestCase
{
    #[DataProvider('provideWriteBlockScalarHandsTheTextToTheStringDumperCases')]
    public function testWriteBlockScalarHandsTheTextToTheStringDumper(
        string $text,
        ChompingIndicator $chomping,
        string $expectedBody,
    ): void {
        $trailingComment = $this->createStub(TrailingComment::class);
        $options = new DumpOptions(forceRecreate: true);

        $stringDumper = $this->createMock(NodeDumperInterface::class);
        $stringDumper->expects($this->once())
            ->method('dump')
            ->with(
                $this->callback(static fn (YamlNode $node): bool => $node instanceof YamlString
                    && $node->data === $expectedBody
                    && $node->trailingComment === $trailingComment),
                $options,
                4,
                7,
            )
            ->willReturn(['|', "\n  1.5"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with(YamlString::class)->willReturn($stringDumper);

        $writer = new class extends AbstractNodeDumper {
            use WriteBlockScalarTrait;

            /**
             * @return list<string>
             */
            public function write(
                string $text,
                StringFormat $format,
                TrailingComment $trailingComment,
                DumpOptions $options,
            ): array {
                return iterator_to_array(
                    $this->writeBlockScalar($text, $format, $trailingComment, $options, 4, 7),
                    false,
                );
            }
        };

        $this->assertSame(
            ['|', "\n  1.5"],
            $writer->setNodeDumpers($nodeDumpers)->write(
                $text,
                new StringFormat()->asLiteral()->withChomping($chomping),
                $trailingComment,
                $options,
            ),
            'The block scalar should be the one the string dumper writes.',
        );
    }

    /**
     * @return iterable<string, array{text: string, chomping: ChompingIndicator, expectedBody: string}>
     */
    public static function provideWriteBlockScalarHandsTheTextToTheStringDumperCases(): iterable
    {
        yield 'clipped body' => [
            'text' => '1.5',
            'chomping' => ChompingIndicator::CLIP,
            'expectedBody' => "1.5\n",
        ];

        yield 'kept body' => [
            'text' => '1.5',
            'chomping' => ChompingIndicator::KEEP,
            'expectedBody' => "1.5\n",
        ];

        yield 'stripped body' => [
            'text' => '1.5',
            'chomping' => ChompingIndicator::STRIP,
            'expectedBody' => '1.5',
        ];

        yield 'empty body' => [
            'text' => '',
            'chomping' => ChompingIndicator::CLIP,
            'expectedBody' => '',
        ];
    }

    public function testWriteBlockScalarThrowsWithoutTheCollection(): void
    {
        $writer = new class extends AbstractNodeDumper {
            use WriteBlockScalarTrait;

            public function write(): void
            {
                $format = new StringFormat()->asLiteral();
                iterator_to_array($this->writeBlockScalar('1.5', $format, null, new DumpOptions(), 0, 0));
            }
        };

        $this->expectException(DumperException::class);
        $this->expectExceptionMessageIs(
            new \ReflectionClass($writer)->getShortName().' requires the node dumper collection to be set.',
        );

        $writer->write();
    }
}
