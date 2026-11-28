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

            $this->markAsChanged();
        }
    }

    /**
     * Holds the node this alias references. Resolved on first access, and again after a change to the document.
     *
     * @var YamlNode<mixed>
     *
     * @throws ParserException If no document holds the alias, if the name is defined nowhere above this alias, or if
     *                         the lookup walked into YAML that can not be parsed.
     */
    public mixed $data {
        get {
            // The anchor index lives on the document
            $ancestors = [];
            $parentNode = $this->parent;
            while ($parentNode !== null && !$parentNode instanceof YamlDocument) {
                $ancestors[] = $parentNode;
                $parentNode = $parentNode->parent;
            }
            $document = $parentNode;

            if ($document === null) {
                throw new ParserException(
                    \sprintf(
                        'Can not resolve alias "*%s", because no document holds it. Add the alias, or the node that '
                        .'holds it, to a document before you read its data.',
                        $this->name,
                    ),
                    $this->yaml,
                );
            }

            if (
                $document !== $this->resolvedForDocument
                || $document->revision !== $this->resolvedForDocumentRevision
            ) {
                $this->data = $this->resolveAnchoredNode($document, $ancestors);

                // An edit below the document counts up its revision and may move an anchor. The document is kept
                // too, because two documents can reach the same revision.
                $this->resolvedForDocument = $document;
                $this->resolvedForDocumentRevision = $document->revision;
            }

            return $this->data;
        }
    }

    /**
     * Holds the plain PHP value of the anchored node. The alias builds it once for each revision of its document and
     * returns the same array after that, so the aliases in a chain share their arrays instead of copying them.
     */
    public mixed $dataOnly {
        get {
            $anchoredNode = $this->data;
            if (
                $this->dataOnlyDocument === $this->resolvedForDocument
                && $this->dataOnlyRevision === $this->resolvedForDocumentRevision
            ) {
                return $this->builtDataOnly;
            }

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
                $this->builtDataOnly = $anchoredNode->dataOnly;
            } finally {
                $this->dataOnlyAlreadyPassedOnce = false;
            }
            $this->dataOnlyDocument = $this->resolvedForDocument;
            $this->dataOnlyRevision = $this->resolvedForDocumentRevision;

            return $this->builtDataOnly;
        }
    }

    private ?YamlDocument $resolvedForDocument = null;

    private int $resolvedForDocumentRevision = 0;

    private bool $dataOnlyAlreadyPassedOnce = false;

    private mixed $builtDataOnly = null;

    private ?YamlDocument $dataOnlyDocument = null;

    private int $dataOnlyRevision = 0;

    /**
     * @param null|YamlNode<mixed> $parent
     *
     * @throws \InvalidArgumentException On a name that could not be written back as an alias.
     */
    public function __construct(
        string $name,
        AliasFormat $format = new AliasFormat(),
        ?LineComment $lineComment = null,
        ?TrailingComment $trailingComment = null,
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
     * @param list<YamlNode<mixed>> $ancestors The nodes between this alias and its document, ordered from the parent of
     *                                         the alias up to the root node.
     *
     * @return YamlNode<mixed>
     *
     * @throws ParserException If the name is defined nowhere above this alias, or the lookup walked into YAML that
     *                         can not be parsed.
     */
    private function resolveAnchoredNode(YamlDocument $document, array $ancestors): YamlNode
    {
        // A parsed node knows its parent as the real instance behind a lazy proxy, while the data above holds the
        // proxy itself. The ancestors of the alias are parsed already, so comparing their entries parses nothing.
        $reflection = new \ReflectionClass(YamlNode::class);
        $path = [];
        $child = $this;
        foreach ($ancestors as $ancestor) {
            if (
                $ancestor instanceof YamlMapping
                || $ancestor instanceof YamlFlowMapping
                || $ancestor instanceof YamlSequence
                || $ancestor instanceof YamlFlowSequence
            ) {
                foreach ($ancestor->data as $position => $entry) {
                    if (
                        $entry === $child
                        || (
                            !$reflection->isUninitializedLazyObject($entry)
                            && $reflection->initializeLazyObject($entry) === $child
                        )
                    ) {
                        array_unshift($path, $position);
                    }
                }
            }

            $child = $ancestor;
        }

        // An alias as key comes in front of the value of its pair
        $pair = $this->parent;
        $isKey = ($pair instanceof YamlMappingKeyValuePair || $pair instanceof YamlFlowMappingKeyValuePair)
            && $pair->keyAlias === $this;

        // The lookup parses the branches that may hold the anchor, so a parse error from YAML the caller never asked
        // for can surface here. The wrapper names the alias, so the message does not look like a stray error about
        // unrelated YAML.
        try {
            $anchoredNode = $document->findAnchoredNode($this->name, $path, $isKey);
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
