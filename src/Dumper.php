<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\NodeDumperCollection;

readonly class Dumper
{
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
     *                                       ones that are otherwise copied from their source. Meant for debugging.
     */
    public function asString(YamlNode $node, bool $forceRecreate = false): string
    {
        $dumper = $this->nodeDumpers->getDumper($node::class);

        $yaml = '';
        foreach ($dumper->dump($node, $forceRecreate, $this->getLineBreak($node)) as $chunk) {
            $yaml .= $chunk;
        }

        return $yaml;
    }

    /**
     * Writes the YAML to the file. A failed write leaves the file as it was.
     *
     * @param YamlNode<mixed> $node          Usually a {@see YamlDocumentCollection} or a {@see YamlDocument}, but any
     *                                       node can be dumped.
     * @param bool            $forceRecreate Regenerates every node from its data and formats, even the unchanged
     *                                       ones that are otherwise copied from their source. Meant for debugging.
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

            $dumper = $this->nodeDumpers->getDumper($node::class);
            foreach ($dumper->dump($node, $forceRecreate, $this->getLineBreak($node)) as $chunk) {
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
