<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * The anchor written in front of a node, e.g. `&base` in `defaults: &base`.
 */
readonly class Anchor
{
    /**
     * @param string $name            The anchor name, without the '&'.
     * @param string $whitespaceAfter The whitespace between the anchor and the node it decorates. A line break when
     *                                the node starts on the line below it, and empty when there is no node behind it.
     * @param int    $start           The offset of the '&' in the YAML, which is what orders two anchors of the same
     *                                name.
     *
     * @throws \InvalidArgumentException On a name that could not be written back as one.
     */
    public function __construct(
        public string $name,
        public string $whitespaceAfter,
        public int $start = 0,
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException On an invalid name.
     */
    public function withName(string $name): self
    {
        $anchor = clone ($this, ['name' => $name]);
        $anchor->guard();

        return $anchor;
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not valid whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $anchor = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $anchor->guard();

        return $anchor;
    }

    /**
     * @throws \InvalidArgumentException On wrong values. See the withXXX methods above.
     */
    private function guard(): void
    {
        if ($this->name === '') {
            throw new \InvalidArgumentException('Anchor $name must not be empty.');
        }

        // YAML 1.2.2 section 6.9.2 keeps the flow indicators out of a name, and a name ends at the first whitespace
        if (strpbrk($this->name, " \r\n[]{},") !== false) {
            throw new \InvalidArgumentException('Anchor $name must not contain whitespace or any of "[]{},".');
        }

        if (trim($this->whitespaceAfter) !== '') {
            throw new \InvalidArgumentException('Anchor $whitespaceAfter must be whitespace only.');
        }
    }
}
