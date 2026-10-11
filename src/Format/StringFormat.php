<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlString;

/**
 * Records how a string was spelled in the source, so that an edited {@see YamlString} dumps back in its original
 * style. `'foo'` stays `'foo'`, `|-` stays `|-` and `>2+` stays `>2+`.
 */
readonly class StringFormat
{
    /**
     * @param StringType             $type                      Plain, quoted, or one of the two block scalar styles.
     * @param null|ChompingIndicator $chomping                  What happens to the line breaks trailing a block scalar
     *                                                          body. Null for the styles that have no body.
     * @param null|int               $indentationIndicator      The digits of a `|2` header, or null when the header
     *                                                          has none and the indentation is detected instead.
     * @param null|bool              $chompingBeforeIndentation True when the chomping indicator comes first, as in
     *                                                          `|-2`, and false for `|2-`. Null unless the header
     *                                                          writes both.
     * @param null|int               $bodyIndentation           How many spaces indent the body, counted from the node
     *                                                          the block scalar hangs under, the way the indentation
     *                                                          indicator counts. The data holds the body with exactly
     *                                                          those spaces taken off, so this is their only record.
     *                                                          Null for the styles without a body, and for a body with
     *                                                          no line to take an indentation from.
     * @param null|int               $continuationIndent        How many spaces indent the first continuation line of a
     *                                                          scalar spanning lines, counted the same way. The data
     *                                                          holds the folded scalar, which no longer shows where its
     *                                                          lines were broken, so this is their only record. Null
     *                                                          for a scalar written on one line, and for the two block
     *                                                          scalar styles, which record their body indentation
     *                                                          instead.
     * @param null|int               $lineBreakColumn           The column a regenerated scalar breaks its lines at,
     *                                                          such as 80 or 120, guessed from the longest line of the
     *                                                          source. Null keeps each line of the data on one line,
     *                                                          as for a plain or quoted scalar written on one line.
     *                                                          Always null for the literal style, which keeps its own
     *                                                          line breaks.
     */
    public function __construct(
        public StringType $type = StringType::PLAIN,
        public ?ChompingIndicator $chomping = null,
        public ?int $indentationIndicator = null,
        public ?bool $chompingBeforeIndentation = null,
        public ?int $bodyIndentation = null,
        public ?int $continuationIndent = null,
        public ?int $lineBreakColumn = null,
    ) {
        $this->guard();
    }

    public function withType(StringType $type): self
    {
        $chomping = $this->chomping ?? ChompingIndicator::CLIP;
        $writesBothIndicators = $chomping !== ChompingIndicator::CLIP && $this->indentationIndicator !== null;

        return match ($type) {
            StringType::PLAIN, StringType::SINGLE_QUOTED, StringType::DOUBLE_QUOTED => clone ($this, [
                'type' => $type,
                'chomping' => null,
                'indentationIndicator' => null,
                'chompingBeforeIndentation' => null,
                'bodyIndentation' => null,
            ]),
            StringType::LITERAL => clone ($this, [
                'type' => $type,
                'chomping' => $chomping,
                'chompingBeforeIndentation' => $writesBothIndicators
                    ? $this->chompingBeforeIndentation ?? false
                    : null,
                'continuationIndent' => null,
                'lineBreakColumn' => null,
            ]),
            StringType::FOLDED => clone ($this, [
                'type' => $type,
                'chomping' => $chomping,
                'chompingBeforeIndentation' => $writesBothIndicators
                    ? $this->chompingBeforeIndentation ?? false
                    : null,
                'continuationIndent' => null,
            ]),
        };
    }

    /**
     * @throws \InvalidArgumentException When the type has no block scalar body, or when writing the indicator changes
     *                                   whether an order is needed. Call {@see withType()} first to switch the type or
     *                                   to fill in the order, if needed.
     */
    public function withChomping(?ChompingIndicator $chomping): self
    {
        $format = clone ($this, ['chomping' => $chomping]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no block scalar header, the indicator is negative, or
     *                                   writing it changes whether an order is needed. Call {@see withType()} first to
     *                                   switch the type or to fill in the order, if needed.
     */
    public function withIndentationIndicator(?int $indentationIndicator): self
    {
        $format = clone ($this, ['indentationIndicator' => $indentationIndicator]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When an order is passed but the header does not write both indicators, or when
     *                                   the header writes both and null is passed.
     */
    public function withChompingBeforeIndentation(?bool $chompingBeforeIndentation): self
    {
        $format = clone ($this, ['chompingBeforeIndentation' => $chompingBeforeIndentation]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no block scalar body to indent. Call {@see withType()} first
     *                                   to switch the type, if needed.
     */
    public function withBodyIndentation(?int $bodyIndentation): self
    {
        $format = clone ($this, ['bodyIndentation' => $bodyIndentation]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type records a block scalar body indentation instead, or when the
     *                                   indent is negative. Call {@see withType()} first to switch the type, if needed.
     */
    public function withContinuationIndent(?int $continuationIndent): self
    {
        $format = clone ($this, ['continuationIndent' => $continuationIndent]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type is literal, or when the column is not positive. Call
     *                                   {@see withType()} first to switch the type, if needed.
     */
    public function withLineBreakColumn(?int $lineBreakColumn): self
    {
        $format = clone ($this, ['lineBreakColumn' => $lineBreakColumn]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        match ($this->type) {
            StringType::PLAIN => $this->guardPlain(),
            StringType::SINGLE_QUOTED => $this->guardSingleQuoted(),
            StringType::DOUBLE_QUOTED => $this->guardDoubleQuoted(),
            StringType::LITERAL => $this->guardLiteral(),
            StringType::FOLDED => $this->guardFolded(),
        };
    }

    /**
     * `foo` has no header and no body, so the four block scalar properties stay null. Only a scalar spanning lines
     * records something, the indentation of its continuation lines and the column its lines break at.
     */
    private function guardPlain(): void
    {
        $this->guardHasNoBlockScalarHeader();
    }

    /**
     * `'foo'` has no header and no body, so the four block scalar properties stay null. Only a scalar spanning lines
     * records something, the indentation of its continuation lines and the column its lines break at.
     */
    private function guardSingleQuoted(): void
    {
        $this->guardHasNoBlockScalarHeader();
    }

    /**
     * `"foo"` has no header and no body, so the four block scalar properties stay null. Only a scalar spanning lines
     * records something, the indentation of its continuation lines and the column its lines break at.
     */
    private function guardDoubleQuoted(): void
    {
        $this->guardHasNoBlockScalarHeader();
    }

    /**
     * `|` and `|-2` always record a chomping behavior. They record an indentation indicator and an order only when
     * written, and the body's indentation whenever the body has one. A body is no continuation line, so
     * `$continuationIndent` stays null. The body keeps its line breaks, so there is no column to break it at.
     */
    private function guardLiteral(): void
    {
        $this->guardHasBlockScalarHeader();

        if ($this->lineBreakColumn !== null) {
            throw new \InvalidArgumentException(
                'StringFormat $lineBreakColumn must be null when $type is LITERAL.',
            );
        }
    }

    /**
     * `>` and `>2+` have the same header as the literal style. Their body folds, so they can record the column its
     * lines break at.
     */
    private function guardFolded(): void
    {
        $this->guardHasBlockScalarHeader();
        $this->guardLineBreakColumnIsPositive();
    }

    private function guardHasNoBlockScalarHeader(): void
    {
        if ($this->chomping !== null) {
            throw new \InvalidArgumentException(\sprintf(
                'StringFormat $chomping must be null when $type is %s.',
                $this->type->name,
            ));
        }

        if ($this->indentationIndicator !== null) {
            throw new \InvalidArgumentException(\sprintf(
                'StringFormat $indentationIndicator must be null when $type is %s.',
                $this->type->name,
            ));
        }

        if ($this->bodyIndentation !== null) {
            throw new \InvalidArgumentException(\sprintf(
                'StringFormat $bodyIndentation must be null when $type is %s.',
                $this->type->name,
            ));
        }

        if ($this->continuationIndent !== null && $this->continuationIndent < 0) {
            throw new \InvalidArgumentException(
                'StringFormat $continuationIndent must not be negative.',
            );
        }

        $this->guardChompingBeforeIndentationMatchesHeader();
        $this->guardLineBreakColumnIsPositive();
    }

    private function guardHasBlockScalarHeader(): void
    {
        if ($this->chomping === null) {
            throw new \InvalidArgumentException(\sprintf(
                'StringFormat $chomping must not be null when $type is %s.',
                $this->type->name,
            ));
        }

        if ($this->indentationIndicator !== null && $this->indentationIndicator < 0) {
            throw new \InvalidArgumentException(
                'StringFormat $indentationIndicator must not be negative.',
            );
        }

        // The body of a block scalar is no continuation of its header line, so its indentation goes into the body
        // indentation
        if ($this->continuationIndent !== null) {
            throw new \InvalidArgumentException(\sprintf(
                'StringFormat $continuationIndent must be null when $type is %s.',
                $this->type->name,
            ));
        }

        $this->guardChompingBeforeIndentationMatchesHeader();
    }

    /**
     * Only a header that writes both indicators has an order to record. A clipping block scalar writes no chomping
     * indicator at all, so `|2` has no order either.
     */
    private function guardChompingBeforeIndentationMatchesHeader(): void
    {
        $writesBothIndicators = $this->chomping !== null
            && $this->chomping !== ChompingIndicator::CLIP
            && $this->indentationIndicator !== null;

        if ($writesBothIndicators && $this->chompingBeforeIndentation === null) {
            throw new \InvalidArgumentException(
                'StringFormat $chompingBeforeIndentation must not be null when the header writes both indicators.',
            );
        }

        if (!$writesBothIndicators && $this->chompingBeforeIndentation !== null) {
            throw new \InvalidArgumentException(
                'StringFormat $chompingBeforeIndentation must be null unless the header writes both indicators.',
            );
        }
    }

    private function guardLineBreakColumnIsPositive(): void
    {
        if ($this->lineBreakColumn !== null && $this->lineBreakColumn < 1) {
            throw new \InvalidArgumentException(
                'StringFormat $lineBreakColumn must be positive.',
            );
        }
    }
}
