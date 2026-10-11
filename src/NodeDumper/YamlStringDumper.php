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

        $continuationColumn = $indent + ($format->continuationIndent ?? 2);
        $continuation = $lineBreak->value.str_repeat(' ', $continuationColumn);
        $lines = explode("\n", $scalar);
        $scalar = implode(
            $continuation,
            $this->wrap(array_shift($lines), $format->lineBreakColumn, $column, $continuationColumn),
        );

        // A plain or single-quoted scalar writes a line break as a blank line, because a single line break folds to a
        // space
        foreach ($lines as $line) {
            $scalar .= $line === ''
                ? $lineBreak->value
                : $lineBreak->value.$continuation.implode(
                    $continuation,
                    $this->wrap($line, $format->lineBreakColumn, $continuationColumn, $continuationColumn),
                );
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
        $bodyColumn = $indent + $bodyIndentation;
        $indentation = str_repeat(' ', $bodyColumn);

        $body = $format->type === StringType::LITERAL ? $data : $this->unfold($data);
        foreach (explode("\n", $body) as $line) {
            if ($line === '') {
                yield $lineBreak->value;

                continue;
            }

            // A line indented deeper keeps its line breaks, so it can not be broken
            $wrappedLines = $line[0] === ' '
                ? [$line]
                : $this->wrap($line, $format->lineBreakColumn, $bodyColumn, $bodyColumn);
            foreach ($wrappedLines as $wrappedLine) {
                yield $lineBreak->value.$indentation.$wrappedLine;
            }
        }
    }

    /**
     * Breaks a line into lines that end at or before the line break column, as far as the words allow. A line breaks
     * only at a single space between two other characters. The line break folds back into that one space, and a second
     * space next to the break would be lost. A word longer than the room on a line gets a line of its own. A break
     * never moves `#`, `---` or `...` to the start of a line, where it could open a comment or a document marker.
     *
     * @param null|int $lineBreakColumn A null column keeps the line as it is.
     * @param int      $firstLineColumn The column the first line starts at.
     * @param int      $column          The column every other line starts at.
     *
     * @return list<string>
     */
    private function wrap(string $line, ?int $lineBreakColumn, int $firstLineColumn, int $column): array
    {
        if ($lineBreakColumn === null) {
            return [$line];
        }

        $words = explode(' ', $line);
        $lines = [];
        $currentLine = array_shift($words);
        $previousWord = $currentLine;
        $room = $lineBreakColumn - $firstLineColumn;
        foreach ($words as $word) {
            if (
                $previousWord === ''
                || $word === ''
                || mb_strlen($currentLine) + 1 + mb_strlen($word) <= $room
                || preg_match('/^(?:#|---|\.\.\.)/', $word) === 1
            ) {
                $currentLine .= ' '.$word;
            } else {
                $lines[] = $currentLine;
                $currentLine = $word;
                $room = $lineBreakColumn - $column;
            }

            $previousWord = $word;
        }
        $lines[] = $currentLine;

        return $lines;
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
