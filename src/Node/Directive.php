<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

/**
 * Records a directive, a line that starts with a `%` sign above the `---` line of a document, such as `%YAML 1.2`.
 *
 * A directive holds no data. It tells the parser how to read the document below it, and it applies to that one
 * document only. Most YAML files have no directive at all. YAML 1.2 defines two of them:
 *
 * - `%YAML 1.2` names the version of YAML that the document is written in.
 * - `%TAG !app! tag:example.com,2026:` makes `!app!` a short form, so the tag `!app!user` stands for the tag
 *   `tag:example.com,2026:user`.
 *
 * Every other name is reserved for later versions of YAML, and a parser ignores such a directive.
 *
 * YAML Surgeon keeps every directive as written, so it dumps back. It does not use a `%TAG` directive to read a tag,
 * so the tag of `!app!user 1` keeps the name `!app!user`.
 *
 * {@see YamlDocument::$directives} holds the directives of a document. A document with a directive always has a `---`
 * line, see {@see YamlDocument::$hasStartMarker}.
 */
class Directive
{
    /**
     * The comment lines above the directive, such as `# License: MIT` of `# License: MIT` over `%YAML 1.2`.
     */
    public private(set) ?LineComment $lineComment = null;

    /**
     * The comment behind the directive on its line, such as `# needs 1.2` of `%YAML 1.2 # needs 1.2`.
     */
    public private(set) ?TrailingComment $trailingComment = null;

    /**
     * The blank lines above the directive, in front of its line comment, such as the "\n" of a blank line over
     * `%YAML 1.2`, or of a blank line over `# c` over `%YAML 1.2`.
     */
    public private(set) string $blankLinesBefore = '';

    /**
     * @param string $text The directive as written, without its comment, such as `%YAML 1.2` or
     *                     `%TAG !app! tag:example.com,2026:`.
     *
     * @throws \InvalidArgumentException On a text that could not be written back as a directive.
     */
    public function __construct(
        public private(set) string $text,
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException On an invalid text.
     */
    public function withText(string $text): self
    {
        $directive = clone ($this, ['text' => $text]);
        $directive->guard();

        return $directive;
    }

    public function withLineComment(?LineComment $lineComment): self
    {
        return clone ($this, ['lineComment' => $lineComment]);
    }

    public function withTrailingComment(?TrailingComment $trailingComment): self
    {
        return clone ($this, ['trailingComment' => $trailingComment]);
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBefore(string $blankLinesBefore): self
    {
        $directive = clone ($this, ['blankLinesBefore' => $blankLinesBefore]);
        $directive->guard();

        return $directive;
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if (!str_starts_with($this->text, '%')) {
            throw new \InvalidArgumentException('Directive $text must start with a "%".');
        }

        if (strpbrk($this->text, "\r\n") !== false) {
            throw new \InvalidArgumentException('Directive $text must not contain a line break.');
        }

        // A '#' sign behind a space opens a comment, so the text would read back shorter
        if (str_contains($this->text, ' #')) {
            throw new \InvalidArgumentException('Directive $text must not contain a " #".');
        }

        if (trim($this->blankLinesBefore) !== '') {
            throw new \InvalidArgumentException('Directive $blankLinesBefore must be whitespace only.');
        }

        if ($this->blankLinesBefore !== '' && !str_ends_with($this->blankLinesBefore, "\n")) {
            throw new \InvalidArgumentException(
                'Directive $blankLinesBefore must end in a line break when it is not empty.',
            );
        }
    }
}
