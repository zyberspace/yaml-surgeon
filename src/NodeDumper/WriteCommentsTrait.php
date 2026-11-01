<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * Writes the comments of a node. A comment belongs to whoever writes the bytes around it, such as the pair whose key
 * stands below the comment lines of its value.
 */
trait WriteCommentsTrait
{
    /**
     * Returns the comment lines, each ending in a line break, with the blank lines between and behind them.
     *
     * @param int $indentationBelow The indentation of the line below the comment, which its indentation counts from.
     */
    protected function writeLineComment(LineComment $comment, int $indentationBelow): string
    {
        $indentation = str_repeat(' ', $comment->isAtLineStart ? 0 : max(0, $indentationBelow + $comment->indentation));

        $lines = explode("\n", $comment->text);
        $written = '';
        foreach ($lines as $index => $line) {
            $written .= str_repeat("\n", $comment->blankLines[$index] ?? 0);
            $written .= $indentation.'#'.($line === '' ? '' : str_repeat(' ', $comment->leadingSpaces).$line);
            $written .= "\n";
        }

        return $written.str_repeat("\n", $comment->blankLines[\count($lines)] ?? 0);
    }

    /**
     * Returns the comment that ends a line, without a line break behind it. Each further line of the comment starts
     * with its '#' sign below the first one, so the comment reads back as one.
     *
     * @param int $column The column the comment starts at, in front of its spaces.
     */
    protected function writeTrailingComment(TrailingComment $comment, int $column): string
    {
        $written = '';
        foreach (explode("\n", $comment->text) as $index => $line) {
            $written .= $index === 0 ? '' : "\n".str_repeat(' ', $column);
            $written .= str_repeat(' ', $comment->spacesBefore).'#';
            $written .= $line === '' ? '' : str_repeat(' ', $comment->leadingSpaces).$line;
        }

        return $written;
    }

    /**
     * Tells whether the source of the node starts with its line comment, so a copy of the node writes it.
     *
     * @param YamlNode<mixed> $node A node with a source.
     */
    protected function isLineCommentInSource(YamlNode $node): bool
    {
        /** @var YamlReference $yaml */
        $yaml = $node->yaml;
        foreach ($yaml->lines() as $line) {
            $content = ltrim($line, ' ');
            if (trim($content) !== '') {
                return $content[0] === '#';
            }
        }

        return false;
    }

    /**
     * Moves the YAML to a new line when it can not continue the current line. Nothing can follow a comment on
     * its line, and a comment behind a comma or a value on the same line would be read as the comment of that comma or
     * value.
     *
     * @param bool $isLineEnded    Whether a comment ends the current line. The YAML then starts at the indentation,
     *                             unless it already starts with a line break.
     * @param bool $canTakeComment Whether a comment on the current line would be read as a comment line of what
     *                             follows.
     * @param int  $indentation    The indentation of the new line.
     */
    protected function breakLineInFront(
        string $yaml,
        bool $isLineEnded,
        bool $canTakeComment,
        int $indentation,
    ): string {
        $content = ltrim($yaml, ' ');

        return match (true) {
            str_starts_with($content, "\n"), str_starts_with($content, "\r") => $yaml,
            $isLineEnded => "\n".str_repeat(' ', $indentation).$content,
            !$canTakeComment && str_starts_with($content, '#') => "\n".str_repeat(' ', $indentation)
                .$content,
            default => $yaml,
        };
    }

    /**
     * Tells whether a flow entry ends in the trailing comment of its value, in front of the comma or the closer. The
     * comment stands there when a line break follows the value, as in `80 # HTTP` over `, 443`, or when a copy of the
     * value writes it. Otherwise the collection writes the comment behind the comma.
     */
    protected function endsInComment(
        YamlFlowMappingKeyValuePair|YamlFlowMappingMergeKey|YamlFlowSequenceItem $entry,
        bool $forceRecreate,
    ): bool {
        $value = $entry->value;
        if ($value->trailingComment === null) {
            return false;
        }

        // Behind the last entry without a comma, the gap in front of the closer or the closing comment follows it
        $collection = $entry->parent;
        $lineBreaks = $entry->format->lineBreaksBeforeComma;
        if (
            $collection !== null
            && array_last($collection->data) === $entry
            && !$collection->format->hasTrailingComma
        ) {
            $lineBreaks = $collection->format->lineBreaksBeforeCloser;
            if ($collection->closingComment !== null) {
                $lineBreaks = $collection->format->lineBreaksBeforeClosingComment;
            }
        }

        return $lineBreaks > 0 || $this->isTrailingCommentCopied($value, $forceRecreate);
    }

    /**
     * Tells whether the node is copied from a source that ends with its trailing comment, so the copy writes it.
     *
     * @param YamlNode<mixed> $node
     */
    protected function isTrailingCommentCopied(YamlNode $node, bool $forceRecreate): bool
    {
        return !$forceRecreate
            && !$node->wasChanged
            && $node->yaml !== null
            && $this->isTrailingCommentInSource($node);
    }

    /**
     * Tells whether the source of the node ends with its trailing comment, so a copy of the node writes it.
     *
     * @param YamlNode<mixed> $node A node with a source and a trailing comment.
     */
    protected function isTrailingCommentInSource(YamlNode $node): bool
    {
        /** @var TrailingComment $comment */
        $comment = $node->trailingComment;
        $lastLine = array_last(explode("\n", $comment->text));

        return str_ends_with(
            rtrim((string) $node->yaml, " \r\n"),
            ' #'.($lastLine === '' ? '' : str_repeat(' ', $comment->leadingSpaces).$lastLine),
        );
    }
}
