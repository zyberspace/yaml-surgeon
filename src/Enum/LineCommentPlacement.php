<?php

declare(strict_types=1);

namespace YamlSurgeon\Enum;

/**
 * Where the comment lines of a value stand, relative to its entry and to its anchor and tag.
 */
enum LineCommentPlacement
{
    /**
     * In front of the entry, above the key, the "-" or the flow entry.
     *
     * ```
     * # Shop name
     * name: !t Acme Shop
     * ```
     *
     * ```
     * # Default
     * - en
     * ```
     *
     * ```
     * [
     *   # Default
     *   en,
     * ]
     * ```
     */
    case IN_FRONT_OF_ENTRY;

    /**
     * Behind the key, the "-", the `---` or the colon, in front of the anchor and the tag.
     *
     * ```
     * api_key:
     *   # API key
     *   !vault prod/api_key
     * ```
     *
     * ```
     * -
     *   # Default
     *   !locale en
     * ```
     *
     * The parser records this case for comment lines behind a key without properties, so a tag added later goes
     * between the comment and the value.
     *
     * ```
     * name:
     *   # Shop name
     *   Acme Shop
     * ```
     */
    case IN_FRONT_OF_PROPERTIES;

    /**
     * Behind the anchor and the tag, in front of the value.
     *
     * ```
     * api_key: !vault
     *   # API key
     *   prod/api_key
     * ```
     *
     * ```
     * - &default # Default
     *   en
     * ```
     *
     * ```
     * [!vault
     *   # API key
     *   prod/api_key]
     * ```
     */
    case BEHIND_PROPERTIES;
}
