<?php

declare(strict_types=1);

namespace YamlSurgeon\Node;

use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\YamlReference;

/**
 * @template-extends YamlNode<string>
 */
class YamlString extends YamlNode
{
    public StringFormat $format {
        set {
            $this->format = $value;

            $this->markAsChanged();
        }
    }

    public string $dataOnly {
        get => $this->data;
    }

    public function __construct(
        string $data,
        StringFormat $format = new StringFormat(),
        ?Comment $lineComment = null,
        ?Comment $trailingComment = null,
        ?YamlNode $parent = null,
        ?YamlReference $yaml = null,
    ) {
        // Set the initial format without marking the node as changed
        $reflection = new \ReflectionClass($this);
        $reflection->getProperty('format')->setRawValue($this, $format);

        parent::__construct($data, $lineComment, $trailingComment, $parent, $yaml);
    }

    protected function guardData(mixed $data): void
    {
        if (!\is_string($data)) {
            throw new \InvalidArgumentException('YamlString data must be a string');
        }
    }

    /**
     * Switches the quoting to one that can write the new string. A plain `true` reads as a boolean, and single quotes
     * can not escape a line break. A block scalar gets the header the new string needs.
     *
     * @param string $newData
     */
    protected function fitFormatToData(mixed $oldData, mixed $newData): void
    {
        $format = $this->format->withType($this->findFittingType($newData));
        if ($format->type !== StringType::LITERAL && $format->type !== StringType::FOLDED) {
            new \ReflectionProperty($this, 'format')->setRawValue($this, $format);

            return;
        }

        // Mid-file, only `-` drops the last line break and only `+` keeps more than one. The empty string reads back
        // the same under every chomping.
        $trailingLineBreaks = \strlen($newData) - \strlen(rtrim($newData, "\n"));
        $chomping = match (true) {
            $newData === '' => $format->chomping,
            $trailingLineBreaks === 0 => ChompingIndicator::STRIP,
            $trailingLineBreaks > 1 => ChompingIndicator::KEEP,
            $format->chomping === ChompingIndicator::STRIP => ChompingIndicator::CLIP,
            default => $format->chomping,
        };

        // A first line that starts with a space would count its space as indentation. The indicator is at least 1,
        // because `|0` means no indicator.
        $indentationIndicator = $format->indentationIndicator;
        if (preg_match('/^\n* /', $newData) === 1 && ($indentationIndicator ?? 0) === 0) {
            $indentationIndicator = max(1, $format->bodyIndentation ?? 2);
        }

        $writesBothIndicators = $chomping !== ChompingIndicator::CLIP && $indentationIndicator !== null;
        new \ReflectionProperty($this, 'format')->setRawValue($this, new StringFormat(
            type: $format->type,
            chomping: $chomping,
            indentationIndicator: $indentationIndicator,
            chompingBeforeIndentation: $writesBothIndicators ? $format->chompingBeforeIndentation ?? false : null,
            bodyIndentation: $format->bodyIndentation,
            lineBreakColumn: $format->lineBreakColumn,
        ));
    }

    /**
     * Switches the quoting when the string can not be written below its new parent the way it is. A plain `a, b` is
     * two entries in a flow collection, and a block scalar can not be written there at all.
     */
    protected function onParentChanged(): void
    {
        $type = $this->findFittingType($this->data);
        if ($type !== $this->format->type) {
            $this->format = $this->format->withType($type);
        }
    }

    private function findFittingType(string $data): StringType
    {
        // Only double quotes can escape a control character or a line break
        $needsEscaping = preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $data) === 1;
        $isInFlowCollection = $this->parent instanceof YamlFlowSequenceItem
            || $this->parent instanceof YamlFlowMappingKeyValuePair;

        return match ($this->format->type) {
            StringType::PLAIN => match (true) {
                $needsEscaping => StringType::DOUBLE_QUOTED,
                $this->canBePlain($data) => StringType::PLAIN,
                default => StringType::SINGLE_QUOTED,
            },
            StringType::SINGLE_QUOTED => $needsEscaping ? StringType::DOUBLE_QUOTED : StringType::SINGLE_QUOTED,
            StringType::DOUBLE_QUOTED => StringType::DOUBLE_QUOTED,

            // A block scalar has no spelling in a flow collection and can not escape a control character
            StringType::LITERAL, StringType::FOLDED => match (true) {
                $isInFlowCollection, preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $data) === 1 => StringType::DOUBLE_QUOTED,
                default => $this->format->type,
            },
        };
    }

    /**
     * Tells whether the string reads back as itself without quotes. A string that would read as another type, or
     * whose characters would start a structure or a comment, needs quotes.
     */
    private function canBePlain(string $string): bool
    {
        if ($string === '' || trim($string, ' ') !== $string) {
            return false;
        }

        if (str_contains('[]{},#&*!|>\'"%@`', $string[0])) {
            return false;
        }

        // `-`, `?` and `:` start a structure only when a space or nothing follows them
        if (preg_match('/^[-?:](?: |$)/', $string) === 1) {
            return false;
        }

        if (str_starts_with($string, '---') || str_starts_with($string, '...')) {
            return false;
        }

        if (str_contains($string, ': ') || str_ends_with($string, ':') || str_contains($string, ' #')) {
            return false;
        }

        // Inside a flow collection a comma or a bracket ends a plain scalar, and a colon opens a quoted one behind it
        $isInFlowCollection = $this->parent instanceof YamlFlowSequenceItem
            || $this->parent instanceof YamlFlowMappingKeyValuePair;
        if ($isInFlowCollection && preg_match('/[\[\]{},]|:[\'"]/', $string) === 1) {
            return false;
        }

        if (\in_array(strtolower($string), ['~', 'null', 'true', 'false', '.inf', '+.inf', '-.inf', '.nan'], true)) {
            return false;
        }

        return preg_match(YamlNumberParser::FLOAT_PATTERN, $string) !== 1
            && preg_match(YamlNumberParser::OCTAL_PATTERN, $string) !== 1
            && preg_match(YamlNumberParser::HEXADECIMAL_PATTERN, $string) !== 1;
    }
}
