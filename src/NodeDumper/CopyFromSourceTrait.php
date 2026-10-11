<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\YamlReference;

/**
 * Copies a node from its source and moves its indentation to the column it is dumped at.
 */
trait CopyFromSourceTrait
{
    /**
     * Yields the source of the node line by line. Every line moves by as many columns as the nearest block collection
     * moves, so a node keeps its shape when its parent moves or when it is dumped somewhere else.
     *
     * The first line also follows the caller. A node written behind `- ` or `k: ` loses the indentation in front of
     * its first line, and a node from the middle of a line gets one when it starts a line now. The comment lines that
     * continue a trailing comment of the first line move with that line, so their '#' signs stay below its '#' sign.
     *
     * @param YamlNode<mixed> $node A node with a source.
     *
     * @return iterable<string>
     */
    protected function copyFromSource(YamlNode $node, int $indent, int $column): iterable
    {
        /** @var YamlReference $yaml */
        $yaml = $node->yaml;

        $shift = $indent - $this->readSourceIndent($node);
        $isSourceMidLine = !$this->isAtLineStart($yaml);
        $isMidLine = $column !== 0;

        // Read the column first, because lines() reads each line from the current position in the stream
        $sourceColumn = $isSourceMidLine ? $this->readColumn($node) : 0;

        $firstLine = null;
        $firstLineShift = $shift;

        // The comment lines right below the first line continue its trailing comment when their '#' signs stand in
        // the column of its '#' sign
        $isInComment = true;
        $commentColumn = null;
        foreach ($yaml->lines() as $line) {
            if ($firstLine === null) {
                $firstLine = $line;
                $firstLineShift = match (true) {
                    $isSourceMidLine => ($isMidLine ? $column : $indent) - $sourceColumn,
                    $isMidLine => $column - strspn($line, ' '),
                    default => $shift,
                };

                yield match (true) {
                    $isSourceMidLine => str_repeat(' ', $isMidLine ? 0 : $indent).$line,
                    $isMidLine => ltrim($line, ' '),
                    default => $this->moveLine($line, $shift),
                };

                continue;
            }

            $numberSign = strspn($line, ' ');
            $isInComment = $isInComment
                && ($line[$numberSign] ?? '') === '#'
                && ($commentColumn ?? $numberSign) === $numberSign
                && substr(str_repeat(' ', $sourceColumn).$firstLine, $numberSign - 1, 2) === ' #';
            if ($isInComment) {
                $commentColumn = $numberSign;

                yield str_repeat(' ', $numberSign + $firstLineShift).substr($line, $numberSign);

                continue;
            }

            yield $this->moveLine($line, $shift);
        }
    }

    /**
     * Moves the line that the whitespace ends on by as many columns as the nearest block collection moves, the way
     * {@see copyFromSource()} moves a copied line. Whitespace without a line break stays as it is.
     */
    protected function moveIndentation(string $whitespace, int $shift): string
    {
        $lineBreak = strrpos($whitespace, "\n");
        if ($lineBreak === false) {
            return $whitespace;
        }

        $indentation = \strlen($whitespace) - $lineBreak - 1;

        return substr($whitespace, 0, $lineBreak + 1).str_repeat(' ', max(0, $indentation + $shift));
    }

    /**
     * Returns the column the keys or "-" indicators of the nearest block collection sat at in the source, that
     * collection being the node itself or the one it belongs to. A node outside any block collection sat at 0.
     *
     * @param YamlNode<mixed> $node A node with a source.
     */
    protected function readSourceIndent(YamlNode $node): int
    {
        $collection = $node;
        while (!$collection instanceof YamlMapping && !$collection instanceof YamlSequence) {
            $collection = $collection->originalParent;
            if ($collection === null) {
                return 0;
            }
        }

        /** @var YamlReference $yaml A node with a source was parsed inside its parent */
        $yaml = $collection->yaml;
        if (!$this->isAtLineStart($yaml)) {
            return $this->readColumn($collection);
        }

        foreach ($yaml->lines() as $line) {
            $content = ltrim($line, ' ');
            if (trim($content) !== '' && $content[0] !== '#') {
                return \strlen($line) - \strlen($content);
            }
        }

        return 0;
    }

    protected function isAtLineStart(YamlReference $yaml): bool
    {
        return $yaml->start === 0 || $yaml->newFromSelf($yaml->start - 1, 1)->read() === "\n";
    }

    private function moveLine(string $line, int $shift): string
    {
        if (trim($line, "\r\n") === '') {
            return $line;
        }

        return str_repeat(' ', max(0, $shift)).substr($line, min(max(0, -$shift), strspn($line, ' ')));
    }

    /**
     * Returns the column the source of the node starts at. A node in the middle of a line is a value behind its key or
     * its "-" indicator, or the first entry of a collection that is one, so the bytes in front of it on its line are
     * found in its parent.
     *
     * @param YamlNode<mixed> $node A node with a source.
     */
    private function readColumn(YamlNode $node): int
    {
        /** @var YamlReference $yaml */
        $yaml = $node->yaml;
        if ($this->isAtLineStart($yaml)) {
            return 0;
        }

        /** @var YamlNode<mixed> $parent A node in the middle of a line was parsed inside its parent */
        $parent = $node->originalParent;

        /** @var YamlReference $parentYaml */
        $parentYaml = $parent->yaml;

        $prefix = $yaml->newFromSelf($parentYaml->start, $yaml->start - $parentYaml->start)->read();
        $lineBreak = strrpos($prefix, "\n");

        return $lineBreak === false
            ? $this->readColumn($parent) + \strlen($prefix)
            : \strlen($prefix) - $lineBreak - 1;
    }
}
