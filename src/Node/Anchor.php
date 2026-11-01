<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records the anchor written in front of a node, such as `&base` in `defaults: &base`.
 */
class Anchor
{
    /**
     * @param string $name The anchor name, without the '&'.
     *
     * @throws \InvalidArgumentException On a name that could not be written back as an anchor.
     */
    public function __construct(
        public private(set) string $name,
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
     * @throws \InvalidArgumentException On an invalid name.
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
    }
}
