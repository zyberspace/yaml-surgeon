<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlDocument>
 */
class YamlDocumentDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteNodePropertiesTrait;

    public function willDump(): string
    {
        return YamlDocument::class;
    }

    /**
     * @param YamlDocument $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $node->yaml->lines();

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlDocumentDumper requires the node dumper collection to be set.');
        }

        $child = $node->data;
        $header = $node->documentHeader;
        $isRootMidLine = $header !== '' && !str_ends_with($header, "\n");

        // A root node takes an anchor only behind "---" on the marker's line
        if ($child->anchor !== null && !$isRootMidLine) {
            if (preg_match('/^---\r?\n\z/m', $header) === 1) {
                $header = rtrim($header, "\r\n").' ';
            } elseif (preg_match('/^---(?:\s|$)/m', $header) === 0) {
                $header .= '--- ';
            } else {
                throw new DumperException('Not implemented.');
            }

            $isRootMidLine = true;
        }

        // A root node moved from deep inside another file keeps the shape it had there
        $shift = $child->yaml === null || $child->originalParent === null
            ? 0
            : -$this->readSourceIndent($child->originalParent);

        [$properties, $whitespace] = $this->writeNodeProperties($child, $shift);

        // A block collection can not start behind "--- " or behind properties, so it moves to the next line
        $isBlockCollection = ($child instanceof YamlMapping || $child instanceof YamlSequence) && $child->data !== [];
        if ($isRootMidLine && $isBlockCollection && $properties === '') {
            $header = rtrim($header, ' ').$lineBreak->value;
            $isRootMidLine = false;
        }

        // The document writes the comment lines in front of the root node and the comment behind it, unless the copy of
        // the root node writes them. Comment lines can not stand in front of a root node behind "--- ". A root block
        // collection starts on the line below its properties, so its trailing comment can only stand behind those.
        $isChildCopied = !$forceRecreate && !$child->wasChanged && $child->yaml !== null;
        $lineComment = $child->lineComment;
        if ($lineComment !== null && $isChildCopied && $this->isLineCommentInSource($child)) {
            $lineComment = null;
        }
        if (
            ($lineComment !== null && $isRootMidLine)
            || ($child->trailingComment !== null && $isBlockCollection && $properties === '')
        ) {
            throw new DumperException('Not implemented.');
        }

        yield $header;

        $lastChunk = $header;
        if ($lineComment !== null) {
            $lastChunk = $this->writeLineComment($lineComment, $shift, $lineBreak);

            yield $lastChunk;
        }

        $line = array_last(explode("\n", $lastChunk));
        $rootColumn = \strlen($line);
        if ($properties !== '') {
            // A block collection and a copied root node from the line below stay on the next line. Any other node
            // moves onto the line of its properties.
            $startsLine = $isBlockCollection || (
                str_contains($whitespace, "\n")
                && !$forceRecreate
                && !$child->wasChanged
                && $child->yaml !== null
            );

            $comment = $isBlockCollection && $child->trailingComment !== null
                ? $this->writeTrailingComment(
                    $child->trailingComment,
                    \strlen(array_last(explode("\n", $line.$properties))),
                    $lineBreak,
                )
                : '';

            $lastChunk = $properties.$comment.match (true) {
                $comment !== '' => $lineBreak->value,
                $startsLine => str_contains($whitespace, "\n") ? $whitespace : $lineBreak->value,
                default => str_contains($whitespace, "\n") ? ' ' : $whitespace,
            };

            yield $lastChunk;

            $line = array_last(explode("\n", $line.$lastChunk));
            $rootColumn = $startsLine ? 0 : \strlen($line);
        }

        $childDumper = $this->nodeDumpers->getDumper($child::class);
        foreach ($childDumper->dump($child, $forceRecreate, $lineBreak, 0, $rootColumn) as $chunk) {
            yield $chunk;

            if ($chunk !== '') {
                $lastChunk = $chunk;
                $line = array_last(explode("\n", $line.$chunk));
            }
        }

        // A block scalar writes the comment behind its header itself
        if (
            $child->trailingComment !== null
            && !$isBlockCollection
            && !(
                $child instanceof YamlString
                && ($child->format->type === StringType::LITERAL || $child->format->type === StringType::FOLDED)
            )
            && !($isChildCopied && $this->isTrailingCommentInSource($child))
        ) {
            $lastChunk = $this->writeTrailingComment($child->trailingComment, \strlen($line), $lineBreak);

            yield $lastChunk;
        }

        // A regenerated scalar ends without a line break, and so does a header with content behind "--- "
        if ($lastChunk !== '' && !str_ends_with($lastChunk, "\n")) {
            yield $lineBreak->value;
        }

        if ($node->format->blankLinesBehindRootNode !== '') {
            yield $node->format->blankLinesBehindRootNode;
        }

        if ($node->closingComment !== null) {
            yield $this->writeLineComment($node->closingComment, 0, $lineBreak);
        }

        yield $node->documentFooter;
    }
}
