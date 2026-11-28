<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\PossibleAnchorsInterface;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\YamlReference;

abstract class AbstractNodeParser
{
    use CommentParserTrait;

    /**
     * Holds the possible anchor names that the block splitter found in the blocks that hold the selected YAML, for
     * {@see NodeParserInterface::parse()}. An alias lookup skips every {@see PossibleAnchorsInterface} node whose
     * list does not contain the name it looks for. The list may contain names that are no anchors, but it never
     * misses one. An extra name only means that one more node is parsed, while a missing name would lose an anchor.
     * A node can not find the names itself, because that would parse the part of the document that the list should
     * keep unparsed. So every parser that creates a node for a value sets this option for it.
     */
    public const string OPTION_RESOLVED_POSSIBLE_ANCHORS = 'resolvedPossibleAnchors';

    /**
     * Tells {@see NodeParserInterface::parse()} that an '&' in front of the selected YAML is an anchor indicator and
     * not the start of a plain scalar. The YAML alone can not tell the two apart, so {@see self::stripAnchor()} makes
     * the cut only where this option is true. The two key/value pair parsers and the two item parsers pass it,
     * because those four cut a value out of a line they are still reading. {@see YamlDocumentParser} passes it for
     * every document body.
     */
    public const string OPTION_CAN_CONTAIN_ANCHOR = 'canContainAnchor';

    /**
     * Tells {@see NodeParserInterface::parse()} that a '!' in front of the selected YAML is a tag indicator. The four
     * parsers that pass {@see self::OPTION_CAN_CONTAIN_ANCHOR} pass it too. {@see YamlDocumentParser} passes it for
     * every document body.
     */
    public const string OPTION_CAN_CONTAIN_TAG = 'canContainTag';

    /**
     * Holds the {@see Tag} that was removed from the start of the selected YAML, for
     * {@see NodeParserInterface::parse()}.
     */
    public const string OPTION_TAG = 'tag';

    /**
     * Holds a {@see LineComment} from the lines in front of the selected YAML. The node stores it as its line comment.
     * The two item parsers use this option, because the comment above an item belongs to the item's value. Only set
     * it when the selected YAML starts with no comment lines of its own. Otherwise it replaces the comment that the
     * parser read. {@see self::createLazyYamlNode()} sets the comment on the node and removes the option before it
     * calls the parser.
     */
    public const string OPTION_LINE_COMMENT = 'lineComment';

