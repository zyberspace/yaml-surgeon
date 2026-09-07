<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlMappingKeyValuePair>
 */
class YamlMappingKeyValuePairParser extends AbstractNodeParser implements NodeParserInterface
{
    public function getPriority(): int
    {
        return DefaultPriority::MAPPING_KEY_VALUE_PAIR_PARSER;
    }

    public function supports(YamlReference $yaml): false
    {
        // This parser can only be used in conjunction with the YamlMapping parser. It is never selected automatically.
        return false;
    }

    public function willReturn(): string
    {
        return YamlMappingKeyValuePair::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            // YamlMapping will always pass the yaml reference with a defined length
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
        $firstLine = $contentYaml->firstLine ?? '';
        $firstLineLength = \strlen($firstLine);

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

        // Error on `"foo: bar" baz`: a line that looks like a mapping to YamlMappingParser::supports(), due to the
        // colon, but is not. Symfony reads it as the string `foo: bar` and drops the trailing ` baz`; we throw
        // instead of silently losing bytes.
        if ($keyLength === null) {
            throw new ParserException(
                'Can not parse mapping key of "'.addslashes($firstLine).'". Not valid YAML.',
            );
        }

        // Key found, parse it with the first of the scalar parsers that accepts it
        // TODO: At which point do we just select against the whole node parsers selection?
        //       Alternatively: $this->nodeParsers->withScalarParsersOnly() ?
        $keyYaml = $contentYaml->newFromSelf($contentYaml->start, $keyLength);

        [$keyYaml, $keyTag] = $this->stripTag($keyYaml);
        if ((string) $keyYaml === '') {
            throw new ParserException(
                'Can not parse mapping key of "'.addslashes($firstLine).'". A mapping key can not be empty.',
                $yaml,
            );
        }

        // A block scalar can never be a mapping key, so `|: v` keeps the plain key "|" instead of resolving to a
        // literal block scalar with an empty body
        $keyParserOptions = [YamlStringParser::OPTION_NO_BLOCK_SCALAR => true];
        $taggedKeyParser = $keyTag === null ? null : $this->findParserForTag($keyTag, $keyYaml);
        $nullParser = $this->nodeParsers->getParser(YamlNull::class);
        $booleanParser = $this->nodeParsers->getParser(YamlBoolean::class);
        $numberParser = $this->nodeParsers->getParser(YamlNumber::class);
        $stringParser = $this->nodeParsers->getParser(YamlString::class);
        $key = match (true) {
            $taggedKeyParser !== null => $taggedKeyParser->parse($keyYaml, options: [
                ...$keyParserOptions,
                self::OPTION_TAG => $keyTag,
            ])->data,
            $nullParser->supports($keyYaml), $booleanParser->supports($keyYaml) => throw new ParserException(
                'Non-string keys are not supported. Quote your evaluable mapping keys instead.',
                $yaml,
            ),
            $numberParser->supports($keyYaml) => $numberParser->parse($keyYaml)->data,
            $stringParser->supports($keyYaml) => $stringParser->parse($keyYaml, options: $keyParserOptions)->data,
            // Explicitly select the string parser if the key matches the explicit key pattern (`? `). If this is
            // passed here from the mapping parser, it's already determined to not be an explicit key but an ordinary
            // string key, e.g. `? a: b`. Parse it as string to stay consistent with the symfony YAML parser.
            // The supports() above would not work, because the string parser explicitly rejects that pattern.
            preg_match(
                YamlMappingParser::EXPLICIT_KEY_PATTERN,
                $keyYaml->firstLine ?? '',
            ) === 1 => $stringParser->parse($keyYaml, options: $keyParserOptions)->data,
            default => throw new ParserException('Can not parse mapping key "'.addslashes($keyYaml->read()).'".'),
        };

        if (!\is_string($key) && !\is_int($key)) {
            $type = \gettype($key);

            throw new ParserException(\sprintf(
                'Can not parse mapping key "%s". Key has to either be a string or an integer, but was parsed to %s',
                addslashes($keyYaml->read()),
                match ($type) {
                    'double' => 'float',
                    default => $type,
                },
            ));
        }

        // Next skip all whitespace to find the position of the value
        $i = $keyLength;
        while (++$i <= $firstLineLength - 1) {
            if (!ctype_space($firstLine[$i])) {
                break;
            }
        }

        // Rest of the yaml string is the value
        $valueStart = $contentYaml->start + $i;
        $valueYaml = $contentYaml->newFromSelf($valueStart, $yaml->start + $yaml->length - $valueStart);

        // Strip the node properties (anchor only if we are still on the same line as the key)
        $isOnKeyLine = $i < $firstLineLength;
        [$anchorlessYaml] = $this->stripNodeProperties($valueYaml, $isOnKeyLine, true);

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

        // What a value on its key's line may be is decided here, because detection never sees that it is one
        $valueFirstLine = $anchorlessYaml->firstLine ?? '';
        $valueParser = null;
        if ($isOnKeyLine && $anchorlessYaml->start < $contentYaml->start + $firstLineLength) {
            // `k: a: b` is a colon in an unquoted value and not a nested mapping, same as in Symfony. Neither the
            // "-" nor the "?" indicator exempts the line here, unlike in the mapping parser's own detection, because
            // on a key's line neither of them starts anything: `k: - a: b` and `k: ? a: b` are rejected as well. A
            // flow collection carries its colons inside its brackets and keeps them.
            if (
                !\in_array(substr($valueFirstLine, 0, 1), ['[', '{'], true)
                && $this->findMappingColon($valueFirstLine) !== null
            ) {
                throw new ParserException(
                    'Can not parse mapping value. A colon can not be used in an unquoted mapping value.',
                    $yaml,
                );
            }

            // `foo: ? bar` and `foo: - bar` are the strings "? bar" and "- bar" in Symfony: neither indicator opens
            // anything on a key's line. So we pick the string parser here instead of letting the value route to the
            // YamlMappingParser, which would reject it, or to the YamlSequenceParser, which would read a sequence.
            if (
                preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $valueFirstLine) === 1
                || preg_match(YamlSequenceParser::SEQUENCE_ENTRY_PATTERN, $valueFirstLine) === 1
            ) {
                $valueParser = $stringParser;
            }
        }

