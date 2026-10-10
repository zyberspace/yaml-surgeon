<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlString>
 */
class YamlStringDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;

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
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        $format = $node->format;
        if ($format->type === StringType::LITERAL || $format->type === StringType::FOLDED) {
            yield from $this->dumpBlockScalar($node, $lineBreak, $indent);

            return;
        }

        $scalar = match ($format->type) {
            StringType::PLAIN => $node->data,
            StringType::SINGLE_QUOTED => '\''.str_replace('\'', '\'\'', $node->data).'\'',
            StringType::DOUBLE_QUOTED => '"'.$this->escapeDoubleQuoted($node->data).'"',
        };

        // A plain or single-quoted scalar writes a line break as a blank line, because a single line break folds to a
        // space
        $continuationIndentation = str_repeat(' ', $indent + ($format->continuationIndent ?? 2));
        $lines = explode("\n", $scalar);
        $scalar = array_shift($lines);
        foreach ($lines as $line) {
            $scalar .= $line === ''
                ? $lineBreak->value
                : $lineBreak->value.$lineBreak->value.$continuationIndentation.$line;
        }

        yield $scalar;
    }

    /**
     * A comment behind the header sits between the header and the body, so the block scalar writes it itself. No
     * comment line can continue it, because the next line belongs to the body.
     *
     * @return iterable<string>
     */
    private function dumpBlockScalar(YamlString $node, LineBreak $lineBreak, int $indent): iterable
    {
        $format = $node->format;
        $data = $node->data;

        $chomping = match ($format->chomping) {
            ChompingIndicator::STRIP => '-',
            ChompingIndicator::KEEP => '+',
            default => '',
        };
        $indentationIndicator = $format->indentationIndicator;

        $comment = $node->trailingComment === null
            ? ''
            : $this->writeTrailingComment($node->trailingComment, 0, $lineBreak);

        yield ($format->type === StringType::LITERAL ? '|' : '>')
            .($format->chompingBeforeIndentation ? $chomping.$indentationIndicator : $indentationIndicator.$chomping)
            .$comment;

        // The reader takes the indentation from the indicator when there is one, and `|0` means none
        $bodyIndentation = $format->indentationIndicator > 0
            ? $format->indentationIndicator
            : $format->bodyIndentation ?? 2;
        $indentation = str_repeat(' ', $indent + $bodyIndentation);

        $body = $format->type === StringType::LITERAL ? $data : $this->unfold($data);
        foreach (explode("\n", $body) as $line) {
            yield $lineBreak->value.($line === '' ? '' : $indentation.$line);
        }
    }

    /**
     * Returns the body that a folded block scalar folds back into the text. A single line break between two lines
     * folds to a space, so a line break of the text becomes a blank line, except next to a line indented deeper, whose
     * line breaks are kept.
     */
    private function unfold(string $text): string
    {
        $unfolded = '';
        $previousIndex = null;
        $lines = explode("\n", $text);
        foreach ($lines as $index => $line) {
            if ($line === '') {
                continue;
            }

            $lineBreaks = $index - ($previousIndex ?? 0);
            $blankLines = match (true) {
                $previousIndex === null => $lineBreaks,
                $line[0] === ' ', $lines[$previousIndex][0] === ' ' => $lineBreaks - 1,
                default => $lineBreaks,
            };

            // The first line has no line in front of it to end
            $unfolded .= str_repeat("\n", $blankLines + ($previousIndex === null ? 0 : 1)).$line;

            $previousIndex = $index;
        }

        // The line breaks at the end follow the chomping, not the folding
        return $unfolded.str_repeat("\n", \strlen($text) - \strlen(rtrim($text, "\n")));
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
