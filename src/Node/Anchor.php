<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records the anchor written in front of a node, such as `&base` in `defaults: &base`.
 */
readonly class Anchor
{
    /**
     * @param string $name            The anchor name, without the '&'.
     * @param string $whitespaceAfter The whitespace between the anchor and the node it decorates. It is a line break
     *                                when the node starts on the line below, and empty when no node follows. When
     *                                a tag follows on the line below, the whitespace ends in the indentation of
     *                                that line.
     * @param int    $start           The offset of the '&' in the YAML. It orders two anchors of the same name.
     *
     * @throws \InvalidArgumentException On a name that could not be written back as an anchor.
     */
    public function __construct(
        public string $name,
        public string $whitespaceAfter = ' ',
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
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $anchor = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $anchor->guard();

        return $anchor;
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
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