    /**
     * Holds a {@see TrailingComment} from behind a key or a sequence indicator, when the value starts on a later line.
     * The node stores it as its trailing comment. The two block parsers for pairs and items use this option for a block
     * mapping, a block sequence or an empty value, because those never read a trailing comment themselves.
     * {@see self::createLazyYamlNode()} sets the comment on the node and removes the option before it calls the
     * parser.
     */
    public const string OPTION_TRAILING_COMMENT = 'trailingComment';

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
     *     [$childNode, $setParent] = $this->createLazyYamlNode($yaml);
     *     $setParent($parent);
     *
     * @template N of YamlNode<mixed> = YamlNode<mixed>
     *
     * @param ?NodeParserInterface<N> $parser        The parser to use. If null, a parser that supports the provided
     *                                               YAML will be chosen automatically.
     * @param array<string, mixed>    $parserOptions Passed on to {@see NodeParserInterface::parse()}.
     *
     * @return array{0: N, 1: callable}
     */
    protected function createLazyYamlNode(
        YamlReference $yaml,
        ?NodeParserInterface $parser = null,
        array $parserOptions = [],
    ): array {
        $anchor = null;
        $tag = null;
        $propertiesComment = null;
        $whitespaceBehindProperties = '';
        $canContainAnchor = ($parserOptions[self::OPTION_CAN_CONTAIN_ANCHOR] ?? false) === true;
        $canContainTag = ($parserOptions[self::OPTION_CAN_CONTAIN_TAG] ?? false) === true;
        $lineComment = $parserOptions[self::OPTION_LINE_COMMENT] ?? null;
        unset($parserOptions[self::OPTION_LINE_COMMENT]);
        $trailingComment = $parserOptions[self::OPTION_TRAILING_COMMENT] ?? null;
        unset($parserOptions[self::OPTION_TRAILING_COMMENT]);
        if ($canContainAnchor || $canContainTag) {
            $regionStart = $yaml->start;
            [$yaml, $anchor, $tag, $propertiesComment, , $whitespaceBehindProperties] = $this->stripNodeProperties(
                $yaml,
                $canContainAnchor,
                $canContainTag,
            );
            $lineComment ??= $propertiesComment;

            if ($anchor !== null || $tag !== null) {
                // The node starts further right on its line, or on the next line. A trailing comment spanning lines
                // compares the column of its '#' sign against where that first line begins.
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

        // A comment behind the properties ends their line. A block collection or an empty value reads no trailing
        // comment of its own, so it takes this one and starts on the next line, as it does behind a key.
        if (
            ($anchor !== null || $tag !== null)
            && $trailingComment === null
            && !str_contains($whitespaceBehindProperties, "\n")
            && str_starts_with($yaml->firstLine ?? '', '#')
        ) {
            $whitespaceLength = \strlen($whitespaceBehindProperties);
            [$behindComment, $comment] = $this->stripCommentBehindSeparator(
                $yaml->newFromSelf(
                    $yaml->start - $whitespaceLength,
                    $yaml->length === null ? null : $yaml->length + $whitespaceLength,
                ),
                $this->readFirstLineColumnOption($parserOptions) - $whitespaceLength,
            );
            $lineBreak = $behindComment->firstLine ?? '';
            $nodeYaml = $behindComment->newFromSelf(
                $behindComment->start + \strlen($lineBreak),
                $behindComment->length === null ? null : $behindComment->length - \strlen($lineBreak),
            );

            if (
                \in_array($parser->willReturn(), [YamlMapping::class, YamlSequence::class], true)
                || trim((string) $nodeYaml) === ''
            ) {
                $yaml = $nodeYaml;
                $trailingComment = $comment;
                $parserOptions[self::OPTION_FIRST_LINE_COLUMN] = 0;
                unset(
                    $parserOptions[YamlMappingParser::OPTION_FIRST_LINE_INDENT],
                    $parserOptions[YamlSequenceParser::OPTION_FIRST_LINE_INDENT],
                );
            }
        }

        // A block collection hands the comment lines behind its properties to its first entry. Any other node has
        // only one place for comment lines.
        if (
            $propertiesComment !== null
            && !\in_array($parser->willReturn(), [YamlMapping::class, YamlSequence::class], true)
            && $this->stripLineComments($yaml)[1] !== null
        ) {
            throw new ParserException(
                'Can not parse node. Comment lines can not stand both in front of its properties and behind them.',
                $yaml,
            );
        }

        $reflection = new \ReflectionClass($parser->willReturn());
        $possibleAnchors = $this->readResolvedPossibleAnchorsOption($parserOptions);

        /** @var N $lazy */
        $lazy = $reflection->newLazyProxy(static function (YamlNode $lazy) use (
            $parser,
            $yaml,
            $parserOptions,
            $reflection,
            $possibleAnchors,
            $lineComment,
            $trailingComment,
        ): YamlNode {
            $node = $parser->parse($yaml, $lazy->originalParent, $parserOptions);

            // The node may have been moved or edited before it was read. An edit to a property preset below changes
            // only the proxy, so copy the edited value to the node.
            $reflection->getProperty('parent')->setRawValue($node, $lazy->parent);
            $reflection->getProperty('wasChanged')->setRawValue($node, $lazy->wasChanged);
            $reflection->getProperty('anchor')->setRawValue($node, $lazy->anchor);
            $reflection->getProperty('tag')->setRawValue($node, $lazy->tag);
            if ($lineComment instanceof LineComment) {
                $reflection->getProperty('lineComment')->setRawValue($node, $lazy->lineComment);
            }
            if ($trailingComment instanceof TrailingComment) {
                $reflection->getProperty('trailingComment')->setRawValue($node, $lazy->trailingComment);
            }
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
        if ($lineComment instanceof LineComment) {
            $reflection->getProperty('lineComment')->setRawValueWithoutLazyInitialization($lazy, $lineComment);
        }
        if ($trailingComment instanceof TrailingComment) {
            $reflection->getProperty('trailingComment')->setRawValueWithoutLazyInitialization($lazy, $trailingComment);
        }

        $setParent = static function (YamlNode $parent) use ($reflection, $lazy): void {
            $reflection->getProperty('parent')->setRawValueWithoutLazyInitialization($lazy, $parent);
            $reflection->getProperty('originalParent')->setRawValueWithoutLazyInitialization($lazy, $parent);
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

        $isTagUnclaimed = $tag !== null;
        foreach ($this->nodeParsers ?? [] as $nodeParser) {
            if ($isTagUnclaimed && !$nodeParser->parsesUnclaimedTags()) {
                continue;
            }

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

        // When no claimant of the tag supports the YAML behind it, the latest-registered claimant still gets it. Its
        // error then names the type the tag asked for, and not the type detection would have picked.
        return $parsersForTag[0] ?? null;
    }

    /**
     * Removes the node properties written in front of a node, its anchor and its tag, from the selected YAML. Returns
     * the YAML behind the properties, the properties, the comment lines in front of them, the whitespace between the
     * two properties, and the whitespace behind the last one.
     *
     * @return array{0: YamlReference, 1: null|Anchor, 2: null|Tag, 3: null|LineComment, 4: string, 5: string}
     *
     * @throws ParserException When comment lines stand between the two properties.
     */
    protected function stripNodeProperties(
        YamlReference $yaml,
        bool $canContainAnchor,
        bool $canContainTag,
    ): array {
        $anchor = null;
        $tag = null;
        $comment = null;
        $whitespaceBehindAnchor = '';
        $whitespaceBehindTag = '';

        // A property may stand below blank lines and comment lines. When it stands below the first property, the
        // whitespace behind the first one ends in those blank lines and in the indentation of its line.
        do {
            $cut = false;

            if ($canContainAnchor && $anchor === null) {
                [$propertyYaml, $whitespace, $linesComment] = $this->skipLinesInFront($yaml);
                [$shortenedYaml, $anchor, $whitespaceBehindAnchor] = $this->stripAnchor($propertyYaml);
                $cut = $anchor !== null;

                if ($cut) {
                    if ($linesComment !== null && $tag !== null) {
                        throw new ParserException(
                            'Can not parse node properties. A comment line can not stand between the tag and the '
                            .'anchor.',
                            $propertyYaml,
                        );
                    }

                    $yaml = $shortenedYaml;
                    $comment ??= $linesComment;
                    if ($tag !== null) {
                        $tag = $tag->withIsInFrontOfAnchor(true);
                        $whitespaceBehindTag .= $whitespace;
                    }
                }
            }

            if ($canContainTag && $tag === null) {
                [$propertyYaml, $whitespace, $linesComment] = $this->skipLinesInFront($yaml);
                [$shortenedYaml, $tag, $whitespaceBehindTag] = $this->stripTag($propertyYaml);

                if (
                    $tag !== null
                    && $this->belongsToMappingKey(
                        $whitespaceBehindTag,
                        $shortenedYaml,
                        $canContainAnchor && $anchor === null,
                    )
                ) {
                    $tag = null;
                    $whitespaceBehindTag = '';
                } elseif ($tag !== null) {
                    if ($linesComment !== null && $anchor !== null) {
                        throw new ParserException(
                            'Can not parse node properties. A comment line can not stand between the anchor and the '
                            .'tag.',
                            $propertyYaml,
                        );
                    }

                    $yaml = $shortenedYaml;
                    $cut = true;
                    $comment ??= $linesComment;
                    if ($anchor !== null) {
                        $whitespaceBehindAnchor .= $whitespace;
                    }
                }
            }
        } while ($cut);

        if ($anchor === null || $tag === null) {
            $whitespaceBehindProperty = $anchor === null ? $whitespaceBehindTag : $whitespaceBehindAnchor;

            return [$yaml, $anchor, $tag, $comment, '', $whitespaceBehindProperty];
        }

        if ($tag->isInFrontOfAnchor) {
            return [$yaml, $anchor, $tag, $comment, $whitespaceBehindTag, $whitespaceBehindAnchor];
        }

        return [$yaml, $anchor, $tag, $comment, $whitespaceBehindAnchor, $whitespaceBehindTag];
    }

    /**
     * @return array{0: YamlReference, 1: null|Tag, 2: string} The YAML without the tag, the tag itself, if any, and the
     *                                                         whitespace behind it.
     *
     * @throws ParserException On a tag that could not be written back as a tag.
     */
    protected function stripTag(YamlReference $yaml): array
    {
        $firstLine = $yaml->firstLine ?? '';
        $indicator = strspn($firstLine, ' ');
        if (($firstLine[$indicator] ?? '') !== '!') {
            return [$yaml, null, ''];
        }

        if (($firstLine[$indicator + 1] ?? '') === '<') {
            // Only the indentation and the two indicators stand in front of the '<', so none of them is a '>'
            $closingBracket = strpos($firstLine, '>');

            // A verbatim tag that never closes on its line is no tag, and the text stays the scalar it looks like.
            // {@see self::stripAnchor()} decides the same way for a '&' with no name behind it.
            if ($closingBracket === false) {
                return [$yaml, null, ''];
            }

            $nameLength = $closingBracket + 1 - $indicator;
        } else {
            // A lone '!' is the non-specific tag, so a tag may have nothing behind its indicator, where an anchor may
            // not
            $nameLength = 1 + strcspn($firstLine, " \r\n[]{},", $indicator + 1);
        }

        $nodeStart = $indicator + $nameLength;
        $whitespaceLength = strspn($firstLine, " \r\n", $nodeStart);
        $name = substr($firstLine, $indicator, $nameLength);

        try {
            $tag = new Tag($name);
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
            substr($firstLine, $nodeStart, $whitespaceLength),
        ];
    }

    /**
     * @return array{0: YamlReference, 1: null|Anchor, 2: string} The YAML without the anchor, the anchor itself, if
     *                                                            any, and the whitespace behind it.
     */
    protected function stripAnchor(YamlReference $yaml): array
    {
        $firstLine = $yaml->firstLine ?? '';
        $indicator = strspn($firstLine, ' ');
        if (($firstLine[$indicator] ?? '') !== '&') {
            return [$yaml, null, ''];
        }

        $nameLength = strcspn($firstLine, " \r\n[]{},", $indicator + 1);

        // A '&' with no name behind it is no anchor and stays the plain scalar it looks like, in Symfony as well
        if ($nameLength === 0) {
            return [$yaml, null, ''];
        }

        $nodeStart = $indicator + 1 + $nameLength;
        $whitespaceLength = strspn($firstLine, " \r\n", $nodeStart);

        return [
            $yaml->newFromSelf(
                start: $yaml->start + $nodeStart + $whitespaceLength,
                length: $yaml->length === null ? null : $yaml->length - $nodeStart - $whitespaceLength,
            ),
            new Anchor(substr($firstLine, $indicator + 1, $nameLength)),
            substr($firstLine, $nodeStart, $whitespaceLength),
        ];
    }

    /**
     * Returns the number of line breaks in the whitespace of a gap and the spaces behind the last one. On the same line
     * the spaces are a count, and on a new line a column right of the base column. The spacing the dumper writes for
     * `null` comes back as `null`.
     *
     * @param int $sameLineSpaces The spaces the dumper writes for `null` on the same line.
     * @param int $baseColumn     The column the spaces on a new line count from.
     * @param int $newLineSpaces  The columns right of the base column the dumper writes for `null` on a new line.
     *
     * @return array{0: int, 1: null|int}
     */
    protected function readGap(string $whitespace, int $sameLineSpaces, int $baseColumn, int $newLineSpaces): array
    {
        $lineBreaks = substr_count($whitespace, "\n");
        if ($lineBreaks === 0) {
            $spaces = \strlen($whitespace);

            return [0, $spaces === $sameLineSpaces ? null : $spaces];
        }

        $spaces = \strlen(array_last(explode("\n", $whitespace))) - $baseColumn;

        return [$lineBreaks, $spaces === $newLineSpaces ? null : $spaces];
    }

    protected function shiftColumnPastNodeProperties(int $column, int $regionStart, YamlReference $yaml): int
    {
        $strippedText = (string) $yaml->newFromSelf($regionStart, $yaml->start - $regionStart);
        $lastLineBreak = strrpos($strippedText, "\n");

        // The cut ended a line, so the node opens the next line and its column is its indentation there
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

        // The copy lets PHPStan see a string[] instead of a mixed[]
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

    /**
     * @return array{0: YamlReference, 1: string, 2: null|LineComment} The YAML from its first content line on, the
     *                                                                 whitespace in front of that line, and the
     *                                                                 comment lines in front of it. The whitespace
     *                                                                 holds the blank lines only when there is no
     *                                                                 comment, because a comment keeps the blank lines
     *                                                                 around it.
     */
    private function skipLinesInFront(YamlReference $yaml): array
    {
        [$contentYaml, $comment] = $this->stripLineComments($yaml, true);
        $blankLines = '';
        if ($comment === null) {
            $blankLines = $yaml->newFromSelf($yaml->start, $contentYaml->start - $yaml->start)->read();
        }
        $firstLine = $contentYaml->firstLine ?? '';

        return [$contentYaml, $blankLines.substr($firstLine, 0, strspn($firstLine, ' ')), $comment];
    }

    private function belongsToMappingKey(
        string $whitespaceBehindTag,
        YamlReference $remainingYaml,
        bool $isAnchorCutNext,
    ): bool {
        if (str_contains($whitespaceBehindTag, "\n")) {
            return false;
        }

        // The anchor opens no key, so `!Foo &a {x: 1}` is a flow mapping and not the key "&a {x"
        if ($isAnchorCutNext) {
            [$remainingYaml, , $whitespaceBehindAnchor] = $this->stripAnchor($remainingYaml);
            if (str_contains($whitespaceBehindAnchor, "\n")) {
                return false;
            }
        }

        // The mapping parser claims the explicit key indicator, but it opens no mapping here. `? x` starts a mapping
        // only at the start of a line, so `k: !Foo ? x` is the plain scalar "? x" with its tag.
        if (preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $remainingYaml->firstLine ?? '') === 1) {
            return false;
        }

        [$detectionYaml] = $this->stripTrailingComment($remainingYaml);

        // A mapping colon right behind the tag opens a pair whose key is the empty string the tag applies to
        if (preg_match('/^:(?: |$)/', $detectionYaml->firstLine ?? '') === 1) {
            return true;
        }

        return $this->nodeParsers?->getParser(YamlMapping::class)->supports($detectionYaml) === true;
    }
}
