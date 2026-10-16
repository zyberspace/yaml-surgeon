<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;

/**
 * Records how a flow collection was spelled in the source, so that an edited {@see YamlFlowSequence} or
 * {@see YamlFlowMapping} dumps back in its original style. `[ 1 , 2 , ]` stays `[ 1 , 2 , ]` and does not become
 * `[1, 2]`, and `[   ]` does not become `[]`.
 *
 * The whitespace around the entries belongs to the entries. This DTO records the rest, which is the brackets, the
 * comma behind the last entry, the padding in front of the closer and the indentation of a line the dumper adds.
 */
class FlowCollectionFormat
{
    /**
     * The number of columns the first entry on a line of its own sits to the right of the key or "-" that holds the
     * collection, such as the 4 of `a: [` over `    1,` over `]`. A collection without such an entry keeps the default.
     * The dumper indents a line by it when it has to start one, such as the line behind a new comment.
     */
    public private(set) int $indentation = 2;

    /**
     * Whether the collection has brackets of its own. It is false only for a mapping written right inside a flow
     * sequence, such as `[a: b]`.
     */
    public private(set) bool $hasBraces = true;

    /**
     * Whether a comma follows the last entry, as in `[1, 2, ]`.
     */
    public private(set) bool $hasTrailingComma = false;

    /**
     * The whitespace in front of the closing comment, up to and including the line break in front of it. It starts
     * behind the last comma, or behind the last entry when no comma follows it, as the "\n" of `[1` over `# c` over
     * `]`. It is empty when the comment starts on the line of the opener or of the last comma, and when there is no
     * comment. The spaces between that line break and the '#' sign belong to the comment, so no byte has two owners.
     */
    public private(set) string $paddingBeforeClosingComment = '';

    /**
     * The whitespace in front of the closer, counted from the closing comment's last line break, or from the last comma
     * when there is no such comment. Without either, the whitespace belongs to the last entry, so `[1 ]` has none. It
     * holds the whole inside of an empty collection, which is how `[]` and `[   ]` differ.
     */
    public private(set) string $paddingBeforeCloser = '';

    /**
     * Gives a flow mapping inside a flow sequence its own braces, so `[a: b]` becomes `[{a: b}]`. A new format has
     * braces already.
     */
    public function asBraced(): self
    {
        return clone ($this, ['hasBraces' => true]);
    }

    /**
     * Takes the braces off a flow mapping inside a flow sequence, so `[{a: b}]` becomes `[a: b]`. YAML allows this
     * only for a mapping with a single pair. Only braces can hold a trailing comma or padding, so this also sets
     * {@see $hasTrailingComma} to false and both paddings to '', and `[{a: b, }]` becomes `[a: b]`.
     */
    public function asBraceless(): self
    {
        return clone ($this, [
            'hasBraces' => false,
            'hasTrailingComma' => false,
            'paddingBeforeClosingComment' => '',
            'paddingBeforeCloser' => '',
        ]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withIndentation(int $indentation): self
    {
        $format = clone ($this, ['indentation' => $indentation]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the collection has no braces to hold a comma. Call
     *                                   {@see asBraced()} first.
     */
    public function withHasTrailingComma(bool $hasTrailingComma): self
    {
        $format = clone ($this, ['hasTrailingComma' => $hasTrailingComma]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the padding is not whitespace, does not end in a line break, or the
     *                                   collection has no braces to hold it. Call {@see asBraced()} first, if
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
     *                                   it. Call {@see asBraced()} first, if needed.
     */
    public function withPaddingBeforeCloser(string $paddingBeforeCloser): self
    {
        $format = clone ($this, ['paddingBeforeCloser' => $paddingBeforeCloser]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        match ($this->hasBraces) {
            true => $this->guardBraced(),
            false => $this->guardBraceless(),
        };
    }

    /**
     * `[1, 2, ]` and `{   }` have brackets of their own, so they can carry a trailing comma and padding in front of
     * the closer.
     */
    private function guardBraced(): void
    {
        $this->guardPaddingIsWhitespace();
        $this->guardPaddingBeforeClosingCommentEndsALine();
        $this->guardIndentationIsNotNegative();
    }

    /**
     * `a: b` as the single pair of `[a: b]` has no brackets of its own. They belong to the collection around it, so
     * there is no comma and no padding to record.
     */
    private function guardBraceless(): void
    {
        $this->guardIndentationIsNotNegative();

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

    private function guardIndentationIsNotNegative(): void
    {
        if ($this->indentation < 0) {
            throw new \InvalidArgumentException('FlowCollectionFormat $indentation must not be negative.');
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
     * The spaces in front of the '#' sign belong to the comment, so the padding in front of them always ends where the
     * comment's own line begins.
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
