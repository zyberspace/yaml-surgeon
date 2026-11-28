<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlString;

/**
 * Writes the text of a scalar as a block scalar below its tag, as in `!!float |` over `  1.5`. The {@see YamlString}
 * dumper of the collection writes it, the comment behind the header included.
 */
trait WriteBlockScalarTrait
{
    /**
     * @return iterable<string>
     *
     * @throws DumperException When the node dumper collection is not set.
     */
    private function writeBlockScalar(
        string $text,
        StringFormat $format,
        ?TrailingComment $trailingComment,
        DumpOptions $options,
        int $indent,
        int $column,
    ): iterable {
        if ($this->nodeDumpers === null) {
            throw new DumperException(\sprintf(
                '%s requires the node dumper collection to be set.',
                new \ReflectionClass($this)->getShortName(),
            ));
        }

        // The body ends in a line break, unless the chomping strips it
        $body = $text;
        if ($text !== '' && $format->chomping !== ChompingIndicator::STRIP) {
            $body .= "\n";
        }

        yield from $this->nodeDumpers->getDumper(YamlString::class)->dump(
            new YamlString($body, format: $format, trailingComment: $trailingComment),
            $options,
            $indent,
            $column,
        );
    }
}
