<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\NodeDumper\DirectiveDumper;

/**
 * @internal
 */
#[CoversClass(DirectiveDumper::class)]
final class DirectiveDumperTest extends TestCase
{
    #[DataProvider('provideDumpCases')]
    public function testDump(
        string $blankLinesBefore,
        ?string $lineComment,
        ?string $trailingComment,
        string $expectedYaml,
    ): void {
        $comments = [];
        $commentTexts = [
            'line' => [LineComment::class, 'indentation', 2, $lineComment],
            'trailing' => [TrailingComment::class, 'spacesBefore', 1, $trailingComment],
        ];
        foreach ($commentTexts as $name => [$class, $spacesProperty, $spaces, $text]) {
            $comments[$name] = null;
            if ($text !== null) {
                $comments[$name] = $this->createStub($class);
                $reflection = new \ReflectionClass($class);
                $reflection->getProperty('text')->setRawValue($comments[$name], $text);
                $reflection->getProperty($spacesProperty)->setRawValue($comments[$name], $spaces);
                $reflection->getProperty('leadingSpaces')->setRawValue($comments[$name], 1);
            }
        }

        $directive = $this->createStub(Directive::class);
        $reflection = new \ReflectionClass(Directive::class);
        $reflection->getProperty('text')->setRawValue($directive, '%YAML 1.2');
        $reflection->getProperty('blankLinesBefore')->setRawValue($directive, $blankLinesBefore);
        $reflection->getProperty('lineComment')->setRawValue($directive, $comments['line']);
        $reflection->getProperty('trailingComment')->setRawValue($directive, $comments['trailing']);

        $this->assertSame(
            $expectedYaml,
            new DirectiveDumper()->dump($directive),
            'The directive should stand where it was read, with the blank lines and comments around it.',
        );
    }

    /**
     * @return iterable<string, array{
     *     blankLinesBefore: string,
     *     lineComment: ?string,
     *     trailingComment: ?string,
     *     expectedYaml: string,
     * }>
     */
    public static function provideDumpCases(): iterable
    {
        yield 'text only' => [
            'blankLinesBefore' => '',
            'lineComment' => null,
            'trailingComment' => null,
            'expectedYaml' => "%YAML 1.2\n",
        ];

        yield 'blank line and comment lines above' => [
            'blankLinesBefore' => "\n",
            'lineComment' => "License\nMIT",
            'trailingComment' => null,
            'expectedYaml' => <<<'YAML'

                  # License
                  # MIT
                %YAML 1.2

                YAML,
        ];

        yield 'trailing comment over two lines' => [
            'blankLinesBefore' => '',
            'lineComment' => null,
            'trailingComment' => "needs 1.2\nmore",
            'expectedYaml' => <<<'YAML'
                %YAML 1.2 # needs 1.2
                          # more

                YAML,
        ];
    }
}
