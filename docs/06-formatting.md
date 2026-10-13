# Formatting

1. [Reading and Changing a Format](#reading-and-changing-a-format)
2. [Creating a Format](#creating-a-format)
3. [Strings](#strings)
   1. [Block Scalars](#block-scalars)
   2. [Plain and Quoted Strings over Several Lines](#plain-and-quoted-strings-over-several-lines)
4. [Numbers](#numbers)
5. [Booleans](#booleans)
6. [Nulls](#nulls)
7. [Collections](#collections)
   1. [Block Collections](#block-collections)
   2. [Flow Collections](#flow-collections)
8. [Keys and Entries](#keys-and-entries)
9. [Spellings YAML Surgeon Does Not Keep](#spellings-yaml-surgeon-does-not-keep)
10. [Learn More](#learn-more)

Every node has a **format**, an object that records how the node's value is written in the file. The same string can
be written as `Acme Shop`, `'Acme Shop'` or `"Acme Shop"`, and the format of the node says which one.

You need this page only when you want to choose the style of a value yourself. When you change a value or add a new
one, YAML Surgeon picks a style that fits, as [Editing YAML](02-editing.md) shows.

## Reading and Changing a Format

Read the format from the `format` property of the node. The examples on this page edit the `config/shop.yaml` file
from [Editing YAML](02-editing.md), and `$config` is its first document:

```php
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Parser;

$config = new Parser()->parseFile('config/shop.yaml')[0];
$name = $config['shop']['name'];    // name: Acme Shop

$name->format->type;                // StringType::PLAIN
```

The properties of a format are read-only, and writing one throws an `\Error`. To change a format, call one of its
`withX()` methods, which returns a copy with one property changed, and assign the copy to the node:

```php
$name->format = $name->format->withType(StringType::SINGLE_QUOTED);
```

```diff
-  name: Acme Shop    # shown in the page title
+  name: 'Acme Shop'    # shown in the page title
```

Assigning a format marks the node as changed, so the dumper writes the node again from its value and its new format
instead of copying it from the file.

Each node takes only its own format class. Assigning a `NullFormat` to a `YamlString` throws an
`\InvalidArgumentException` with the message `YamlString format must be a StringFormat.`

> [!WARNING]
> YAML Surgeon doesn't check a format you assign against the value of the node. If you give a `YamlString` with the
> text `true` the type `StringType::PLAIN`, YAML Surgeon writes `true`, and YAML reads that back as a boolean.

## Creating a Format

A format takes no constructor arguments, so `new StringFormat()` creates a format with the default values. Chain the
`withX()` methods to set its properties:

```php
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Format\StringFormat;

$format = new StringFormat()
    ->withType(StringType::LITERAL)
    ->withChomping(ChompingIndicator::STRIP);
```

The formats live in the `YamlSurgeon\Format` namespace and the enums they use in `YamlSurgeon\Enum`.

Call `withType()` first, because it changes the other properties so that they fit the new type. The other `withX()`
methods leave the type alone. They throw an `\InvalidArgumentException` when the new value can't be written with the
other properties. In the example above, `withChomping()` alone would throw, because a new format is plain and a plain
string has no chomping. The message is `StringFormat $chomping must be null when $type is PLAIN.` A few `withX()`
methods change a second property instead of throwing, and the sections below name them.

## Strings

A `YamlString` has a `StringFormat`. Its `type` is one of the `StringType` cases:

| `type`            | Written as                        | When you need it                                                                |
| ----------------- | --------------------------------- | ------------------------------------------------------------------------------- |
| `PLAIN` (default) | `Acme Shop`                       | Text that means the same without quotes.                                        |
| `SINGLE_QUOTED`   | `'Acme Shop'`                     | Text such as `true`, `42` or `a: b`, which means something else without quotes. |
| `DOUBLE_QUOTED`   | `"Acme\nShop"`                    | Text with a line break or a control character, which needs double quotes.       |
| `LITERAL`         | <pre>\|<br>  Acme<br>  Shop</pre> | Text over several lines, with every line break kept.                            |
| `FOLDED`          | <pre>><br>  Acme<br>  Shop</pre>  | Long text over several lines, read as one line.                                 |

To choose the quotes of a new string, pass a `StringFormat` to its constructor as the named argument `format`:

```php
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlString;

$config['shop']['slogan'] = new YamlString(
    'Tools for people who build things',
    format: new StringFormat()->withType(StringType::SINGLE_QUOTED),
);
```

```yaml
  slogan: 'Tools for people who build things'
```

When you create a string, add it to a collection or change its value, YAML Surgeon adds the quotes the string needs,
whatever its format says. A plain `true` gets single quotes, and a plain or single-quoted string with a line break
gets double quotes. YAML Surgeon never removes quotes, so the `slogan` above keeps its single quotes.

### Block Scalars

A **block scalar** writes a string over several lines below its key. `LITERAL` keeps each line break, and `FOLDED`
breaks long text into lines that YAML joins again with spaces:

```php
$motd = new StringFormat()->withType(StringType::LITERAL);
$config['motd'] = new YamlString("Welcome to the Acme shop.\nOrders ship within two days.\n", format: $motd);

$about = new StringFormat()->withType(StringType::FOLDED)->withLineBreakColumn(80);
$config['about'] = new YamlString(
    "Acme sells tools for people who build things with their own hands, from hammers to laser cutters.\n",
    format: $about,
);
```

```yaml
motd: |
  Welcome to the Acme shop.
  Orders ship within two days.
about: >
  Acme sells tools for people who build things with their own hands, from
  hammers to laser cutters.
```

These properties of `StringFormat` apply to block scalars:

- `chomping` (`?ChompingIndicator`, default `null`): Says what happens to the line breaks at the end of the text.
  `CLIP` keeps one (`|`), `STRIP` keeps none (`|-`) and `KEEP` keeps all of them (`|+`). `withType()` sets it to
  `CLIP` when a plain or quoted string becomes a block scalar, and to `null` when a block scalar becomes a plain or
  quoted string.
- `indentationIndicator` (`?int`, default `null`): Writes a number behind the `|` or `>`, as in `|2`. YAML needs it
  when the text starts with a space.
- `chompingBeforeIndentation` (`?bool`, default `null`): Writes the chomping indicator in front of the number, as in
  `|-2`, when it is `true`, and behind it, as in `|2-`, when it is `false`. `withChomping()` and
  `withIndentationIndicator()` set it to `false` when the header starts to write both indicators, and to `null` when it
  stops.
- `bodyIndentation` (`?int`, default `null`): Sets the number of spaces in front of each line, counted from the key or
  the `-` that holds the string. `null` writes 2 spaces. When `indentationIndicator` holds a number, that number wins.
- `lineBreakColumn` (`?int`, default `null`): Sets the column a `FOLDED` string breaks its lines at. `null` keeps each
  line of the text on one line. The parser sets it to `80` when every line of the string fits into 80 columns, and to
  `120` otherwise. When you change the value, YAML Surgeon breaks the new text into lines at that column. A `LITERAL`
  string keeps its own line breaks, so `withLineBreakColumn()` throws for it unless you pass `null`.

When you create a block scalar or set its value later, YAML Surgeon picks the `chomping` that matches the end of the
text. It switches to `STRIP` for text without a line break at the end and to `KEEP` for text that ends in more than
one. When the text starts with a space, YAML Surgeon sets the `indentationIndicator` as well.

### Plain and Quoted Strings over Several Lines

A plain or quoted string can continue on the lines below its key, too. Give it a `lineBreakColumn` to break a long
text into lines:

```php
$config['description'] = new YamlString(
    'Acme sells tools for people who build things with their own hands, from hammers to laser cutters.',
    format: new StringFormat()->withLineBreakColumn(80),
);
```

```yaml
description: Acme sells tools for people who build things with their own hands,
  from hammers to laser cutters.
```

YAML joins the lines again with a space, so the value stays the same. Two properties of `StringFormat` set these
lines:

- `lineBreakColumn` (`?int`, default `null`): Works as for a `FOLDED` string. The parser sets it only for a string
  that spans lines, and keeps it `null` for a string on one line.
- `continuationIndent` (`?int`, default `null`): Sets the number of spaces in front of every line after the first,
  counted from the key or the `-` that holds the string. `null` writes 2 spaces. A block scalar has no such lines, so
  `withContinuationIndent()` throws for it unless you pass `null`.

## Numbers

A `YamlNumber` has a `NumberFormat`. Its `type` chooses how the number is written:

```php
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\YamlNumber;

$hexadecimal = new NumberFormat()->withType(NumberType::HEXADECIMAL)->withLetterCase(LetterCase::UPPERCASE);
$config['color'] = new YamlNumber(255, format: $hexadecimal);

$config['max_weight'] = new YamlNumber(1500.0, format: new NumberFormat()->withType(NumberType::EXPONENTIAL));
$config['max_products'] = new YamlNumber(1000000, format: new NumberFormat()->withSplitByUnderscore(true));
```

```yaml
color: 0xFF
max_weight: 1.5e3
max_products: 1_000_000
```

`NumberFormat` has these properties:

- `type` (`NumberType`, default `INTEGER`): Chooses `INTEGER` (`42`), `FLOAT` (`1.5`), `EXPONENTIAL` (`1.5e3`),
  `HEXADECIMAL` (`0xff`), `OCTAL` (`0o755`), `INFINITY` (`.inf`) or `NOT_A_NUMBER` (`.nan`).
- `sign` (`NumberSign`, default `NONE`): Chooses `NONE` (`5`), `POSITIVE` (`+5`) or `NEGATIVE` (`-5`). `withType()`
  sets it to `NONE` for `HEXADECIMAL`, `OCTAL` and `NOT_A_NUMBER`, which take no sign.
- `splitByUnderscore` (`bool`, default `false`): Splits the digits into groups of three, as in `1_000_000`, or of
  four for a hexadecimal number, as in `0xff_ffff`. `withType()` sets it to `false` for `INFINITY` and
  `NOT_A_NUMBER`, which have no digits.
- `letterCase` (`?LetterCase`, default `null`): Writes the letters of `0xff`, `1e3` or `.inf` in `LOWERCASE`,
  `UPPERCASE` (`0xFF`) or `CAPITALIZED` (`.Inf`). Only `.Inf` and `.NaN` have a `CAPITALIZED` spelling. `withType()`
  sets a casing for the types with letters and `null` for the others.
- `exponentSign` (`?NumberSign`, default `null`): Writes the sign of the exponent, as in `1e+3`. `withType()` sets it
  to `NONE` for `EXPONENTIAL` and to `null` for the other types.

The type decides whether YAML reads an `int` or a `float`. When you create a number or set its value, YAML Surgeon
changes the type and the sign to fit the value, so a float under the type `INTEGER` gets the type `FLOAT`. Set the type
yourself when you want another style for the value, such as `EXPONENTIAL` or `HEXADECIMAL`.

## Booleans

A `YamlBoolean` has a `BooleanFormat` with one property, `letterCase`:

```php
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Node\YamlBoolean;

$config['debug'] = new YamlBoolean(true, format: new BooleanFormat()->withLetterCase(LetterCase::CAPITALIZED));
// debug: True
```

`LOWERCASE` (the default) writes `true`, `CAPITALIZED` writes `True` and `UPPERCASE` writes `TRUE`.

## Nulls

A `YamlNull` has a `NullFormat`. Its `type` is one of the `NullType` cases:

| `type`           | Written as                                          |
| ---------------- | --------------------------------------------------- |
| `WORD` (default) | `null`, `Null` or `NULL`, depending on `letterCase` |
| `TILDE`          | `~`                                                 |
| `EMPTY`          | nothing, as in `maintenance:`                       |

```php
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Node\YamlNull;

$config['maintenance'] = new YamlNull(format: new NullFormat()->withType(NullType::TILDE));
// maintenance: ~
```

The `letterCase` property (`?LetterCase`) defaults to `LOWERCASE`. `TILDE` and `EMPTY` have no letters, so
`withType()` sets `letterCase` to `null` for them, and back to `LOWERCASE` when you switch to `WORD` again.

## Collections

The format of a collection records the indentation of its entries and the whitespace that belongs to no single entry.
A block collection and a flow collection each have a format class of their own.

### Block Collections

A `YamlMapping` and a `YamlSequence` have a `BlockCollectionFormat`. A new collection indents its entries by two
spaces. In a file indented by four spaces, such as this `compose.yaml`, give a new collection the same indentation:

```php
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Node\YamlMapping;

$compose = new Parser()->parseFile('compose.yaml')[0];

$worker = new YamlMapping(format: new BlockCollectionFormat()->withIndentation(4));
$worker['image'] = new YamlString('php:8.5');
$compose['services']['worker'] = $worker;
```

```diff
 services:
     web:
         image: nginx
+    worker:
+        image: php:8.5
```

`BlockCollectionFormat` has two properties:

- `indentation` (`int`, default `2`): Sets how many spaces the entries sit to the right of the key or the `-` that
  holds the collection.
- `blankLinesBehindLastEntry` (`string`, default `''`): Writes blank lines between the last entry and the
  [closing comment](04-comments.md#comments-at-the-end-of-a-file), one `"\n"` for each. Only the collection at the top
  of a document has them, because anywhere else they belong to the entry that follows.

### Flow Collections

A `YamlFlowMapping` and a `YamlFlowSequence` have a `FlowCollectionFormat`. This example writes a comma behind the
last entry of `locales`:

```php
$locales = $config['shop']['locales'];
$locales->format = $locales->format->withHasTrailingComma(true);
```

```diff
-  locales: [en, de, fr]
+  locales: [en, de, fr,]
```

`FlowCollectionFormat` has these properties:

- `indentation` (`int`, default `2`): Sets the indentation of a line that YAML Surgeon has to start inside the
  collection, such as the line behind a new comment. It counts from the key or the `-` that holds the collection.
- `hasBraces` (`bool`, default `true`): Is `false` only for a mapping inside a flow sequence that has no braces of
  its own, as in `[name: Acme Shop]`. `withHasBraces(false)` also resets the three properties below, because only
  braces can hold them.
- `hasTrailingComma` (`bool`, default `false`): Writes a comma behind the last entry, as in `[80, 443,]`.
- `paddingBeforeClosingComment` (`string`, default `''`): Holds the whitespace up to and including the line break in
  front of a comment at the end of the collection.
- `paddingBeforeCloser` (`string`, default `''`): Writes whitespace in front of the `]` or `}` behind a trailing
  comma, as in `[80, 443, ]`. In an empty collection it holds everything between the brackets, which is how `[ ]`
  and `[]` differ.

## Keys and Entries

A mapping holds its keys in **entries**, one `YamlMappingKeyValuePair` for each key and its value. The key and the
spaces around it belong to the entry, which has a format of its own. Find the entry in the `data` list of the mapping,
as [Editing YAML](02-editing.md#renaming-a-key) shows, and change its format:

```php
use YamlSurgeon\Node\YamlMappingKeyValuePair;

foreach ($config['shop']->data as $entry) {
    if ($entry instanceof YamlMappingKeyValuePair && $entry->key === 'locales') {
        // Write a blank line above the key
        $entry->format = $entry->format->withBlankLinesBefore("\n");
    }
}
```

```diff
   max_upload_size: 0x100000
+
   locales: [en, de, fr]
```

An entry of a block mapping has a `MappingKeyValuePairFormat`. These properties set the key and the spaces around
it:

- `keyType` (`StringType`, default `PLAIN`): Quotes the key, as in `'locales': [en, de]`. A new key gets the quotes it
  needs.
- `blankLinesBefore` (`string`, default `''`): Writes blank lines above the entry, one `"\n"` for each.
- `whitespaceBeforeColon` (`string`, default `''`): Writes spaces between the key and the colon, as in `name :`.
- `whitespaceAfterColon` (`string`, default `' '`): Writes spaces between the colon and the value, as in
  `name:   Acme Shop`.

The other four properties record where the comment lines of the value stand and how a value on a line of its own is
indented. The parser fills them, so that an edited entry keeps its layout. They are `isValueCommentBehindKey`,
`isValueCommentInFrontOfProperties` and `isValueTrailingCommentBehindKey` (`bool`, default `false`), and
`whitespaceBeforeValue` (`string`, default `''`).

An entry of a block sequence has a `SequenceItemFormat`. It has `blankLinesBefore` too, and
`whitespaceAfterIndicator` (`string`, default `' '`) for the spaces behind the `-`, as in `-   en`. Its four other
properties work like those of a mapping entry, with `Indicator` in place of `Key` in their names.

The entries of flow collections have a `FlowMappingKeyValuePairFormat` or a `FlowSequenceItemFormat`, which record the
spaces around each entry. A `FlowMappingKeyValuePairFormat` records the quotes of the key in `keyType` as well.

## Spellings YAML Surgeon Does Not Keep

A format records the style of a value, but not every way to spell it. YAML Surgeon leaves out the spellings in the
table below on purpose. Most of them are rare in a file that a person maintains, like `nUlL` or the underscore in
`12_34`. Keeping them would take far more work than it is worth, so no format has a property for them.

If your files use one of these spellings and you think YAML Surgeon should keep it, please open an issue on
[GitHub](https://github.com/zyberspace/yaml-surgeon/issues). Feedback of any kind is very welcome.

Take this file:

```yaml
# config/shipping.yaml
free_shipping_from: 50.00
```

Change the value:

```php
$shipping = new Parser()->parseFile('config/shipping.yaml');
$shipping[0]['free_shipping_from']->data = 75.0;
```

```diff
-free_shipping_from: 50.00
+free_shipping_from: 75.0
```

The `NumberFormat` of the node records that the number is a float, but not how many zeros it has behind the point.

YAML Surgeon writes one spelling for each of these cases:

| Spelling                                                                | In the file                                    | YAML Surgeon writes      |
| ----------------------------------------------------------------------- | ---------------------------------------------- | ------------------------ |
| A casing other than lowercase, uppercase or capitalized                 | `nUlL`, `TrUe`, `0xaB`                         | `null`, `True`, `0xab`   |
| Underscores in other places than every third digit                      | `12_34`, `1_2.3_4`, `0x1_A`                    | `1_234`, `12.34`, `0x1A` |
| Leading zeros in front of another digit                                 | `00.5`, `0x00FF`, `0o014`                      | `0.5`, `0xFF`, `0o14`    |
| Trailing zeros behind another digit after the point                     | `1.50`, `1.50e3`                               | `1.5`, `1.5e3`           |
| No digit in front of or behind the point                                | `.5`, `1.`                                     | `0.5`, `1.0`             |
| An exponent in another form than `1.5e3` or `1e3`                       | `15e2`, `1.0e3`, `1e03`                        | `1.5e3`, `1e3`, `1e3`    |
| More digits than a PHP `float` holds                                    | `0.12345678901234567890`                       | `0.12345678901234568`    |
| An escape for a character YAML can print                                | `"a\tb"`, `"\/"`, `"\x41"`, `"\u00e4"`, `"\_"` | The character itself     |
| A long escape or lowercase hex for a control character                  | `"\x1b"`, `"\u000a"`, `"\x7f"`                 | `"\e"`, `"\n"`, `"\x7F"` |
| A blank line in double quotes, which YAML reads as single `\n`          | <pre>"first<br><br>  second"</pre>             | `"first\nsecond"`        |
| A `\` at a line end, which drops the line break from the text           | <pre>"first \\<br>  second"</pre>              | `"first second"`         |
| A folded string or a string over several lines broken at another column | Column 60 or 100                               | Column 80 or 120         |
| A line break that differs from the one of the first line                | `\n` when the first line ends with `\r\n`      | `\r\n`                   |

In mixed case, the first letter decides the casing, and in a hexadecimal number the first letter behind `0x`. An
underscore splits the digits into groups of three, or of four in a hexadecimal number.
[What Changes in the Output](03-writing.md#what-changes-in-the-output) explains how YAML Surgeon picks the column a
string breaks its lines at.

The table applies to every node that YAML Surgeon writes from its value and its format, which is each node you change.
A node you don't change keeps its spelling, because the dumper copies it from the file, keeping its original format.

## Learn More

- [Editing YAML](02-editing.md): Convert a block collection to flow style and back with `NodeConverter`.
- [Writing YAML](03-writing.md): Write every node from its format with `forceRecreate` to see what the formats keep.
- [Supported YAML](08-yaml-support.md): Check which unquoted words YAML 1.2 reads as booleans, nulls or numbers.
- [Comments](04-comments.md): Set the spaces around a `#` sign with the `withX()` methods of `Comment`.

---

<p><a href="05-anchors-and-tags.md">← Anchors, Aliases and Tags</a></p>
<p align="right"><a href="07-front-matter.md">How to Edit the Front Matter of a Markdown File →</a></p>
