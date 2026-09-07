<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * The tag written in front of a node, e.g. `!!str` in `version: !!str 1`.
 */
readonly class Tag
{
    /**
     * The namespace of the full tag handle, so that the verbatim `!<tag:yaml.org,2002:str>` and the shorthand `!!str`
     * name the same tag (YAML 1.2.2 section 6.9.1).
     *
     * @see self::resolvedName()
     */
    private const string FULL_HANDLE_NAMESPACE = 'tag:yaml.org,2002:';

    /**
     * @param string $name            The tag as written, the leading '!' included — the number of '!' signs is part
     *                                of the tag's identity, `!!str` and `!str` being two different tags.
     * @param string $whitespaceAfter The whitespace between the tag and the node it decorates. A line break when the
     *                                node starts on the line below it, and empty when there is no node behind it.
     * @param int    $start           The offset of the first '!' in the YAML, which is what orders a tag against an
     *                                anchor written next to it.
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
     * Shorthand for the tag name. Used to find the correct parser for this tag. `!<tag:yaml.org,2002:str>` becomes
     * `!!str` and `!<!Foo>` becomes `!Foo` (both variants defined in the YAML spec). If the tag is already defined as
     * shorthand, it's returned as is.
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
     * @throws \InvalidArgumentException When the whitespace is not valid whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $tag = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $tag->guard();

        return $tag;
    }

    /**
     * @throws \InvalidArgumentException On wrong values. See the withXXX methods above.
     */
    private function guard(): void
    {
        if (!str_starts_with($this->name, '!')) {
            throw new \InvalidArgumentException('Tag $name must start with a "!".');
        }

        // A verbatim tag (`!<tag:yaml.org,2002:str>`) names a tag outright instead of resolving a handle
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
        // A lone '!' is the non-specific tag and valid, but `!!` and `!e!` are a handle with no suffix behind it
        if ($this->name !== '!' && str_ends_with($this->name, '!')) {
            throw new \InvalidArgumentException('Tag $name must not end with a "!".');
        }

        // A tag ends at the first whitespace, and YAML 1.2.2 section 6.9.1 keeps the flow indicators out of it
        if (strpbrk($this->name, " \r\n[]{},") !== false) {
            throw new \InvalidArgumentException('Tag $name must not contain whitespace or any of "[]{},".');
        }
    }
}
