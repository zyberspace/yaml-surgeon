<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LineCommentPlacement;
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
    use WriteGapTrait;
    use WriteNodePropertiesTrait;

    public function __construct(
        private readonly DirectiveDumperInterface $directiveDumper = new DirectiveDumper(),
    ) {
    }

    public function willDump(): string
    {
        return YamlDocument::class;
    }

    /**
     * @param YamlDocument $node
     */
    public function dump(
        YamlNode $node,
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (
            !$options->forceRecreate
            && !$node->wasChanged
            && $node->yaml !== null
            && ($options->withDirectives || $node->directives === [])
        ) {
            yield from $node->yaml->lines();

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlDocumentDumper requires the node dumper collection to be set.');
        }

        $child = $node->data;
        $format = $node->format;
        $isChildCopied = !$options->forceRecreate && !$child->wasChanged && $child->yaml !== null;
        $isBlockCollection = ($child instanceof YamlMapping || $child instanceof YamlSequence) && $child->data !== [];

        $hasProperties = $child->anchor !== null || $child->tag !== null;
        $properties = $this->writeNodeProperties($child, $this->writeGap(
            lineBreaks: $format->lineBreaksBetweenProperties,
            spaces: $format->spacesBetweenProperties,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: 0,
            newLineSpaces: 0,
        ));
        $isCommentInFrontOfProperties = $hasProperties
            && $format->rootNodeCommentPlacement === LineCommentPlacement::IN_FRONT_OF_PROPERTIES;

        // Comment lines in a gap put what follows them on a new line, and so does a document without a "---" line.
        // A comment line holds its own indentation, so the gap in front of it ends in its line break.
        $isRootBelowComment = $child->lineComment !== null && !$isBlockCollection && !$isCommentInFrontOfProperties;
        $lineBreaksInFront = $format->lineBreaksBeforeRootNode;
        $spacesInFront = $format->spacesBeforeRootNode;
        $needsNewLine = $isRootBelowComment || $isBlockCollection;
        if ($hasProperties) {
            $lineBreaksInFront = $format->lineBreaksBeforeProperties;
            $spacesInFront = $format->spacesBeforeProperties;
            $needsNewLine = $isCommentInFrontOfProperties;
        }
        if (
            $lineBreaksInFront === 0
            && (!$node->hasStartMarker || $node->startMarkerTrailingComment !== null || $needsNewLine)
        ) {
            // Spaces on record for the same line say nothing about a new line
            $lineBreaksInFront = 1;
            $spacesInFront = null;
        }
        // The "---" line ends in the first line break of the gap
        $gapInFront = $this->writeGap(
            lineBreaks: $lineBreaksInFront,
            spaces: $spacesInFront,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: 0,
            newLineSpaces: 0,
        );
        $whitespaceBehindMarker = $lineBreaksInFront === 0 ? $gapInFront : '';
        $whitespaceBehindHeader = $lineBreaksInFront === 0 ? '' : substr($gapInFront, 1);
        // Without properties, the gap in front of the root node is the one above
        $lineBreaksBeforeRootNode = $format->lineBreaksBeforeRootNode;
        $spacesBeforeRootNode = $hasProperties ? $format->spacesBeforeRootNode : $spacesInFront;
        if ($isBlockCollection && $lineBreaksBeforeRootNode === 0) {
            $lineBreaksBeforeRootNode = 1;
            $spacesBeforeRootNode = null;
        }
        $whitespace = match (true) {
            !$hasProperties => '',
            $lineBreaksBeforeRootNode > 0 => "\n",
            $isRootBelowComment => ' ',
            default => $spacesBeforeRootNode === null ? ' ' : str_repeat(' ', max(1, $spacesBeforeRootNode)),
        };
        $rootIndentation = $spacesBeforeRootNode === null ? '' : str_repeat(' ', max(0, $spacesBeforeRootNode));
        $whitespaceInFrontOfRootNode = match (true) {
            $isRootBelowComment => $rootIndentation,
            $hasProperties && $lineBreaksBeforeRootNode > 0 => str_repeat("\n", $lineBreaksBeforeRootNode - 1)
                .$rootIndentation,
            default => '',
        };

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

        // A block collection starts on the line below its properties, so its comment stands behind its properties, or
        // behind the marker without them
        $markerComment = $isBlockCollection && $properties === '' ? $child->trailingComment : null;
        $propertiesComment = $isBlockCollection && $properties !== '' ? $child->trailingComment : null;

        // Without a "---" line, a document holds no directives and nothing above that line
        $prefix = '';
        foreach ($options->withDirectives ? $node->directives : [] as $directive) {
            $prefix .= $this->directiveDumper->dump($directive);
        }

        $prefix .= str_repeat("\n", $format->blankLinesBeforeStartMarker);
        if ($node->startMarkerLineComment !== null) {
            $prefix .= $this->writeLineComment($node->startMarkerLineComment, 0);
        }

        // A root node takes an anchor only behind "---" on the marker's line, and the comment behind the marker moves
        // behind the anchor. A block collection without properties takes the comment behind "---".
        $isMarkerLineOpen = $node->startMarkerTrailingComment === null && $whitespaceBehindMarker !== '';
        $isMarkerAdded = !$isMarkerLineOpen && ($child->anchor !== null || $markerComment !== null);
        $headerComment = $isMarkerAdded ? $node->startMarkerTrailingComment : null;
        $header = match (true) {
            $isMarkerLineOpen => $prefix.'---'.$whitespaceBehindMarker,
            $isMarkerAdded => $prefix.'--- ',
            $node->hasStartMarker && $node->startMarkerTrailingComment !== null => $prefix.'---'
                .$this->writeTrailingComment($node->startMarkerTrailingComment, 3)."\n",
            $node->hasStartMarker => $prefix.'---'."\n",
            default => '',
        };

        // Properties on a line below the marker stay there
        $isPropertiesBelowMarker = !$isMarkerAdded;
        $isLineEnded = false;
        if ($markerComment !== null) {
            $header = rtrim($header, ' ');
            foreach ([$headerComment, $markerComment] as $comment) {
                if ($comment !== null) {
                    $header .= $this->writeTrailingComment(
                        $comment,
                        \strlen(array_last(explode("\n", $header))),
                    );
                }
            }
            $isLineEnded = true;
        }

        $chunks = [$header];
        $line = array_last(explode("\n", $header));

        if ($properties !== '') {
            $inFront = match (true) {
                $isPropertiesBelowMarker => $whitespaceBehindHeader,
                default => str_ends_with($header, ' ') ? '' : ' ',
            };
            if ($isCommentInFrontOfProperties && $isPropertiesBelowMarker && $lineComment !== null) {
                $lastLineBreak = strrpos($inFront, "\n");
                $indentationStart = $lastLineBreak === false ? 0 : $lastLineBreak + 1;
                $inFront = substr($inFront, 0, $indentationStart)
                    .$this->writeLineComment($lineComment, \strlen($inFront) - $indentationStart)
                    .substr($inFront, $indentationStart);
                $lineComment = null;
            }
            $written = $inFront.$properties;
            if ($headerComment !== null) {
                $written .= $this->writeTrailingComment(
                    $headerComment,
                    \strlen(array_last(explode("\n", $line.$written))),
                );
            }
            $line = array_last(explode("\n", $line.$written));
            $isLineEnded = $headerComment !== null || $propertiesComment !== null;
            if ($propertiesComment !== null) {
                $written .= $this->writeTrailingComment($propertiesComment, \strlen($line));
            }

            $chunks[] = $written;
        }

        // A block collection starts on a new line and takes the indentation on record as the column of its
        // entries. Any other root node writes its comment lines in front of the whitespace before it.
        $whitespaceInFront = $whitespaceInFrontOfRootNode;
        if ($properties === '' && $isBlockCollection) {
            $whitespaceInFront = $whitespaceBehindHeader;
        }
        $rootIndent = \strlen($whitespaceInFront) - \strlen(rtrim($whitespaceInFront, ' '));

        // The comment lines continue the line of the properties, or start below the marker or the properties
        $isCommentWritten = $lineComment !== null;
        if ($lineComment !== null) {
            $written = match (true) {
                $isLineEnded => "\n",
                default => $whitespace,
            }.$this->writeLineComment($lineComment, $rootIndent);

            $chunks[] = $written;
            $line = '';
        }

        // A copy of the root node writes the part of the whitespace in front of it that its source holds
        $isBelowProperties = str_contains($whitespace, "\n");
        $separator = match (true) {
            $isCommentWritten => $whitespaceInFrontOfRootNode,
            $isLineEnded => "\n".($isChildCopied ? '' : $whitespaceInFrontOfRootNode),
            $isBelowProperties => "\n".($isChildCopied ? '' : $whitespaceInFrontOfRootNode),
            $properties !== '' => $whitespace,
            $isChildCopied => '',
            default => $whitespaceBehindHeader,
        };

        if ($isBlockCollection) {
            $separator = rtrim($separator, ' ');
        }

        // An empty root node writes nothing, so it gets no separator either. The separator joins the last chunk in
        // front of the root node.
        $childDumper = $this->nodeDumpers->getDumper($child::class);
        $rootColumn = $isBlockCollection ? 0 : \strlen(array_last(explode("\n", $line.$separator)));
        $lastChunk = array_last($chunks);
        $childChunks = $childDumper->dump(
            $child,
            $options,
            $isBlockCollection ? $rootIndent : 0,
            $rootColumn,
        );
        foreach ($childChunks as $chunk) {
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
            $lastChunk = $this->writeTrailingComment($child->trailingComment, \strlen($line));

            yield $lastChunk;
        }

        // A regenerated scalar ends without a line break, and so does a header with content behind "--- "
        if ($lastChunk !== '' && !str_ends_with($lastChunk, "\n")) {
            yield "\n";
        }

        if ($node->format->blankLinesBehindRootNode !== 0) {
            yield str_repeat("\n", $node->format->blankLinesBehindRootNode);
        }

        if ($node->closingComment !== null) {
            yield $this->writeLineComment($node->closingComment, 0);
        }

        if ($node->hasEndMarker) {
            $footer = '...';
            if ($node->endMarkerTrailingComment !== null) {
                $footer .= $this->writeTrailingComment($node->endMarkerTrailingComment, 3);
            }
            $footer .= str_repeat("\n", 1 + $format->blankLinesBehindEndMarker);
            if ($node->endMarkerClosingComment !== null) {
                $footer .= $this->writeLineComment($node->endMarkerClosingComment, 0);
            }

            yield $footer;
        }
    }
}
