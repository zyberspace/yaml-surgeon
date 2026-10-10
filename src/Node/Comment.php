<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

class Comment
{
    public protected(set) bool $wasChanged = false;

    /**
     * @var null|YamlNode<mixed>
     */
    public ?YamlNode $parent = null;

    /**
     * Holds the comment text without the '#' sign and the spaces behind it. The lines of a comment spanning lines are
     * joined with a "\n" line break, and each line keeps the spaces it has beyond {@see $leadingSpaces}.
     */
    public string $comment {
        set {
            $this->comment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Counts the spaces in front of the '#' sign.
     */
    public int $spacesBefore {
        set {
            $this->spacesBefore = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Counts the spaces between the '#' sign and the comment text. On a comment spanning lines, it counts them on the
     * line with the fewest, leaving out the lines without text.
     */
    public int $leadingSpaces {
        set {
            $this->leadingSpaces = $value;

            $this->markAsChanged();
        }
    }

    public function __construct(string $comment, int $spacesBefore, int $leadingSpaces)
    {
        // Set the initial values without marking the comment as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('comment')->setRawValue($this, $comment);
        $reflection->getProperty('spacesBefore')->setRawValue($this, $spacesBefore);
        $reflection->getProperty('leadingSpaces')->setRawValue($this, $leadingSpaces);
    }

    final protected function markAsChanged(): void
    {
        $this->wasChanged = true;

        $this->parent?->markAsChanged();
    }
}
