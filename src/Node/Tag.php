<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records the tag written in front of a node, such as `!!str` in `version: !!str 1`.
 */
class Tag
{
    /**
     * Holds the namespace of the full tag handle, so that the verbatim `!<tag:yaml.org,2002:str>` and the shorthand
     * `!!str` name the same tag (YAML 1.2.2 section 6.9.1).
     *
     * @see self::resolvedName()
     */
    private const string FULL_HANDLE_NAMESPACE = 'tag:yaml.org,2002:';

    /**
     * The whitespace between the tag and the node it decorates. It is a line break when the node starts on the line
     * below, and empty when no node follows. When an anchor follows on the line below, the whitespace ends in the
     * indentation of that line.
     */
    public private(set) string $whitespaceAfter = ' ';

    /**
     * Tells whether the tag is written in front of the anchor of its node, as in `!Foo &a 1`. It is false for
     * `&a !Foo 1`, and for a node without an anchor.
     */
    public private(set) bool $isInFrontOfAnchor = false;

    /**
     * @param string $name The tag as written, with its leading '!'. The number of '!' signs is part of the tag's
     *                     identity, so `!!str` and `!str` are two different tags.
     *
     * @throws \InvalidArgumentException On a name that could not be written back as a tag.
     */
    public function __construct(
        public private(set) string $name,
    ) {
        $this->guard();
    }

    /**
     * Returns the shorthand of the tag name, which picks the parser for this tag. `!<tag:yaml.org,2002:str>` becomes
     * `!!str` and `!<!Foo>` becomes `!Foo`, the two handles the YAML spec defines. A shorthand comes back as is.
     */
    public function resolvedName(): string
    {
        if (!str_starts_with($this->name, '!<')) {
            return $this->name;
        }

        $uri = substr($this->name, 2, -1);

        return match (true) {
            str_starts_with($uri, self::FULL_HANDLE_NAMESPACE) => '!!'.substr(
                $uri,
                \strlen(self::FULL_HANDLE_NAMESPACE),
            ),
            str_starts_with($uri, '!') => $uri,
            default => $this->name,
        };
    }

    /**
     * @throws \InvalidArgumentException On an invalid name.
     */
    public function withName(string $name): self
    {
        $tag = clone ($this, ['name' => $name]);
        $tag->guard();

        return $tag;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $tag = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $tag->guard();

        return $tag;
    }

    public function withIsInFrontOfAnchor(bool $isInFrontOfAnchor): self
    {
        return clone ($this, ['isInFrontOfAnchor' => $isInFrontOfAnchor]);
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if (!str_starts_with($this->name, '!')) {
            throw new \InvalidArgumentException('Tag $name must start with a "!".');
        }

        // A verbatim tag (`!<tag:yaml.org,2002:str>`) names a tag outright and resolves no handle
        if (str_starts_with($this->name, '!<')) {
            $this->guardVerbatim();
        } else {
            $this->guardShorthand();
        }

        if (trim($this->whitespaceAfter) !== '') {
            throw new \InvalidArgumentException('Tag $whitespaceAfter must be whitespace only.');
        }
    }

    /**
     * @throws \InvalidArgumentException On an invalid verbatim name.
     */
    private function guardVerbatim(): void
    {
        $uri = substr($this->name, 2);

        if (!str_ends_with($uri, '>') || $uri === '>') {
            throw new \InvalidArgumentException('Tag $name of a verbatim tag must be closed with a ">".');
        }

        if (strpbrk(substr($uri, 0, -1), " \r\n<>") !== false) {
            throw new \InvalidArgumentException('Tag $name of a verbatim tag must not contain whitespace, "<" or ">".');
        }
    }

    /**
     * @throws \InvalidArgumentException On an invalid shorthand name.
     */
    private function guardShorthand(): void
    {
        // A lone '!' is the valid non-specific tag, but `!!` and `!e!` are handles with no suffix behind them
        if ($this->name !== '!' && str_ends_with($this->name, '!')) {
            throw new \InvalidArgumentException('Tag $name must not end with a "!".');
        }

        // A tag ends at the first whitespace, and YAML 1.2.2 section 6.9.1 keeps the flow indicators out of it
        if (strpbrk($this->name, " \r\n[]{},") !== false) {
            throw new \InvalidArgumentException('Tag $name must not contain whitespace or any of "[]{},".');
        }
    }
}
