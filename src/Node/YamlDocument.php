<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<YamlNode<mixed>, DocumentFormat>
 *
 * @template-implements \ArrayAccess<int|string, YamlNode<mixed>>
 */
class YamlDocument extends YamlNode implements \ArrayAccess
{
    use ForwardingArrayAccessTrait;

    /**
     * Holds the directives above the `---` line, in the order written, such as `%YAML 1.2`.
     *
     * @var list<Directive>
     */
    public array $directives {
        set {
            $this->guardDirectives($value);
            $this->guardStartMarker(
                $this->hasStartMarker,
                $value,
                $this->startMarkerLineComment,
                $this->startMarkerTrailingComment,
                $this->format,
            );

            $this->directives = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the comment lines directly above the `---` line, such as `# Production settings` of
     * `# Production settings` over `---`. Above the first directive they belong to the directive.
     */
    public ?LineComment $startMarkerLineComment {
        set {
            $this->guardStartMarker(
                $this->hasStartMarker,
                $this->directives,
                $value,
                $this->startMarkerTrailingComment,
                $this->format,
            );

            $this->startMarkerLineComment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Whether the document starts with a `---` line. A document needs one for its directives, and the first document
     * of a file can leave it out.
     */
    public bool $hasStartMarker {
        set {
            $this->guardStartMarker(
                $value,
                $this->directives,
                $this->startMarkerLineComment,
                $this->startMarkerTrailingComment,
                $this->format,
            );

            $this->hasStartMarker = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the comment behind `---` on its line, such as `# main` of `--- # main`.
     */
    public ?TrailingComment $startMarkerTrailingComment {
        set {
            $this->guardStartMarker(
                $this->hasStartMarker,
                $this->directives,
                $this->startMarkerLineComment,
                $value,
                $this->format,
            );

            $this->startMarkerTrailingComment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the comment lines behind the root node, such as `# end` of `[1, 2]` over `# end`, or of `a: 1` over
     * `# end`.
     */
    public ?LineComment $closingComment {
        set {
            $this->closingComment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Whether the document ends with a `...` line.
     */
    public bool $hasEndMarker {
        set {
            $this->guardEndMarker(
                $value,
                $this->endMarkerTrailingComment,
                $this->endMarkerClosingComment,
                $this->format,
            );

            $this->hasEndMarker = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the comment behind `...` on its line, such as `# end` of `... # end`.
     */
    public ?TrailingComment $endMarkerTrailingComment {
        set {
            $this->guardEndMarker($this->hasEndMarker, $value, $this->endMarkerClosingComment, $this->format);

            $this->endMarkerTrailingComment = $value;

            $this->markAsChanged();
        }
    }

    /**
     * Holds the comment lines behind the `...` line of the last document, such as `# Generated` of `...` over
     * `# Generated`. Behind any other document they belong to the document that follows.
     */
    public ?LineComment $endMarkerClosingComment {
        set {
            $this->guardEndMarker($this->hasEndMarker, $this->endMarkerTrailingComment, $value, $this->format);

            $this->endMarkerClosingComment = $value;

            $this->markAsChanged();
        }
    }

    public string $raw {
        get => (string) $this->yaml;
    }

    public mixed $dataOnly {
        get => $this->data->dataOnly;
    }

    /**
     * Counts the changes to the root node and to every node below it. An alias looks its anchor up again when the
     * number has changed since its last lookup.
     */
    public private(set) int $revision = 0;

    /**
     * Holds every anchored node found since the last change, indexed by the anchor name, with the latest definition
     * first. Each node comes with its path, as {@see self::findAnchoredNode()} describes it.
     *
     * Filled by {@see self::discoverAnchors()}.
     *
     * @var array<string, list<array{0: list<int>, 1: YamlNode<mixed>}>>
     */
    private array $anchors = [];

    /**
     * @param YamlNode<mixed> $data
     * @param list<Directive> $directives
     *
     * @throws \InvalidArgumentException On directives that can not share one document, or on comments and blank lines
     *                                   of a marker the document does not have.
     */
    public function __construct(
        YamlNode $data = new YamlNull(),
        DocumentFormat $format = new DocumentFormat(),
        array $directives = [],
        ?LineComment $startMarkerLineComment = null,
        bool $hasStartMarker = false,
        ?TrailingComment $startMarkerTrailingComment = null,
        ?LineComment $closingComment = null,
        bool $hasEndMarker = false,
        ?TrailingComment $endMarkerTrailingComment = null,
        ?LineComment $endMarkerClosingComment = null,
        ?YamlDocumentCollection $parent = null,
        ?YamlReference $yaml = null,
    ) {
        $this->guardDirectives($directives);

        // Set the initial values without marking the node as changed. The parent constructor guards them together
        // with the format.
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('directives')->setRawValue($this, $directives);
        $reflection->getProperty('startMarkerLineComment')->setRawValue($this, $startMarkerLineComment);
        $reflection->getProperty('hasStartMarker')->setRawValue($this, $hasStartMarker);
        $reflection->getProperty('startMarkerTrailingComment')->setRawValue($this, $startMarkerTrailingComment);
        $reflection->getProperty('closingComment')->setRawValue($this, $closingComment);
        $reflection->getProperty('hasEndMarker')->setRawValue($this, $hasEndMarker);
        $reflection->getProperty('endMarkerTrailingComment')->setRawValue($this, $endMarkerTrailingComment);
        $reflection->getProperty('endMarkerClosingComment')->setRawValue($this, $endMarkerClosingComment);

        parent::__construct($data, $format, parent: $parent, yaml: $yaml);
    }

    /**
     * Returns the last node with the anchor that comes before the passed path.
     *
     * @param list<int> $path  The position of each entry on the way from the root node down to the alias, so `[1, 0]`
     *                         is the first entry in the value of the second entry of the root node.
     * @param bool      $isKey Whether the alias is the key of the entry the path ends in. The value of that entry comes
     *                         behind the key, so its anchor is skipped.
     *
     * @return null|YamlNode<mixed>
     */
    public function findAnchoredNode(string $name, array $path, bool $isKey): ?YamlNode
    {
        if (!isset($this->anchors[$name])) {
            $this->discoverAnchors($name);
        }

        foreach ($this->anchors[$name] as [$anchorPath, $anchoredNode]) {
            foreach ($anchorPath as $level => $position) {
                if (!isset($path[$level]) || $position > $path[$level]) {
                    continue 2;
                }

                if ($position < $path[$level]) {
                    return $anchoredNode;
                }
            }

            if ($isKey && \count($anchorPath) === \count($path)) {
                continue;
            }

            // The anchored node holds the alias, and its anchor is written in front of it
            return $anchoredNode;
        }

        return null;
    }

    protected function guardData(mixed $data): void
    {
        if (!$data instanceof YamlNode) {
            throw new \InvalidArgumentException('YamlDocument data must be an a YamlNode.');
        }
    }

    protected function guardFormat(object $format): void
    {
        if (!$format instanceof DocumentFormat) {
            throw new \InvalidArgumentException('YamlDocument format must be a DocumentFormat.');
        }

        $this->guardStartMarker(
            $this->hasStartMarker,
            $this->directives,
            $this->startMarkerLineComment,
            $this->startMarkerTrailingComment,
            $format,
        );
        $this->guardEndMarker(
            $this->hasEndMarker,
            $this->endMarkerTrailingComment,
            $this->endMarkerClosingComment,
            $format,
        );
    }

    /**
     * @param YamlNode<mixed> $oldData
     * @param YamlNode<mixed> $newData
     */
    protected function onDataChanged(mixed $oldData, mixed $newData): void
    {
        $this->adoptChild($newData);

        $this->revision++;
        $this->anchors = [];
    }

    protected function onChildNodeChanged(): void
    {
        $this->revision++;
        $this->anchors = [];
    }

    /**
     * @param list<Directive> $directives
     *
     * @throws \InvalidArgumentException On directives that YAML 1.2.2 section 6.8.1 and 6.8.2 forbid in one document.
     */
    private function guardDirectives(array $directives): void
    {
        $hasYamlDirective = false;
        $tagHandles = [];
        foreach ($directives as $directive) {
            preg_match('/%(\S*) *(\S*)/', $directive->text, $matches);
            $name = $matches[1] ?? '';
            $parameter = $matches[2] ?? '';

            if ($name === 'YAML') {
                if ($hasYamlDirective) {
                    throw new \InvalidArgumentException('A YamlDocument can not have more than one %YAML directive.');
                }

                if (explode('.', $parameter)[0] !== '1') {
                    throw new \InvalidArgumentException(\sprintf(
                        'A YamlDocument can not have the directive "%s", because YAML Surgeon reads YAML 1 only.',
                        $directive->text,
                    ));
                }

                $hasYamlDirective = true;
            }

            if ($name === 'TAG') {
                if (isset($tagHandles[$parameter])) {
                    throw new \InvalidArgumentException(\sprintf(
                        'A YamlDocument can not have more than one %%TAG directive for the handle "%s".',
                        $parameter,
                    ));
                }

                $tagHandles[$parameter] = $directive;
            }
        }
    }

    /**
     * @param list<Directive> $directives
     *
     * @throws \InvalidArgumentException When the document has no `---` line, but has directives, or comments or blank
     *                                   lines that only exist around a `---` line.
     */
    private function guardStartMarker(
        bool $hasStartMarker,
        array $directives,
        ?LineComment $startMarkerLineComment,
        ?TrailingComment $startMarkerTrailingComment,
        DocumentFormat $format,
    ): void {
        if (
            !$hasStartMarker
            && (
                $directives !== []
                || $startMarkerLineComment !== null
                || $startMarkerTrailingComment !== null
                || $format->blankLinesBeforeStartMarker !== 0
            )
        ) {
            throw new \InvalidArgumentException(
                'A YamlDocument without a "---" line can not have directives, nor comments or blank lines around that '
                .'line.',
            );
        }
    }

    /**
     * @throws \InvalidArgumentException When the document has no `...` line, but has comments or blank lines that
     *                                   only exist around a `...` line.
     */
    private function guardEndMarker(
        bool $hasEndMarker,
        ?TrailingComment $endMarkerTrailingComment,
        ?LineComment $endMarkerClosingComment,
        DocumentFormat $format,
    ): void {
        if (
            !$hasEndMarker
            && (
                $endMarkerTrailingComment !== null
                || $endMarkerClosingComment !== null
                || $format->blankLinesBehindEndMarker !== 0
            )
        ) {
            throw new \InvalidArgumentException(
                'A YamlDocument without a "..." line can not have comments or blank lines behind that line.',
            );
        }
    }

    /**
     * Walks the whole document in search of the anchors with the wanted name, of which there may be several. It uses
     * {@see PossibleAnchorsInterface::$possibleAnchors} to skip parsing the branches that can not define the anchor.
     */
    private function discoverAnchors(string $name): void
    {
        $this->anchors[$name] = [];

        // Check the root node first, because its anchor comes before every anchor below it
        if ($this->data->anchor?->name === $name) {
            $this->anchors[$name][] = [[], $this->data];
        }

        $this->collectAnchors($this->data, $name, []);
    }

    /**
     * @param YamlNode<mixed> $node
     * @param list<int>       $path
     */
    private function collectAnchors(YamlNode $node, string $name, array $path): void
    {
        if (
            !$node instanceof YamlMapping
            && !$node instanceof YamlFlowMapping
            && !$node instanceof YamlSequence
            && !$node instanceof YamlFlowSequence
        ) {
            return;
        }

        // The walk reads the entries and does not iterate the node. Iterating a mapping reads the keys of its merge
        // keys, so it would read aliases, start a second walk and find the merged nodes a second time.
        foreach ($node->data as $position => $entry) {
            // An alias of a key reads a copy of it, because a key is no node
            if ($entry instanceof YamlFlowMappingKeyValuePair && $entry->keyAnchor?->name === $name) {
                $key = $entry->key;
                array_unshift(
                    $this->anchors[$name],
                    [[...$path, $position], \is_int($key) ? new YamlNumber($key) : new YamlString($key)],
                );
            }

            $child = $entry->value;
            if ($child->anchor?->name === $name) {
                array_unshift($this->anchors[$name], [[...$path, $position], $child]);
            }

            if (
                $child instanceof PossibleAnchorsInterface
                && (
                    // An edit may have added an anchor that the possible names don't list
                    $child->wasChanged
                    // A node built in code has no possible names
                    || $child->yaml === null
                    // The parser saw the name in the YAML of the node
                    || \in_array($name, $child->possibleAnchors, true)
                )
            ) {
                $this->collectAnchors($child, $name, [...$path, $position]);
            }
        }
    }
}
