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
        $format = $node->format;
        $isChildCopied = !$forceRecreate && !$child->wasChanged && $child->yaml !== null;
        $isBlockCollection = ($child instanceof YamlMapping || $child instanceof YamlSequence) && $child->data !== [];

        // A root node moved from deep inside another file keeps the shape it had there
        $shift = $child->yaml === null || $child->originalParent === null
            ? 0
            : -$this->readSourceIndent($child->originalParent);

        [$properties, $whitespace] = $this->writeNodeProperties($child, $shift);
        $isCommentInFrontOfProperties = $format->isRootNodeCommentInFrontOfProperties && $properties !== '';

        // The document writes the comment lines in front of the root node, unless the copy of the root node writes them
        $lineComment = $child->lineComment;
        if (
            $lineComment !== null
            && $isChildCopied
            && !$isCommentInFrontOfProperties
            && $this->isLineCommentInSource($child)
        ) {
            $lineComment = null;
        }

        // A block collection starts on the line below its properties, so its comment stands behind the marker or behind
        // the properties. With properties, the format records which of the two it was.
        $isCommentBehindMarker = $properties === '' || $format->isRootNodeTrailingCommentBehindMarker;
        $markerComment = $isBlockCollection && $isCommentBehindMarker ? $child->trailingComment : null;
        $propertiesComment = $isBlockCollection && !$isCommentBehindMarker ? $child->trailingComment : null;

        $header = $node->documentHeader;
        $markerLineStart = strrpos(rtrim($header, "\r\n"), "\n");
        $markerLineStart = $markerLineStart === false ? 0 : $markerLineStart + 1;
        $hasMarker = preg_match('/^---(?:\s|$)/', substr($header, $markerLineStart)) === 1;
        $isMarkerLineOpen = $hasMarker && !str_ends_with($header, "\n");
        $headerComment = '';

        // A root node takes an anchor only behind "---" on the marker's line, and the comment behind the marker moves
        // behind the anchor. A block collection takes the comment behind "---" as its own.
        if (($child->anchor !== null || $markerComment !== null) && !$isMarkerLineOpen) {
            if ($hasMarker) {
                $headerComment = substr(rtrim(substr($header, $markerLineStart), "\r\n"), 3);
                $header = substr($header, 0, $markerLineStart);
            }

            $header .= '--- ';
            $isMarkerLineOpen = true;
        }

        // Properties on a line below the marker stay there, and the comments of the marker's line then stand in front
        // of them
        $isPropertiesBelowMarker = $child->anchor === null
            && (!$isMarkerLineOpen || str_contains($format->whitespaceAfterHeader, "\n"));
        $hasMarkerLineComments = $headerComment !== '' || $markerComment !== null;
        $isLineEnded = false;
        if ($hasMarkerLineComments && ($properties === '' || $isPropertiesBelowMarker)) {
            $header = rtrim($header, ' ').$headerComment;
            if ($markerComment !== null) {
                $header .= $this->writeTrailingComment(
                    $markerComment,
                    \strlen(array_last(explode("\n", $header))),
                    $lineBreak,
                );
            }
            $hasMarkerLineComments = false;
            $isLineEnded = true;
        } elseif (
            $isMarkerLineOpen
            && $properties === ''
            && ($lineComment !== null || $isBlockCollection)
            && !str_contains($format->whitespaceAfterHeader, "\n")
        ) {
            // Neither comment lines nor a block collection can start behind "--- ", so the root node moves to the line
            // below
            $header = rtrim($header, ' ').$lineBreak->value;
        }

        $chunks = [$header];
        $line = array_last(explode("\n", $header));

        if ($properties !== '') {
            $inFront = match (true) {
                $isPropertiesBelowMarker => $format->whitespaceAfterHeader,
                default => str_ends_with($header, ' ') ? '' : ' ',
            };
            if ($isCommentInFrontOfProperties && $isPropertiesBelowMarker && $lineComment !== null) {
                $lastLineBreak = strrpos($inFront, "\n");
                $indentationStart = $lastLineBreak === false ? 0 : $lastLineBreak + 1;
                $inFront = substr($inFront, 0, $indentationStart)
                    .$this->writeLineComment($lineComment, $shift, $lineBreak)
                    .substr($inFront, $indentationStart);
                $lineComment = null;
            }
            $written = $inFront.$properties.$headerComment;
            $line = array_last(explode("\n", $line.$written));
            $isLineEnded = $hasMarkerLineComments || $propertiesComment !== null;
            if ($markerComment !== null && $hasMarkerLineComments) {
                $written .= $this->writeTrailingComment($markerComment, \strlen($line), $lineBreak);
            }
            if ($propertiesComment !== null) {
                $written .= $this->writeTrailingComment($propertiesComment, \strlen($line), $lineBreak);
            }

            $chunks[] = $written;
        }

        // The comment lines continue the line of the properties, or start below the marker or the properties
        $isCommentWritten = $lineComment !== null;
        if ($lineComment !== null) {
            $written = match (true) {
                $isLineEnded => $lineBreak->value,
                $properties === '' => '',
                !str_contains($whitespace, "\n") => $whitespace === '' ? ' ' : $whitespace,
                default => rtrim($whitespace, ' '),
            }.$this->writeLineComment($lineComment, $shift, $lineBreak);

            $chunks[] = $written;
            $line = '';
        }

        // A copy of the root node writes the part of the whitespace in front of it that its source holds
        $isBelowProperties = str_contains($whitespace, "\n");
        $separator = match (true) {
            $isCommentWritten => $format->whitespaceBeforeRootNode,
            $isLineEnded => $lineBreak->value.($isChildCopied ? '' : $format->whitespaceBeforeRootNode),
            $isBelowProperties => rtrim($whitespace, ' ').($isChildCopied ? '' : $format->whitespaceBeforeRootNode),
            $properties !== '' => $isBlockCollection ? $lineBreak->value : ($whitespace === '' ? ' ' : $whitespace),
            $isChildCopied => '',
            $isMarkerLineOpen && !str_contains($format->whitespaceAfterHeader, "\n") => str_ends_with($header, ' ')
                ? ''
                : ' ',
            default => $format->whitespaceAfterHeader,
        };

        // A block collection starts a line of its own and takes the indentation on record as the column of its
        // entries
        $rootIndent = 0;
        if ($isBlockCollection) {
            $whitespaceInFront = $properties === ''
                ? $format->whitespaceAfterHeader
                : $format->whitespaceBeforeRootNode;
            $rootIndent = \strlen($whitespaceInFront) - \strlen(rtrim($whitespaceInFront, ' '));
            $separator = rtrim($separator, ' ');
        }

        // An empty root node writes nothing, so it gets no separator either. The separator joins the last chunk in
        // front of the root node.
        $childDumper = $this->nodeDumpers->getDumper($child::class);
        $rootColumn = $isBlockCollection ? 0 : \strlen(array_last(explode("\n", $line.$separator)));
        $lastChunk = array_last($chunks);
        foreach ($childDumper->dump($child, $forceRecreate, $lineBreak, $rootIndent, $rootColumn) as $chunk) {
            if ($chunk !== '') {
                if ($chunks === []) {
                    $chunk = $separator.$chunk;
                } else {
                    $chunks[array_key_last($chunks)] .= $separator;
                }
                $line = array_last(explode("\n", $line.$separator.$chunk));
                $lastChunk = $chunk;
                $separator = '';
            }

            yield from $chunks;
            $chunks = [];

            yield $chunk;
        }

        yield from $chunks;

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
