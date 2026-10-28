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
    public ?Comment $startMarkerLineComment {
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
    public ?Comment $startMarkerTrailingComment {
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
    public ?Comment $closingComment {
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
    public ?Comment $endMarkerTrailingComment {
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
    public ?Comment $endMarkerClosingComment {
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
     * Holds every anchored node found so far, indexed by the anchor name, with the latest definition first.
     *
     * Filled by {@see self::discoverAnchors()}.
     *
     * @var array<string, list<YamlNode<mixed>>>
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
        ?Comment $startMarkerLineComment = null,
        bool $hasStartMarker = false,
        ?Comment $startMarkerTrailingComment = null,
        ?Comment $closingComment = null,
        bool $hasEndMarker = false,
        ?Comment $endMarkerTrailingComment = null,
        ?Comment $endMarkerClosingComment = null,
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
     * @return null|YamlNode<mixed>
     */
    public function findAnchoredNode(string $name, int $beforeOffset): ?YamlNode
    {
        if (!isset($this->anchors[$name])) {
            $this->discoverAnchors($name);
        }

        foreach ($this->anchors[$name] as $anchoredNode) {
            // @phpstan-ignore property.nonObject (All nodes in this list have an anchor)
            if ($anchoredNode->anchor->start > $beforeOffset) {
                continue;
            }

            return $anchoredNode;
        }

        return null;
    }

    /**
     * Resets discovery for the passed anchor names. Called when a node's anchor changes, with both its old and new
     * name.
     */
    public function forgetAnchors(string ...$names): void
    {
        foreach ($names as $name) {
            unset($this->anchors[$name]);
        }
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
            [, $name, $parameter] = $matches;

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
     * @throws \InvalidArgumentException When the document has no `---` line, but has directives, or comments, blank
     *                                   lines or spaces that only exist around a `---` line.
     */
    private function guardStartMarker(
        bool $hasStartMarker,
        array $directives,
        ?Comment $startMarkerLineComment,
        ?Comment $startMarkerTrailingComment,
        DocumentFormat $format,
    ): void {
        if (
            !$hasStartMarker
            && (
                $directives !== []
                || $startMarkerLineComment !== null
                || $startMarkerTrailingComment !== null
                || $format->blankLinesBeforeStartMarker !== ''
                || $format->whitespaceBehindStartMarker !== ''
            )
        ) {
            throw new \InvalidArgumentException(
                'A YamlDocument without a "---" line can not have directives, nor comments, blank lines or spaces '
                .'around that line.',
            );
        }
    }

    /**
     * @throws \InvalidArgumentException When the document has no `...` line, but has comments or blank lines that
     *                                   only exist around a `...` line.
     */
    private function guardEndMarker(
        bool $hasEndMarker,
        ?Comment $endMarkerTrailingComment,
        ?Comment $endMarkerClosingComment,
        DocumentFormat $format,
    ): void {
        if (
            !$hasEndMarker
            && (
                $endMarkerTrailingComment !== null
                || $endMarkerClosingComment !== null
                || $format->blankLinesBehindEndMarker !== ''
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
            $this->anchors[$name][] = $this->data;
        }

        $this->collectAnchors($this->data, $name);
    }

    /**
     * @param YamlNode<mixed> $node
     */
    private function collectAnchors(YamlNode $node, string $name): void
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
        foreach ($node->data as $entry) {
            $child = $entry->value;
            if ($child->anchor?->name === $name) {
                array_unshift($this->anchors[$name], $child);
            }

            if ($child instanceof PossibleAnchorsInterface && \in_array($name, $child->possibleAnchors, true)) {
                $this->collectAnchors($child, $name);
            }
        }
    }
}
