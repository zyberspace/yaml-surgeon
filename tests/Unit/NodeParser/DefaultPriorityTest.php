<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\NodeParser\DefaultPriority;

/**
 * @internal
 */
#[CoversNothing]
final class DefaultPriorityTest extends TestCase
{
    public function testNumberParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::NUMBER_PARSER,
            'The number parser has to be asked before the string parser, which carries no number check of its own and '
            .'would claim every number as a string.',
        );
    }

    public function testStringParserOutranksMappingParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::MAPPING_PARSER,
            DefaultPriority::STRING_PARSER,
            'The string parser has to be asked before the mapping parser, whose key pattern would otherwise claim '
            .'"foo:bar" and "http://example.com" as mappings.',
        );
    }
}
