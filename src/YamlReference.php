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
        private readonly int $start = 0,
        private readonly ?int $length = null,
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

    public static function fromSelf(self $original, int $newStart = 0, ?int $newLength = null): self
    {
        return new self(
            $original->yaml,
            $newStart,
            $newLength,
        );
    }

    /**
     * @return iterable<string>
     */
    public function lines(int $limit = -1): iterable
    {
        $this->yaml->seek($this->start);

        $linesReturned = 0;
        while (
            ($line = $this->yaml->readLine()) !== false
            && ($limit < 0 || $linesReturned < $limit)
        ) {
            yield $line;

            $linesReturned++;
        }
    }
}
