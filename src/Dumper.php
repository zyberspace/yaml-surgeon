<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\CopyFromSourceTrait;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\WriteCommentsTrait;
use YamlSurgeon\NodeDumper\WriteNodePropertiesTrait;
use YamlSurgeon\NodeDumper\YamlDocumentDumper;

readonly class Dumper
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;
    use WriteNodePropertiesTrait;

    private NodeDumperCollection $nodeDumpers;

    public function __construct(
        ?NodeDumperCollection $nodeDumpers = null,
    ) {
        $this->nodeDumpers = $nodeDumpers ?? new NodeDumperCollection()->addDefaultDumpers();
    }

    /**
     * @param YamlNode<mixed> $node          Usually a {@see YamlDocumentCollection} or a {@see YamlDocument}, but any
     *                                       node can be dumped.
     * @param bool            $forceRecreate Regenerates every node from its data and formats, even the unchanged
     *                                       ones that are otherwise copied from their source. Mainly used for testing.
     */
    public function asString(YamlNode $node, bool $forceRecreate = false): string
    {
        $yaml = '';
        foreach ($this->dumpNode($node, $forceRecreate) as $chunk) {
            $yaml .= $chunk;
        }

        return $yaml;
    }

    /**
     * Writes the YAML to the file. A failed write leaves the file as it was.
     *
     * The file is replaced with an atomic write. The YAML goes into a temporary file next to it, and {@see rename()}
     * then moves that file over the target in one step. So no reader ever sees a half-written file, and nodes that
     * read the old file past the memory threshold keep reading its bytes. Neither needs a lock.
     *
     * @param YamlNode<mixed> $node          Usually a {@see YamlDocumentCollection} or a {@see YamlDocument}, but any
     *                                       node can be dumped.
     * @param bool            $forceRecreate Regenerates every node from its data and formats, even the unchanged
     *                                       ones that are otherwise copied from their source. Mainly used for testing.
     *
     * @throws DumperException When the file can not be written.
     */
    public function writeFile(YamlNode $node, string $filename, bool $forceRecreate = false): void
    {
        // Replace the file a symbolic link points to and keep the link. A missing file has no real path.
        $filename = realpath($filename) ?: $filename;

        // rename() only replaces a file in one step within the same file system
        $temporaryFilename = \sprintf('%s.%s.tmp', $filename, bin2hex(random_bytes(4)));

        $stream = @fopen($temporaryFilename, 'x');
        if ($stream === false) {
            throw new DumperException(\sprintf('Can not create temporary file "%s".', $temporaryFilename));
        }

        try {
            // Copy the permissions before the YAML is written, so a file only its owner may read is never readable by
            // others
            $permissions = @fileperms($filename);
            if ($permissions !== false && !@chmod($temporaryFilename, $permissions & 0o7777)) {
                throw new DumperException(\sprintf(
                    'Can not copy the permissions of "%s" to temporary file "%s".',
                    $filename,
                    $temporaryFilename,
                ));
            }

            foreach ($this->dumpNode($node, $forceRecreate) as $chunk) {
                if (@fwrite($stream, $chunk) !== \strlen($chunk)) {
                    throw new DumperException(\sprintf('Can not write to temporary file "%s".', $temporaryFilename));
                }
            }
            fclose($stream);

            if (!@rename($temporaryFilename, $filename)) {
                throw new DumperException(\sprintf(
                    'Can not move temporary file "%s" to "%s".',
                    $temporaryFilename,
                    $filename,
                ));
            }
        } catch (\Throwable $exception) {
            @unlink($temporaryFilename);

            throw $exception;
        }
    }

    /**
     * Yields the YAML of the node. A node that is no document and no entry is dumped as the root node of a document.
     * The dumper of its entry or its document writes its comments, its anchor and its tag otherwise, so they are
     * written here, the way {@see YamlDocumentDumper} writes them.
     *
     * @param YamlNode<mixed> $node
     *
     * @return iterable<string>
     */
    private function dumpNode(YamlNode $node, bool $forceRecreate): iterable
    {
        $lineBreak = $this->getLineBreak($node);
        $dumper = $this->nodeDumpers->getDumper($node::class);

        if (
            $node instanceof YamlDocumentCollection
            || $node instanceof YamlDocument
            || $node instanceof YamlMappingKeyValuePair
            || $node instanceof YamlMappingMergeKey
            || $node instanceof YamlSequenceItem
            || $node instanceof YamlFlowMappingKeyValuePair
            || $node instanceof YamlFlowMappingMergeKey
            || $node instanceof YamlFlowSequenceItem
        ) {
            yield from $dumper->dump($node, $forceRecreate, $lineBreak);

            return;
        }

        $shift = $node->yaml === null || $node->originalParent === null
            ? 0
            : -$this->readSourceIndent($node->originalParent);

        $isCopied = !$forceRecreate && !$node->wasChanged && $node->yaml !== null;
        $lineComment = $node->lineComment;
        if ($lineComment !== null && $isCopied && $this->isLineCommentInSource($node)) {
            $lineComment = null;
        }

        // A root node takes an anchor only behind "---" on the marker's line, so its comment lines follow the anchor. A
        // root block collection starts on the line below its properties, so its trailing comment stands behind "---" or
        // behind the properties.
        $isBlockCollection = ($node instanceof YamlMapping || $node instanceof YamlSequence) && $node->data !== [];
        [$properties, $whitespace] = $this->writeNodeProperties($node, $shift);
        $markerComment = $isBlockCollection ? $node->trailingComment : null;

        $lastChunk = '';
        if ($markerComment !== null && $properties === '') {
            $lastChunk = '---'.$this->writeTrailingComment($markerComment, 3, $lineBreak).$lineBreak->value;
            $markerComment = null;
        } elseif ($node->anchor !== null || $markerComment !== null) {
            $lastChunk = '--- ';
        }

        if ($lastChunk !== '') {
            yield $lastChunk;
        }

        if ($lineComment !== null && $node->anchor === null) {
            $lastChunk = $this->writeLineComment($lineComment, $shift, $lineBreak);
            $lineComment = null;

            yield $lastChunk;
        }

        $line = array_last(explode("\n", $lastChunk));

        $column = \strlen($line);
        if ($properties !== '') {
            // A block collection and a copied node from the line below stay on the next line. Any other node moves
            // onto the line of its properties, unless comment lines follow them.
            $startsLine = $isBlockCollection || ($isCopied && str_contains($whitespace, "\n"));

            $comment = $markerComment === null
                ? ''
                : $this->writeTrailingComment(
                    $markerComment,
                    \strlen(array_last(explode("\n", $line.$properties))),
                    $lineBreak,
                );

            $lastChunk = $properties.$comment.match (true) {
                $comment !== '' => $lineBreak->value,
                $lineComment !== null => str_contains($whitespace, "\n") ? rtrim($whitespace, ' ') : $whitespace,
                $startsLine => str_contains($whitespace, "\n") ? $whitespace : $lineBreak->value,
                default => str_contains($whitespace, "\n") ? ' ' : $whitespace,
            };

            yield $lastChunk;

            $line = array_last(explode("\n", $line.$lastChunk));
            $column = $startsLine ? 0 : \strlen($line);
        }

        if ($lineComment !== null) {
            $lastChunk = $this->writeLineComment($lineComment, $shift, $lineBreak);

            yield $lastChunk;

            $line = '';
            $column = 0;
        }

        foreach ($dumper->dump($node, $forceRecreate, $lineBreak, 0, $column) as $chunk) {
            yield $chunk;

            if ($chunk !== '') {
                $lastChunk = $chunk;
                $line = array_last(explode("\n", $line.$chunk));
            }
        }

        // A block scalar writes the comment behind its header itself
        if (
            $node->trailingComment !== null
            && !$isBlockCollection
            && !(
                $node instanceof YamlString
                && ($node->format->type === StringType::LITERAL || $node->format->type === StringType::FOLDED)
            )
            && !($isCopied && $this->isTrailingCommentInSource($node))
        ) {
            $lastChunk = $this->writeTrailingComment($node->trailingComment, \strlen($line), $lineBreak);

            yield $lastChunk;
        }

        if ($lastChunk !== '' && !str_ends_with($lastChunk, "\n")) {
            yield $lineBreak->value;
        }
    }

    /**
     * Returns the line break of the document collection at the top of the tree, or a line feed without one.
     *
     * @param YamlNode<mixed> $node
     */
    private function getLineBreak(YamlNode $node): LineBreak
    {
        $root = $node;
        while ($root->parent !== null) {
            $root = $root->parent;
        }

        return $root instanceof YamlDocumentCollection ? $root->format->lineBreak : LineBreak::LF;
    }
}
