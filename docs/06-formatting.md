# Formatting

1. [Reading and Changing a Format](#reading-and-changing-a-format)
2. [Strings](#strings)
   1. [Block Scalars](#block-scalars)
3. [Numbers](#numbers)
4. [Booleans](#booleans)
5. [Nulls](#nulls)
6. [Collections](#collections)
7. [Keys and Entries](#keys-and-entries)
8. [Further Links](#further-links)

Every node has a **format**, an object that records how the node's value is written in the file. The same string can
be written as `Acme Shop`, `'Acme Shop'` or `"Acme Shop"`, and the format of the node says which one.
You only need this page when you want to choose the style of a value yourself. When you change a value or add a new
one, YAML Surgeon picks a style that fits, as [Editing YAML](02-editing.md) shows.

## Reading and Changing a Format

Read the format from the `format` property of the node. The examples on this page use `$config` for the first
document of a parsed file:

```php
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Parser;

$config = new Parser()->parseFile('config/shop.yaml')[0];
$name = $config['shop']['name'];    // name: Acme Shop

$name->format->type;                // StringType::PLAIN
```

A format object is read-only, so you change a format by assigning a changed copy to the node. Each `withX()` method
returns a copy with one property changed:

```php
$name->format = $name->format->withType(StringType::SINGLE_QUOTED);
```

```diff
-  name: Acme Shop
+  name: 'Acme Shop'
```

`withType()` changes the other properties of the format so that they fit the new type. The other `withX()` methods
leave the type alone. They throw an `\InvalidArgumentException` when the new value can't be written with the other
properties, with a message such as `NumberFormat $sign must be NONE when $type is HEXADECIMAL.` So call `withType()`
first and the other `withX()` methods after it:

```php
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Format\StringFormat;

$format = new StringFormat()
    ->withType(StringType::LITERAL)
    ->withChomping(ChompingIndicator::STRIP);
```

A format doesn't check the value of its node. When you assign a format to a node, make sure the format fits the
value. For example, when you give a `YamlString` with the text `true` the type `StringType::PLAIN`, YAML Surgeon writes
`true`, which YAML reads as a boolean.

Each node takes only its own format class. Assigning a `NullFormat` to a `YamlString` throws an
`\InvalidArgumentException` with the message `YamlString format must be a StringFormat.`

The formats live in the `YamlSurgeon\Format` namespace and the enums they use in `YamlSurgeon\Enum`.
`new StringFormat()` creates the default format, and its `withX()` methods are the only way to set a property. The
`AliasFormat` of a `YamlAlias` has no properties, because an alias is always written as `*name`.

## Strings

A `YamlString` has a `StringFormat`. Its `type` is one of the `StringType` cases:

| `type` | Written as | When you need it |
| --- | --- | --- |
| `PLAIN` (default) | `Acme Shop` | Text that means the same without quotes. |
| `SINGLE_QUOTED` | `'Acme Shop'` | Text such as `true`, `42` or `a: b`, which means something else without quotes. |
| `DOUBLE_QUOTED` | `"Acme\nShop"` | Text with a line break or a control character, which needs double quotes. |
| `LITERAL` | <pre>\|<br>  Acme<br>  Shop</pre> | Text over several lines, with every line break kept. |
| `FOLDED` | <pre>><br>  Acme<br>  Shop</pre> | Long text over several lines, read as one line. |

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

- `chomping` (`?ChompingIndicator`, `CLIP` after `withType()`): Says what happens to the line breaks at the end of the
  text. `CLIP` keeps one (`|`), `STRIP` keeps none (`|-`) and `KEEP` keeps all of them (`|+`).
- `lineBreakColumn` (`?int`, default `null`): Sets the column a `FOLDED` string breaks its lines at. `null` keeps each
  line of the text on one line.
- `indentationIndicator` (`?int`, default `null`): Writes a number behind the `|` or `>`, as in `|2`. YAML needs it
  when the text starts with a space.
- `chompingBeforeIndentation` (`?bool`, default `null`): Writes the chomping indicator in front of the number, as in
  `|-2`, when it is `true`, and behind it, as in `|2-`, when it is `false`. `withChomping()` and
  `withIndentationIndicator()` set it to `false` when the header starts to write both indicators, and to `null` when it
  stops.
- `bodyIndentation` (`?int`, default `null`): Sets the number of spaces in front of each line, counted from the key or
  the `-` that holds the string. `null` writes 2 spaces.

When you create a block scalar or set its value later, YAML Surgeon picks the `chomping` that matches the end of the
text. It switches to `STRIP` for text without a line break at the end and to `KEEP` for text that ends in more than
one. When the text starts with a space, YAML Surgeon sets the `indentationIndicator` as well.

A plain or quoted string over several lines has a `lineBreakColumn` as well. The parser sets it to `80` or `120`,
whichever is the first column that all lines of the string fit into. When you change the value, YAML Surgeon breaks
the new text into lines at that column.

## Numbers

A `YamlNumber` has a `NumberFormat`:

- `type` (`NumberType`, default `INTEGER`): Chooses `INTEGER` (`42`), `FLOAT` (`1.5`), `EXPONENTIAL` (`1.5e3`),
  `HEXADECIMAL` (`0xff`), `OCTAL` (`0o755`), `INFINITY` (`.inf`) or `NOT_A_NUMBER` (`.nan`).
- `sign` (`NumberSign`, default `NONE`): Chooses `NONE` (`5`), `POSITIVE` (`+5`) or `NEGATIVE` (`-5`).
- `splitByUnderscore` (`bool`, default `false`): Splits the digits into groups of three, as in `1_000_000`.
- `letterCase` (`?LetterCase`, default `null`): Writes the letters of `0xff`, `1e3` or `.inf` in `LOWERCASE`,
  `UPPERCASE` (`0xFF`) or `CAPITALIZED` (`.Inf`).
- `exponentSign` (`?NumberSign`, default `null`): Writes the sign of the exponent, as in `1e+3`.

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

The type decides whether YAML reads an `int` or a `float`. When you create a number or set its value, YAML Surgeon
changes the type and the sign to fit the value, so a float under the type `INTEGER` gets the type `FLOAT`. Set the type
yourself when you want another style for the value, such as `EXPONENTIAL` or `HEXADECIMAL`.

## Booleans

A `YamlBoolean` has a `BooleanFormat` with one property, `letterCase`:

```php
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Node\YamlBoolean;

$config['debug'] = new YamlBoolean(true, format: new BooleanFormat()->withLetterCase(LetterCase::CAPITALIZED));
// debug: True
```

`LOWERCASE` (the default) writes `true`, `CAPITALIZED` writes `True` and `UPPERCASE` writes `TRUE`.

## Nulls

A `YamlNull` has a `NullFormat`. Its `type` is one of the `NullType` cases:

| `type` | Written as |
| --- | --- |
| `WORD` (default) | `null`, `Null` or `NULL`, depending on `letterCase` |
| `TILDE` | `~` |
| `EMPTY` | nothing, as in `maintenance:` |

```php
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Node\YamlNull;

$config['maintenance'] = new YamlNull(format: new NullFormat()->withType(NullType::TILDE));
// maintenance: ~
```

`TILDE` and `EMPTY` have no letters, so `withType()` sets `letterCase` to `null` for them.

## Collections

A `YamlMapping` and a `YamlSequence` have a `BlockCollectionFormat`. Its `indentation` sets how many spaces the
entries sit to the right of the key or the `-` that holds the collection. It defaults to `2`. In a file indented by
four spaces, give a new collection the same indentation:

```php
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Node\YamlMapping;

$worker = new YamlMapping(format: new BlockCollectionFormat()->withIndentation(4));
$worker['image'] = new YamlString('php:8.5');
$config['services']['worker'] = $worker;
```

```yaml
services:
    web:
        image: nginx
    worker:
        image: php:8.5
```

A `YamlFlowMapping` and a `YamlFlowSequence` have a `FlowCollectionFormat`. Set `hasTrailingComma` to `true` to write
a comma behind the last entry, as in `[80, 443,]`.

## Keys and Entries

A mapping holds its keys in **entries**, one `YamlMappingKeyValuePair` for each key and its value. The key and the
spaces around it belong to the entry, which has a format of its own. Find the entry in the `data` list of the mapping,
as [Editing YAML](02-editing.md#renaming-a-key) shows, and change its format:

```php
use YamlSurgeon\Node\YamlMappingKeyValuePair;

foreach ($config->data->data as $entry) {
    if ($entry instanceof YamlMappingKeyValuePair && $entry->key === 'locales') {
        // Write a blank line above the key
        $entry->format = $entry->format->withBlankLinesBefore("\n");
    }
}
```

`MappingKeyValuePairFormat` holds these properties for an entry of a block mapping:

- `keyType` (`StringType`, default `PLAIN`): Quotes the key, as in `'locales': [en, de]`. A new key gets the quotes it
  needs.
- `blankLinesBefore` (`string`, default `''`): Writes blank lines above the entry, one `"\n"` for each.
- `whitespaceBeforeColon` (`string`, default `''`): Writes spaces between the key and the colon, as in `name :`.
- `whitespaceAfterColon` (`string`, default `' '`): Writes spaces between the colon and the value, as in
  `name:   Acme Shop`.

An entry of a block sequence has a `SequenceItemFormat`, which has `blankLinesBefore` too. The entries of flow
collections have a `FlowMappingKeyValuePairFormat` or a `FlowSequenceItemFormat`, which record the spaces around each
entry.

## Further Links

- [Editing YAML](02-editing.md)
- [Writing YAML](03-writing.md)
- [Reading YAML](01-reading.md)

---

<p><a href="05-anchors-and-tags.md">← Anchors, Aliases and Tags</a></p>
<p align="right"><a href="07-front-matter.md">How to Edit the Front Matter of a Markdown File →</a></p>
