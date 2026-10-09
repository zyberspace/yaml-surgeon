<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * The line break a file is written with. Each case holds the bytes of the line break.
 */
enum LineBreak: string
{
    /**
     * A line feed, as on Linux and macOS.
     */
    case LF = "\n";

    /**
     * A carriage return followed by a line feed, as on Windows.
     */
    case CRLF = "\r\n";
}
