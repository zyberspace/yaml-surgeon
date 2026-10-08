<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Parser;

/**
 * The priorities of the default parsers.
 *
 * @see NodeParserInterface::getPriority()
 */
interface DefaultPriority
{
    /**
     * The null parser has to come before the string parser, which would match `null` and `~` as plain strings.
     */
    public const int NULL_PARSER = 900;

    /**
     * The boolean parser has to come before the string parser, which would match `true` and `false` as plain strings.
     */
    public const int BOOLEAN_PARSER = 800;

    public const int NUMBER_PARSER = 700;

    /**
     * The sequence parser has to come before the string parser, which would match a lone "-" (a sequence entry with an
     * empty value) as a plain string.
     */
    public const int SEQUENCE_PARSER = 600;

    public const int MAPPING_PARSER = 500;

    /**
     * The flow sequence parser has to come before the string parser, which would match `[1, 2]` and the empty `[]` as
     * plain strings. Its position relative to the flow mapping parser is free, because no line opens with both
     * brackets.
     */
    public const int FLOW_SEQUENCE_PARSER = 400;

    /**
     * The flow mapping parser has to come before the string parser too. No other parser claims `{a: b}`. Its colon
     * keeps the string parser away, and the `[{` guard of {@see YamlMappingParser::supports()} keeps the block mapping
     * parser away. But the empty `{}` carries no colon and would be a plain string. A single spelling decides this
     * priority, just as a lone "-" decides the priority of the {@see YamlSequenceParser}.
     */
    public const int FLOW_MAPPING_PARSER = 300;

    /**
     * The alias parser has to come before the string parser, which matches `*a` as a plain string. Its position
     * relative to everything above it is free, because no other parser claims a line that opens with the '*'
     * indicator.
     */
    public const int ALIAS_PARSER = 200;

    /**
     * The string parser is the (almost) catch-all and has to be asked last. It has no number check and would match
     * "null", "true", "false", "~", a lone "-" and `*a` as plain strings, so every parser for one of these types has
     * to come first.
     */
    public const int STRING_PARSER = 100;

    /**
     * Priority doesn't matter for the key value pair parser, as it is only used directly by the
     * {@see YamlMappingParser} and never considered for automatic detection.
     *
     * As with the {@see YamlDocumentParser}, {@see YamlMappingKeyValuePairParser::supports()} will always return false.
     */
    public const int MAPPING_KEY_VALUE_PAIR_PARSER = 0;

    /**
     * Priority doesn't matter for the merge key parser, as it is only used directly by the {@see YamlMappingParser}
     * and never considered for automatic detection.
     *
     * As with the {@see YamlDocumentParser}, {@see YamlMappingMergeKeyParser::supports()} will always return false.
     */
    public const int MAPPING_MERGE_KEY_PARSER = 0;

    /**
     * Priority doesn't matter for the sequence item parser, as it is only used directly by the
     * {@see YamlSequenceParser} and never considered for automatic detection.
     *
     * As with the {@see YamlDocumentParser}, {@see YamlSequenceItemParser::supports()} will always return false.
     */
    public const int SEQUENCE_ITEM_PARSER = 0;

    /**
     * Priority doesn't matter for the flow sequence item parser, as it is only used directly by the
     * {@see YamlFlowSequenceParser} and never considered for automatic detection.
     *
     * As with the {@see YamlDocumentParser}, {@see YamlFlowSequenceItemParser::supports()} will always return false.
     */
    public const int FLOW_SEQUENCE_ITEM_PARSER = 0;

    /**
     * Priority doesn't matter for the flow mapping key value pair parser, as it is only used directly by the
     * {@see YamlFlowMappingParser} and never considered for automatic detection.
     *
     * As with the {@see YamlDocumentParser}, {@see YamlFlowMappingKeyValuePairParser::supports()} will always return
     * false.
     */
    public const int FLOW_MAPPING_KEY_VALUE_PAIR_PARSER = 0;

    /**
     * Priority doesn't matter for the flow mapping merge key parser, as it is only used directly by the
     * {@see YamlFlowMappingParser} and never considered for automatic detection.
     *
     * As with the {@see YamlDocumentParser}, {@see YamlFlowMappingMergeKeyParser::supports()} will always return false.
     */
    public const int FLOW_MAPPING_MERGE_KEY_PARSER = 0;

    /**
     * Priority doesn't matter for the document parser, as it is never considered when detecting a child node type,
     * because {@see YamlDocumentParser::supports()} always returns false.
     */
    public const int DOCUMENT_PARSER = 0;

    /**
     * Priority doesn't matter for the document collection parser. It is the root element, called directly by
     * {@see Parser::doParse()}, and {@see YamlDocumentCollectionParser::supports()} always returns false.
     */
    public const int DOCUMENT_COLLECTION_PARSER = 0;
}
