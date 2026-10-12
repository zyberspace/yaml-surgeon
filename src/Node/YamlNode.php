<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\NodeConverter;
use YamlSurgeon\YamlReference;

/**
 * @template-covariant T
 * @template-covariant F of object = object
 *
 * @property T $data
 * @property F $format
 */
abstract class YamlNode
{
    public mixed $data {
        set {
            $this->guardData($value);

            $oldData = \is_object($this->data) ? clone $this->data : $this->data;
            $this->data = $value;

            $this->markAsChanged();
            $this->fitFormatToData($oldData, $this->data);
            $this->onDataChanged($oldData, $this->data);
        }
    }

    /**
     * Returns this node and everything below it as plain PHP values, the way the Symfony YAML component would return
     * it. So no nodes, no comments, no formatting.
     *
     * Note: This also means that the value returned here can not be used for re-dumping back into the YAML file while
     *       keeping the same form. This is strictly a faster way to read the actual data if you don't care about the
     *       formatting.
     */
    abstract public mixed $dataOnly {
        get;
    }

    /**
     * Holds how the node was written in the source, so an edited node dumps back in its original style.
     */
    public object $format {
        set {
            $this->guardFormat($value);

            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public protected(set) bool $wasChanged = false;

    /**
     * Holds the parent the node was created with. Unlike {@see $parent}, it stays when the node moves, so a dumper
     * can still find where the node sat in the source.
     *
     * @var null|YamlNode<mixed>
     */
    public readonly ?self $originalParent;

    /**
     * Holds the anchor (`&example`) written in front of this node, if any.
     */
    public ?Anchor $anchor {
        set {
            // The document index holds one complete list per name, so both the name this node gives up and the name
            // it takes on have to be discovered again
            $names = [];
            if ($this->anchor !== null) {
                $names[] = $this->anchor->name;
            }
            if ($value !== null) {
                $names[] = $value->name;
            }

            // Reset discovery on the document
            $document = $this;
            while ($document !== null && !$document instanceof YamlDocument) {
                $document = $document->parent;
            }
            $document?->forgetAnchors(...$names);

            $this->anchor = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the tag (`!!str`, `!Foo`) written in front of this node, if any.
     */
    public ?Tag $tag {
        set {
            $this->tag = $value;

            $this->markAsChanged();
        }
    }

    public ?Comment $lineComment {
        set {
            if ($value !== null) {
                $value->parent = $this;
            }

            $this->lineComment = $value;

            $this->markAsChanged();
        }
    }

    public ?Comment $trailingComment {
        set {
            if ($value !== null) {
                $value->parent = $this;
            }

            $this->trailingComment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * @param T                    $data
     * @param F                    $format
     * @param null|YamlNode<mixed> $parent
     */
    public function __construct(
        mixed $data,
        object $format,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        public protected(set) ?self $parent = null,
        public readonly ?YamlReference $yaml = null,
    ) {
        $this->guardData($data);
        $this->guardFormat($format);

        $this->originalParent = $parent;

        // Set initial data, format and comments without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('data')->setRawValue($this, $data);
        $reflection->getProperty('format')->setRawValue($this, $format);
        $reflection->getProperty('lineComment')->setRawValue($this, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($this, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($this, null);
        $reflection->getProperty('tag')->setRawValue($this, null);

        if ($lineComment !== null) {
            $lineComment->parent = $this;
        }
        if ($trailingComment !== null) {
            $trailingComment->parent = $this;
        }

        // A node built in code has no source to dump, so its format has to fit its data
        if ($yaml === null) {
            $this->fitFormatToData(null, $data);
        }
    }

    final public function markAsChanged(): void
    {
        $this->wasChanged = true;

        // If the current element has a parent, also mark the parent as changed
        $this->parent?->markAsChanged();
    }

    /**
     * Makes this node the parent of a child that was created or parsed somewhere else, so an edit of the child marks
     * this node as changed.
     *
     * @internal Public for {@see NodeConverter}.
     *
     * @param YamlNode<mixed> $child
     */
    public function adoptChild(self $child): void
    {
        $child->parent = $this;
        $child->onParentChanged();
    }

    /**
     * Gets called when the node gets a new parent. Use it if the node is written differently below some parents.
     */
    protected function onParentChanged(): void
    {
    }

    /**
     * Gets called during node construct and data changes. Use it to make sure the data is what you expect / support in
     * your node.
     *
     * In theory, this is already covered by the generics definitions on the YamlNode class. This method is only to
     * ensure type compatibly during runtime, especially for people that don't code with an IDE.
     *
     * @param mixed $data Type is "mixed" on purpose. This method is meant to check the data type and not rely on the
     *                    generics definition.
     *
     * @throws \InvalidArgumentException On unsupported data.
     */
    abstract protected function guardData(mixed $data): void;

    /**
     * Gets called during node construct and format changes. Use it to make sure the format is the DTO your node is
     * written with.
     *
     * @param object $format Type is "object" on purpose, for the same reason as in {@see guardData()}.
     *
     * @phpstan-assert F $format
     *
     * @throws \InvalidArgumentException On an unsupported format.
     */
    abstract protected function guardFormat(object $format): void;

    /**
     * Brings the format in line with the data. Gets called every time the data is changed, and once from the
     * constructor of a node built in code, with a null as `$oldData`.
     *
     * Write the format raw, as in the example below. The setter of `$format` marks this node and its parents as
     * changed, and the fit alone must not do that.
     *
     * ```
     * new \ReflectionProperty($this, 'format')->setRawValue($this, $format);
     * ```
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
    }

    /**
     * Gets called every time the data is changed, after the initial construct of the node.
     *
     * Use this if you need to build some type of cache or the node has other side effects that need to be handled when
     * updating the data.
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
    }
}
