<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Exception\YamlSurgeonException;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>>
 */
class YamlAlias extends YamlNode
{
    /**
     * The alias name, without the '*'.
     */
    public string $name {
        set {
            $this->name = $value;

            // Changing the name, changes the referenced anchor of this alias, so reset the resolved node.
            // @phpstan-ignore assign.propertyType (Null is the unresolved state, which only this class ever sees)
            $this->data = null;
        }
    }

    /**
     * The node this alias references. Resolved on first access.
     *
     * @var YamlNode<mixed>
     */
    public mixed $data {
        get => $this->data ??= $this->resolveAnchoredNode();
    }

    public mixed $dataOnly {
        get {
            // During data only reads, aliases are only allowed to be read once. Otherwise, we have a circular
            // reference, which is not resolvable with plain PHP arrays.
            if ($this->dataOnlyAlreadyPassedOnce) {
                throw new ParserException(
                    \sprintf('Circular reference detected for alias "*%s".', $this->name),
                    $this->yaml,
                );
            }

            $this->dataOnlyAlreadyPassedOnce = true;

            try {
                return $this->data->dataOnly;
            } finally {
                $this->dataOnlyAlreadyPassedOnce = false;
            }
        }
    }

    private bool $dataOnlyAlreadyPassedOnce = false;

    /**
     * @param null|YamlNode<mixed> $parent
     */
    public function __construct(
        string $name,
        ?YamlNode $parent,
        ?YamlReference $yaml = null,
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
    ) {
        // @phpstan-ignore argument.type (Null is the unresolved state an alias starts out in)
        parent::__construct(null, $parent, $yaml, $lineComment, $trailingComment);

        // Set the initial name without marking the node as changed
        new \ReflectionClass($this)->getProperty('name')->setRawValue($this, $name);
    }

    protected function guardData(mixed $data): void
    {
        // Null is the unresolved state, which is what an alias starts out in
        if ($data !== null && !$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlAlias data must be the YamlNode it points at.');
        }
    }

    /**
     * @return YamlNode<mixed>
     *
     * @throws ParserException If the name is defined nowhere above this alias, or the lookup walked into YAML that
     *                         can not be parsed.
     */
    private function resolveAnchoredNode(): YamlNode
    {
        // Find the document
        $document = $this;
        while ($document !== null && !$document instanceof YamlDocument) {
            $document = $document->parent;
        }

        if ($document === null) {
            throw new ParserException(
                \sprintf('Can not resolve alias "*%s" outside of a document.', $this->name),
                $this->yaml,
            );
        }

        // The lookup parses the branches that may hold the anchor, so a parse error from YAML the caller never asked
        // for can surface here. Said plainly, instead of as a stray message about someone else's YAML.
        try {
            // An alias only ever points backwards, which is what bounds the lookup by its own offset. A node built by
            // hand carries none, so nothing bounds it and it sees the whole document.
            $anchoredNode = $document->findAnchoredNode($this->name, $this->yaml->start ?? PHP_INT_MAX);
        } catch (YamlSurgeonException $exception) {
            throw new ParserException(
                \sprintf('Can not resolve alias "*%s": %s', $this->name, $exception->getMessage()),
                $this->yaml,
                previous: $exception,
            );
        }

        if ($anchoredNode === null) {
            throw new ParserException(\sprintf('Reference "%s" does not exist.', $this->name), $this->yaml);
        }

        return $anchoredNode;
    }
}
