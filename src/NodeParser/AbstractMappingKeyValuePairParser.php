<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/** *
 * @template T of YamlNode<mixed>
 *
 * @template-implements NodeParserInterface<T>
 */
abstract class AbstractMappingKeyValuePairParser extends AbstractNodeParser implements NodeParserInterface
{
    public function supports(YamlReference $yaml): false
    {
        // This parser can only be used in conjunction with the YamlMapping parser. It is never selected automatically.
        return false;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            // YamlMappingParser will always pass the YAML reference with a defined length
            throw new \InvalidArgumentException(
                'YamlMappingKeyValuePairParser requires the length of yaml reference to be set.',
            );
        }

        if (!$parent instanceof YamlMapping) {
            throw new \InvalidArgumentException(
                'YamlMappingKeyValuePairParser can only be parsed with a parent of type YamlMapping.',
            );
        }

        if ($this->nodeParsers === null) {
            throw new ParserException('YamlMappingKeyValuePairParser requires the node parser collection to be set.');
        }

        // We trust the parent YamlMappingParser to provide the correct YAML snippet and expect the key on the first
        // line that carries content. Everything after the key is our mapping entry "value" and doesn't have to be
        // parsed by us.
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        $blankLinesBefore = substr_count($this->readBlankLinesInFront($yaml), "\n");
        $firstLine = $contentYaml->firstLine ?? '';
        $firstLineLength = \strlen($firstLine);

        // The cut comment lines ended with their line break, so the rest starts on a new line
        $firstLineColumn = $contentYaml->start === $yaml->start ? $this->readFirstLineColumnOption($options) : 0;

        // A key is always written on one line, so a quote that opens it has to close on that line as well.
        if (
            preg_match(self::QUOTED_SCALAR_START_PATTERN, $firstLine, $matches) === 1
            && isset($matches['unclosed'])
        ) {
            throw new ParserException(
                'Can not parse mapping key of "'.addslashes($firstLine).'". Quoted key is never closed.',
            );
        }

        $keyLength = $this->findMappingColon($firstLine);

        // `"foo: bar" baz` looks like a mapping to YamlMappingParser::supports() because of its colon, but it is none.
        // Symfony reads it as the string `foo: bar` and drops the trailing ` baz`. We throw so that no bytes get lost
        // silently.
        if ($keyLength === null) {
            throw new ParserException(
                'Can not parse mapping key of "'.addslashes($firstLine).'". Not valid YAML.',
            );
        }

        // Key found, parse it with the first of the scalar parsers that accepts it
        // TODO: At which point do we just select against the whole node parsers selection?
        //       Alternatively: $this->nodeParsers->withScalarParsersOnly() ?
        $keyYaml = $contentYaml->newFromSelf($contentYaml->start, $keyLength);

        [$keyYaml, $keyTag, $whitespaceBehindKeyTag] = $this->stripTag($keyYaml);
        // A colon does not end a tag, so in `!Foo: v` the colon belongs to the tag `!Foo:` and no key is left
        if ((string) $keyYaml === '' && $whitespaceBehindKeyTag === '') {
            throw new ParserException(
                'Can not parse mapping key of "'.addslashes($firstLine).'". A mapping key can not be empty.',
                $yaml,
            );
        }

        // A block scalar can never be a mapping key, so `|: v` keeps the plain key "|" and does not resolve to a
        // literal block scalar with an empty body
        $keyParserOptions = [YamlStringParser::OPTION_NO_BLOCK_SCALAR => true];
        $nullParser = $this->nodeParsers->getParser(YamlNull::class);
        $booleanParser = $this->nodeParsers->getParser(YamlBoolean::class);
        $numberParser = $this->nodeParsers->getParser(YamlNumber::class);
        $stringParser = $this->nodeParsers->getParser(YamlString::class);

