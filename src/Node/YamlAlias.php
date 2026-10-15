<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Exception\YamlSurgeonException;
use YamlSurgeon\Format\AliasFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>, AliasFormat>
 *
 * @template-implements \ArrayAccess<int|string, YamlNode<mixed>>
 */
class YamlAlias extends YamlNode implements \ArrayAccess
{
    use ForwardingArrayAccessTrait;

    /**
     * Holds the alias name, without the '*'.
     *
     * @throws \InvalidArgumentException On a name that could not be written back as an alias.
     */
    public string $name {
        set {
            $this->guardName($value);
            $this->name = $value;

            // A new name points at a different anchor, so the resolved node needs to be reset
            // @phpstan-ignore assign.propertyType (Null is the unresolved state, which only this class ever sees)
            $this->data = null;
        }
    }

    /**
     * Holds the node this alias references. Resolved on first access.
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
     *
     * @throws \InvalidArgumentException On a name that could not be written back as an alias.
     */
    public function __construct(
        string $name,
        AliasFormat $format = new AliasFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // @phpstan-ignore argument.type (Null is the unresolved state an alias starts out in)
        parent::__construct(null, $format, $lineComment, $trailingComment, $parent, $yaml);

        $this->guardName($name);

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

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof AliasFormat) {
            throw new \InvalidArgumentException('YamlAlias format must be an AliasFormat.');
        }
    }

    /**
     * @throws \InvalidArgumentException On an invalid name.
     */
    private function guardName(string $name): void
    {
        if ($name === '') {
            throw new \InvalidArgumentException('Alias $name must not be empty.');
        }

        // Same rule as Anchor::guard(), because an alias names an anchor
        if (strpbrk($name, " \r\n[]{},") !== false) {
            throw new \InvalidArgumentException('Alias $name must not contain whitespace or any of "[]{},".');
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
        // The anchor index lives on the document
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
        // for can surface here. The wrapper names the alias, so the message does not look like a stray error about
        // unrelated YAML.
        try {
            // An alias only ever points backwards, so its own offset bounds the lookup. A node built by hand has no
            // offset, so nothing bounds it and it sees the whole document.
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
