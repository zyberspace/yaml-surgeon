<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\Directive;

class DirectiveDumper implements DirectiveDumperInterface
{
    use WriteCommentsTrait;

    public function dump(Directive $directive): string
    {
        $yaml = str_repeat("\n", $directive->blankLinesBefore);
        if ($directive->lineComment !== null) {
            $yaml .= $this->writeLineComment($directive->lineComment, 0);
        }
        $yaml .= $directive->text;
        if ($directive->trailingComment !== null) {
            $yaml .= $this->writeTrailingComment($directive->trailingComment, \strlen($directive->text));
        }

        return $yaml."\n";
    }
}
