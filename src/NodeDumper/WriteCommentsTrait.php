<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Node\Comment;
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
     * @param int $shift The number of columns the nearest block collection moved. The comment lines move by the same
     *                   number.
     */
    protected function writeLineComment(Comment $comment, int $shift, LineBreak $lineBreak): string
    {
        $indentation = str_repeat(' ', max(0, $comment->spacesBefore + $shift));

        $lines = explode("\n", $comment->comment);
        $written = '';
        foreach ($lines as $index => $line) {
            $written .= $comment->blankLines[$index] ?? '';
            $written .= $indentation.'#'.($line === '' ? '' : str_repeat(' ', $comment->leadingSpaces).$line);
            $written .= $lineBreak->value;
        }

        return $written.($comment->blankLines[\count($lines)] ?? '');
    }

    /**
     * Returns the comment that ends a line, without a line break behind it. Each further line of the comment starts
     * with its '#' sign below the first one, so the comment reads back as one.
     *
     * @param int $column The column the comment starts at, in front of its spaces.
     */
    protected function writeTrailingComment(Comment $comment, int $column, LineBreak $lineBreak): string
    {
        // Without a space in front of it, a '#' sign opens no comment
        $spacesBefore = max(1, $comment->spacesBefore);

        $written = '';
        foreach (explode("\n", $comment->comment) as $index => $line) {
            $written .= $index === 0 ? '' : $lineBreak->value.str_repeat(' ', $column);
            $written .= str_repeat(' ', $spacesBefore).'#';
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
     * Moves the YAML to a line of its own when it can not continue the current line. Nothing can follow a comment on
     * its line, and a comment behind a comma or a value on the same line would be read as the comment of that comma or
     * value.
     *
     * @param bool $isLineEnded    Whether a comment ends the current line. The YAML then starts at the indentation,
     *                             unless it starts with a line break of its own.
     * @param bool $canTakeComment Whether a comment on the current line would be read as a comment line of what
     *                             follows.
     * @param int  $indentation    The indentation of the new line.
     */
    protected function breakLineInFront(
        string $yaml,
        bool $isLineEnded,
        bool $canTakeComment,
        LineBreak $lineBreak,
        int $indentation,
    ): string {
        $content = ltrim($yaml, ' ');

        return match (true) {
            str_starts_with($content, "\n"), str_starts_with($content, "\r") => $yaml,
            $isLineEnded => $lineBreak->value.str_repeat(' ', $indentation).$content,
            !$canTakeComment && str_starts_with($content, '#') => $lineBreak->value.str_repeat(' ', $indentation)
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

        return $value->trailingComment !== null && (
            str_contains($entry->format->whitespaceAfter, "\n")
            || $this->isTrailingCommentCopied($value, $forceRecreate)
        );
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
        /** @var Comment $comment */
        $comment = $node->trailingComment;
        $lastLine = array_last(explode("\n", $comment->comment));

        return str_ends_with(
            rtrim((string) $node->yaml, " \r\n"),
            ' #'.($lastLine === '' ? '' : str_repeat(' ', $comment->leadingSpaces).$lastLine),
        );
    }
}
