<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\PossibleAnchorsInterface;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlMapping;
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

    /**
     * Option for {@see NodeParserInterface::parse()} saying that a '!' in front of the selected YAML is a tag
     * indicator. Passed by the four parsers that also pass {@see self::OPTION_CAN_CONTAIN_ANCHOR}, and additonaly by
     * {@see YamlDocumentParser} for a document body, which allows a tag but no anchor.
     */
    public const string OPTION_CAN_CONTAIN_TAG = 'canContainTag';

    /**
     * Option for {@see NodeParserInterface::parse()} carrying the {@see Tag} that was cut off the front of the
     * selected YAML.
     */
    public const string OPTION_TAG = 'tag';

    protected ?NodeParserCollection $nodeParsers = null;

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return [];
    }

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
        $tag = null;
        $canContainAnchor = ($parserOptions[self::OPTION_CAN_CONTAIN_ANCHOR] ?? false) === true;
        $canContainTag = ($parserOptions[self::OPTION_CAN_CONTAIN_TAG] ?? false) === true;
        if ($canContainAnchor || $canContainTag) {
            $regionStart = $yaml->start;
            [$yaml, $anchor, $tag] = $this->stripNodeProperties($yaml, $canContainAnchor, $canContainTag);

            if ($anchor !== null || $tag !== null) {
                // The node starts further right on its line, or on the next one, and a trailing comment spanning
                // lines compares the column of its '#' sign against where that first line begins
                $parserOptions[self::OPTION_FIRST_LINE_COLUMN] = $this->shiftColumnPastNodeProperties(
                    $this->readFirstLineColumnOption($parserOptions),
                    $regionStart,
                    $yaml,
                );
            }
            if ($tag !== null) {
                $parserOptions[self::OPTION_TAG] = $tag;
            }
        }

        $parser ??= $this->findParserForYaml($yaml, $canContainAnchor, $canContainTag, $tag);
        $reflection = new \ReflectionClass($parser->willReturn());
        $possibleAnchors = $this->readResolvedPossibleAnchorsOption($parserOptions);

        /** @var YamlNode<mixed> $lazy */
        $lazy = $reflection->newLazyProxy(static function (YamlNode $lazy) use (
            $parser,
            $yaml,
            $parserOptions,
            $reflection,
            $anchor,
            $tag,
            $possibleAnchors,
        ): YamlNode {
            $node = $parser->parse($yaml, $lazy->parent, $parserOptions);

            $reflection->getProperty('anchor')->setRawValue($node, $anchor);
            $reflection->getProperty('tag')->setRawValue($node, $tag);
            if ($node instanceof PossibleAnchorsInterface) {
                $node->possibleAnchors = $possibleAnchors;
            }

            return $node;
        });
        $reflection->getProperty('yaml')->setRawValueWithoutLazyInitialization($lazy, $yaml);
        $reflection->getProperty('wasChanged')->setRawValueWithoutLazyInitialization($lazy, false);
        $reflection->getProperty('anchor')->setRawValueWithoutLazyInitialization($lazy, $anchor);
        $reflection->getProperty('tag')->setRawValueWithoutLazyInitialization($lazy, $tag);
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
    protected function findParserForYaml(
        YamlReference $yaml,
        bool $canContainAnchor,
        bool $canContainTag,
        ?Tag $tag = null,
    ): NodeParserInterface {
        [$strippedYaml, , $strippedTag] = $this->stripNodeProperties($yaml, $canContainAnchor, $canContainTag);
        [$contentYaml] = $this->stripLineComments($strippedYaml);
        [$detectionYaml] = $this->stripTrailingComment($contentYaml);

        $tag ??= $strippedTag;
        $parserForTag = $tag === null ? null : $this->findParserForTag($tag, $detectionYaml);
        if ($parserForTag !== null) {
            return $parserForTag;
        }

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
     * @return null|NodeParserInterface<YamlNode<mixed>>
     */
    protected function findParserForTag(Tag $tag, YamlReference $yaml): ?NodeParserInterface
    {
        $parsersForTag = $this->nodeParsers?->getParsersForTag($tag->resolvedName()) ?? [];
        foreach ($parsersForTag as $parserForTag) {
            if ($parserForTag->supports($yaml)) {
                return $parserForTag;
            }
        }

        // A tag nobody supports the YAML behind still goes to its latest-registered claimant, so the error that
        // parser throws names the type the tag asked for instead of the one detection would have picked
        return $parsersForTag[0] ?? null;
    }

    /**
     * Removes the node properties written in front of a node from the selected YAML (anchors and tags).
     *
     * @return array{0: YamlReference, 1: null|Anchor, 2: null|Tag}
     */
    protected function stripNodeProperties(
        YamlReference $yaml,
        bool $canContainAnchor,
        bool $canContainTag,
    ): array {
        $anchor = null;
        $tag = null;

        do {
            $cut = false;

            if ($canContainAnchor && $anchor === null) {
                [$yaml, $anchor] = $this->stripAnchor($yaml);
                $cut = $anchor !== null;
            }

            if ($canContainTag && $tag === null) {
                [$shortenedYaml, $tag] = $this->stripTag($yaml);

                if ($tag !== null && $this->belongsToMappingKey($tag, $shortenedYaml)) {
                    $tag = null;
                } elseif ($tag !== null) {
                    $yaml = $shortenedYaml;
                    $cut = true;
                }
            }
        } while ($cut);

        return [$yaml, $anchor, $tag];
    }

    /**
     * @return array{0: YamlReference, 1: null|Tag} The YAML without the tag, and the tag itself (if any).
     *
     * @throws ParserException On a tag that could not be written back as one.
     */
    protected function stripTag(YamlReference $yaml): array
    {
        $firstLine = $yaml->firstLine ?? '';
        $indicator = strspn($firstLine, ' ');
        if (($firstLine[$indicator] ?? '') !== '!') {
            return [$yaml, null];
        }

        if (($firstLine[$indicator + 1] ?? '') === '<') {
            // Nothing in front of the '<' can be a '>': the line opens with the indentation and the two indicators
            $closingBracket = strpos($firstLine, '>');
            // A verbatim tag that never closes on its line is no tag, and what it opens stays the scalar it looks
            // like — the same call {@see self::stripAnchor()} makes for a '&' with no name behind it
            if ($closingBracket === false) {
                return [$yaml, null];
            }

            $nameLength = $closingBracket + 1 - $indicator;
        } else {
            // A lone '!' is the non-specific tag, so unlike an anchor a tag may carry nothing behind its indicator
            $nameLength = 1 + strcspn($firstLine, " \r\n[]{},", $indicator + 1);
        }

        $nodeStart = $indicator + $nameLength;
        $whitespaceLength = strspn($firstLine, " \r\n", $nodeStart);
        $name = substr($firstLine, $indicator, $nameLength);

        try {
            $tag = new Tag(
                $name,
                substr($firstLine, $nodeStart, $whitespaceLength),
                $yaml->start + $indicator,
            );
        } catch (\InvalidArgumentException $exception) {
            throw new ParserException(
                'Can not parse tag "'.addslashes($name).'". '.$exception->getMessage(),
                $yaml,
            );
        }

        return [
            $yaml->newFromSelf(
                start: $yaml->start + $nodeStart + $whitespaceLength,
                length: $yaml->length === null ? null : $yaml->length - $nodeStart - $whitespaceLength,
            ),
            $tag,
        ];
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

    protected function shiftColumnPastNodeProperties(int $column, int $regionStart, YamlReference $yaml): int
    {
        $strippedText = (string) $yaml->newFromSelf($regionStart, $yaml->start - $regionStart);
        $lastLineBreak = strrpos($strippedText, "\n");

        // What was cut ended a line, so the node opens the next one and its column is whatever indents it there
        if ($lastLineBreak !== false) {
            return \strlen($strippedText) - $lastLineBreak - 1;
        }

        return $column + \strlen($strippedText);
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

    private function belongsToMappingKey(Tag $tag, YamlReference $remainingYaml): bool
    {
        if (str_contains($tag->whitespaceAfter, "\n")) {
            return false;
        }

        // The explicit key indicator is the one spelling the mapping parser claims that opens no mapping here: `? x`
        // only starts one where a line starts, and `k: !Foo ? x` is the plain scalar "? x", tag and all
        if (preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $remainingYaml->firstLine ?? '') === 1) {
            return false;
        }

        return $this->nodeParsers?->getParser(YamlMapping::class)->supports($remainingYaml) === true;
    }
}
