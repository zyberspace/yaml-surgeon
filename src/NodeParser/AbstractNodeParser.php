<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\PossibleAnchorsInterface;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

abstract class AbstractNodeParser
{
    use CommentParserTrait;

    /**
     * Option for {@see NodeParserInterface::parse()} carrying the candidate anchor names the block splitter saw in
     * the block the selected YAML was cut out of, so that a {@see PossibleAnchorsInterface} node whose list lacks a
     * wanted name is skipped whole when an alias is looked up. Over-approximated on purpose: a false positive costs
     * one descent, a false negative would lose an anchor. Handed down rather than worked out where it is needed,
     * because working it out means parsing the very branch the list exists to leave unparsed. Relayed by every
     * parser that hands a value on.
     */
    public const string OPTION_RESOLVED_POSSIBLE_ANCHORS = 'resolvedPossibleAnchors';

    /**
     * Option for {@see NodeParserInterface::parse()} saying that an '&' in front of the selected YAML is an anchor
     * indicator and not the first characters of a plain scalar. The YAML alone can not say which, so
     * {@see self::stripAnchor()} is asked for the cut only where this is set and trze. Passed by the two key/value
     * pair parsers and the two item parsers, the four that cut a value out of what they are still reading.
     */
    public const string OPTION_CAN_CONTAIN_ANCHOR = 'canContainAnchor';

    protected ?NodeParserCollection $nodeParsers = null;

    public function setNodeParsers(NodeParserCollection $nodeParsers): static
    {
        $this->nodeParsers = $nodeParsers;

        return $this;
    }

    /**
     * Creates a lazy yaml node. Returns the lazy node and a callable to set the parent.
     *
     *     [$childNode, $setChildNodeParent] = $this->createLazyYamlNode($yaml);
     *     $setParent($parent);
     *
     * @param ?NodeParserInterface<YamlNode<mixed>> $parser        The parser to use. If null, a parser that supports
     *                                                             the provided YAML will be chosen automatically.
     * @param array<string, mixed>                  $parserOptions Passed on to {@see NodeParserInterface::parse()}.
     *
     * @return array{0: YamlNode<mixed>, 1: callable}
     */
    protected function createLazyYamlNode(
        YamlReference $yaml,
        ?NodeParserInterface $parser = null,
        array $parserOptions = [],
    ): array {
        $anchor = null;
        $stripAnchor = ($parserOptions[self::OPTION_CAN_CONTAIN_ANCHOR] ?? false) === true;
        if ($stripAnchor) {
            $regionStart = $yaml->start;
            [$yaml, $anchor] = $this->stripAnchor($yaml);

            if ($anchor !== null) {
                // The node starts further right on its line, or on the next one, and a trailing comment spanning
                // lines compares the column of its '#' sign against where that first line begins
                $parserOptions[self::OPTION_FIRST_LINE_COLUMN] = str_contains($anchor->whitespaceAfter, "\n")
                    ? 0
                    : $this->readFirstLineColumnOption($parserOptions) + ($yaml->start - $regionStart);
            }
        }

        $parser ??= $this->findParserForYaml($yaml, $stripAnchor);
        $reflection = new \ReflectionClass($parser->willReturn());
        $possibleAnchors = $this->readResolvedPossibleAnchorsOption($parserOptions);

        /** @var YamlNode<mixed> $lazy */
        $lazy = $reflection->newLazyProxy(static function (YamlNode $lazy) use (
            $parser,
            $yaml,
            $parserOptions,
            $reflection,
            $anchor,
            $possibleAnchors,
        ): YamlNode {
            $node = $parser->parse($yaml, $lazy->parent, $parserOptions);

            $reflection->getProperty('anchor')->setRawValue($node, $anchor);
            if ($node instanceof PossibleAnchorsInterface) {
                $node->possibleAnchors = $possibleAnchors;
            }

            return $node;
        });
        $reflection->getProperty('yaml')->setRawValueWithoutLazyInitialization($lazy, $yaml);
        $reflection->getProperty('wasChanged')->setRawValueWithoutLazyInitialization($lazy, false);
        $reflection->getProperty('anchor')->setRawValueWithoutLazyInitialization($lazy, $anchor);
        if ($lazy instanceof PossibleAnchorsInterface) {
            $reflection->getProperty('possibleAnchors')->setRawValueWithoutLazyInitialization($lazy, $possibleAnchors);
        }

        $setParent = static function (YamlNode $parent) use ($reflection, $lazy): void {
            $reflection->getProperty('parent')->setRawValueWithoutLazyInitialization($lazy, $parent);
        };

        return [$lazy, $setParent];
    }

    /**
     * @return NodeParserInterface<YamlNode<mixed>>
     */
    protected function findParserForYaml(YamlReference $yaml, bool $stripAnchor): NodeParserInterface
    {
        [$anchorlessYaml] = $stripAnchor ? $this->stripAnchor($yaml) : [$yaml];
        [$contentYaml] = $this->stripLineComments($anchorlessYaml);
        [$detectionYaml] = $this->stripTrailingComment($contentYaml);

        foreach ($this->nodeParsers ?? [] as $nodeParser) {
            if ($nodeParser->supports($detectionYaml)) {
                return $nodeParser;
            }
        }

        throw new ParserException(
            'No parser found for the given YAML:',
            $yaml,
        );
    }

    /**
     * @return array{0: YamlReference, 1: null|Anchor} The YAML without the anchor, and the anchor itself (if any).
     */
    protected function stripAnchor(YamlReference $yaml): array
    {
        $firstLine = $yaml->firstLine ?? '';
        $indicator = strspn($firstLine, ' ');
        if (($firstLine[$indicator] ?? '') !== '&') {
            return [$yaml, null];
        }

        $nameLength = strcspn($firstLine, " \r\n[]{},", $indicator + 1);
        // A '&' with no name behind it is no anchor and stays the plain scalar it looks like, in Symfony as well
        if ($nameLength === 0) {
            return [$yaml, null];
        }

        $nodeStart = $indicator + 1 + $nameLength;
        $whitespaceLength = strspn($firstLine, " \r\n", $nodeStart);

        return [
            $yaml->newFromSelf(
                start: $yaml->start + $nodeStart + $whitespaceLength,
                length: $yaml->length === null ? null : $yaml->length - $nodeStart - $whitespaceLength,
            ),
            new Anchor(
                substr($firstLine, $indicator + 1, $nameLength),
                substr($firstLine, $nodeStart, $whitespaceLength),
                $yaml->start + $indicator,
            ),
        ];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return string[]
     *
     * @throws ParserException If the option is set but not a list of strings.
     */
    protected function readResolvedPossibleAnchorsOption(array $options): array
    {
        $option = $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [];

        if (!\is_array($option)) {
            throw new ParserException(\sprintf(
                'Option "%s" has to be an array of strings, %s given.',
                self::OPTION_RESOLVED_POSSIBLE_ANCHORS,
                get_debug_type($option),
            ));
        }

        // Copied rather than handed back as it came in, so PHPStan sees a string[] and not a mixed[]
        $possibleAnchors = [];
        foreach ($option as $name) {
            if (!\is_string($name)) {
                throw new ParserException(\sprintf(
                    'Option "%s" has to be an array of strings, %s given.',
                    self::OPTION_RESOLVED_POSSIBLE_ANCHORS,
                    get_debug_type($name),
                ));
            }

            $possibleAnchors[] = $name;
        }

        return $possibleAnchors;
    }
}
