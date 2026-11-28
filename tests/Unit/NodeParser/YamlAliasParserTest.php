<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\NodeParser\DefaultPriority;
use YamlSurgeon\NodeParser\YamlAliasParser;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlAliasParser::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlAlias::class)]
#[UsesClass(LineComment::class)]
#[UsesClass(TrailingComment::class)]
#[UsesClass(ParserException::class)]
final class YamlAliasParserTest extends TestCase
{
    use CreateYamlTrait;

    public function testGetPriority(): void
    {
        $this->assertSame(DefaultPriority::ALIAS_PARSER, new YamlAliasParser()->getPriority());
    }

    public function testWillReturn(): void
    {
        $this->assertSame(YamlAlias::class, new YamlAliasParser()->willReturn());
    }

    public function testParsesUnclaimedTags(): void
    {
        $this->assertTrue(
            new YamlAliasParser()->parsesUnclaimedTags(),
            'An alias behind an unclaimed tag should stay an alias.',
        );
    }

    #[DataProvider('provideSupportsCases')]
    public function testSupports(string $yaml, bool $expectedSupport): void
    {
        $this->assertSame($expectedSupport, new YamlAliasParser()->supports($this->createYaml($yaml)));
    }

    /**
     * @return iterable<string, array{yaml: string, expectedSupport: bool}>
     */
    public static function provideSupportsCases(): iterable
    {
        yield 'alias' => [
            'yaml' => '*base',
            'expectedSupport' => true,
        ];

        yield 'alias with punctuation in its name' => [
            'yaml' => '*base-1.2',
            'expectedSupport' => true,
        ];

        yield 'indented alias' => [
            'yaml' => '  *base',
            'expectedSupport' => true,
        ];

        yield 'alias ending at a flow indicator' => [
            'yaml' => '*base,',
            'expectedSupport' => true,
        ];

        yield 'alias with junk behind it, rejected in parse() instead' => [
            'yaml' => '*base junk',
            'expectedSupport' => true,
        ];

        yield 'a lone indicator names nothing' => [
            'yaml' => '*',
            'expectedSupport' => false,
        ];

        yield 'a space behind the indicator names nothing' => [
            'yaml' => '* base',
            'expectedSupport' => false,
        ];

        yield 'a flow indicator behind the indicator names nothing' => [
            'yaml' => '*,base',
            'expectedSupport' => false,
        ];

        yield 'the indicator has to open the line' => [
            'yaml' => 'a: *base',
            'expectedSupport' => false,
        ];

        yield 'a quoted scalar is no alias' => [
            'yaml' => "'*base'",
            'expectedSupport' => false,
        ];

        yield 'the empty YAML string belongs to the null parser' => [
            'yaml' => '',
            'expectedSupport' => false,
        ];

        yield 'an alias can not span lines' => [
            'yaml' => <<<'YAML'
                *base
                more

                YAML,
            'expectedSupport' => false,
        ];

        yield 'a comment run below an alias is no content' => [
            'yaml' => <<<'YAML'
                *base
                # c

                YAML,
            'expectedSupport' => true,
        ];
    }

    public function testParseReadsTheNameThatWasWritten(): void
    {
        $yaml = $this->createYaml('*base', setLength: true);

        $alias = new YamlAliasParser()->parse($yaml);

        $this->assertInstanceOf(YamlAlias::class, $alias);
        $this->assertSame('base', $alias->name, 'The alias should carry the name that was written.');
        $this->assertSame($yaml, $alias->yaml, 'The alias should keep the YAML it was parsed from.');
    }

    public function testParseReadsAnAliasThatIsIndentedAndEndsWithItsLineBreak(): void
    {
        $alias = new YamlAliasParser()->parse($this->createYaml("  *base\n", setLength: true));

        $this->assertInstanceOf(YamlAlias::class, $alias);
        $this->assertSame('base', $alias->name, 'The whitespace around an alias is no part of its name.');
    }

    public function testParseReadsTheCommentsAroundTheAlias(): void
    {
        $alias = new YamlAliasParser()->parse($this->createYaml("\n# above\n*base # behind\n", setLength: true));

        $this->assertInstanceOf(YamlAlias::class, $alias);
        $this->assertSame('above', $alias->lineComment?->text, 'The comment run in front becomes the line comment.');
        $this->assertSame([0 => 1], $alias->lineComment->blankLines, 'The blank line in front should be kept.');
        $this->assertSame('behind', $alias->trailingComment?->text, 'The comment behind it trails the alias.');
    }

    public function testParseThrowsOnAnythingBehindTheName(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse alias "*base junk". Not valid YAML.
            """
            *base junk"""
            MESSAGE);

        new YamlAliasParser()->parse($this->createYaml('*base junk', setLength: true));
    }

    public function testParseThrowsOnAnIndicatorWithoutAName(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            Can not parse alias "*". Not valid YAML.
            """
            *"""
            MESSAGE);

        new YamlAliasParser()->parse($this->createYaml('*', setLength: true));
    }

    public function testGetTags(): void
    {
        $parser = new YamlAliasParser();

        $this->assertSame([], $parser->getTags(), 'A parser that claims no tag inherits the empty default.');
    }
}
