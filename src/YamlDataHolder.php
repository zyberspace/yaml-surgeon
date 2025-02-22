<?php

declare(strict_types=1);

namespace YamlSurgeon;

/**
 * We store a reference to the original yaml on each node. To save memory, the actual yaml is stored in this central
 * yaml data holder, and only the start position and length in the original yaml is stored on each node.
 *
 * This allows us to only have one copy of the yaml in memory, and still be able to get the original yaml for each
 * node.
 */
readonly class YamlDataHolder
{
    /**
     * @var resource
     */
    private mixed $stream;

    /**
     * Initialize the yaml data holder. Either yaml, filepath or stream must be provided. Providing more than one
     * option is not allowed.
     *
     * @param int $memoryThreshold Max size of the raw yaml, including whitespace, until which its contents will be
     *                             held in memory.
     *
     *                             When providing a file path, and the file is smaller than or equal to the threshold,
     *                             its contents will be read into memory for faster access. If the file is larger than
     *                             the threshold, it will be read directly from the disk instead. Make sure to lock the
     *                             file in this case to prevent any external changes to it while reading.
     *
     *                             When providing a yaml string, and it is larger than the threshold, its contents
     *                             will be written into a temporary file, freeing up memory.
     *
     *                             Set to -1 to always load the yaml into memory.
     *                             Set to 0 to always read from the disk.
     *                             Default is 20 MB.
     */
    public function __construct(
        ?string $yamlString = null,
        ?string $filepath = null,
        mixed $stream = null,
        int $memoryThreshold = 20 * 1024 * 1024, // 20 MB
    ) {
        $options = [
            $yamlString,
            $filepath,
            $stream,
        ];

        if (array_all($options, static fn ($option) => $option === null)) {
            throw new \InvalidArgumentException('Either yaml, filepath or stream must be provided');
        }

        // Providing more than one option is not allowed
        if (\count(array_filter($options, static fn ($option) => $option !== null)) > 1) {
            throw new \InvalidArgumentException('Only one of yaml, filepath or stream must be provided');
        }

        // If a stream is provided, check if it is a valid resource
        if ($stream !== null && !\is_resource($stream)) {
            throw new \InvalidArgumentException('Stream must be a valid resource');
        }

        // If a stream is provided, use as is
        if ($stream !== null) {
            $this->stream = $stream;

            return;
        }

        // If a filepath is provided and the file is bigger than the provided memory threshold, read directly from the
        // file
        if ($filepath !== null) {
            if ($memoryThreshold !== -1 && filesize($filepath) > $memoryThreshold) {
                $stream = fopen($filepath, 'r');
                if ($stream === false) {
                    throw new \RuntimeException(\sprintf('Can not open file %s for reading.', $filepath));
                }

                $this->stream = $stream;

                return;
            }

            // Else if the file is smaller than the provided memory threshold, read the file into memory instead for
            // faster access
            $yamlString = file_get_contents($filepath);
            if ($yamlString === false) {
                throw new \RuntimeException(\sprintf('Can not read file %s.', $filepath));
            }
        }

        // At this point yaml string should not be null anymore. Either because it was directly provided as argument
        // or because it was read from a file. Check to catch possible errors, introduced by future code changes.
        \assert($yamlString !== null);

        // If a yaml string is provided, turn it into a stream and then read from it.
        // php://temp will first create an in-memory stream and then automatically switch to a temporary file when
        // the provided memory threshold is reached.
        // See https://www.php.net/manual/en/wrappers.php.php#wrappers.php.memory
        $stream = fopen(\sprintf('php://temp/maxmemory:%s', $memoryThreshold), 'r+');
        if ($stream === false) {
            throw new \RuntimeException(
                'Opening temporary stream failed. Please make sure PHP has write access to its configured temp dir.',
            );
        }
        $this->stream = $stream;
        fwrite($this->stream, $yamlString);
        rewind($this->stream);
    }

    public function get(int $start = 0, ?int $length = null): string
    {
        $contents = stream_get_contents($this->stream, $length, $start);
        if ($contents === false) {
            throw new \RuntimeException('Error while reading from yaml stream.');
        }

        return $contents;
    }
}
