<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * The source form of a number, following the YAML 1.2.2 core schema (spec section 10.3.2).
 */
enum NumberType
{
    /**
     * A base 10 integer, like `1`, `-1` or `1_000`.
     */
    case INTEGER;

    /**
     * An octal integer, like `0o14`.
     */
    case OCTAL;

    /**
     * A hexadecimal integer, like `0x1A`.
     */
    case HEXADECIMAL;

    /**
     * A base 10 float without an exponent, like `1.5`, `.5` or `1.`.
     */
    case FLOAT;

    /**
     * A base 10 float with an exponent, like: `1e3`, `1E3`, `1.5e3`, `1e-3`, `1_0e3`.
     */
    case EXPONENTIAL;

    /**
     * `.inf`.
     */
    case INFINITY;

    /**
     * `.nan`.
     */
    case NOT_A_NUMBER;
}
