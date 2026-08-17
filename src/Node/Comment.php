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
     * Trimmed comment contents. Without the '#'. If the source comment spans multiple lines, they are joined here with
     * a "\n" line break.
     */
    public string $comment {
        set {
            $this->comment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * The spaces in front of the '#' sign.
     */
    public int $spacesBefore {
        set {
            $this->spacesBefore = $value;

            $this->markAsChanged();
        }
    }

    /**
     * The leading spaces in front of the actual comment (so after the '#' sign).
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
