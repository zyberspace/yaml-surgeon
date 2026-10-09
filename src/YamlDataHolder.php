<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Exception\ReadException;
use YamlSurgeon\Exception\SeekException;

/**
 * We store a reference to the original YAML on each node. To save memory, the actual YAML is stored in this central
 * YAML data holder, and only the start position and length in the original YAML is stored on each node.
 *
 * This allows us to only have one copy of the YAML in memory, and still be able to get the original YAML for each
 * node.
 *
 * @see YamlReference
 */
readonly class YamlDataHolder
{
    public const int DEFAULT_MEMORY_THRESHOLD = 20 * 1024 * 1024;

    public const int DEFAULT_LOCK_WAIT_TIMEOUT = 30_000;

    /**
     * PHP's flock() either waits for a lock forever or fails right away, so a limited wait has to poll. This is the
     * interval between two attempts, in microseconds. A process holding the lock usually lets go within a few
     * milliseconds, so a longer interval would waste most of the wait.
     */
    private const int LOCK_RETRY_INTERVAL = 1_000;

    /**
     * @var resource
     */
    private mixed $stream;

    private bool $holdsFileLock;

    /**
     * Initialize the YAML data holder. Either YAML, filepath or stream must be provided. Providing more than one
     * option is not allowed.
     *
     * @param int $memoryThreshold Max size of the raw YAML, including whitespace, until which its contents will be
     *                             held in memory.
     *
     *                             When providing a file path, and the file is smaller than or equal to the threshold,
     *                             its contents will be read into memory for faster access. If the file is larger than
     *                             the threshold, it will be read directly from the filesystem instead. If read
     *                             directly from the filesystem, the file is locked with flock() for the duration of
     *                             the PHP process (or until all objects referencing this this object are destroyed).
     *                             Shared lock, so multiple processes are allowed to read at the same time. Dumping
     *                             will aquire an exclusive lock (aka write lock), forcing all readers to wait for the
     *                             file to update first.
     *
     *                             When providing a YAML string, and it is larger than the threshold, its contents
     *                             will be written into a temporary file, freeing up memory.
     *
     *                             Set to -1 to always load the YAML into memory.
     *                             Set to 0 to always read from the filesystem.
     *                             Default is 20 MB.
     * @param int $lockWaitTimeout Milliseconds to wait for the lock on the file passed via $filepath. See
     *                             $memoryThreshold. Set to 0 to fail right away when another process holds an
     *                             exclusive lock (aka write lock).
     *                             Default is 30_000, so 30 seconds.
     */
    public function __construct(
        ?string $yamlString = null,
        ?string $filepath = null,
        mixed $stream = null,
        int $memoryThreshold = self::DEFAULT_MEMORY_THRESHOLD,
        int $lockWaitTimeout = self::DEFAULT_LOCK_WAIT_TIMEOUT,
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

        // If a stream is provided, use as is. Locking is up to whoever opened it.
        if ($stream !== null) {
            $this->stream = $stream;
            $this->holdsFileLock = false;

            return;
        }

        // If a filepath is provided and the file is bigger than the provided memory threshold, read directly from the
        // file
        if ($filepath !== null) {
            $fileSize = @filesize($filepath);
            if ($fileSize === false || !is_file($filepath)) {
                throw new \RuntimeException(\sprintf('File "%s" does not exist.', $filepath));
            }
            if ($memoryThreshold !== -1 && $fileSize > $memoryThreshold) {
                $stream = @fopen($filepath, 'r');
                if ($stream === false) {
                    throw new \RuntimeException(\sprintf('Can not open file %s for reading.', $filepath));
                }

                if (!$this->acquireFileLock($stream, $lockWaitTimeout)) {
                    throw new \RuntimeException(\sprintf('Can not lock file %s for reading.', $filepath));
                }

                $this->stream = $stream;
                $this->holdsFileLock = true;

                return;
            }

            // Else if the file is smaller than the provided memory threshold, read the file into memory instead for
            // faster access
            $yamlString = @file_get_contents($filepath);
            if ($yamlString === false) {
                throw new \RuntimeException(\sprintf('Can not read file %s.', $filepath));
            }
        }

        // At this point YAML string should not be null anymore. Either because it was directly provided as argument
        // or because it was read from a file. Check to catch possible errors, introduced by future code changes.
        \assert($yamlString !== null);

        // If a YAML string is provided, turn it into a stream and then read from it.
        // php://temp will first create an in-memory stream and then automatically switch to a temporary file when
        // the provided memory threshold is reached.
        // See https://www.php.net/manual/en/wrappers.php.php#wrappers.php.memory
        $stream = @fopen(match ($memoryThreshold) {
            // Deactivated memory threshold requires php://memory instead.
            -1 => 'php://memory',
            default => \sprintf('php://temp/maxmemory:%s', $memoryThreshold),
        }, 'r+');
        if ($stream === false) {
            throw new \RuntimeException(
                'Opening temporary stream failed. Please make sure PHP has write access to its configured temp dir.',
            );
        }
        $this->stream = $stream;
        $this->holdsFileLock = false;
        fwrite($this->stream, $yamlString);
        rewind($this->stream);
    }

    /**
     * Releases the shared lock on the source file, if this data holder acquired one. Reading keeps working
     * afterwards, it is just no longer protected against another process writing to the file and is highly unadvised
     * against. Use with caution.
     *
     * Only needed to release the lock early. PHP closes the stream, and with it the lock, as soon as this data holder
     * is destroyed. Alternatively, when the current PHP process is done.
     *
     * @return bool `true` if this data holder holds no lock on a file, else whether {@see flock()} released it.
     *
     * @see https://www.php.net/manual/en/function.flock.php
     */
    public function releaseFileLock(): bool
    {
        if (!$this->holdsFileLock) {
            return true;
        }

        return @flock($this->stream, LOCK_UN);
    }

    /**
     * @throws SeekException When {@see fseek} on the internal stream fails.
     *
     * @see https://www.php.net/manual/en/function.fseek.php
     */
    public function seek(int $offset, bool $relative = false): void
    {
        if (fseek($this->stream, $offset, !$relative ? SEEK_SET : SEEK_CUR) !== 0) {
            throw new SeekException(\sprintf('Error while seeking yaml stream to offset %d.', $offset));
        }
    }

    /**
     * @throws ReadException When {@see fread} on the internal stream fails.
     *
     * @see https://www.php.net/manual/en/function.fread.php
     */
    public function read(int $length): string
    {
        if ($length < 0) {
            throw new \InvalidArgumentException(\sprintf(
                'Can\'t read less than 0 bytes. Given length was %s.',
                $length,
            ));
        }

        // Support reading zero bytes for NULL values. fread() throws when passed 0 as length.
        if ($length === 0) {
            return '';
        }

        $content = fread($this->stream, $length);
        if ($content === false) {
            throw new ReadException(\sprintf('Error while reading %d bytes from yaml stream.', $length));
        }

        return $content;
    }

    /**
     * @throws SeekException When {@see fseek} on the internal stream fails.
     * @throws ReadException When {@see fread} on the internal stream fails.
     *
     * @see https://www.php.net/manual/en/function.fseek.php
     * @see https://www.php.net/manual/en/function.fread.php
     */
    public function seekAndRead(int $offset, int $length): string
    {
        $this->seek($offset);

        return $this->read($length);
    }

    /**
     * Reads the stream at the current position until the next line break, including the line break character(s).
     *
     * Call {@see seek()} first and make sure the stream is at the start of the current line if you want to read the
     * full line. You can then loop over the lines of the stream using this method without calling {@see seek()} in
     * between.
     *
     *     $dataHolder->seek($this->lineStart);
     *     while (($line = $dataHolder->readLine()) !== false) {
     *         // ...
     *     }
     *
     * @param null|int $maxLength Stops the read after that many bytes, even in the middle of a line. `null` reads the
     *                            whole line, however long it is.
     *
     * @return false|string The full content until the next line break, including the line break character(s).
     *                      `false` if the stream has no more lines to read, or if `$maxLength` is 0.
     *
     * @see https://www.php.net/manual/en/function.fgets.php
     */
    public function readLine(?int $maxLength = null): false|string
    {
        if ($maxLength === null) {
            return fgets($this->stream);
        }

        if ($maxLength < 0) {
            throw new \InvalidArgumentException(\sprintf(
                'Can\'t read less than 0 bytes. Given max length was %s.',
                $maxLength,
            ));
        }

        // fgets() reads one byte less than its length argument
        return fgets($this->stream, $maxLength + 1);
    }

    /**
     * @param resource $stream
     */
    private function acquireFileLock(mixed $stream, int $lockWaitTimeout): bool
    {
        $nanoSecondsPerMillisecond = 1_000_000;
        $waitUntil = hrtime(true) + $lockWaitTimeout * $nanoSecondsPerMillisecond;
        while (!@flock($stream, LOCK_SH | LOCK_NB)) {
            if (hrtime(true) >= $waitUntil) {
                return false;
            }

            usleep(self::LOCK_RETRY_INTERVAL);
        }

        return true;
    }
}
