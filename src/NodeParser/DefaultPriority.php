<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

/**
 * The priorities of the default parsers.
 *
 * @see NodeParserInterface::getPriority()
 */
interface DefaultPriority
{
    public const int NUMBER_PARSER = 200;

    /**
     * String parser has to be after the number parser, because it doesn't check if the value is a number and instead
     * relies on the number parser to have already parsed the value as a number if it is one.
     */
    public const int STRING_PARSER = 100;

    /**
     * Priority doesn't matter for the document parser, as it is never considered when detecting a child node type,
     * because {@see YamlDocumentParser::supports()} always returns false.
     */
    public const int DOCUMENT_PARSER = 0;
}
