<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Records the source form of a number, following the YAML 1.2.2 core schema (spec section 10.3.2).
 */
enum NumberType
{
    /**
     * A base 10 integer, such as `1`, `-1` or `1_000`.
     */
    case INTEGER;

    /**
     * An octal integer, such as `0o14`.
     */
    case OCTAL;

    /**
     * A hexadecimal integer, such as `0x1A`.
     */
    case HEXADECIMAL;

    /**
     * A base 10 float without an exponent, such as `1.5`, `.5` or `1.`.
     */
    case FLOAT;

    /**
     * A base 10 float with an exponent, such as `1e3`, `1E3`, `1.5e3`, `1e-3` or `1_0e3`.
     */
    case EXPONENTIAL;

    /**
     * Infinity, written as `.inf`.
     */
    case INFINITY;

    /**
     * Not a number, written as `.nan`.
     */
    case NOT_A_NUMBER;
}
