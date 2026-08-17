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
    /**
     * A leading quoted key — everything up to the closing quote belongs to the key, colons included. A double-quoted
     * key escapes with a backslash, a single-quoted one by doubling the quote. A quote that never closes is caught by
     * the `unclosed` group instead.
     *
     * Easier to read variant: /^\s*(?:"(?:[^"\\]|\\.)*"|'(?:[^']|'')*'|(?<unclosed>['"]))/
     */
    private const string QUOTED_KEY_PATTERN = '/^\s*(?:"(?:[^"\\\]|\\\.)*"|\'(?:[^\']|\'\')*\'|(?<unclosed>[\'"]))/';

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
        // line. Everything after the key is our mapping entry "value" and doesn't have to be parsed by us.
        $firstLine = $yaml->firstLine ?? '';
        $firstLineLength = \strlen($firstLine);

        // A quote opens a quoted key only as the first non-whitespace character of the line. Anywhere else it is an
        // ordinary character, which is why the key of `it's: value` is `it's` and not an unterminated quote.
        $i = 0;
        if (preg_match(self::QUOTED_KEY_PATTERN, $firstLine, $matches) === 1) {
            if (isset($matches['unclosed'])) {
                throw new ParserException(
                    'Can not parse mapping key of "'.addslashes($firstLine).'". Quoted key is never closed.',
                );
            }

            $i = \strlen($matches[0]);
        }

        $keyLength = null;
        for (; $i < $firstLineLength; $i++) {
            if (
                $firstLine[$i] === ':'
                // Require whitespace or end of line after colon to count it as key end
                && ($i + 1 === $firstLineLength || ctype_space($firstLine[$i + 1]))
            ) {
                $keyLength = $i;

                break;
            }
        }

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
        $keyYaml = $yaml->newFromSelf($yaml->start, $keyLength);
        $nullParser = $this->nodeParsers->getParser(YamlNull::class);
        $booleanParser = $this->nodeParsers->getParser(YamlBoolean::class);
        $numberParser = $this->nodeParsers->getParser(YamlNumber::class);
        $stringParser = $this->nodeParsers->getParser(YamlString::class);
        $key = match (true) {
            $nullParser->supports($keyYaml), $booleanParser->supports($keyYaml) => throw new ParserException(
                'Non-string keys are not supported. Quote your evaluable mapping keys instead.',
                $yaml,
            ),
            $numberParser->supports($keyYaml) => $numberParser->parse($keyYaml)->data,
            $stringParser->supports($keyYaml) => $stringParser->parse($keyYaml)->data,
            // Explicitly select the string parser if the key matches the explicit key pattern (`? `). If this is
            // passed here from the mapping parser, it's already determined to not be an explicit key but an ordinary
            // string key, e.g. `? a: b`. Parse it as string to stay consistent with the symfony YAML parser.
            // The supports() above would not work, because the string parser explicitly rejects that pattern.
            preg_match(
                YamlMappingParser::EXPLICIT_KEY_PATTERN,
                $keyYaml->firstLine ?? '',
            ) === 1 => $stringParser->parse($keyYaml)->data,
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
        while (++$i <= $firstLineLength - 1) {
            if (!ctype_space($firstLine[$i])) {
                break;
            }
        }

        // Throw error on "bar: value\n- foo" invalid YAML, that the block parser may pass us.
        // The block parser adds "-" sequences to the current block, even if they are on the same indention as the
        // following is valid YAML:
        //   bar:
        //   - inner first value
        //   - inner second value
        //   foo: third value
        $this->guardAgainstSequenceEntryAfterValue($yaml, $firstLine, $i);

        // Rest of the yaml string is the value
        $valueYaml = $yaml->newFromSelf($yaml->start + $i, $yaml->length - $i);

        // Same for `foo: ? bar` and `foo: - bar`, which are the strings "? bar" and "- bar" for symfony: a value on
        // its key's line can neither open a complex mapping nor a block sequence. Detection can not see that either,
        // so we pick the string parser here instead of letting the value route to the YamlMappingParser, which would
        // reject it, or to the YamlSequenceParser, which would read it as a sequence.
        $valueFirstLine = $valueYaml->firstLine ?? '';
        $valueParser = null;
        if (
            $i < $firstLineLength
            && (
                preg_match(YamlMappingParser::EXPLICIT_KEY_PATTERN, $valueFirstLine) === 1
                || preg_match(YamlSequenceParser::SEQUENCE_ENTRY_PATTERN, $valueFirstLine) === 1
            )
        ) {
            $valueParser = $stringParser;
        }

        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml, $valueParser);

        $keyValuePair = new YamlMappingKeyValuePair($key, $value, $parent, $yaml);
        $setValueParent($keyValuePair);

        return $keyValuePair;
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
