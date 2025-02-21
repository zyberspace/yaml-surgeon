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
     * @param int $maxFileSize The maximum file size in bytes to load the file completely into memory for faster
     *                         access. If the file is bigger than this, the parser will read directly from the file
     *                         instead. Make sure to lock the file to prevent changes while reading.
     *                         Set to -1 to always load the file into memory.
     *                         Set to 0 to never load the complete file into memory.
     *                         Default is 20 MB.
     */
    public function __construct(
        ?string $yamlString = null,
        ?string $filepath = null,
        mixed $stream = null,
        int $maxFileSize = 20 * 1024 * 1024, // 20 MB
    ) {
        $options = [
            $yamlString,
            $filepath,
            $stream,
        ];

        if (array_all($options, fn ($option) => $option === null)) {
            throw new \InvalidArgumentException('Either yaml, filepath or stream must be provided');
        }

        // Providing more than one option is not allowed
        if (count(array_filter($options, fn ($option) => $option !== null)) > 1) {
            throw new \InvalidArgumentException('Only one of yaml, filepath or stream must be provided');
        }

        // If a stream is provided, check if it is a valid resource
        if ($stream !== null && !is_resource($stream)) {
            throw new \InvalidArgumentException('Stream must be a valid resource');
        }

        // If a stream is provided, use as is
        if ($stream !== null) {
            $this->stream = $stream;

            return;
        }

        // If a filepath is provided and file is bigger than the provided max file size, read directly from the file
        if ($filepath !== null) {
            if ($maxFileSize !== -1 && filesize($filepath) > $maxFileSize) {
                $this->stream = fopen($filepath, 'r');

                return;
            }

            // Else if the is smaller than the provided max file size, read the file into memory instead, for faster
            // access
            $yamlString = file_get_contents($filepath);
        }

        // If a yaml string is provided, turn it into a stream and then read from it.
        // php://temp will first create an in-memory stream and then automatically switch to a temporary file when a
        // certain data limit is reached.
        // See https://www.php.net/manual/en/wrappers.php.php#wrappers.php.memory
        $this->stream = fopen('php://temp', 'r+');
        fwrite($this->stream, $yamlString);
        rewind($this->stream);
    }

    public function get(int $start = 0, ?int $length = null): string
    {
        return stream_get_contents($this->stream, $length, $start);
    }
}