        // An alias as key resolves through its anchor. Behind a tag, `*` is the first character of a string.
        $keyText = trim((string) $keyYaml);
        $setKeyParent = null;
        if ($keyTag === null && str_starts_with($keyText, '*')) {
            [$key, $setKeyParent] = $this->createLazyYamlNode(
                $keyYaml->newFromSelf($keyYaml->start + strspn((string) $keyYaml, ' '), \strlen($keyText)),
                $this->nodeParsers->getParser(YamlAlias::class),
            );
        } else {
            $taggedKeyParser = $keyTag === null ? null : $this->findParserForTag($keyTag, $keyYaml) ?? $stringParser;
            $key = match (true) {
                $taggedKeyParser !== null => $taggedKeyParser->parse($keyYaml, options: [
                    ...$keyParserOptions,
                    self::OPTION_TAG => $keyTag,
                ])->data,
                $nullParser->supports($keyYaml) => $nullParser->parse($keyYaml)->data,
                $booleanParser->supports($keyYaml) => $booleanParser->parse($keyYaml)->data,
                $numberParser->supports($keyYaml) => $numberParser->parse($keyYaml)->data,
                $stringParser->supports($keyYaml) => $stringParser->parse($keyYaml, options: $keyParserOptions)->data,
                // A key that matches the explicit key pattern (`? `) goes to the string parser directly. The mapping
                // parser has already ruled out an explicit key, so `? a: b` holds the ordinary string key `? a`, as in
                // Symfony. The supports() call above can not take it, because the string parser rejects that pattern.
                preg_match(
                    YamlMappingParser::EXPLICIT_KEY_PATTERN,
                    $keyYaml->firstLine ?? '',
                ) === 1 => $stringParser->parse($keyYaml, options: $keyParserOptions)->data,
                default => throw new ParserException(
                    'Can not parse mapping key "'.addslashes($keyYaml->read()).'".',
                ),
            };

            if (!\is_string($key) && !\is_int($key)) {
                throw new ParserException(
                    'Can not parse mapping key "'.addslashes($keyYaml->read()).'". A key has to be a string or an '
                    .'integer. Quote the key instead.',
                    $yaml,
                );
            }
        }

        // Next skip all whitespace to find the position of the value
        $i = $keyLength;
        while (++$i <= $firstLineLength - 1) {
            if (!ctype_space($firstLine[$i])) {
                break;
            }
        }

        // A comment behind the key (`k: # c`) ends the key's line, so the value starts on a later line. The comment
        // continues on each line below that has its '#' sign in the same column.
        $keyLineComment = null;
        if ($i < $firstLineLength && $firstLine[$i] === '#') {
            $behindKeyStart = $contentYaml->start + $keyLength + 1;
            [, $keyLineComment] = $this->stripTrailingComment(
                $contentYaml->newFromSelf($behindKeyStart, $yaml->start + $yaml->length - $behindKeyStart),
                $firstLineColumn + $keyLength + 1,
            );

            /** @var TrailingComment $keyLineComment */
            $commentLineCount = substr_count($keyLineComment->text, "\n") + 1;
            $i = 0;
            foreach ($contentYaml->lines() as $line) {
                $i += \strlen($line);
                if (--$commentLineCount === 0) {
                    break;
                }
            }
        }

        // The rest of the YAML string is the value
        $valueStart = $contentYaml->start + $i;
        $valueYaml = $contentYaml->newFromSelf($valueStart, $yaml->start + $yaml->length - $valueStart);

        // Strip the node properties (anchor only if we are still on the same line as the key)
        $isOnKeyLine = $i < $firstLineLength;
        [
            $anchorlessYaml,
            $anchor,
            $tag,
            $propertiesComment,
            $whitespaceBetweenProperties,
            $whitespaceBehindProperties,
        ] = $this->stripNodeProperties(
            $valueYaml,
            $isOnKeyLine,
            true,
        );

        // Throw error on "bar: value\n- foo" invalid YAML, that the block parser may pass us.
        // The block parser adds "-" sequences to the current block, even if they are on the same indention as the
        // following is valid YAML:
        //   bar:
        //   - inner first value
        //   - inner second value
        //   foo: third value
        $this->guardAgainstSequenceEntryAfterValue(
            $contentYaml,
            $firstLine,
            $anchorlessYaml->start - $contentYaml->start,
        );

