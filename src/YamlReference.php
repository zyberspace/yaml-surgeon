<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\Exception\ReadException;
use YamlSurgeon\Exception\SeekException;

readonly class YamlReference
{
    public function __construct(
        private YamlDataHolder $yaml,
        private int $start = 0,
        private ?int $length = null,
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
}