        // A value on its key's line begins mid-line, which a multi-line trailing comment has to know about
        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml, $valueParser, [
            self::OPTION_FIRST_LINE_COLUMN => $isOnKeyLine ? $i : 0,
            self::OPTION_CAN_CONTAIN_ANCHOR => $isOnKeyLine,
            self::OPTION_CAN_CONTAIN_TAG => true,
            YamlStringParser::OPTION_PARENT_INDENT => $options[YamlStringParser::OPTION_PARENT_INDENT] ?? 0,
            self::OPTION_RESOLVED_POSSIBLE_ANCHORS => $options[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] ?? [],
        ]);

        $keyValuePair = new YamlMappingKeyValuePair($key, $value, $parent, $yaml, $lineComment, keyTag: $keyTag);
        $setValueParent($keyValuePair);

        return $keyValuePair;
    }

    /**
     * The offset of the colon that separates a mapping key from its value, or null when the line carries none.
     *
     * A colon only separates when whitespace or the line end follows it, so `foo:bar` and `http://example.com` carry
     * none. A scalar quoted from the beginning of the line is skipped first, which is what keeps the colons of
     * `"a: b": c` inside the key.
     */
    private function findMappingColon(string $line): ?int
    {
        $offset = 0;
        if (preg_match(self::QUOTED_SCALAR_START_PATTERN, $line, $matches) === 1 && !isset($matches['unclosed'])) {
            $offset = \strlen($matches[0]);
        }

        for ($length = \strlen($line); $offset < $length; $offset++) {
            if ($line[$offset] === ':' && ($offset + 1 === $length || ctype_space($line[$offset + 1]))) {
                return $offset;
            }
        }

        return null;
    }

    /**
     * Throw error on "bar: value\n- foo" invalid YAML, that the block parser may pass us.
     *
     * The block parser adds "-" sequences to the current block, even if they are on the same indention as the
     * following is valid YAML:
     *
     *   bar:
     *   - inner first value
     *   - inner second value
     *   foo: third value
     *
     * Hence, why we need to check against the following invalid YAML or else it would be parsed as string:
     *
     *   bar: value
     *   - foo
     *
     * Symfony errors on the same YAML with "You cannot define a sequence item when in a mapping".
     *
     * @throws ParserException
     */
    private function guardAgainstSequenceEntryAfterValue(YamlReference $yaml, string $firstLine, int $valueStart): void
    {
        // If value start is already at next line or first line only contains a comment
        if ($valueStart >= \strlen($firstLine) || $firstLine[$valueStart] === '#') {
            return;
        }

        // A quoted scalar that opens on the key's line and closes further down owns every line in between, so a "-"
        // in it is ordinary text: `foo: "bar\n- baz"` is the scalar "bar - baz", in Symfony as well.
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
                // If line starts at the same indent as the mapping key
                strspn($line, ' ') === $keyIndent
                // And is a "- " / "-\n" block sequence start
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
