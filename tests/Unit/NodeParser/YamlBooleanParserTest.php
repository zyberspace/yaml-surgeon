<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlBooleanParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlBooleanParser::class)]
#[UsesClass(BooleanFormat::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlBoolean::class)]
#[UsesClass(StringFormat::class)]
final class YamlBooleanParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testImplementsNodeParserInterface(): void
    {
        $parser = new YamlBooleanParser();

        $this->assertInstanceOf(NodeParserInterface::class, $parser);
    }

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::BOOLEAN_PARSER, new YamlBooleanParser()->getPriority());
    }

    #[DataProvider('provideSupportsCases')]
    public function testSupports(string $yaml, bool $expectedSupport, string $message): void
    {
        $parser = new YamlBooleanParser();

        $this->assertSame($expectedSupport, $parser->supports($this->createYaml($yaml)), $message);
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSupport: bool, message: string}>
     */
    public static function provideSupportsCases(): iterable
    {
        yield 'lowercase true' => [
            'yaml' => 'true',
            'expectedSupport' => true,
            'message' => 'A lowercase "true" is a boolean.',
        ];

        yield 'capitalized true' => [
            'yaml' => 'True',
            'expectedSupport' => true,
            'message' => 'A capitalized "True" is a boolean, as listed in the YAML 1.2 core schema.',
        ];

        yield 'uppercase true' => [
            'yaml' => 'TRUE',
            'expectedSupport' => true,
            'message' => 'An uppercase "TRUE" is a boolean, as listed in the YAML 1.2 core schema.',
        ];

        yield 'mixed case true' => [
            'yaml' => 'tRuE',
            'expectedSupport' => true,
            'message' => 'A mixed case "tRuE" is a boolean for symfony, which is our benchmark, even though the YAML '
                .'1.2 core schema only lists three spellings.',
        ];

        yield 'true with surrounding whitespace and a newline' => [
            'yaml' => "  true \n",
            'expectedSupport' => true,
            'message' => 'A "true" with surrounding whitespace is a boolean.',
        ];

        yield 'a boolean with content below it' => [
            'yaml' => "true\n  x\n",
            'expectedSupport' => false,
            'message' => 'A scalar carrying content below its first line is a plain scalar and no boolean.',
        ];

        yield 'a boolean with a comment line below it' => [
            'yaml' => "true\n# c\n",
            'expectedSupport' => true,
            'message' => 'A comment line below the value is no content, so the value stays a boolean.',
        ];

        yield 'lowercase false' => [
            'yaml' => 'false',
            'expectedSupport' => true,
            'message' => 'A lowercase "false" is a boolean.',
        ];

        yield 'capitalized false' => [
            'yaml' => 'False',
            'expectedSupport' => true,
            'message' => 'A capitalized "False" is a boolean, as listed in the YAML 1.2 core schema.',
        ];

        yield 'uppercase false' => [
            'yaml' => 'FALSE',
            'expectedSupport' => true,
            'message' => 'An uppercase "FALSE" is a boolean, as listed in the YAML 1.2 core schema.',
        ];

        yield 'mixed case false' => [
            'yaml' => 'fAlSe',
            'expectedSupport' => true,
            'message' => 'A mixed case "fAlSe" is a boolean for symfony, which is our benchmark.',
        ];

        yield 'yes' => [
            'yaml' => 'yes',
            'expectedSupport' => false,
            'message' => '"yes" is YAML 1.1 and stays a string, same as symfony.',
        ];

        yield 'no' => [
            'yaml' => 'no',
            'expectedSupport' => false,
            'message' => '"no" is YAML 1.1 and stays a string, same as symfony.',
        ];

        yield 'on' => [
            'yaml' => 'on',
            'expectedSupport' => false,
            'message' => '"on" is YAML 1.1 and stays a string, same as symfony.',
        ];

        yield 'off' => [
            'yaml' => 'off',
            'expectedSupport' => false,
            'message' => '"off" is YAML 1.1 and stays a string, same as symfony.',
        ];

        yield 'y' => [
            'yaml' => 'y',
            'expectedSupport' => false,
            'message' => '"y" is YAML 1.1 and stays a string, same as symfony.',
        ];

        yield 'n' => [
            'yaml' => 'n',
            'expectedSupport' => false,
            'message' => '"n" is YAML 1.1 and stays a string, same as symfony.',
        ];

        yield 'empty value' => [
            'yaml' => '',
            'expectedSupport' => false,
            'message' => 'An empty value region is a null value, not a boolean.',
        ];

        yield 'true with a trailing character' => [
            'yaml' => 'truex',
            'expectedSupport' => false,
            'message' => 'A "true" with a trailing character is not a boolean.',
        ];

        yield 'true with a leading character' => [
            'yaml' => 'xtrue',
            'expectedSupport' => false,
            'message' => 'A "true" with a leading character is not a boolean.',
        ];

        yield 'true and false' => [
            'yaml' => 'true false',
            'expectedSupport' => false,
            'message' => 'A line that merely starts with "true" is not a boolean.',
        ];

        yield 'double quoted true' => [
            'yaml' => '"true"',
            'expectedSupport' => false,
            'message' => 'A double quoted "true" is the string, not a boolean.',
        ];

        yield 'single quoted false' => [
            'yaml' => '\'false\'',
            'expectedSupport' => false,
            'message' => 'A single quoted "false" is the string, not a boolean.',
        ];

        yield 'true as a mapping key' => [
            'yaml' => 'true: 1',
            'expectedSupport' => false,
            'message' => 'A mapping whose key is spelled "true" is not a boolean.',
        ];

        yield 'true as a sequence entry' => [
            'yaml' => '- true',
            'expectedSupport' => false,
            'message' => 'A sequence entry holding true is not a boolean itself.',
        ];
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlBoolean::class, new YamlBooleanParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertFalse(
            new YamlBooleanParser()->parsesUnclaimedTags(),
            'A boolean behind an unclaimed tag should be read as a string instead.',
        );
    }

    #[DataProvider('provideParseCases')]
    public function testParse(string $yaml, bool $expectedData): void
    {
        $parser = new YamlBooleanParser();

        $yamlReference = $this->createYaml($yaml);
        $this->assertTrue($parser->supports($yamlReference), 'Boolean parser should support the given YAML.');

        $booleanNode = $parser->parse($yamlReference);

        $this->assertInstanceOf(YamlBoolean::class, $booleanNode);
        $this->assertSame($expectedData, $booleanNode->data, 'Boolean parser should parse the YAML correctly.');
    }

    /**
     * @return iterable<string, array{yaml: string, expectedData: bool}>
     */
    public static function provideParseCases(): iterable
    {
        yield 'lowercase true' => [
            'yaml' => 'true',
            'expectedData' => true,
        ];

        yield 'uppercase true' => [
            'yaml' => 'TRUE',
            'expectedData' => true,
        ];

        yield 'mixed case true' => [
            'yaml' => 'tRuE',
            'expectedData' => true,
        ];

        yield 'true with surrounding whitespace' => [
            'yaml' => "  true \n",
            'expectedData' => true,
        ];

        yield 'lowercase false' => [
            'yaml' => 'false',
            'expectedData' => false,
        ];

        yield 'uppercase false' => [
            'yaml' => 'FALSE',
            'expectedData' => false,
        ];

        yield 'mixed case false' => [
            'yaml' => 'fAlSe',
            'expectedData' => false,
        ];

        yield 'false with surrounding whitespace' => [
            'yaml' => "  false \n",
            'expectedData' => false,
        ];
    }

    #[DataProvider('provideParseFillsTheFormatCases')]
    public function testParseFillsTheFormat(string $yaml, LetterCase $expectedLetterCase): void
    {
        $booleanNode = new YamlBooleanParser()->parse($this->createYaml($yaml));

        $this->assertInstanceOf(YamlBoolean::class, $booleanNode);
        $this->assertSame(
            $expectedLetterCase,
            $booleanNode->format->letterCase,
            'The format should record the letter casing of the source.',
        );
    }

    /**
     * @return iterable<string, array{yaml: string, expectedLetterCase: LetterCase}>
     */
    public static function provideParseFillsTheFormatCases(): iterable
    {
        yield 'lowercase true' => [
            'yaml' => 'true',
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'capitalized true' => [
            'yaml' => 'True',
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];

        yield 'uppercase true' => [
            'yaml' => 'TRUE',
            'expectedLetterCase' => LetterCase::UPPERCASE,
        ];

        yield 'lowercase false' => [
            'yaml' => 'false',
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'capitalized false' => [
            'yaml' => 'False',
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];

        yield 'uppercase false' => [
            'yaml' => 'FALSE',
            'expectedLetterCase' => LetterCase::UPPERCASE,
        ];

        yield 'mixed case true is lowercase' => [
            'yaml' => 'tRuE',
            'expectedLetterCase' => LetterCase::LOWERCASE,
        ];

        yield 'mixed case false with an uppercase first letter is capitalized' => [
            'yaml' => 'FaLsE',
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];

        yield 'true with surrounding whitespace' => [
            'yaml' => "  True \n",
            'expectedLetterCase' => LetterCase::CAPITALIZED,
        ];
    }

    public function testParseReadsTheComments(): void
    {
        $booleanNode = new YamlBooleanParser()->parse($this->createYaml(<<<'YAML'

            # Above
            true  # Behind

            YAML, setLength: true));

        $this->assertInstanceOf(YamlBoolean::class, $booleanNode);
        $this->assertTrue($booleanNode->data, 'The comments should not end up in the boolean.');
        $this->assertSame('Above', $booleanNode->lineComment?->text, 'The comment line above should be read.');
        $this->assertSame(
            [0 => 1],
            $booleanNode->lineComment->blankLines,
            'The blank line in front should be kept.',
        );
        $this->assertSame(2, $booleanNode->trailingComment?->spacesBefore, 'The spaces in front of the "#" are kept.');
        $this->assertSame('Behind', $booleanNode->trailingComment->text, 'The comment behind should be read.');
    }

    public function testGetTags(): void
    {
        $parser = new YamlBooleanParser();

        $this->assertSame(['!!bool'], $parser->getTags(), 'The boolean parser answers to "!!bool".');
    }

    #[DataProvider('provideParseThrowsOnAYamlThatIsNoBooleanCases')]
    public function testParseThrowsOnAYamlThatIsNoBoolean(string $yaml, string $expectedMessage): void
    {
        $parser = new YamlBooleanParser();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs($expectedMessage);

        $parser->parse($this->createYaml($yaml, setLength: true));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedMessage: string}>
     */
    public static function provideParseThrowsOnAYamlThatIsNoBooleanCases(): iterable
    {
        // A "!!bool" routes its YAML here without supports() ever having been asked, so the two spellings this
        // parser reads have to be checked rather than assumed
        yield 'a word that is neither spelling' => [
            'yaml' => 'maybe',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse "maybe" as a boolean.
                """
                maybe"""
                MESSAGE,
        ];

        yield 'a YAML 1.1 spelling this library leaves out' => [
            'yaml' => 'yes',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse "yes" as a boolean.
                """
                yes"""
                MESSAGE,
        ];

        yield 'nothing at all' => [
            'yaml' => '',
            'expectedMessage' => <<<'MESSAGE'
                Can not parse "" as a boolean.
                """
                """
                MESSAGE,
        ];
    }

    public function testParseReadsABlockScalarThroughTheStringParser(): void
    {
        $format = new StringFormat()->asLiteral();
        $blockScalar = $this->createStub(YamlString::class);
        $blockScalar->method(PropertyHook::get('data'))->willReturn("true\n");
        $blockScalar->method(PropertyHook::get('lineComment'))->willReturn(null);
        $blockScalar->method(PropertyHook::get('trailingComment'))->willReturn(null);
        $blockScalar->method(PropertyHook::get('format'))->willReturn($format);

        $stringParser = $this->createStub(NodeParserInterface::class);
        $stringParser->method('parse')->willReturn($blockScalar);
        $nodeParsers = $this->createStub(NodeParserCollection::class);
        $nodeParsers->method('getParser')->willReturn($stringParser);

        $boolean = new YamlBooleanParser()->setNodeParsers($nodeParsers)->parse($this->createYaml("|\n  true\n", true));

        $this->assertInstanceOf(YamlBoolean::class, $boolean);
        $this->assertTrue($boolean->data, 'The body of the block scalar should be read as the boolean.');
        $this->assertSame(
            $format,
            $boolean->format->blockScalar,
            'The boolean should record the block scalar it was written as.',
        );
    }
}
