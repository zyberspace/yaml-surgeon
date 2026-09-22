<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlFlowSequenceItem;

/**
 * Records how one entry of a flow sequence was spaced, so that an edited {@see YamlFlowSequenceItem} dumps back the way
 * it was written. `[ 1 , 2 ]` stays `[ 1 , 2 ]` and does not become `[1, 2]`.
 *
 * A flow entry has no indicator of its own, unlike the `-` of a block sequence entry, so the whitespace on either side
 * is its whole spelling. A line break counts as whitespace here, which is how a flow sequence spans several lines.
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
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceBefore(string $whitespaceBefore): self
    {
        $format = clone ($this, ['whitespaceBefore' => $whitespaceBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $format = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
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
