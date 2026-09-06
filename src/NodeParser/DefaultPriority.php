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
     * Null parser has to be before the string parser, which would match `null` and `~` as plain strings.
     */
    public const int NULL_PARSER = 900;

    /**
     * Boolean parser has to be before the string parser, which would matches `true` and `false` as plain strings.
     */
    public const int BOOLEAN_PARSER = 800;

    public const int NUMBER_PARSER = 700;

    /**
     * Sequence parser has to be before the string parser, as the string parser would match a lone "-" (a sequence
     * entry with an empty value) as a plain string.
     */
    public const int SEQUENCE_PARSER = 600;

    public const int MAPPING_PARSER = 500;

    /**
     * Flow sequence parser has to be before the string parser, which would match `[1, 2]` and the empty `[]` as plain
     * strings. Its position relative to the flow mapping parser is free, as no line opens with both brackets.
     */
    public const int FLOW_SEQUENCE_PARSER = 400;

    /**
     * Flow mapping parser has to be before the string parser too. `{a: b}` is claimed by nobody else, its colon
     * keeping the string parser away and the `[{` guard of {@see YamlMappingParser::supports()} the block mapping
     * parser, but the empty `{}` carries no colon and would be a plain string. The same one spelling that decides the
     * priority of the {@see YamlSequenceParser}.
     */
    public const int FLOW_MAPPING_PARSER = 300;

    /**
     * Alias parser has to be before the string parser, which matches `*a` as a plain string. Its position relative to
     * everything above it is free: no other parser claims a line opening with the '*' indicator.
     */
    public const int ALIAS_PARSER = 200;

    /**
     * String parser is the (almost) catch-all and has to be asked last. It has no number check and would match "null",
     * "true", "false", "~", a lone "-" and `*a` as plain strings, so every parser for one of these types, has to come
     * first.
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
