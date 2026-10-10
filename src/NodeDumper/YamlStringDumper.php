<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlString>
 */
class YamlStringDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlString::class;
    }

    /**
     * @param YamlString $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        bool $isMidLine = false,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $isMidLine);

            return;
        }

        if (
            $node->lineComment !== null
            || $node->trailingComment !== null
            || $node->format->continuationIndent !== null
        ) {
            throw new DumperException('Not implemented.');
        }

        yield match ($node->format->type) {
            StringType::PLAIN => $node->data,
            StringType::SINGLE_QUOTED => '\''.str_replace('\'', '\'\'', $node->data).'\'',
            StringType::DOUBLE_QUOTED => '"'.$this->escapeDoubleQuoted($node->data).'"',
            StringType::LITERAL, StringType::FOLDED => throw new DumperException('Not implemented.'),
        };
    }

    /**
     * Escapes the quote, the backslash, the line breaks and every other control character YAML can not print. A
     * character with a short escape gets that one, as in `\n`, and any other gets `\x`.
     */
    private function escapeDoubleQuoted(string $string): string
    {
        $escapes = [
            '"' => '\"',
            '\\' => '\\\\',
            "\0" => '\0',
            "\x07" => '\a',
            "\x08" => '\b',
            "\n" => '\n',
            "\x0B" => '\v',
            "\x0C" => '\f',
            "\r" => '\r',
            "\x1B" => '\e',
        ];
        foreach ([...range(0x01, 0x06), ...range(0x0E, 0x1A), ...range(0x1C, 0x1F), 0x7F] as $code) {
            $escapes[\chr($code)] = \sprintf('\x%02X', $code);
        }

        return strtr($string, $escapes);
    }
}
