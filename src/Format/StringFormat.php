<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlString;

/**
 * How a string was spelled in the source, so that an edited {@see YamlString} can be dumped back in its original
 * style: `'foo'` as `'foo'`, `|-` as `|-`, `>2+` as `>2+`, etc.
 */
readonly class StringFormat
{
    /**
     * @param StringType             $type                      Plain, quoted, or one of the two block scalar styles.
     * @param null|ChompingIndicator $chomping                  What happens to the line breaks trailing a block scalar
     *                                                          body. Null for the styles that have no body.
     * @param null|int               $indentationIndicator      The digits of a `|2` header, or null when the header
     *                                                          carries none and the indentation is detected instead.
     * @param null|bool              $chompingBeforeIndentation `|-2` writes the chomping indicator first, `|2-` the
     *                                                          indentation indicator. Null unless both are written.
     * @param null|int               $bodyIndentation           How many spaces the body is indented by, counted from
     *                                                          the node the block scalar hangs under, the same way the
     *                                                          indentation indicator counts. The data holds the body
     *                                                          with exactly those spaces taken off, so this is the only
     *                                                          record of them. Null for the styles without a body, and
     *                                                          for a body that has no line to take an indentation from.
     * @param null|int               $continuationIndent        How many spaces the first continuation line of a scalar
     *                                                          spanning lines is indented by, counted the same way.
     *                                                          The data holds the folded scalar, which no longer shows
     *                                                          where its lines were broken, so this is the only record
     *                                                          of them. Null for a scalar written on one line, and for
     *                                                          the two block scalar styles, which record their body
     *                                                          indentation instead.
     */
    public function __construct(
        public StringType $type,
        public ?ChompingIndicator $chomping,
        public ?int $indentationIndicator,
        public ?bool $chompingBeforeIndentation,
        public ?int $bodyIndentation,
        public ?int $continuationIndent,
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
            StringType::LITERAL, StringType::FOLDED => clone ($this, [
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
     * @throws \InvalidArgumentException When the type carries no block scalar body, or when writing the indicator
     *                                   changes whether an order is needed. Use {@see withType()} first to switch the
     *                                   type or to fill in the order, if needed.
     */
    public function withChomping(?ChompingIndicator $chomping): self
    {
        $format = clone ($this, ['chomping' => $chomping]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type carries no block scalar header, the indicator is negative, or
     *                                   writing it changes whether an order is needed. Use {@see withType()} first to
     *                                   switch the type or to fill in the order, if needed.
     */
    public function withIndentationIndicator(?int $indentationIndicator): self
    {
        $format = clone ($this, ['indentationIndicator' => $indentationIndicator]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the header does not write both indicators but an order is passed, or when
     *                                   it writes both and null is passed.
     */
    public function withChompingBeforeIndentation(?bool $chompingBeforeIndentation): self
    {
        $format = clone ($this, ['chompingBeforeIndentation' => $chompingBeforeIndentation]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no block scalar body to indent. Use {@see withType()} first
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
     *                                   indent is negative. Use {@see withType()} first to switch the type, if needed.
     */
    public function withContinuationIndent(?int $continuationIndent): self
    {
        $format = clone ($this, ['continuationIndent' => $continuationIndent]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On wrong combinations. See withXXX methods above.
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
     * `foo` — no header and no body, so none of the five block scalar properties are set. Only a
     * scalar spanning lines carries anything: the indentation of its continuation lines.
     */
    private function guardPlain(): void
    {
        $this->guardHasNoBlockScalarHeader();
    }

    /**
     * `'foo'` — no header and no body, so none of the five block scalar properties are set. Only a
     * scalar spanning lines carries anything: the indentation of its continuation lines.
     */
    private function guardSingleQuoted(): void
    {
        $this->guardHasNoBlockScalarHeader();
    }

    /**
     * `"foo"` — no header and no body, so none of the five block scalar properties are set. Only a
     * scalar spanning lines carries anything: the indentation of its continuation lines.
     */
    private function guardDoubleQuoted(): void
    {
        $this->guardHasNoBlockScalarHeader();
    }

    /**
     * `|`, `|-2` — a chomping behavior always, an indentation indicator and an order only when written, and the body's
     * indentation whenever the body has one. A body is no continuation line, so that property stays empty.
     */
    private function guardLiteral(): void
    {
        $this->guardHasBlockScalarHeader();
    }

    /**
     * `>`, `>2+` — same header as the literal style.
     */
    private function guardFolded(): void
    {
        $this->guardHasBlockScalarHeader();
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

        // The body of a block scalar is no continuation of its header line, so its indentation is recorded as the
        // body indentation instead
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
     * indicator at all, so `|2` has none either.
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
}
