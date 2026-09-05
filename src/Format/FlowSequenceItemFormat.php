<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlFlowSequenceItem;

/**
 * How one entry of a flow sequence was spaced out, so that an edited {@see YamlFlowSequenceItem} can be dumped back
 * the way it was written: `[ 1 , 2 ]` as `[ 1 , 2 ]` and not as `[1, 2]`.
 *
 * A flow entry has no indicator of its own, unlike the `-` of a block sequence entry, so its whole spelling is the
 * whitespace on either side of it. A line break is whitespace like any other here, which is what carries a flow
 * sequence written across several lines.
 */
readonly class FlowSequenceItemFormat
{
    /**
     * @param string $whitespaceBefore The whitespace between the opener or the comma in front of the entry and the
     *                                 entry itself.
     * @param string $whitespaceAfter  The whitespace between the entry and the comma or closer behind it.
     */
    public function __construct(
        public string $whitespaceBefore,
        public string $whitespaceAfter,
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not whitespace.
     */
    public function withWhitespaceBefore(string $whitespaceBefore): self
    {
        $format = clone ($this, ['whitespaceBefore' => $whitespaceBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $format = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On wrong combinations. See withXXX methods above.
     */
    private function guard(): void
    {
        if (trim($this->whitespaceBefore) !== '') {
            throw new \InvalidArgumentException('FlowSequenceItemFormat $whitespaceBefore must be whitespace only.');
        }

        if (trim($this->whitespaceAfter) !== '') {
            throw new \InvalidArgumentException('FlowSequenceItemFormat $whitespaceAfter must be whitespace only.');
        }
    }
}
