<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlString::class)]
#[UsesClass(StringFormat::class)]
final class YamlStringTest extends TestCase
{
    public function testDataCanBeAString(): void
    {
        $yamlString = new YamlString('This is a string');

        $this->assertSame('This is a string', $yamlString->data);
    }

    #[DataProvider('provideNonStringDataThrowsErrorCases')]
    public function testNonStringDataThrowsError(mixed $nonStringValue): void
    {
        $yamlString = new YamlString('This is a string');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlString data must be a string');

        $yamlString->data = $nonStringValue;
    }

    /**
     * @return iterable<string, array{nonStringValue: mixed}>
     */
    public static function provideNonStringDataThrowsErrorCases(): iterable
    {
        yield 'integer' => [
            'nonStringValue' => 23,
        ];

        yield 'float' => [
            'nonStringValue' => 24.0,
        ];

        yield 'object' => [
            'nonStringValue' => new \stdClass(),
        ];
    }

    #[DataProvider('provideAStringBuiltInCodeGetsTheQuotingItNeedsCases')]
    public function testAStringBuiltInCodeGetsTheQuotingItNeeds(string $data, StringType $expectedType): void
    {
        $yamlString = new YamlString($data);

        $this->assertSame($expectedType, $yamlString->format->type, 'The string should get the quoting it needs.');
    }

    /**
     * @return iterable<string, array{data: string, expectedType: StringType}>
     */
    public static function provideAStringBuiltInCodeGetsTheQuotingItNeedsCases(): iterable
    {
        yield 'plain text' => [
            'data' => 'Acme Store',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'text that reads as a boolean' => [
            'data' => 'true',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'text with a line break' => [
            'data' => "Acme\nStore",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];
    }

    public function testAStringBuiltInCodeLeavesItsParentUnchanged(): void
    {
        $parent = $this->createStub(YamlNode::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($parent, null);

        $yamlString = new YamlString('true', parent: $parent);

        $this->assertSame(StringType::SINGLE_QUOTED, $yamlString->format->type, 'The string should get quotes.');
        $this->assertFalse($parent->wasChanged, 'Fitting the format should not mark the parent as changed.');
    }

    public function testChangingTheFormatMarksTheStringAsChanged(): void
    {
        $format = $this->createStub(StringFormat::class);
        $newFormat = $this->createStub(StringFormat::class);
        $parent = $this->createStub(YamlNode::class);
        // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $yamlString = new YamlString(
            'foo',
            format: $format,
            parent: $parent,
            yaml: $this->createStub(YamlReference::class),
        );

        $this->assertSame($format, $yamlString->format, 'The string should keep the format it was parsed with.');
        $this->assertFalse($yamlString->wasChanged, 'A freshly parsed string is not changed.');

        $yamlString->format = $newFormat;

        $this->assertSame($newFormat, $yamlString->format, 'The string should carry the format it was given.');
        $this->assertTrue($yamlString->wasChanged, 'Changing the format marks the string as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    #[DataProvider('provideChangingTheDataBringsTheQuotingInLineCases')]
    public function testChangingTheDataBringsTheQuotingInLine(
        StringFormat $format,
        string $data,
        StringType $expectedType,
    ): void {
        $yamlString = new YamlString('foo', format: $format);

        $yamlString->data = $data;

        $this->assertSame($expectedType, $yamlString->format->type, 'The format should switch to a type that fits.');
    }

    /**
     * @return iterable<string, array{format: StringFormat, data: string, expectedType: StringType}>
     */
    public static function provideChangingTheDataBringsTheQuotingInLineCases(): iterable
    {
        $plain = new StringFormat();
        $singleQuoted = new StringFormat()->asSingleQuoted();

        yield 'a plain string with a line break' => [
            'format' => $plain,
            'data' => "a\nb",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a plain string with a nul byte' => [
            'format' => $plain,
            'data' => "a\x00b",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a single-quoted string stays single-quoted' => [
            'format' => $singleQuoted,
            'data' => "it's: true",
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a single-quoted string with a backspace' => [
            'format' => $singleQuoted,
            'data' => "a\x08b",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a single-quoted string with a line break' => [
            'format' => $singleQuoted,
            'data' => "a\nb",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a single-quoted string with a unit separator' => [
            'format' => $singleQuoted,
            'data' => "a\x1Fb",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a single-quoted string with a delete character' => [
            'format' => $singleQuoted,
            'data' => "a\x7Fb",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a double-quoted string stays double-quoted' => [
            'format' => new StringFormat()->asDoubleQuoted(),
            'data' => 'foo',
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a literal block scalar stays a literal block scalar' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\nb\n",
            'expectedType' => StringType::LITERAL,
        ];

        yield 'a literal block scalar with a backspace' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\x08b\n",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a literal block scalar with a tab' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\tb\n",
            'expectedType' => StringType::LITERAL,
        ];

        yield 'a literal block scalar with a vertical tab' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\vb\n",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a folded block scalar with a carriage return' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\r\n",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a folded block scalar with a delete character' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\x7Fb\n",
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'a folded block scalar starting with a space' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => " a\n",
            'expectedType' => StringType::FOLDED,
        ];
    }

    #[DataProvider('provideChangingTheDataBringsTheBlockScalarHeaderInLineCases')]
    public function testChangingTheDataBringsTheBlockScalarHeaderInLine(
        StringFormat $format,
        string $data,
        StringFormat $expectedFormat,
    ): void {
        $yamlString = new YamlString("foo\n", format: $format, yaml: $this->createStub(YamlReference::class));

        $yamlString->data = $data;

        $this->assertSame(
            get_object_vars($expectedFormat),
            get_object_vars($yamlString->format),
            'The header should be able to write the data.',
        );
    }

    /**
     * @return iterable<string, array{format: StringFormat, data: string, expectedFormat: StringFormat}>
     */
    public static function provideChangingTheDataBringsTheBlockScalarHeaderInLineCases(): iterable
    {
        yield 'clipping without a line break at the end' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => 'a',
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
        ];

        yield 'clipping with one line break at the end' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => "a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
        ];

        yield 'clipping with two line breaks at the end' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(120),
            'data' => "a\n\n",
            'expectedFormat' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(2)
                ->withLineBreakColumn(120),
        ];

