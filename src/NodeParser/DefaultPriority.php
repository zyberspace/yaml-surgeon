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
    public const int NULL_PARSER = 600;

    /**
     * Boolean parser has to be before the string parser, which would matches `true` and `false` as plain strings.
     */
    public const int BOOLEAN_PARSER = 500;

    public const int NUMBER_PARSER = 400;

    /**
     * Sequence parser has to be before the string parser, as the string parser would match a lone "-" (a sequence
     * entry with an empty value) as a plain string.
     */
    public const int SEQUENCE_PARSER = 300;

    public const int MAPPING_PARSER = 200;

    /**
     * String parser is the (almost) catch-all and has to be asked last. It has no number check and would match "null",
     * "true", "false", "~" and a lone "-" as plain strings, so every parser for one of these types, has to come first.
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
