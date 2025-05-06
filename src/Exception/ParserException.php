<?php

declare(strict_types=1);

namespace YamlSurgeon\Exception;

use YamlSurgeon\YamlReference;

class ParserException extends YamlSurgeonException
{
    public function __construct(
        string $message,
        public readonly ?YamlReference $yaml = null,
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        if ($this->yaml !== null) {
            $message .= PHP_EOL.'"""'.PHP_EOL;
            foreach ($this->yaml->lines() as $line) {
                $message .= $line;
            }
            $message .= '"""';
        }

        parent::__construct($message, $code, $previous);
    }
}
