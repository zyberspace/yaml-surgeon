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
    public function testNullParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::NULL_PARSER,
            'The null parser has to be asked before the string parser, which matches "null" and "~" as plain strings '
            .'and would claim every null value as a string.',
        );
    }

    public function testBooleanParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::BOOLEAN_PARSER,
            'The boolean parser has to be asked before the string parser, which matches "true" and "false" as plain '
            .'strings and would claim every boolean as a string.',
        );
    }

    public function testNumberParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::NUMBER_PARSER,
            'The number parser has to be asked before the string parser, which carries no number check of its own and '
            .'would claim every number as a string.',
        );
    }

    public function testSequenceParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::SEQUENCE_PARSER,
            'The sequence parser has to be asked before the string parser, which matches a lone "-" as a plain string '
            .'and would claim a sequence entry with an empty value as a string.',
        );
    }

    public function testFlowSequenceParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::FLOW_SEQUENCE_PARSER,
            'The flow sequence parser has to be asked before the string parser, which matches "[1, 2]" and the empty '
            .'"[]" as plain strings and would claim every flow sequence as a string.',
        );
    }

    public function testFlowMappingParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::FLOW_MAPPING_PARSER,
            'The flow mapping parser has to be asked before the string parser, which matches the empty "{}" as a '
            .'plain string and would claim it before the flow mapping parser is ever asked.',
        );
    }

    public function testAliasParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::ALIAS_PARSER,
            'The alias parser has to be asked before the string parser, which matches "*base" as a plain string and '
            .'would claim every alias as a string.',
        );
    }

    public function testMappingParserOutranksFlowParsers(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::FLOW_SEQUENCE_PARSER,
            DefaultPriority::MAPPING_PARSER,
            'The block mapping parser keeps its guard against "{" and "[", so it has to stay above the two flow '
            .'parsers for the guard to be what decides.',
        );
        $this->assertGreaterThan(
            DefaultPriority::FLOW_MAPPING_PARSER,
            DefaultPriority::MAPPING_PARSER,
            'The same holds for the flow mapping parser.',
        );
    }

    public function testMappingParserOutranksStringParser(): void
    {
        $this->assertGreaterThan(
            DefaultPriority::STRING_PARSER,
            DefaultPriority::MAPPING_PARSER,
            'The mapping parser has to be asked before the string parser, which is the catch-all and therefore the '
            .'lowest ranked parser that detects anything. A parser below it would be dead code.',
        );
    }
}
