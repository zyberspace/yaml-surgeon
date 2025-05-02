<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Exception\ReadException;
use YamlSurgeon\Exception\SeekException;

class YamlReference
{
    public ?string $firstLine {
        get {
            foreach ($this->lines(1) as $line) {
                return $line;
            }

            return null;
        }
    }

    public function __construct(
        private readonly YamlDataHolder $yaml,
        public readonly int $start = 0,
        public readonly ?int $length = null,
    ) {
    }

    /**
     * @throws ReadException|SeekException See {@see YamlDataHolder::seekAndRead()} for details.
     */
    public function __toString(): string
    {
        // If length is set, read the specified length
        if ($this->length !== null) {
            return $this->yaml->seekAndRead($this->start, $this->length);
        }

        // Else read lines until the end of the stream
        $this->yaml->seek($this->start);
        $content = '';
        while (($line = $this->yaml->readLine()) !== false) {
            $content .= $line;
        }

        return $content;
    }

    public function newFromSelf(int $start = 0, ?int $length = null): self
    {
        return new self(
            $this->yaml,
            $start,
            $length,
        );
    }

    public function read(?int $limit = null): string
    {
        $limit ??= $this->length;
        $limit = min($limit, $this->length);

        // If length is set, read the specified length
        if ($limit !== null) {
            return $this->yaml->seekAndRead($this->start, $limit);
        }

        // Else read lines until the end of the stream
        $this->yaml->seek($this->start);
        $content = '';
        while (($line = $this->yaml->readLine()) !== false) {
            $content .= $line;
        }

        return $content;
    }

    /**
     * @return iterable<string>
     */
    public function lines(?int $maxLines = null): iterable
    {
        $this->yaml->seek($this->start);

        $bytesRead = 0;
        $linesReturned = 0;
        while (
            ($maxLines === null || $linesReturned < $maxLines)
            && ($line = $this->yaml->readLine()) !== false
        ) {
            $lineLength = \strlen($line);
            $bytesRead += $lineLength;

            if ($this->length !== null && $bytesRead > $this->length) {
                yield substr($line, 0, $this->length - $bytesRead);

                break;
            }

            yield $line;

            $linesReturned++;
        }
    }
}
