<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Node\YamlDocument;

/**
 * Records how a {@see YamlDocument} was spaced, so that an edited document dumps back the way it was written.
 *
 * Each gap is a count of line breaks and a number of spaces. A document without a `---` line counts as if that line
 * stood above its first line. The spaces of a gap on a new line count from column 0, and `null` writes the usual
 * spacing, so one space on the line of the `---`, and column 0 on a new line.
 */
class DocumentFormat
{
    // ---------------------- //
    // Above the start marker //
    // ---------------------- //

    /**
     * The number of blank lines above the `---` line, in front of its line comment. Above the first directive they
     * belong to the directive. This is 1:
     *
     * ```
     * a: 1
     * ...
     *
     * # c
     * ---
     * ```
     */
    public private(set) int $blankLinesBeforeStartMarker = 0;

    // ------------------------------- //
    // Anchor and tag of the root node //
    // ------------------------------- //

    /**
     * The number of line breaks between the `---` and the first property of the root node. 0 puts the property on the
     * line of the `---`, and 1 on the line below. This is 1:
     *
     * ```
     * ---
     * !t foo
     * ```
     *
     * Comment lines in front of the properties hold the blank lines around them, so this is 1 as well:
     *
     * ```
     * ---
     * # c
     *
     * !t foo
     * ```
     */
    public private(set) int $lineBreaksBeforeProperties = 0;

    /**
     * The spaces in front of the first property of the root node. On the line of the `---` they are the spaces behind
     * it, and on a new line the column of the property. `null` writes one space or column 0. This is 3:
     *
     * ```
     * ---   &a foo
     * ```
     *
     * This is 2:
     *
     * ```
     * ---
     *   !t foo
     * ```
     */
    public private(set) ?int $spacesBeforeProperties = null;

    /**
     * The number of line breaks between the anchor and the tag of the root node. This is 1:
     *
     * ```
     * --- &a
     * !t foo
     * ```
     */
    public private(set) int $lineBreaksBetweenProperties = 0;

    /**
     * The spaces between the anchor and the tag of the root node, or the column of the second one on a new line.
     * `null` writes one space or column 0. This is 2:
     *
     * ```
     * --- &a  !t foo
     * ```
     */
    public private(set) ?int $spacesBetweenProperties = null;

    // --------- //
    // Root node //
    // --------- //

    /**
     * The number of line breaks in front of the root node, counted from the `---` or from its last property. 0 puts
     * the root node on the line of the `---` or the properties, 1 on the line below, and 2 leaves one blank line in
     * between. A document without a `---` line writes 0 as 1. This is 0:
     *
     * ```
     * --- foo
     * ```
     *
     * This is 2:
     *
     * ```
     * --- !t
     *
     * foo
     * ```
     *
     * Comment lines in front of the root node hold the blank lines around them and put the root node on the line
     * below them. This counts the line breaks in front of the comment, so it is 1 here:
     *
     * ```
     * ---
     * # c
     *
     * foo
     * ```
     *
     * A root block collection always starts on a new line, and the blank lines in front of it belong to its first
     * entry.
     */
    public private(set) int $lineBreaksBeforeRootNode = 1;

    /**
     * The spaces in front of the root node. On the line of the `---` or the properties they are the spaces in front of
     * it, and on a new line the column of the root node. A root block collection takes the column of its entries from
     * here. `null` writes one space or column 0. This is 2:
     *
     * ```
     * --- !t
     *   a: 1
     *   b: 2
     * ```
     */
    public private(set) ?int $spacesBeforeRootNode = null;

    // ------------------------------ //
    // Comment lines of the root node //
    // ------------------------------ //

    /**
     * Where the comment lines of the root node stand. A document has no entry, so the comment lines above the `---`
     * line are {@see YamlDocument::$startMarkerLineComment}. This is
     * {@see LineCommentPlacement::IN_FRONT_OF_PROPERTIES}:
     *
     * ```
     * # c
     * !t
     * a: 1
     * ```
     *
     * This is {@see LineCommentPlacement::BEHIND_PROPERTIES}:
     *
     * ```
     * --- !t
     * # c
     * foo
     * ```
     */
    public private(set) LineCommentPlacement $rootNodeCommentPlacement = LineCommentPlacement::BEHIND_PROPERTIES;