        // This parser decides what a value on its key's line may be, because detection can not see where the value
        // starts
        $valueFirstLine = $anchorlessYaml->firstLine ?? '';
        $valueParser = null;
        if ($isOnKeyLine && $anchorlessYaml->start < $contentYaml->start + $firstLineLength) {
            // `k: a: b` puts a colon in an unquoted value, and Symfony rejects it too. The mapping parser's own
            // detection exempts lines that open with "-" or "?". This check does not, because on a key's line neither
            // indicator starts anything, so `k: - a: b` and `k: ? a: b` are rejected as well. A flow collection
            // carries its colons inside its brackets and keeps them.
            if (
                !\in_array(substr($valueFirstLine, 0, 1), ['[', '{'], true)
                && $this->findMappingColon($valueFirstLine) !== null
            ) {
                throw new ParserException(
                    'Can not parse mapping value. A colon can not be used in an unquoted mapping value.',
                    $yaml,
                );
            }

            // Symfony reads `foo: ? bar` and `foo: - bar` as the strings "? bar" and "- bar", because neither
            // indicator opens anything on a key's line. So the string parser takes the value. Otherwise it would
            // route to YamlMappingParser, which rejects it, or to YamlSequenceParser, which reads a sequence.
            if (
                preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $valueFirstLine) === 1
                || preg_match(YamlSequenceParser::SEQUENCE_ENTRY_PATTERN, $valueFirstLine) === 1
            ) {
                $valueParser = $stringParser;
            }
        }

        $valueParser ??= $this->findParserForYaml($valueYaml, $isOnKeyLine, true);
        $isBlockCollection = \in_array($valueParser->willReturn(), [YamlMapping::class, YamlSequence::class], true);

        // The comment lines in front of the pair belong to the value. A block mapping or block sequence never reads
        // comment lines itself, because its first entry does. Any other value can start with its own comment lines.
        // In that case the pair keeps the comment lines in front of it. The pair also keeps them when comment lines
        // stand in front of the properties.
        [$valueContentYaml, $ownLineComment] = $this->stripLineComments($anchorlessYaml);
        $valueLineComment = $propertiesComment
            ?? ($isBlockCollection || $ownLineComment === null ? $lineComment : null);

        // The comment behind the key belongs to a block mapping, a block sequence or an empty value, because those
        // never read a trailing comment themselves. Any other value can have its own trailing comment. In that case
        // the pair keeps the comment behind the key.
        $hasNoValue = trim($valueContentYaml->firstLine ?? '') === '';
        $valueTrailingComment = $isBlockCollection || $hasNoValue ? $keyLineComment : null;

        // A value or properties on a line below the key keep the line breaks and the indentation in front of them. A
        // comment line of the value keeps its own indentation.
        $hasProperties = $anchor !== null || $tag !== null;
        if ($isOnKeyLine) {
            $whitespaceBehindColon = str_repeat(' ', $i - $keyLength - 1);
        } else {
            $whitespaceBehindColon = "\n";
            $blankLines = '';
            foreach ($valueYaml->lines() as $line) {
                // The comment in front of the properties holds the blank lines around it
                $indentation = strspn($line, ' ');
                if (trim($line) === '' || ($propertiesComment !== null && $line[$indentation] === '#')) {
                    $blankLines .= $propertiesComment === null ? $line : '';

                    continue;
                }

                if ($line[$indentation] !== '#') {
                    $whitespaceBehindColon .= $blankLines.str_repeat(' ', $indentation);
                }

                break;
            }
        }

        // The comment lines the value reads itself stand behind the key, and so does a value below them or below its
        // properties
        $isValueCommentBehindKey = (!$isBlockCollection && !$hasNoValue && $ownLineComment !== null)
            || $propertiesComment !== null;
        $valueLine = $valueContentYaml->firstLine ?? '';
        $whitespaceInFrontOfValue = str_repeat(' ', strspn($valueLine, ' '));
        if ($ownLineComment === null) {
            $whitespaceInFrontOfValue = $anchorlessYaml->newFromSelf(
                $anchorlessYaml->start,
                $valueContentYaml->start - $anchorlessYaml->start,
            )->read().$whitespaceInFrontOfValue;
        }

        // Each gap counts from the colon. On a new line, its spaces count from the key's column. Comment lines hold the
        // blank lines around them, so the value below them takes the indentation of its line.
        $keyColumn = $firstLineColumn + strspn($firstLine, ' ');
        $propertiesGap = [0, null];
        if ($hasProperties) {
            $propertiesGap = $this->readGap(
                whitespace: $whitespaceBehindColon,
                sameLineSpaces: 1,
                baseColumn: $keyColumn,
                newLineSpaces: 2,
            );
        }
        $betweenGap = [0, null];
        if ($anchor !== null && $tag !== null) {
            $betweenGap = $this->readGap(
                whitespace: $whitespaceBetweenProperties,
                sameLineSpaces: 1,
                baseColumn: $keyColumn,
                newLineSpaces: 2,
            );
        }
        $lastWhitespace = !$hasProperties ? $whitespaceBehindColon : $whitespaceBehindProperties;
        $spacesInFrontOfValue = \strlen($whitespaceInFrontOfValue) - $keyColumn;
        $valueGap = match (true) {
            $isBlockCollection => [0, null],
            $hasNoValue => [0, null],
            $ownLineComment !== null => [
                !$hasProperties || str_contains($lastWhitespace, "\n") ? 1 : 0,
                $spacesInFrontOfValue === 2 ? null : $spacesInFrontOfValue,
            ],
            !$hasProperties => $this->readGap(
                whitespace: $whitespaceBehindColon,
                sameLineSpaces: 1,
                baseColumn: $keyColumn,
                newLineSpaces: 2,
            ),
            default => $this->readGap(
                whitespace: $lastWhitespace.$whitespaceInFrontOfValue,
                sameLineSpaces: 1,
                baseColumn: $keyColumn,
                newLineSpaces: 2,
            ),
        };

        // A value on its key's line begins mid-line, and a trailing comment spanning lines needs that column
        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml, $valueParser, [
            self::OPTION_FIRST_LINE_COLUMN => $isOnKeyLine ? $firstLineColumn + $i : 0,
            self::OPTION_CAN_CONTAIN_ANCHOR => $isOnKeyLine,
            self::OPTION_CAN_CONTAIN_TAG => true,
            self::OPTION_LINE_COMMENT => $valueLineComment,
            self::OPTION_TRAILING_COMMENT => $valueTrailingComment,
            YamlStringParser::OPTION_PARENT_INDENT => $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0,
            self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
        ]);

        $keyLine = substr($firstLine, 0, $keyLength);
        $spacesBeforeColon = \strlen($keyLine) - \strlen(rtrim($keyLine, ' '));
        // The spaces between the tag and the colon of an empty key are the gap behind the tag
        if ($keyText === '') {
            $spacesBeforeColon = 0;
        }
        $entry = $this->createEntry(
            new MappingKeyValuePairFormat()
                ->withKeyType(match (true) {
                    preg_match(YamlStringParser::QUOTED_SCALAR_PATTERN, $keyText) !== 1 => StringType::PLAIN,
                    $keyText[0] === '"' => StringType::DOUBLE_QUOTED,
                    default => StringType::SINGLE_QUOTED,
                })
                ->withBlankLinesBefore($blankLinesBefore)
                ->withSpacesBeforeKey($keyTag === null ? 1 : \strlen($whitespaceBehindKeyTag))
                ->withSpacesBeforeColon($spacesBeforeColon)
                ->withLineBreaksBeforeProperties($propertiesGap[0])
                ->withSpacesBeforeProperties($propertiesGap[1])
                ->withLineBreaksBetweenProperties($betweenGap[0])
                ->withSpacesBetweenProperties($betweenGap[1])
                ->withLineBreaksBeforeValue($valueGap[0])
                ->withSpacesBeforeValue($valueGap[1])
                ->withValueCommentPlacement(match (true) {
                    $propertiesComment !== null,
                    $isValueCommentBehindKey && !$hasProperties => LineCommentPlacement::IN_FRONT_OF_PROPERTIES,
                    $isValueCommentBehindKey => LineCommentPlacement::BEHIND_PROPERTIES,
                    default => LineCommentPlacement::IN_FRONT_OF_ENTRY,
                })
                ->withIsValueTrailingCommentBehindKey($valueTrailingComment !== null),
            $key,
            $value,
            $parent,
            $yaml,
            $valueLineComment === $lineComment ? null : $lineComment,
            $valueTrailingComment === null ? $keyLineComment : null,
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
        MappingKeyValuePairFormat $format,
        int|string|YamlAlias $key,
        YamlNode $value,
        YamlMapping $parent,
        YamlReference $yaml,
        ?LineComment $lineComment,
        ?TrailingComment $trailingComment,
        ?Tag $keyTag,
    ): YamlNode;

    /**
     * Returns the offset of the colon that separates a mapping key from its value, or null when the line has none.
     *
     * A colon separates only when whitespace or the line end follows it, so `foo:bar` and `http://example.com` have
     * none. A scalar quoted from the beginning of the line is skipped first, which keeps the colons of `"a: b": c`
     * inside the key. A quote that does not close on the line holds the rest of it, and a comment ends the search.
     */
    private function findMappingColon(string $line): ?int
    {
        $offset = 0;
        if (preg_match(self::QUOTED_SCALAR_START_PATTERN, $line, $matches) === 1) {
            if (isset($matches['unclosed'])) {
                return null;
            }

            $offset = \strlen($matches[0]);
        }

        $commentStart = strpos($line, ' #', $offset);
        for ($length = $commentStart === false ? \strlen($line) : $commentStart; $offset < $length; $offset++) {
            if ($line[$offset] === ':' && ($offset + 1 === $length || ctype_space($line[$offset + 1]))) {
                return $offset;
            }
        }

        return null;
    }

    /**
     * Rejects the invalid "bar: value\n- foo" that the block parser may pass.
     *
     * The block parser keeps a "- " line at the key's indentation in the current block, because the following is
     * valid YAML:
     *
     *   bar:
     *   - inner first value
     *   - inner second value
     *   foo: third value
     *
     * Without this check, the following invalid YAML would parse as a string:
     *
     *   bar: value
     *   - foo
     *
     * Symfony fails on the same YAML with "You cannot define a sequence item when in a mapping".
     *
     * @throws ParserException
     */
    private function guardAgainstSequenceEntryAfterValue(YamlReference $yaml, string $firstLine, int $valueStart): void
    {
        // The value starts on a later line
        if ($valueStart >= \strlen($firstLine)) {
            return;
        }

        // A quoted scalar that opens on the key's line and closes further down owns every line in between. A "-" in
        // it is ordinary text, so `foo: "bar\n- baz"` is the scalar "bar - baz", in Symfony as well.
        if (
            preg_match(self::QUOTED_SCALAR_START_PATTERN, substr($firstLine, $valueStart), $matches) === 1
            && isset($matches['unclosed'])
        ) {
            return;
        }

        $keyIndent = strspn($firstLine, ' ');
        $isFirstLine = true;
        foreach ($yaml->lines() as $line) {
            if ($isFirstLine) {
                $isFirstLine = false;

                continue;
            }

            if (
                // The line starts at the key's indentation
                strspn($line, ' ') === $keyIndent
                // and opens a block sequence entry with "- " or "-\n"
                && ($line[$keyIndent] ?? '') === '-'
                && ctype_space($line[$keyIndent + 1] ?? "\n")
            ) {
                throw new ParserException(
                    'Can not parse mapping value. Invalid mixing of scalar value with block sequence start indicator.',
                    $yaml,
                );
            }
        }
    }
}
