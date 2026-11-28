<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlNullParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlNullParser::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlNull::class)]
#[UsesClass(StringFormat::class)]
final class YamlNullParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlNullParser();

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::NULL_PARSER, new YamlNullParser()->getPriority());
    }

    #[DataProvider('provideSupportsCases')]
    public function testSupports(string $yaml, bool $expectedSupport, string $message): void
    {
        $parser = new YamlNullParser();

        $this->assertSame($expectedSupport, $parser->supports($this->createYaml($yaml)), $message);
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSupport: bool, message: string}>
     */
    public static function provideSupportsCases(): iterable
    {
        yield 'empty value' => [
            'yaml' => '',
            'expectedSupport' => true,
            'message' => 'A value region without any bytes is a null value.',
        ];

        yield 'only whitespace' => [
            'yaml' => '   ',
            'expectedSupport' => true,
            'message' => 'A value region of nothing but whitespace is a null value.',
        ];

        yield 'only a newline' => [
            'yaml' => "\n",
            'expectedSupport' => true,
            'message' => 'A value region of nothing but a newline is a null value.',
        ];

        yield 'a null with content below it' => [
            'yaml' => "null\n  x\n",
            'expectedSupport' => false,
            'message' => 'A scalar carrying content below its first line is a plain scalar and no null value.',
        ];

        yield 'a null with a blank line below it' => [
            'yaml' => "null\n\n",
            'expectedSupport' => true,
            'message' => 'A blank line below the value is no content, so the value stays a null value.',
        ];

        yield 'a null with a comment line below it' => [
            'yaml' => "null\n# c\n",
            'expectedSupport' => true,
            'message' => 'A comment line below the value is no content, so the value stays a null value.',
        ];

        yield 'tilde' => [
            'yaml' => '~',
            'expectedSupport' => true,
            'message' => 'A tilde is a null value.',
        ];

        yield 'tilde with surrounding whitespace' => [
            'yaml' => '  ~  ',
            'expectedSupport' => true,
            'message' => 'A tilde with surrounding whitespace is a null value.',
        ];

        yield 'lowercase null' => [
            'yaml' => 'null',
            'expectedSupport' => true,
            'message' => 'A lowercase "null" is a null value.',
        ];

        yield 'null with a trailing newline' => [
            'yaml' => "null\n",
            'expectedSupport' => true,
            'message' => 'A "null" with a trailing newline is a null value.',
        ];

        yield 'capitalized null' => [
            'yaml' => 'Null',
            'expectedSupport' => true,
            'message' => 'A capitalized "Null" is a null value, as listed in the YAML 1.2 core schema.',
        ];

        yield 'uppercase null' => [
            'yaml' => 'NULL',
            'expectedSupport' => true,
            'message' => 'An uppercase "NULL" is a null value, as listed in the YAML 1.2 core schema.',
        ];

        yield 'mixed case null' => [
            'yaml' => 'nUlL',
            'expectedSupport' => true,
            'message' => 'A mixed case "nUlL" is a null value for symfony, which is our benchmark, even though the '
                .'YAML 1.2 core schema only lists three spellings.',
        ];

        yield 'repeated tilde' => [
            'yaml' => '~~',
            'expectedSupport' => false,
            'message' => 'Only a single tilde is a null value.',
        ];

        yield 'null missing its last character' => [
            'yaml' => 'nul',
            'expectedSupport' => false,
            'message' => 'A truncated "nul" is not a null value.',
        ];

        yield 'null with a trailing character' => [
            'yaml' => 'nullx',
            'expectedSupport' => false,
            'message' => 'A "null" with a trailing character is not a null value.',
        ];

        yield 'null with a leading character' => [
            'yaml' => 'xnull',
            'expectedSupport' => false,
            'message' => 'A "null" with a leading character is not a null value.',
        ];

        yield 'null twice' => [
            'yaml' => 'null null',
            'expectedSupport' => false,
            'message' => 'A line that merely starts with "null" is not a null value.',
        ];

        yield 'double quoted null' => [
            'yaml' => '"null"',
            'expectedSupport' => false,
            'message' => 'A double quoted "null" is the string, not a null value.',
        ];

        yield 'single quoted null' => [
            'yaml' => '\'null\'',
            'expectedSupport' => false,
            'message' => 'A single quoted "null" is the string, not a null value.',
        ];

        yield 'null as a mapping key' => [
            'yaml' => 'null: 1',
            'expectedSupport' => false,
            'message' => 'A mapping whose key is spelled "null" is not a null value.',
        ];

        yield 'tilde as a mapping key' => [
            'yaml' => '~: 1',
            'expectedSupport' => false,
            'message' => 'A mapping whose key is a tilde is not a null value.',
        ];

        yield 'null as a sequence entry' => [
            'yaml' => '- null',
            'expectedSupport' => false,
            'message' => 'A sequence entry holding null is not a null value itself.',
        ];
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlNull::class, new YamlNullParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlNullParser()->parsesUnclaimedTags(),
            'A null behind an unclaimed tag should be read as a string instead.',
        );
    }

    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml): void
    {
        $parser = new YamlNullParser();

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'Null parser should support the given YAML.');

        $nullNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlNull::class, $nullNode);
        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNull($nullNode->data, 'Null parser should parse the YAML to null.');
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseCases(): iterable
    {
        yield 'empty value' => [
            'yaml' => '',
        ];

        yield 'only whitespace' => [
            'yaml' => '  ',
        ];

        yield 'tilde' => [
            'yaml' => '~',
        ];

        yield 'lowercase null' => [
            'yaml' => 'null',
        ];

        yield 'uppercase null' => [
            'yaml' => 'NULL',
        ];

        yield 'mixed case null' => [
            'yaml' => 'nUlL',
        ];

        yield 'null with surrounding whitespace' => [
            'yaml' => "  null \n",
        ];
    }

    #[DataProvider('provideParseFillsTheFormatCases')]
    public function testParseFillsTheFormat(string $yaml, NullType $expectedType, ?LetterCase $expectedLetterCase): void
    {
        $nullNode = new YamlNullParser()->parse($this->createYaml($yaml));

        $this->assertInstanceOf(YamlNull::class, $nullNode);
        $this->assertSame($expectedType, $nullNode->format->type, 'The format should record the type of the source.');
        $this->assertSame(
            $expectedLetterCase,
            $nullNode->format->letterCase,
            'The format should record the letter casing of the source.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedType: NullType, expectedLetterCase: null|LetterCase}>
     */
    public static function provideParseFillsTheFormatCases(): iterable
    {
        yield 'empty value' => [
            'yaml' => '',
            'expectedType' => NullType::EMPTY,
            'expectedLetterCase' => null,
        ];

        yield 'only whitespace' => [
            'yaml' => '  ',
            'expectedType' => NullType::EMPTY,
            'expectedLetterCase' => null,
        ];

        yield 'tilde' => [
            'yaml' => '~',
            'expectedType' => NullType::TILDE,
            'expectedLetterCase' => null,
        ];

        yield 'lowercase null' => [
            'yaml' => 'null',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'capitalized null' => [
            'yaml' => 'Null',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];

        yield 'uppercase null' => [
            'yaml' => 'NULL',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::UPPERCASE,
        ];

        yield 'mixed case null is lowercase' => [
            'yaml' => 'nUlL',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'mixed case null with an uppercase first letter is capitalized' => [
            'yaml' => 'NuLl',
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];

        yield 'null with surrounding whitespace' => [
            'yaml' => "  NULL \n",
            'expectedType' => NullType::WORD,
            'expectedLetterCase' => LetterCase::UPPERCASE,
        ];
    }

    public function testParseReadsTheComments(): void
    {
        $nullNode = new YamlNullParser()->parse($this->createYaml(<<<'YAML'

            # Above
            ~  # Behind

            YAML, setLength: true));

        $this->assertInstanceOf(YamlNull::class, $nullNode);
        $this->assertSame('Above', $nullNode->lineComment?->text, 'The comment line above should be read.');
        $this->assertSame([0 => 1], $nullNode->lineComment->blankLines, 'The blank line in front should be kept.');
        $this->assertSame(2, $nullNode->trailingComment?->spacesBefore, 'The spaces in front of the "#" are kept.');
        $this->assertSame('Behind', $nullNode->trailingComment->text, 'The comment behind should be read.');
    }

    public function testParseReadsACommentOnTheKeysLineAsALineComment(): void
    {
        $nullNode = new YamlNullParser()->parse($this->createYaml("# A comment\n", setLength: true));

        $this->assertInstanceOf(YamlNull::class, $nullNode);
        $this->assertSame(
            'A comment',
            $nullNode->lineComment?->text,
            'A region that is nothing but a comment keeps it as its line comment.',
        );
        $this->assertNull($nullNode->trailingComment, 'There is no content the comment could trail.');
    }

    public function testGetTags(): void
    {
        $parser = new YamlNullParser();

        $this->assertSame(['!!null'], $parser->getTags(), 'The null parser answers to "!!null".');
    }

    #[DataProvider('provideParseThrowsOnAYamlThatIsNoNullCases')]
    public function testParseThrowsOnAYamlThatIsNoNull(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlNullParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAYamlThatIsNoNullCases(): iterable
    {
        // A "!!null" routes its YAML here without supports() ever having been asked, so what is written has to be
        // checked rather than dropped
        yield 'a scalar behind the tag' => [
            'yaml' => 'x',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse "x" as null.
                """
                x"""
                MESSAGE,
        ];

        yield 'a spelling the YAML 1.2 core schema does not list' => [
            'yaml' => 'nil',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse "nil" as null.
                """
                nil"""
                MESSAGE,
        ];
    }

    #[DataProvider('provideParseReadsEveryNullSpellingCases')]
    public function testParseReadsEveryNullSpelling(string $yaml): void
    {
        $parser = new YamlNullParser();

        $node = $parser->parse($this->createYaml($yaml, setLength: true));

        $this->assertInstanceOf(
            YamlNull::class,
            $node,
            'Every spelling this parser accepts means the same thing and none of them throws.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string}>
     */
    public static function provideParseReadsEveryNullSpellingCases(): iterable
    {
        yield 'an empty YAML string' => [
            'yaml' => '',
        ];

        yield 'the tilde' => [
            'yaml' => '~',
        ];

        yield 'the word' => [
            'yaml' => 'null',
        ];

        yield 'the word in a casing the core schema does not list' => [
            'yaml' => 'nUlL',
        ];
    }

    public function testParseReadsABlockScalarThroughTheStringParser(): void
    {
        $format = new StringFormat()->asLiteral();
        $blockScalar = $this->createStub(YamlString::class);
        $blockScalar->method(PropertyHook::get('data'))->willReturn("null\n");
        $blockScalar->method(PropertyHook::get('lineComment'))->willReturn(null);
        $blockScalar->method(PropertyHook::get('trailingComment'))->willReturn(null);
        $blockScalar->method(PropertyHook::get('format'))->willReturn($format);

        $stringParser = $this->createStub(NodeParserInterface::class);
        $stringParser->method('parse')->willReturn($blockScalar);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($stringParser);

        $null = new YamlNullParser()->setNodeParsers($nodeParsers)->parse($this->createYaml("|\n  null\n", true));

        $this->assertInstanceOf(YamlNull::class, $null);
        $this->assertSame(
            $format,
            $null->format->blockScalar,
            'The null should record the block scalar it was written as.',
        );
    }
}
