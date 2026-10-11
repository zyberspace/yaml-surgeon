<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Node\YamlDocumentCollection;

/**
 * Records how a file was written, so that the lines a dumper generates for a {@see YamlDocumentCollection} match the
 * lines it copies from the source.
 */
readonly class DocumentCollectionFormat
{
    /**
     * @param LineBreak $lineBreak The line break the file uses, read from its first line, as in `\n` or `\r\n`.
     */
    public function __construct(
        public LineBreak $lineBreak = LineBreak::LF,
    ) {
    }

    public function withLineBreak(LineBreak $lineBreak): self
    {
        return clone ($this, ['lineBreak' => $lineBreak]);
    }
}
