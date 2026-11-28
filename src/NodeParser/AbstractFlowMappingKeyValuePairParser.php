<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @template T of YamlNode<mixed>
 *
 * @template-implements NodeParserInterface<T>
 */
abstract class AbstractFlowMappingKeyValuePairParser extends AbstractNodeParser implements NodeParserInterface
{
    use FlowCollectionParserTrait;

    public function supports(YamlReference $yaml): false
    {
        // This parser can only be used in conjunction with the YamlFlowMapping parser. It is never selected
        // automatically.
        return false;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePairParser requires the length of yaml reference to be set.',
            );
        }
        if (!$parent instanceof YamlFlowMapping) {
            throw new \InvalidArgumentException(
                'YamlFlowMappingKeyValuePairParser can only be parsed with a parent of type YamlFlowMapping.',
            );
        }
        if ($this->nodeParsers === null) {
            throw new ParserException(
                'YamlFlowMappingKeyValuePairParser requires the node parser collection to be set.',
            );
        }

        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);

        // Only a comment run is cut off the front. A blank line in front of an entry is the entry's own spacing. In
        // block style the block splitter hands such a line to the block that follows.
        $entryYaml = $lineComment === null ? $yaml : $contentYaml;

        // The cut comment lines ended with their line break, so the rest starts on a new line
        $firstLineColumn = $entryYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        $whitespaceInFrontOfComment = $lineComment === null ? '' : $this->readBlankLinesInFront($yaml);

        $text = (string) $entryYaml;
        $entryText = trim($text);
        $whitespaceInFront = substr($text, 0, \strlen($text) - \strlen(ltrim($text)));
        $whitespaceBeforeComma = substr($text, \strlen($whitespaceInFront) + \strlen($entryText));
        $pairYaml = $entryYaml->newFromSelf($entryYaml->start + \strlen($whitespaceInFront), \strlen($entryText));

        $colon = $this->findPairColon($pairYaml);
        if ($colon === null) {
            throw new ParserException(
                'Can not parse flow mapping entry "'.addslashes($entryText).'". A colon only separates a key from '
                .'its value when whitespace, a comma or a bracket follows it, or when the key is quoted.',
                $yaml,
            );
        }

        $keyText = substr($entryText, 0, $colon - $pairYaml->start);
        $key = rtrim($keyText);

        $whitespaceInFrontOfColon = substr($keyText, \strlen($key));
        $keyYaml = $pairYaml->newFromSelf($pairYaml->start, \strlen($key));
        [
            $keyYaml,
            $keyAnchor,
            $keyTag,
            ,
            $whitespaceBetweenKeyProperties,
            $whitespaceBehindKeyProperties,
        ] = $this->stripNodeProperties($keyYaml, true, true);
        $key = (string) $keyYaml;
        // A colon does not end an anchor or a tag, so in `{!Foo: v}` the colon belongs to the tag `!Foo:` and no key
        // is left
        if ($key === '' && $whitespaceInFrontOfColon === '') {
            throw new ParserException(
                'Can not parse flow mapping entry "'.addslashes($entryText).'". A mapping key can not be empty.',
                $yaml,
            );
        }

        // The spaces between the properties and the colon of an empty key are the gap behind the properties
        if ($key === '') {
            $whitespaceBehindKeyProperties = $whitespaceInFrontOfColon;
            $whitespaceInFrontOfColon = '';
        }

        // An alias as key resolves through its anchor. Behind a tag, `*` is the first character of a string.
        $setKeyParent = null;
        if ($keyTag === null && str_starts_with(ltrim($key, ' '), '*')) {
            if ($keyAnchor !== null) {
                throw new ParserException(
                    'Can not parse flow mapping entry "'.addslashes($entryText).'". An alias can not carry an anchor.',
                    $yaml,
                );
            }

            [$keyNode, $setKeyParent] = $this->createLazyYamlNode(
                $keyYaml,
                $this->nodeParsers->getParser(YamlAlias::class),
            );
        } else {
            $keyNode = $this->readKey($keyYaml, $yaml, $keyTag);
        }

        [$behindColonYaml, $keyLineComment] = $this->stripCommentBehindSeparator(
            $pairYaml->newFromSelf($colon + 1, $pairYaml->start + \strlen($entryText) - $colon - 1),
            $this->columnOf($entryYaml, $colon + 1, $firstLineColumn),
        );

        // Comment lines behind the colon hold the blank lines in front of them and their own indentation, so the
        // whitespace behind the colon ends at its first line break
        $behindColon = (string) $behindColonYaml;
        $valueText = ltrim($behindColon);
        $whitespaceBehindColon = substr($behindColon, 0, \strlen($behindColon) - \strlen($valueText));
        if (str_starts_with($valueText, '#')) {
            $whitespaceBehindColon = substr($whitespaceBehindColon, 0, strcspn($whitespaceBehindColon, "\n") + 1);
        }
        $valueStart = $behindColonYaml->start + \strlen($whitespaceBehindColon);
        $valueYaml = $pairYaml->newFromSelf($valueStart, \strlen($behindColon) - \strlen($whitespaceBehindColon));

        // The comment lines in front of the pair belong to the value. The value can also have its own comment lines,
        // in front of its anchor or tag or behind them. In that case the pair keeps the comment lines in front of it.
        [
            $nodeYaml,
            $anchor,
            $tag,
            $propertiesComment,
            $whitespaceBetweenProperties,
            $whitespaceBehindProperties,
        ] = $this->stripNodeProperties($valueYaml, true, true);
        [$valueContentYaml, $ownLineComment] = $this->stripLineComments($nodeYaml);
        $valueLineComment = $propertiesComment ?? ($ownLineComment === null ? $lineComment : null);

        // Properties below comment lines keep the indentation of their line
        if ($propertiesComment !== null) {
            foreach ($valueYaml->lines() as $line) {
                $indentation = strspn($line, ' ');
                if (trim($line) !== '' && $line[$indentation] !== '#') {
                    $whitespaceBehindColon .= str_repeat(' ', $indentation);

                    break;
                }
            }
        }

        // A value below its properties or its comment lines keeps the whitespace in front of it. The whitespace in
        // front of any other value is part of $whitespaceBehindColon, so this whitespace is empty.
        $valueLine = $valueContentYaml->firstLine ?? '';
        $whitespaceInFrontOfValue = str_repeat(' ', strspn($valueLine, ' '));
        if ($ownLineComment === null) {
            $whitespaceInFrontOfValue = $nodeYaml->newFromSelf(
                $nodeYaml->start,
                $valueContentYaml->start - $nodeYaml->start,
            )->read().$whitespaceInFrontOfValue;
        }

        // The comment behind the comma describes this pair, but the YAML string of this pair ends at the comma
        // and does not hold it. So the mapping parser cuts it off the next pair and passes it in for the value. An
        // empty value also takes the comment behind the colon, unless it already holds the one behind the comma. In
        // every other case the pair keeps the comment behind the colon.
        //
        //   http: # HTTP        the value gets "HTTP"
        //   ,
        //
        //   http: # HTTP        the pair gets "HTTP"
        //     80
        $commentBehindComma = $options[self::OPTION_COMMENT_BEHIND_COMMA] ?? null;
        $commentBehindComma = $commentBehindComma instanceof TrailingComment ? $commentBehindComma : null;
        $valueTrailingComment = $commentBehindComma ?? ($valueText === '' ? $keyLineComment : null);

        [$value, $setValueParent] = $this->createLazyYamlNode(
            $valueYaml,
            $this->resolveValueParser($nodeYaml),
            [
                self::OPTION_FIRST_LINE_COLUMN => $this->columnOf($entryYaml, $valueStart, $firstLineColumn),
                self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
                self::OPTION_CAN_CONTAIN_ANCHOR => true,
                self::OPTION_CAN_CONTAIN_TAG => true,
                self::OPTION_LINE_COMMENT => $valueLineComment,
                self::OPTION_TRAILING_COMMENT => $valueTrailingComment,
                YamlStringParser::OPTION_PARENT_INDENT => $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0,
            ],
        );

        // The gaps in front of the pair and its comma count from the holder of the mapping, and the gaps inside the
        // pair from the column of the pair. Comment lines hold the blank lines around them, so what follows them takes
        // the indentation of its line.
        $holderColumn = $this->readParentIndentOption($options);
        $entryIndentation = $this->readEntryIndentationOption($options);
        $entryColumn = $this->columnOf($entryYaml, $pairYaml->start, $firstLineColumn);
        $isBehindOpener = $yaml->start === 0
            || \in_array($yaml->newFromSelf($yaml->start - 1, 1)->read(), ['[', '{'], true);
        $beforeGap = $this->readGap(
            whitespace: $whitespaceInFront,
            sameLineSpaces: $isBehindOpener ? 0 : 1,
            baseColumn: $holderColumn,
            newLineSpaces: $entryIndentation,
        );
        if ($lineComment !== null) {
            $spaces = \strlen($whitespaceInFront) - $holderColumn;
            $beforeGap = [
                substr_count($whitespaceInFrontOfComment, "\n"),
                $spaces === $entryIndentation ? null : $spaces,
            ];
        }
        // A key on the line below its properties keeps the indentation of its line in its YAML string
        $keyGap = [0, null];
        if ($keyAnchor !== null || $keyTag !== null) {
            $keyGap = $this->readGap(
                whitespace: $whitespaceBehindKeyProperties.str_repeat(' ', strspn($key, ' ')),
                sameLineSpaces: 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }
        $keyBetweenGap = [0, null];
        if ($keyAnchor !== null && $keyTag !== null) {
            $keyBetweenGap = $this->readGap(
                whitespace: $whitespaceBetweenKeyProperties,
                sameLineSpaces: 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }
        $colonGap = $this->readGap(
            whitespace: $whitespaceInFrontOfColon,
            sameLineSpaces: 0,
            baseColumn: $entryColumn,
            newLineSpaces: 2,
        );
        $hasProperties = $anchor !== null || $tag !== null;
        $propertiesGap = [0, null];
        if ($hasProperties) {
            $propertiesGap = $this->readGap(
                whitespace: $whitespaceBehindColon,
                sameLineSpaces: 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }
        $betweenGap = [0, null];
        if ($anchor !== null && $tag !== null) {
            $betweenGap = $this->readGap(
                whitespace: $whitespaceBetweenProperties,
                sameLineSpaces: 1,
                baseColumn: $entryColumn,
                newLineSpaces: 2,
            );
        }
        $lastWhitespace = !$hasProperties ? $whitespaceBehindColon : $whitespaceBehindProperties;
        $valueGap = $this->readGap(
            whitespace: $lastWhitespace.$whitespaceInFrontOfValue,
            sameLineSpaces: 1,
            baseColumn: $entryColumn,
            newLineSpaces: 2,
        );
        if ($ownLineComment !== null) {
            $spaces = \strlen($whitespaceInFrontOfValue) - $entryColumn;
            $valueGap = [str_contains($lastWhitespace, "\n") ? 1 : 0, $spaces === 2 ? null : $spaces];
        }
        $isFollowedByComma = $yaml->newFromSelf($yaml->start + $yaml->length, 1)->read() === ',';
        $commaGap = [0, null];
        if ($isFollowedByComma) {
            $commaGap = $this->readGap(
                whitespace: $whitespaceBeforeComma,
                sameLineSpaces: 0,
                baseColumn: $holderColumn,
                newLineSpaces: 0,
            );
        }

        $entry = $this->createEntry(
            new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore($beforeGap[0])
                ->withSpacesBefore($beforeGap[1])
                ->withKeyType($this->readKeyType($key))
                ->withLineBreaksBetweenKeyProperties($keyBetweenGap[0])
                ->withSpacesBetweenKeyProperties($keyBetweenGap[1])
                ->withLineBreaksBeforeKey($keyGap[0])
                ->withSpacesBeforeKey($keyGap[1])
                ->withLineBreaksBeforeColon($colonGap[0])
                ->withSpacesBeforeColon($colonGap[1])
                ->withLineBreaksBeforeProperties($propertiesGap[0])
                ->withSpacesBeforeProperties($propertiesGap[1])
                ->withLineBreaksBetweenProperties($betweenGap[0])
                ->withSpacesBetweenProperties($betweenGap[1])
                ->withLineBreaksBeforeValue($valueGap[0])
                ->withSpacesBeforeValue($valueGap[1])
                ->withLineBreaksBeforeComma($commaGap[0])
                ->withSpacesBeforeComma($commaGap[1])
                ->withValueCommentPlacement(match (true) {
                    $propertiesComment !== null,
                    $ownLineComment !== null && !$hasProperties => LineCommentPlacement::IN_FRONT_OF_PROPERTIES,
                    $ownLineComment !== null => LineCommentPlacement::BEHIND_PROPERTIES,
                    default => LineCommentPlacement::IN_FRONT_OF_ENTRY,
                }),
            $keyNode,
            $value,
            $parent,
            $yaml,
            $valueLineComment === $lineComment ? null : $lineComment,
            $valueTrailingComment === $keyLineComment ? null : $keyLineComment,
            $keyAnchor,
            $keyTag,
        );
        $setValueParent($entry);
        if ($setKeyParent !== null) {
            $setKeyParent($entry);
        }

        return $entry;
    }

    /**
     * @param YamlNode<mixed> $value
     *
     * @return T
     */
    abstract protected function createEntry(
        FlowMappingKeyValuePairFormat $format,
        int|string|YamlAlias $key,
        YamlNode $value,
        YamlFlowMapping $parent,
        YamlReference $yaml,
        ?LineComment $lineComment,
        ?TrailingComment $trailingComment,
        ?Anchor $keyAnchor,
        ?Tag $keyTag,
    ): YamlNode;

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not an integer.
     */
    private function readParentIndentOption(array $options): int
    {
        // A root collection counts from the start of the line
        $parentIndent = $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0;

        if (!\is_int($parentIndent)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlFlowMappingKeyValuePairParser has to be an integer, %s given.',
                YamlStringParser::OPTION_PARENT_INDENT,
                get_debug_type($parentIndent),
            ));
        }

        return $parentIndent;
    }

    /**
     * Follows the rule {@see YamlStringParser} unquotes by, so only a scalar quoted from end to end is quoted.
     */
    private function readKeyType(string $key): StringType
    {
        return match (true) {
            preg_match(YamlStringParser::QUOTED_SCALAR_PATTERN, $key) !== 1 => StringType::PLAIN,
            $key[0] === '"' => StringType::DOUBLE_QUOTED,
            default => StringType::SINGLE_QUOTED,
        };
    }

    /**
     * Refuses a null, boolean or float key, as block style does, and a flow collection as in Symfony. A PHP array key
     * is a string or an integer, and refusing the key keeps {@see YamlFlowMappingKeyValuePair::$key} from widening.
     */
    private function readKey(YamlReference $keyYaml, YamlReference $yaml, ?Tag $keyTag): int|string
    {
        if ($this->nodeParsers === null) {
            throw new ParserException(
                'YamlFlowMappingKeyValuePairParser requires the node parser collection to be set.',
            );
        }

        // The string parser would read a flow collection as its source text
        if (\in_array(substr($keyYaml->firstLine ?? '', 0, 1), ['[', '{'], true)) {
            throw new ParserException(
                'Can not parse mapping key "'.addslashes($keyYaml->read()).'". A key has to be a string or an integer. '
                .'Quote the key instead.',
                $yaml,
            );
        }

        $nullParser = $this->nodeParsers->getParser(YamlNull::class);
        $booleanParser = $this->nodeParsers->getParser(YamlBoolean::class);
        $numberParser = $this->nodeParsers->getParser(YamlNumber::class);
        $stringParser = $this->nodeParsers->getParser(YamlString::class);
        $taggedKeyParser = $keyTag === null ? null : $this->findParserForTag($keyTag, $keyYaml) ?? $stringParser;

        $key = match (true) {
            $taggedKeyParser !== null => $taggedKeyParser->parse($keyYaml, options: [
                YamlStringParser::OPTION_NO_BLOCK_SCALAR => true,
                self::OPTION_TAG => $keyTag,
            ])->data,
            $nullParser->supports($keyYaml) => $nullParser->parse($keyYaml)->data,
            $booleanParser->supports($keyYaml) => $booleanParser->parse($keyYaml)->data,
            $numberParser->supports($keyYaml) => $numberParser->parse($keyYaml)->data,
            $stringParser->supports($keyYaml) => $stringParser->parse(
                $keyYaml,
                options: [YamlStringParser::OPTION_NO_BLOCK_SCALAR => true],
            )->data,
            default => throw new ParserException('Can not parse mapping key "'.addslashes($keyYaml->read()).'".'),
        };

        if (!\is_string($key) && !\is_int($key)) {
            throw new ParserException(
                'Can not parse mapping key "'.addslashes($keyYaml->read()).'". A key has to be a string or an integer. '
                .'Quote the key instead.',
                $yaml,
            );
        }

        return $key;
    }

    /**
     * Returns null to let detection pick the parser. This method decides only the two cases detection can not, and
     * rejects the colon a quoted value or a collection may not carry.
     *
     * @return null|NodeParserInterface<YamlNode<mixed>>
     */
    private function resolveValueParser(YamlReference $nodeYaml): ?NodeParserInterface
    {
        $nodeText = (string) $nodeYaml;
        if ($nodeText === '' || $this->nodeParsers === null) {
            return null;
        }

        if ($nodeText[0] === '|' || $nodeText[0] === '>') {
            throw new ParserException(
                'Can not parse flow collection. A block scalar can not be written in flow style.',
                $nodeYaml,
            );
        }

        // A plain value runs to the comma or the closing bracket, so a colon in it is ordinary text and `{a: b: c}` is
        // the scalar `b: c`, as in Symfony. Detection would read the colon as a mapping, so the string parser takes
        // the value. Behind a quoted value or a closed collection a colon is an error, because a flow mapping has no
        // spelling for a pair as a key.
        if ($this->findPairColon($nodeYaml) !== null) {
            if (\in_array($nodeText[0], ['"', '\'', '[', '{'], true)) {
                throw new ParserException(
                    'Can not parse flow mapping value "'.addslashes($nodeText).'". Only a plain value may carry a '
                    .'colon.',
                    $nodeYaml,
                );
            }

            return $this->nodeParsers->getParser(YamlString::class);
        }

        // In flow style neither indicator starts anything, so `{a: - x}` is the plain scalar it looks like
        $firstLine = $nodeYaml->firstLine ?? '';
        if (
            preg_match(YamlSequenceParser::SEQUENCE_ENTRY_PATTERN, $firstLine) === 1
            || preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $firstLine) === 1
        ) {
            return $this->nodeParsers->getParser(YamlString::class);
        }

        return null;
    }
}