        yield 'stripping with one line break at the end' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withBodyIndentation(2),
            'data' => "a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
        ];

        yield 'keeping with one line break at the end' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(2),
            'data' => "a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::KEEP)
                ->withBodyIndentation(2),
        ];

        yield 'clipping the empty string' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => '',
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
        ];

        yield 'first line starting with a space' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(4),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(4)
                ->withBodyIndentation(4),
        ];

        yield 'first line starting with a space behind blank lines' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(4),
            'data' => "\n\n a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(4)
                ->withBodyIndentation(4),
        ];

        yield 'later line starting with a space' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(4),
            'data' => "a\n b\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(4),
        ];

        yield 'first line starting with a space without a recorded body indentation' => [
            'format' => new StringFormat()->asLiteral()->withChomping(ChompingIndicator::CLIP),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2),
        ];

        yield 'first line starting with a space below a body at the indentation of its parent' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(0),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(1)
                ->withBodyIndentation(0),
        ];

        yield 'first line starting with a space behind an indentation indicator of zero' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(0)
                ->withBodyIndentation(3),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(3)
                ->withBodyIndentation(3),
        ];

        yield 'first line starting with a space behind an indentation indicator' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(3)
                ->withBodyIndentation(2),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(3)
                ->withBodyIndentation(2),
        ];

        yield 'chomping indicator added next to an indentation indicator' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2)
                ->withBodyIndentation(2),
            'data' => ' a',
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(false)
                ->withBodyIndentation(2),
        ];

        yield 'chomping indicator kept in front of an indentation indicator' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
            'data' => ' b',
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
        ];

        yield 'chomping indicator dropped next to an indentation indicator' => [
            'format' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::STRIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asLiteral()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2)
                ->withChompingBeforeIndentation(true)
                ->withBodyIndentation(2),
        ];

        yield 'folded block scalar starting with a space' => [
            'format' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withBodyIndentation(2),
            'data' => " a\n",
            'expectedFormat' => new StringFormat()
                ->asFolded()
                ->withChomping(ChompingIndicator::CLIP)
                ->withIndentationIndicator(2)
                ->withBodyIndentation(2),
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $parentClass
     */
    #[DataProvider('provideABlockScalarInAFlowCollectionIsDoubleQuotedCases')]
    public function testABlockScalarInAFlowCollectionIsDoubleQuoted(string $parentClass, StringFormat $format): void
    {
        $parent = $this->createStub($parentClass);
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $yamlString = new YamlString('foo', format: $format->withBodyIndentation(2), parent: $parent);

        $yamlString->data = "a\nb\n";

        $this->assertSame(
            StringType::DOUBLE_QUOTED,
            $yamlString->format->type,
            'A block scalar has no spelling in a flow collection, so it should become double-quoted.',
        );
    }

    /**
     * @return iterable<string, array{parentClass: class-string<YamlNode<mixed>>, format: StringFormat}>
     */
    public static function provideABlockScalarInAFlowCollectionIsDoubleQuotedCases(): iterable
    {
        yield 'literal block scalar in a flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'format' => new StringFormat()->asLiteral(),
        ];

        yield 'folded block scalar in a flow mapping' => [
            'parentClass' => YamlFlowMappingKeyValuePair::class,
            'format' => new StringFormat()->asFolded(),
        ];
    }

    /**
     * @param null|class-string<YamlNode<mixed>> $parentClass
     */
    #[DataProvider('provideAPlainStringIsQuotedWhenItWouldReadAsSomethingElseCases')]
    public function testAPlainStringIsQuotedWhenItWouldReadAsSomethingElse(
        ?string $parentClass,
        string $data,
        StringType $expectedType,
    ): void {
        $parent = null;
        if ($parentClass !== null) {
            $parent = $this->createStub($parentClass);
            // The stub skips the constructor, so its own parent has to be initialized before markAsChanged() reads it
            new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);
        }

        $yamlString = new YamlString('foo', parent: $parent);

        $yamlString->data = $data;

        $this->assertSame(
            $expectedType,
            $yamlString->format->type,
            'A string should stay plain only when it reads back as itself.',
        );
    }

    /**
     * @return iterable<string, array{
     *     parentClass: null|class-string<YamlNode<mixed>>,
     *     data: string,
     *     expectedType: StringType,
     * }>
     */
    public static function provideAPlainStringIsQuotedWhenItWouldReadAsSomethingElseCases(): iterable
    {
        yield 'a word' => [
            'parentClass' => null,
            'data' => 'foo',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'words with a space' => [
            'parentClass' => null,
            'data' => 'Hello World',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'the empty string' => [
            'parentClass' => null,
            'data' => '',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a leading space' => [
            'parentClass' => null,
            'data' => ' a',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a trailing space' => [
            'parentClass' => null,
            'data' => 'a ',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'an opening bracket' => [
            'parentClass' => null,
            'data' => '[a',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a comment sign' => [
            'parentClass' => null,
            'data' => '#a',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'an anchor' => [
            'parentClass' => null,
            'data' => '&x 1',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a reserved indicator' => [
            'parentClass' => null,
            'data' => '@x',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a sequence entry' => [
            'parentClass' => null,
            'data' => '- a',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a lone dash' => [
            'parentClass' => null,
            'data' => '-',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a dash in front of a word' => [
            'parentClass' => null,
            'data' => '-a',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a dash behind a word' => [
            'parentClass' => null,
            'data' => 'a - b',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'an explicit key' => [
            'parentClass' => null,
            'data' => '? a',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a colon with nothing in front' => [
            'parentClass' => null,
            'data' => ': a',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a document marker' => [
            'parentClass' => null,
            'data' => '---',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a document end marker' => [
            'parentClass' => null,
            'data' => '...',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'two dashes in front of a word' => [
            'parentClass' => null,
            'data' => '--a',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a mapping colon' => [
            'parentClass' => null,
            'data' => 'a: b',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a colon at the end' => [
            'parentClass' => null,
            'data' => 'a:',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a colon inside a word' => [
            'parentClass' => null,
            'data' => 'a:b',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a comment' => [
            'parentClass' => null,
            'data' => 'a #b',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a comment sign inside a word' => [
            'parentClass' => null,
            'data' => 'a#b',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a comma in block style' => [
            'parentClass' => null,
            'data' => 'Hello, World',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a colon in front of a quote in block style' => [
            'parentClass' => null,
            'data' => 'a:\'b',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a comma in a flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'data' => 'Hello, World',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a closing bracket in a flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'data' => 'a]',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a colon in front of a quote in a flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'data' => 'a:"b',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a word in a flow sequence' => [
            'parentClass' => YamlFlowSequenceItem::class,
            'data' => 'foo',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a comma in a flow mapping' => [
            'parentClass' => YamlFlowMappingKeyValuePair::class,
            'data' => 'Hello, World',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a word in a flow mapping' => [
            'parentClass' => YamlFlowMappingKeyValuePair::class,
            'data' => 'foo',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a tilde' => [
            'parentClass' => null,
            'data' => '~',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a null' => [
            'parentClass' => null,
            'data' => 'Null',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a boolean' => [
            'parentClass' => null,
            'data' => 'TRUE',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a false' => [
            'parentClass' => null,
            'data' => 'false',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'infinity' => [
            'parentClass' => null,
            'data' => '.Inf',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'positive infinity' => [
            'parentClass' => null,
            'data' => '+.inf',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'negative infinity' => [
            'parentClass' => null,
            'data' => '-.INF',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'not a number' => [
            'parentClass' => null,
            'data' => '.nan',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'an integer' => [
            'parentClass' => null,
            'data' => '1_000',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a float' => [
            'parentClass' => null,
            'data' => '.5',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'an exponential' => [
            'parentClass' => null,
            'data' => '1.5e3',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'an octal' => [
            'parentClass' => null,
            'data' => '0o17',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a hexadecimal' => [
            'parentClass' => null,
            'data' => '0x1A',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a hexadecimal with an uppercase prefix' => [
            'parentClass' => null,
            'data' => '0X1A',
            'expectedType' => StringType::PLAIN,
        ];

        yield 'a version number' => [
            'parentClass' => null,
            'data' => '1.2.3',
            'expectedType' => StringType::PLAIN,
        ];
    }

    public function testDataOnlyIsTheString(): void
    {
        $yamlString = new YamlString('This is a string');

        $this->assertSame('This is a string', $yamlString->dataOnly, 'A YamlString is its string as plain data.');
    }

    public function testAStringMovedIntoAFlowCollectionIsQuotedWhereItNeedsQuotes(): void
    {
        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($item, null);

        $yamlString = new YamlString('a, b');
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlString, $item);
        new \ReflectionMethod($yamlString, 'onParentChanged')->invoke($yamlString);

        $this->assertSame(
            StringType::SINGLE_QUOTED,
            $yamlString->format->type,
            'A plain `a, b` would be two entries in a flow collection, so it should be quoted.',
        );
        $this->assertTrue($yamlString->wasChanged, 'A string with new quotes is changed.');
    }

    public function testAStringMovedIntoAFlowCollectionKeepsAFittingFormat(): void
    {
        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($item, null);

        $format = new StringFormat();
        $yamlString = new YamlString('foo', format: $format, yaml: $this->createStub(YamlReference::class));
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($yamlString, $item);
        new \ReflectionMethod($yamlString, 'onParentChanged')->invoke($yamlString);

        $this->assertSame($format, $yamlString->format, 'A string that fits its new parent should keep its format.');
        $this->assertFalse($yamlString->wasChanged, 'A string that keeps its format is not changed.');
    }

    #[DataProvider('provideRemovingTheTagQuotesAStringThatWouldReadAsAnotherTypeCases')]
    public function testRemovingTheTagQuotesAStringThatWouldReadAsAnotherType(
        string $data,
        StringType $expectedType,
    ): void {
        $yamlString = new YamlString($data, format: new StringFormat(), yaml: $this->createStub(YamlReference::class));
        new \ReflectionObject($yamlString)->getProperty('tag')->setRawValue($yamlString, $this->createStub(Tag::class));

        $yamlString->tag = null;

        $this->assertSame(
            $expectedType,
            $yamlString->format->type,
            'Without its tag, a string should be quoted where a plain spelling would read as another type.',
        );
    }

    /**
     * @return iterable<string, array{data: string, expectedType: StringType}>
     */
    public static function provideRemovingTheTagQuotesAStringThatWouldReadAsAnotherTypeCases(): iterable
    {
        yield 'a float' => [
            'data' => '2.0',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a boolean' => [
            'data' => 'true',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'the empty string' => [
            'data' => '',
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'a word' => [
            'data' => 'abc',
            'expectedType' => StringType::PLAIN,
        ];
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlString(
            'a',
            format: $this->createStub(StringFormat::class),
            yaml: $this->createStub(YamlReference::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlString format must be a StringFormat.');

        $node->format = new \stdClass();
    }
}
