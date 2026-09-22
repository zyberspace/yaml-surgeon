<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlDocument>
 */
class YamlDocumentParser extends AbstractNodeParser implements NodeParserInterface
{
    public const string OPTION_DOCUMENT_HEADER = 'documentHeader';

    public const string OPTION_DOCUMENT_FOOTER = 'documentFooter';

    public function getPriority(): int
    {
        return DefaultPriority::DOCUMENT_PARSER;
    }

    public function supports(YamlReference $yaml): false
    {
        // The YamlDocumentParser gets called by the YamlDocumentCollectionParser. It should never be used for any
        // child elements.
        return false;
    }

    public function willReturn(): string
    {
        return YamlDocument::class;
    }

    /**
     * @param array<string, mixed> $options {@see self::OPTION_DOCUMENT_HEADER}, {@see self::OPTION_DOCUMENT_FOOTER}
     *
     * @throws ParserException If the parent is not a YamlDocumentCollection, or an option has the wrong type.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            // YamlDocumentCollectionParser will always pass the YAML reference with a defined length
            throw new \InvalidArgumentException(
                'YamlDocumentParser requires the length of yaml reference to be set.',
            );
        }

        if (!$parent instanceof YamlDocumentCollection) {
            throw new ParserException('YamlDocument can only be parsed with a parent of type YamlDocumentCollection.');
        }

        $documentHeader = $this->readStringOption($options, self::OPTION_DOCUMENT_HEADER);
        $documentFooter = $this->readStringOption($options, self::OPTION_DOCUMENT_FOOTER);

        // Everything between the header and the footer is the document data and becomes its own node
        [$childNode, $setChildNodeParent] = $this->createLazyYamlNode(
            $yaml->newFromSelf(
                start: $yaml->start + \strlen($documentHeader),
                length: $yaml->length - \strlen($documentHeader) - \strlen($documentFooter),
            ),
            parserOptions: [self::OPTION_CAN_CONTAIN_TAG => true],
        );

        $document = new YamlDocument($documentHeader, $documentFooter, $childNode, $parent, $yaml);
        $setChildNodeParent($document);

        return $document;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not a string.
     */
    private function readStringOption(array $options, string $name): string
    {
        // A document without that marker has an empty header or footer
        $value = $options[$name] ?? '';

        if (!\is_string($value)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlDocumentParser has to be a string, %s given.',
                $name,
                get_debug_type($value),
            ));
        }

        return $value;
    }
}
