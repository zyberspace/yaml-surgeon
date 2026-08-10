<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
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
        // line. Everything after the key is our mapping entry "value" and doesn't have to be parsed by us.
        $firstLine = $yaml->firstLine ?? '';
        $firstLineLength = \strlen($firstLine);
        $quotes = 'none';
        $keyLength = null;
        for ($i = 0; $i < $firstLineLength; $i++) {
            $char = $firstLine[$i];

            if ($quotes === 'none' && ($char === '\'' || $char === '"')) {
                $quotes = match ($char) {
                    '\'' => 'single',
                    '"' => 'double',
                };

                continue;
            }

            if (
                $char === ':'
                && $quotes === 'none'
                // Require whitespace or end of line after colon to count it as key end
                && ($i + 1 === $firstLineLength || ctype_space($firstLine[$i + 1]))
            ) {
                $keyLength = $i;

                break;
            }

            // Ignore escape characters and their following character
            if ($char === '\\') {
                $i++;

                continue;
            }

            if (
                ($quotes === 'single' && $char === '\'')
                || ($quotes === 'double' && $char === '"')
            ) {
                $quotes = 'none';
            }
        }

        // Error on `"foo: bar" baz` (Line that looks like a mapping to YamlMappingParser::supports(), due to the
        // colon, but is not.
        // TODO: Fix YamlMappingParser::supports() ?
        if ($keyLength === null) {
            throw new ParserException(
                'Can not parse mapping key of "'.addslashes($firstLine).'". No unquoted colon found.',
            );
        }

        // Key found, parse it with the number or string parser
        $keyYaml = $yaml->newFromSelf($yaml->start, $keyLength);
        $numberParser = $this->nodeParsers->getParser(YamlNumber::class);
        $stringParser = $this->nodeParsers->getParser(YamlString::class);
        $key = match (true) {
            $numberParser->supports($keyYaml) => $numberParser->parse($keyYaml)->data,
            $stringParser->supports($keyYaml) => $stringParser->parse($keyYaml)->data,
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

        // Rest of the yaml string is the value
        $valueYaml = $yaml->newFromSelf($yaml->start + $i, $yaml->length - $i);
        [$value, $setValueParent] = $this->createLazyYamlNode($valueYaml);

        $keyValuePair = new YamlMappingKeyValuePair($key, $value, $parent, $yaml);
        $setValueParent($keyValuePair);

        return $keyValuePair;
    }
}
