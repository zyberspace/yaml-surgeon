<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\NodeParser\NodeParserCollection;

readonly class Parser
{
    private NodeParserCollection $nodeParsers;

    public function __construct(
        ?NodeParserCollection $nodeParsers = null,
    ) {
        $this->nodeParsers = $nodeParsers ?? new NodeParserCollection()->addDefaultParsers(new BlockParser());
    }

    /**
     * @param int $memoryThreshold Max size of the raw yaml, including whitespace, until which the file contents will
     *                             be held in memory.
     *
     *                             When the file is smaller than or equal to the threshold, its contents will be read
     *                             into memory for faster access. If the file is larger than the threshold, it will be
     *                             read directly from the filesystem instead. If read directly from the filesystem,
     *                             the file is locked with flock() for the duration of the PHP process (or until all
     *                             nodes reading from it are destroyed). Shared lock, so multiple processes are allowed
     *                             to read at the same time. Dumping will aquire an exclusive lock (aka write lock),
     *                             forcing all readers to wait for the file to update first.
     *
     *                             Set to -1 to always load the yaml into memory.
     *                             Set to 0 to always read from the filesystem.
     *                             Default is 20 MB.
     * @param int $lockWaitTimeout Milliseconds to wait for the lock on the file. See $memoryThreshold. Set to 0 to
     *                             fail right away when another process holds an exclusive lock (aka write lock).
     *                             Default is 30_000, so 30 seconds.
     */
    public function parseFile(
        string $filename,
        int $memoryThreshold = YamlDataHolder::DEFAULT_MEMORY_THRESHOLD,
        int $lockWaitTimeout = YamlDataHolder::DEFAULT_LOCK_WAIT_TIMEOUT,
    ): YamlDocumentCollection {
        return $this->doParse(new YamlDataHolder(
            filepath: $filename,
            memoryThreshold: $memoryThreshold,
            lockWaitTimeout: $lockWaitTimeout,
        ));
    }

    /**
     * @param int $memoryThreshold Max size of the raw yaml, including whitespace, until which its contents will be
     *                             held in memory. When the yaml string is larger than the threshold, its contents
     *                             will be written into a temporary file, freeing up memory.
     *
     *                             Set to -1 to always load the yaml into memory.
     *                             Set to 0 to always write it into a temporary file.
     *                             Default is 20 MB.
     */
    public function parseString(
        string $yaml,
        int $memoryThreshold = YamlDataHolder::DEFAULT_MEMORY_THRESHOLD,
    ): YamlDocumentCollection {
        return $this->doParse(new YamlDataHolder(
            yamlString: $yaml,
            memoryThreshold: $memoryThreshold,
        ));
    }

    protected function doParse(YamlDataHolder $yaml): YamlDocumentCollection
    {
        // Init YamlDocumentCollection as the most parent object. A YAML file can hold multiple documents, so the
        // collection is the root even when the file only contains a single one.
        $documents = $this->nodeParsers
            ->getParser(YamlDocumentCollection::class)
            ->parse(new YamlReference($yaml))
        ;

        if (!$documents instanceof YamlDocumentCollection) {
            throw new \RuntimeException('YamlDocumentCollection parser did not return a YamlDocumentCollection');
        }

        return $documents;
    }
}