    // ------------------- //
    // Below the root node //
    // ------------------- //

    /**
     * The number of blank lines behind the root node, in front of the closing comment. It is 0 when the root node ends
     * the document, or when the closing comment follows it directly. This is 1:
     *
     * ```
     * a: 1
     *
     * # end
     * ```
     */
    public private(set) int $blankLinesBehindRootNode = 0;

    /**
     * The number of blank lines behind the `...` line, in front of its closing comment. This is 1:
     *
     * ```
     * a: 1
     * ...
     *
     * # c
     * ```
     */
    public private(set) int $blankLinesBehindEndMarker = 0;

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withBlankLinesBeforeStartMarker(int $blankLinesBeforeStartMarker): self
    {
        $format = clone ($this, ['blankLinesBeforeStartMarker' => $blankLinesBeforeStartMarker]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeProperties(int $lineBreaksBeforeProperties): self
    {
        $format = clone ($this, ['lineBreaksBeforeProperties' => $lineBreaksBeforeProperties]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeProperties(?int $spacesBeforeProperties): self
    {
        return clone ($this, ['spacesBeforeProperties' => $spacesBeforeProperties]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBetweenProperties(int $lineBreaksBetweenProperties): self
    {
        $format = clone ($this, ['lineBreaksBetweenProperties' => $lineBreaksBetweenProperties]);
        $format->guard();

        return $format;
    }

    public function withSpacesBetweenProperties(?int $spacesBetweenProperties): self
    {
        return clone ($this, ['spacesBetweenProperties' => $spacesBetweenProperties]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeRootNode(int $lineBreaksBeforeRootNode): self
    {
        $format = clone ($this, ['lineBreaksBeforeRootNode' => $lineBreaksBeforeRootNode]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeRootNode(?int $spacesBeforeRootNode): self
    {
        return clone ($this, ['spacesBeforeRootNode' => $spacesBeforeRootNode]);
    }

    /**
     * @throws \InvalidArgumentException When the placement is {@see LineCommentPlacement::IN_FRONT_OF_ENTRY}.
     */
    public function withRootNodeCommentPlacement(LineCommentPlacement $rootNodeCommentPlacement): self
    {
        $format = clone ($this, ['rootNodeCommentPlacement' => $rootNodeCommentPlacement]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withBlankLinesBehindRootNode(int $blankLinesBehindRootNode): self
    {
        $format = clone ($this, ['blankLinesBehindRootNode' => $blankLinesBehindRootNode]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withBlankLinesBehindEndMarker(int $blankLinesBehindEndMarker): self
    {
        $format = clone ($this, ['blankLinesBehindEndMarker' => $blankLinesBehindEndMarker]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if ($this->rootNodeCommentPlacement === LineCommentPlacement::IN_FRONT_OF_ENTRY) {
            throw new \InvalidArgumentException(
                'DocumentFormat $rootNodeCommentPlacement must not be IN_FRONT_OF_ENTRY. A document has no entry.',
            );
        }

        $counts = [
            'blankLinesBeforeStartMarker' => $this->blankLinesBeforeStartMarker,
            'lineBreaksBeforeProperties' => $this->lineBreaksBeforeProperties,
            'lineBreaksBetweenProperties' => $this->lineBreaksBetweenProperties,
            'lineBreaksBeforeRootNode' => $this->lineBreaksBeforeRootNode,
            'blankLinesBehindRootNode' => $this->blankLinesBehindRootNode,
            'blankLinesBehindEndMarker' => $this->blankLinesBehindEndMarker,
        ];
        foreach ($counts as $name => $value) {
            if ($value < 0) {
                throw new \InvalidArgumentException(\sprintf('DocumentFormat $%s must not be negative.', $name));
            }
        }
    }
}
