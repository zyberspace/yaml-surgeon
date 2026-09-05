<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;

/**
 * How a flow collection was spelled in the source, so that an edited {@see YamlFlowSequence} or {@see YamlFlowMapping}
 * can be dumped back in its original style: `[ 1 , 2 , ]` as `[ 1 , 2 , ]` and not as `[1, 2]`, `[   ]` as `[   ]` and
 * not as `[]`.
 *
 * The whitespace around the entries themselves is not here, it belongs to the entries. This carries what is left:
 * the brackets, the comma behind the last entry, and the padding in front of the closer.
 */
readonly class FlowCollectionFormat
{
    /**
     * @param bool   $hasBraces                   Almost always true. Only false for mappings right inside a flow
     *                                            sequence, e.g. `[a: b]`.
     * @param bool   $hasTrailingComma            Whether a comma follows the last entry, as in `[1, 2, ]`.
     * @param string $paddingBeforeClosingComment The whitespace from the last separator up to and including the line
     *                                            break in front of the closing comment. Empty when the comment
     *                                            trails the last entry's own line, and empty when there is none. The
     *                                            spaces between that line break and the number sign are the
     *                                            comment's own, so no byte has two owners.
     * @param string $paddingBeforeCloser         The whitespace between the closing comment's last line break, or the
     *                                            last separator when there is no such comment, and the closer. Holds
     *                                            the whole inside of an empty collection, which is how `[]` and
     *                                            `[   ]` differ.
     */
    public function __construct(
        public bool $hasBraces,
        public bool $hasTrailingComma,
        public string $paddingBeforeClosingComment,
        public string $paddingBeforeCloser,
    ) {
        $this->guard();
    }

    /**
     * Dropping the braces drops everything they can hold, so this is the one setter that normalizes instead of
     * refusing.
     */
    public function withHasBraces(bool $hasBraces): self
    {
        if ($hasBraces) {
            return clone ($this, ['hasBraces' => true]);
        }

        return clone ($this, [
            'hasBraces' => false,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
        ]);
    }

    /**
     * @throws \InvalidArgumentException When the collection has no braces to hold a comma. Use {@see withHasBraces()}
     *                                   first, if needed.
     */
    public function withHasTrailingComma(bool $hasTrailingComma): self
    {
        $format = clone ($this, ['hasTrailingComma' => $hasTrailingComma]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the padding is not whitespace, does not end in a line break, or the
     *                                   collection has no braces to hold it. Use {@see withHasBraces()} first, if
     *                                   needed.
     */
    public function withPaddingBeforeClosingComment(string $paddingBeforeClosingComment): self
    {
        $format = clone ($this, ['paddingBeforeClosingComment' => $paddingBeforeClosingComment]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the padding is not whitespace, or the collection has no braces to hold
     *                                   it. Use {@see withHasBraces()} first, if needed.
     */
    public function withPaddingBeforeCloser(string $paddingBeforeCloser): self
    {
        $format = clone ($this, ['paddingBeforeCloser' => $paddingBeforeCloser]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On wrong combinations. See withXXX methods above.
     */
    private function guard(): void
    {
        match ($this->hasBraces) {
            true => $this->guardBraced(),
            false => $this->guardBraceless(),
        };
    }

    /**
     * `[1, 2, ]`, `{   }` — brackets of its own, so it can carry a trailing comma and padding in front of the closer.
     */
    private function guardBraced(): void
    {
        $this->guardPaddingIsWhitespace();
        $this->guardPaddingBeforeClosingCommentEndsALine();
    }

    /**
     * `a: b` as the single pair of `[a: b]` — the brackets belong to the collection around it, so there is no comma
     * and no padding of its own to record.
     */
    private function guardBraceless(): void
    {
        if ($this->hasTrailingComma) {
            throw new \InvalidArgumentException(
                'FlowCollectionFormat $hasTrailingComma must be false when the collection has no braces.',
            );
        }

        if ($this->paddingBeforeClosingComment !== '') {
            throw new \InvalidArgumentException(
                'FlowCollectionFormat $paddingBeforeClosingComment must be empty when the collection has no braces.',
            );
        }

        if ($this->paddingBeforeCloser !== '') {
            throw new \InvalidArgumentException(
                'FlowCollectionFormat $paddingBeforeCloser must be empty when the collection has no braces.',
            );
        }
    }

    private function guardPaddingIsWhitespace(): void
    {
        if (trim($this->paddingBeforeClosingComment) !== '') {
            throw new \InvalidArgumentException(
                'FlowCollectionFormat $paddingBeforeClosingComment must be whitespace only.',
            );
        }

        if (trim($this->paddingBeforeCloser) !== '') {
            throw new \InvalidArgumentException('FlowCollectionFormat $paddingBeforeCloser must be whitespace only.');
        }
    }

    /**
     * The spaces in front of the number sign belong to the comment, so what is left in front of it always ends where
     * the comment's own line begins.
     */
    private function guardPaddingBeforeClosingCommentEndsALine(): void
    {
        if ($this->paddingBeforeClosingComment === '') {
            return;
        }

        if (
            !str_ends_with($this->paddingBeforeClosingComment, "\n")
            && !str_ends_with($this->paddingBeforeClosingComment, "\r")
        ) {
            throw new \InvalidArgumentException(
                'FlowCollectionFormat $paddingBeforeClosingComment must end in a line break when it is not empty.',
            );
        }
    }
}
