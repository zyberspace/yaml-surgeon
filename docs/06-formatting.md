# Formatting

1. [Reading and Changing a Format](#reading-and-changing-a-format)
2. [Creating a Format](#creating-a-format)
3. [Strings](#strings)
   1. [Block Scalars](#block-scalars)
   2. [Plain and Quoted Strings over Several Lines](#plain-and-quoted-strings-over-several-lines)
   3. [Properties Each String Type Can Take](#properties-each-string-type-can-take)
4. [Numbers](#numbers)
   1. [Numbers as Block Scalars](#numbers-as-block-scalars)
5. [Booleans](#booleans)
6. [Nulls](#nulls)
7. [Aliases](#aliases)
8. [Collections](#collections)
   1. [Block Collections](#block-collections)
   2. [Flow Collections](#flow-collections)
9. [Keys and Entries](#keys-and-entries)
   1. [Line Breaks and Spaces Between the Parts of an Entry](#line-breaks-and-spaces-between-the-parts-of-an-entry)
   2. [Block Mapping Entries](#block-mapping-entries)
   3. [Block Sequence Entries](#block-sequence-entries)
   4. [Flow Mapping Entries](#flow-mapping-entries)
   5. [Flow Sequence Entries](#flow-sequence-entries)
10. [Documents and Document Collections](#documents-and-document-collections)
    1. [Document Collections](#document-collections)
    2. [Documents](#documents)
11. [Spellings YAML Surgeon Does Not Keep](#spellings-yaml-surgeon-does-not-keep)
12. [Learn More](#learn-more)

Every node has a **format**, an object that records how the node's value is written in the file. The same string can
be written as `Acme Shop`, `'Acme Shop'` or `"Acme Shop"`, and the format of the node says which one.

You need this page only when you want to choose the style of a value yourself. When you change a value or add a new
one, YAML Surgeon picks a style that fits, as [Editing YAML](02-editing.md) shows.

## Reading and Changing a Format

Read the format from the `format` property of the node. The examples on this page edit the `config/shop.yaml` file
from [Editing YAML](02-editing.md), and `$config` is its first document:

```php
use YamlSurgeon\Parser;

$config = new Parser()->parseFile('config/shop.yaml')[0];
$name = $config['shop']['name'];    // name: Acme Shop

$name->format->type;                // StringType::PLAIN
```

The properties of a format are read-only, and writing one throws an `\Error`. To change a format, call one of its
methods and assign the copy it returns to the node:

```php
$name->format = $name->format->asSingleQuoted();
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
> YAML Surgeon doesn't check a format you assign against the value of the node. If you assign a plain format to a
> `YamlString` that holds the text `true`, YAML Surgeon writes `true`, and YAML reads that back as a boolean.

## Creating a Format

A format takes no constructor arguments, so `new StringFormat()` creates a format with the default values. Chain its
methods to set its properties:

```php
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Format\StringFormat;

$format = new StringFormat()
    ->asLiteral()
    ->withChomping(ChompingIndicator::STRIP);
```

The formats live in the `YamlSurgeon\Format` namespace and the enums they use in `YamlSurgeon\Enum`.

A format has two kinds of methods, which differ in how they treat a property that doesn't fit.

- An `asX()` method, such as `asLiteral()` or `asHexadecimal()`, switches the style of the value. It also changes
  each other property whose value the new style can't take, so it never throws.
- A `withX()` method, such as `withChomping()`, sets one property and changes no other. It throws an
  `\InvalidArgumentException` when the value doesn't fit the current style or is out of range, such as a negative
  indentation.

Call the `asX()` method before the `withX()` methods. In the example above, `withChomping()` alone would throw,
because a new format is plain and a plain string has no chomping. The `\InvalidArgumentException` it throws says
`StringFormat $chomping must be null when $type is PLAIN.`

## Strings

A `YamlString` has a `StringFormat`, whose `asX()` methods choose how the string is written:

| Method                | Written as                        | When you need it                                                                | Also changes                                                                                           |
| --------------------- | --------------------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `asPlain()` (default) | `Acme Shop`                       | Text that means the same without quotes.                                        | Sets `chomping`, `indentationIndicator` and `bodyIndentation` to `null`.                               |
| `asSingleQuoted()`    | `'Acme Shop'`                     | Text such as `true`, `42` or `a: b`, which means something else without quotes. | Sets `chomping`, `indentationIndicator` and `bodyIndentation` to `null`.                               |
| `asDoubleQuoted()`    | `"Acme\nShop"`                    | Text with a line break or a control character, which needs double quotes.       | Sets `chomping`, `indentationIndicator` and `bodyIndentation` to `null`.                               |
| `asLiteral()`         | <pre>\|<br>  Acme<br>  Shop</pre> | Text over several lines, with every line break kept.                            | Sets `chomping` to `CLIP` when it is `null`, and `continuationIndent` and `lineBreakColumn` to `null`. |
| `asFolded()`          | <pre>><br>  Acme<br>  Shop</pre>  | Long text over several lines, read as one line.                                 | Sets `chomping` to `CLIP` when it is `null`, and `continuationIndent` to `null`.                       |

Each method also sets the `type` property of the format to the matching `StringType` case, such as
`StringType::LITERAL` for `asLiteral()`.

To choose the quotes of a new string, pass a `StringFormat` to the `YamlString` constructor as the named argument
`format`:

```php
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlString;

$config['shop']['slogan'] = new YamlString(
    'Tools for people who build things',
    format: new StringFormat()->asSingleQuoted(),
);
```

```yaml
  slogan: 'Tools for people who build things'
```

When you create a string, add it to a collection or change its value, YAML Surgeon adds the quotes the string needs,
whatever its format says. A plain `true` gets single quotes, and a plain or single-quoted string with a line break
gets double quotes. YAML Surgeon never removes quotes, so the `slogan` above keeps its single quotes.

### Block Scalars

A **block scalar** writes a string over several lines below its key. A literal block scalar (`asLiteral()`) keeps
each line break, and a folded one (`asFolded()`) breaks long text into lines that YAML joins again with spaces:

```php
$motd = new StringFormat()->asLiteral();
$config['motd'] = new YamlString("Welcome to the Acme shop.\nOrders ship within two days.\n", format: $motd);

$about = new StringFormat()->asFolded()->withLineBreakColumn(80);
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

| Property                    | Type                 | Default | Values                                                                                                                                                 |
| --------------------------- | -------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `chomping`                  | `?ChompingIndicator` | `null`  | `null` for a plain or quoted string<br>`CLIP` (`\|`) keeps one line break at the end<br>`STRIP` (`\|-`) keeps none<br>`KEEP` (`\|+`) keeps all of them |
| `indentationIndicator`      | `?int`               | `null`  | `null` (`\|`)<br>A number (`\|2`)                                                                                                                      |
| `chompingBeforeIndentation` | `bool`               | `false` | `true` (`\|-2`)<br>`false` (`\|2-`)                                                                                                                    |
| `bodyIndentation`           | `?int`               | `null`  | `null` (2 spaces)<br>A number of spaces, such as `4`                                                                                                   |
| `lineBreakColumn`           | `?int`               | `null`  | `null` keeps each line of the text on one line<br>A column, such as `80`                                                                               |

YAML needs an `indentationIndicator` when the text starts with a space. `chompingBeforeIndentation` sets the order
of the two indicators, so it changes the output only when the header writes both. The header writes both when
`chomping` is `STRIP` or `KEEP` and `indentationIndicator` holds a number.

`bodyIndentation` counts the spaces from the key or the `-` that holds the string. When `indentationIndicator` holds a
number, that number wins.

`lineBreakColumn` sets the column a `FOLDED` string breaks its lines at. The parser sets it to `80` when every line of
the string fits into 80 columns, and to `120` otherwise. When you change the value, YAML Surgeon breaks the new text
into lines at that column.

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

| Property             | Type   | Default | Values                                                        |
| -------------------- | ------ | ------- | ------------------------------------------------------------- |
| `lineBreakColumn`    | `?int` | `null`  | `null` keeps the string on one line<br>A column, such as `80` |
| `continuationIndent` | `?int` | `null`  | `null` (2 spaces)<br>A number of spaces, such as `4`          |

`lineBreakColumn` works as for a `FOLDED` string. The parser sets it only for a string that spans lines, and keeps it
`null` for a string on one line. `continuationIndent` sets the spaces in front of every line after the first, counted
from the key or the `-` that holds the string.

### Properties Each String Type Can Take

The `type` decides which values the other properties of `StringFormat` can take:

| `type`                                                  | `chomping` | `indentationIndicator` | `chompingBeforeIndentation` | `bodyIndentation` | `continuationIndent` | `lineBreakColumn` |
| ------------------------------------------------------- | ---------- | ---------------------- | --------------------------- | ----------------- | -------------------- | ----------------- |
| `PLAIN` (default)<br>`SINGLE_QUOTED`<br>`DOUBLE_QUOTED` | `null`     | `null`                 | Any                         | `null`            | Any                  | Any               |
| `LITERAL`                                               | Not `null` | Any                    | Any                         | Any               | `null`               | `null`            |
| `FOLDED`                                                | Not `null` | Any                    | Any                         | Any               | `null`               | Any               |

A `withX()` method throws an `\InvalidArgumentException` for a value that the current `type` can't take, so call the
`asX()` method of the new type first.

## Numbers

A `YamlNumber` has a `NumberFormat`, whose `asX()` methods choose how the number is written:

```php
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\YamlNumber;

$hexadecimal = new NumberFormat()->asHexadecimal()->withLetterCase(LetterCase::UPPERCASE);
$config['color'] = new YamlNumber(255, format: $hexadecimal);

$config['max_weight'] = new YamlNumber(1500.0, format: new NumberFormat()->asExponential());
$config['max_products'] = new YamlNumber(1000000, format: new NumberFormat()->withSplitByUnderscore(true));
```

```yaml
color: 0xFF
max_weight: 1.5e3
max_products: 1_000_000
```

Each `asX()` method sets the `type` to the matching `NumberType` case. It also changes each other property whose
value the new type can't take:

| Method                  | Written as | Also changes                                                                                                                        |
| ----------------------- | ---------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `asInteger()` (default) | `42`       | Sets `letterCase` and `exponentSign` to `null`.                                                                                     |
| `asFloat()`             | `1.5`      | Sets `letterCase` and `exponentSign` to `null`.                                                                                     |
| `asExponential()`       | `1.5e3`    | Sets `letterCase` to `LOWERCASE` unless it is `UPPERCASE`, and `exponentSign` to `NONE` when it is `null`.                          |
| `asHexadecimal()`       | `0xff`     | Sets `sign` to `NONE`, `letterCase` to `LOWERCASE` unless it is `UPPERCASE`, and `exponentSign` to `null`.                          |
| `asOctal()`             | `0o755`    | Sets `sign` to `NONE`, and `letterCase` and `exponentSign` to `null`.                                                               |
| `asInfinity()`          | `.inf`     | Sets `splitByUnderscore` to `false`, `letterCase` to `LOWERCASE` when it is `null`, and `exponentSign` to `null`.                   |
| `asNotANumber()`        | `.nan`     | Sets `sign` to `NONE`, `splitByUnderscore` to `false`, `letterCase` to `LOWERCASE` when it is `null`, and `exponentSign` to `null`. |

`NumberFormat` has these properties:

| Property            | Type            | Default   | Values                                                                                                                                                          |
| ------------------- | --------------- | --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `type`              | `NumberType`    | `INTEGER` | `INTEGER` (`42`)<br>`FLOAT` (`1.5`)<br>`EXPONENTIAL` (`1.5e3`)<br>`HEXADECIMAL` (`0xff`)<br>`OCTAL` (`0o755`)<br>`INFINITY` (`.inf`)<br>`NOT_A_NUMBER` (`.nan`) |
| `sign`              | `NumberSign`    | `NONE`    | `NONE` (`5`)<br>`POSITIVE` (`+5`)<br>`NEGATIVE` (`-5`)                                                                                                          |
| `splitByUnderscore` | `bool`          | `false`   | `false` (`1000000`)<br>`true` (`1_000_000`, `0xffff_ffff`)                                                                                                      |
| `letterCase`        | `?LetterCase`   | `null`    | `null` for a type without letters<br>`LOWERCASE` (`0xff`, `1e3`, `.inf`)<br>`UPPERCASE` (`0xFF`, `1E3`, `.INF`)<br>`CAPITALIZED` (`.Inf`, `.NaN`)               |
| `exponentSign`      | `?NumberSign`   | `null`    | `null` for a type without an exponent<br>`NONE` (`1e3`)<br>`POSITIVE` (`1e+3`)<br>`NEGATIVE` (`1e-3`)                                                           |
| `blockScalar`       | `?StringFormat` | `null`    | `null`<pre>price: !!float 1.5</pre>A `StringFormat` of the type `LITERAL` or `FOLDED`<pre>price: !!float \|<br>  1.5</pre>                                      |

The `type` decides which values the other properties can take:

| `type`              | `sign` | `splitByUnderscore` | `letterCase`               | `exponentSign` |
| ------------------- | ------ | ------------------- | -------------------------- | -------------- |
| `INTEGER` (default) | Any    | Any                 | `null`                     | `null`         |
| `FLOAT`             | Any    | Any                 | `null`                     | `null`         |
| `EXPONENTIAL`       | Any    | Any                 | `LOWERCASE` or `UPPERCASE` | Not `null`     |
| `HEXADECIMAL`       | `NONE` | Any                 | `LOWERCASE` or `UPPERCASE` | `null`         |
| `OCTAL`             | `NONE` | Any                 | `null`                     | `null`         |
| `INFINITY`          | Any    | `false`             | Not `null`                 | `null`         |
| `NOT_A_NUMBER`      | `NONE` | `false`             | Not `null`                 | `null`         |

The type decides whether YAML reads an `int` or a `float`. When you create a number or set its value, YAML Surgeon
changes the type and the sign to fit the value, so a float under the type `INTEGER` gets the type `FLOAT`. Call an
`asX()` method yourself when you want another style for the value, such as `asExponential()` or `asHexadecimal()`.

### Numbers as Block Scalars

A number with the tag `!!int` or `!!float` can be written as a [block scalar](#block-scalars), the way a string can.
Pass a `StringFormat` of the type `LITERAL` or `FOLDED` to `withBlockScalar()`:

```php
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlNumber;

$price = new YamlNumber(1.5, format: new NumberFormat()->withBlockScalar(new StringFormat()->asLiteral()));
$price->tag = new Tag('!!float');
$config['price'] = $price;
```

```yaml
price: !!float |
  1.5
```

The `blockScalar` property holds this `StringFormat`, which sets the header and the indentation of the block scalar
as it does for a string. `withBlockScalar()` throws an `\InvalidArgumentException` for a plain or quoted
`StringFormat`.

YAML reads a block scalar without the tag `!!int` or `!!float` as a string. YAML Surgeon doesn't add the tag, so set
it yourself, as the example does. When you remove the tag or replace it with a tag other than `!!int` or `!!float`,
YAML Surgeon sets `blockScalar` to `null` and writes the number on one line. The same happens when you add the number
to a flow collection, because a flow collection can't hold a block scalar.

## Booleans

A `YamlBoolean` has a `BooleanFormat`, whose `letterCase` property sets the casing of `true` and `false`:

```php
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Node\YamlBoolean;

$config['debug'] = new YamlBoolean(true, format: new BooleanFormat()->withLetterCase(LetterCase::CAPITALIZED));
// debug: True
```

`BooleanFormat` has these properties:

| Property      | Type            | Default     | Values                                                                                                                     |
| ------------- | --------------- | ----------- | -------------------------------------------------------------------------------------------------------------------------- |
| `letterCase`  | `LetterCase`    | `LOWERCASE` | `LOWERCASE` (`true`)<br>`CAPITALIZED` (`True`)<br>`UPPERCASE` (`TRUE`)                                                     |
| `blockScalar` | `?StringFormat` | `null`      | `null`<pre>debug: !!bool true</pre>A `StringFormat` of the type `LITERAL` or `FOLDED`<pre>debug: !!bool \|<br>  true</pre> |

`blockScalar` works as for a [number](#numbers-as-block-scalars), with the tag `!!bool` in place of `!!int` or
`!!float`.

## Nulls

A `YamlNull` has a `NullFormat`, whose `asX()` methods choose how the null is written:

```php
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Node\YamlNull;

$config['maintenance'] = new YamlNull(format: new NullFormat()->asTilde());
// maintenance: ~
```

Each `asX()` method sets the `type` to the matching `NullType` case. It also changes `letterCase` when the new type
can't take the current casing:

| Method               | Written as                    | Also changes                                        |
| -------------------- | ----------------------------- | --------------------------------------------------- |
| `asWord()` (default) | `null`                        | Sets `letterCase` to `LOWERCASE` when it is `null`. |
| `asTilde()`          | `~`                           | Sets `letterCase` to `null`.                        |
| `asEmpty()`          | Nothing, as in `maintenance:` | Sets `letterCase` to `null`.                        |

`NullFormat` has these properties:

| Property      | Type            | Default     | Values                                                                                                                                 |
| ------------- | --------------- | ----------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `type`        | `NullType`      | `WORD`      | `WORD` (`null`)<br>`TILDE` (`~`)<br>`EMPTY` (nothing, as in `maintenance:`)                                                            |
| `letterCase`  | `?LetterCase`   | `LOWERCASE` | `null` for `TILDE` and `EMPTY`<br>`LOWERCASE` (`null`)<br>`CAPITALIZED` (`Null`)<br>`UPPERCASE` (`NULL`)                               |
| `blockScalar` | `?StringFormat` | `null`      | `null`<pre>maintenance: !!null null</pre>A `StringFormat` of the type `LITERAL` or `FOLDED`<pre>maintenance: !!null \|<br>  null</pre> |

`blockScalar` works as for a [number](#numbers-as-block-scalars), with the tag `!!null` in place of `!!int` or
`!!float`.

## Aliases

A `YamlAlias` has an `AliasFormat` without properties, because YAML writes an alias in one way only, as `*name`. To
read the format of the value, go through the `data` property of the alias, which returns the node with the anchor.
This example uses the `config/services.yaml` file from
[Anchors, Aliases and Tags](05-anchors-and-tags.md#anchors-and-aliases):

```php
$services = new Parser()->parseFile('config/services.yaml')[0];
$limits = $services['payment_api']['limits'];    // limits: *defaults

$limits->format;          // an AliasFormat
$limits->data->format;    // the BlockCollectionFormat of the mapping under `defaults: &defaults`
```

A format you assign to `$limits->data` changes how the anchored node is written. The alias itself stays `*defaults`.

## Collections

The format of a collection records the indentation of its entries and the gaps (aka the whitespace) that belong to no
single entry. A block collection and a flow collection each have a format class of their own.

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

`BlockCollectionFormat` has one property:

| Property      | Type  | Default | Values                          |
| ------------- | ----- | ------- | ------------------------------- |
| `indentation` | `int` | `2`     | A number of spaces, such as `4` |

`indentation` counts the spaces from the key or the `-` that holds the collection. A sequence in the column of its
key, as in `locales:\n- en`, has the indentation `0`.

### Flow Collections

A `YamlFlowMapping` and a `YamlFlowSequence` have a `FlowCollectionFormat`. A mapping with a single pair inside a flow
sequence can be written without braces, as in `[name: Acme Shop]`, which is a sequence that holds the mapping
`{name: Acme Shop}`. The `asBraced()` and `asBraceless()` methods of `FlowCollectionFormat` choose between the two
spellings:

| Method                 | Written as                               | Also changes                                                                                                                             |
| ---------------------- | ---------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `asBraced()` (default) | `{name: Acme Shop}`                      | Nothing.                                                                                                                                 |
| `asBraceless()`        | `name: Acme Shop` in `[name: Acme Shop]` | Sets `hasTrailingComma` to `false`, both line break counts to `0` and `spacesBeforeCloser` to `null`, because only braces can hold them. |

When a mapping without braces holds no pair or more than one, or moves out of a flow sequence, YAML Surgeon writes
its braces again, because YAML can't read the mapping without them.

This example writes a comma behind the last entry of `locales`:

```php
$locales = $config['shop']['locales'];
$locales->format = $locales->format->withHasTrailingComma(true);
```

```diff
-  locales: [en, de, fr]
+  locales: [en, de, fr,]
```

`FlowCollectionFormat` has these properties:

| Property                         | Type   | Default | Values                                                                             |
| -------------------------------- | ------ | ------- | ---------------------------------------------------------------------------------- |
| `indentation`                    | `int`  | `2`     | A number of spaces, such as `4`                                                    |
| `hasBraces`                      | `bool` | `true`  | `true` (`{name: Acme Shop}`)<br>`false` (`name: Acme Shop` in `[name: Acme Shop]`) |
| `hasTrailingComma`               | `bool` | `false` | `false` (`[80, 443]`)<br>`true` (`[80, 443,]`)                                     |
| `lineBreaksBeforeClosingComment` | `int`  | `0`     | `0`<pre>[80, 443]</pre>`1`<pre>[80, 443,<br>  # HTTPS only<br>]</pre>              |
| `lineBreaksBeforeCloser`         | `int`  | `0`     | `0`<pre>[80, 443]</pre>`1`<pre>[80, 443<br>]</pre>                                 |
| `spacesBeforeCloser`             | `?int` | `null`  | `null` (`[80, 443]`)<br>`1` (`[80, 443 ]`)                                         |

`indentation` sets the column of an entry on a new line whose format holds `null` spaces, such as an entry you move
to a new line with `withLineBreaksBefore(1)`. It counts from the key, the `-` or the flow entry that holds the
collection.

The gap in front of the closer belongs to the collection and not to its last entry. So an entry you append to
`[\n  80\n]` stands behind `80`, and the `]` keeps its line. Comment lines in front of the closer are the
`closingComment` of the collection. `lineBreaksBeforeClosingComment` counts the line breaks in front of them, and
`lineBreaksBeforeCloser` the line breaks between their end and the closer. On a new line, `spacesBeforeCloser` counts
the columns right of the key or the `-` that holds the collection, and `null` writes the closer in that column. In an
empty collection, `spacesBeforeCloser` holds the spaces between the brackets, which is how `[ ]` and `[]` differ.

## Keys and Entries

A collection holds its values in **entries**. A mapping has one entry for each key and its value, and a sequence has
one entry for each value. The key or the `-`, and the spaces around them, belong to the entry, which has a format of
its own:

| Collection     | Entry                                                    | Format                          |
| -------------- | -------------------------------------------------------- | ------------------------------- |
| Block mapping  | `YamlMappingKeyValuePair`, `YamlMappingMergeKey`         | `MappingKeyValuePairFormat`     |
| Block sequence | `YamlSequenceItem`                                       | `SequenceItemFormat`            |
| Flow mapping   | `YamlFlowMappingKeyValuePair`, `YamlFlowMappingMergeKey` | `FlowMappingKeyValuePairFormat` |
| Flow sequence  | `YamlFlowSequenceItem`                                   | `FlowSequenceItemFormat`        |

Array access on a collection returns the value. To reach the entry, find it in the `data` list of the collection, as
[Editing YAML](02-editing.md#renaming-a-key) shows, and change its format there.

In the names of the entry formats, the **properties** of a value are its anchor and its tag, such as `!vault` in
`api_key: !vault prod/api_key`. So `lineBreaksBeforeProperties` counts the line breaks in front of the anchor or the
tag, and the `LineCommentPlacement` case `IN_FRONT_OF_PROPERTIES` puts comment lines above them. The parser records
where the comment lines and the properties of a value stand, so that an edited entry keeps its layout.

The `valueCommentPlacement` of an entry format is a `LineCommentPlacement`, which says where the comment lines of the
value stand. `IN_FRONT_OF_ENTRY` puts them above the key, the `-` or the flow entry. `IN_FRONT_OF_PROPERTIES` puts
them behind the key, the `-` or the colon, above the anchor and the tag. `BEHIND_PROPERTIES` puts them behind the
anchor and the tag, above the value. A value without an anchor or a tag writes its comment lines below the key for
both of the last two cases. The parser records `IN_FRONT_OF_PROPERTIES` for such a value, so a tag you add later goes
between the comment and the value.

An `Anchor` and a `Tag` hold no whitespace. The line breaks and spaces around them belong to the format of the entry or
the document that holds the value. Besides its name, a `Tag` records in `isInFrontOfAnchor` whether it stands in front
of the anchor, as
[Writing a Tag in Front of an Anchor](05-anchors-and-tags.md#writing-a-tag-in-front-of-an-anchor) shows.

### Line Breaks and Spaces Between the Parts of an Entry

The formats of entries record the whitespace between two parts of the YAML, such as the colon and the value. Each of
these **gaps** has two properties in the format, a count of line breaks and a number of spaces. This example moves the
value of `name` to the line below its key:

```php
use YamlSurgeon\Node\YamlMappingKeyValuePair;

foreach ($config['shop']->data as $entry) {
    if ($entry instanceof YamlMappingKeyValuePair && $entry->key === 'name') {
        $entry->format = $entry->format->withLineBreaksBeforeValue(1);
    }
}
```

```diff
-  name: Acme Shop    # shown in the page title
+  name:
+    Acme Shop    # shown in the page title
```

The two properties of a gap work like this:

- `lineBreaksBeforeValue` counts the line breaks in front of the value. `0` keeps the value on the line in front of
  it, `1` puts it on the next line, and `2` leaves one blank line in between.
- `spacesBeforeValue` is the number of spaces in front of the value on the same line. On a new line, it counts the
  columns right of the key, or right of the `-` in a block sequence. `null` writes the usual spacing for the place the
  gap is in now, which is one space on the same line and two columns on a new line.

The parser records `null` wherever the file uses the usual spacing, so the example above needs only one call to write
`Acme Shop` two columns right of its key. A value that sits further right keeps its number, such as `4` for
`host:    localhost`. Aligned values then stay aligned after an edit. The spaces on a new line count from the key, so an
entry you move into a deeper collection keeps its shape.

Comment lines inside a gap always put what follows them on a new line. The comment holds the blank lines above,
between and below its lines, so the `lineBreaksBefore` property of the gap counts only the line break in front of the
comment. The `spacesBefore` property places what follows below the comment.

On the same line, YAML Surgeon writes at least one space where YAML needs one, such as behind a `-` or behind the
colon of a key without quotes. On a new line, it writes the column that the gap holds and doesn't check it. In a
block collection, a value on a new line must stand right of its key or its `-`, so keep `spacesBeforeValue` above `0`
there, or YAML can't read the file.

### Block Mapping Entries

An entry of a block mapping has a `MappingKeyValuePairFormat`. This example writes a blank line above the `locales`
key:

```php
use YamlSurgeon\Node\YamlMappingKeyValuePair;

foreach ($config['shop']->data as $entry) {
    if ($entry instanceof YamlMappingKeyValuePair && $entry->key === 'locales') {
        $entry->format = $entry->format->withBlankLinesBefore(1);
    }
}
```

```diff
   max_upload_size: 0x100000
+
   locales: [en, de, fr]
```

`MappingKeyValuePairFormat` has these properties:

| Property                          | Type                   | Default             | Values                                                                                                                                                                                                                   |
| --------------------------------- | ---------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `blankLinesBefore`                | `int`                  | `0`                 | `0` (no blank line)<br>`1` (one blank line)<br>`2` (two blank lines)                                                                                                                                                     |
| `keyType`                         | `StringType`           | `PLAIN`             | `PLAIN` (`locales:`)<br>`SINGLE_QUOTED` (`'locales':`)<br>`DOUBLE_QUOTED` (`"locales":`)                                                                                                                                 |
| `spacesBeforeKey`                 | `int`                  | `1`                 | `1` (`!!str 404: Not Found`)<br>`3` (`!!str   404: Not Found`)                                                                                                                                                           |
| `spacesBeforeColon`               | `int`                  | `0`                 | `0` (`name:`)<br>`1` (`name :`)                                                                                                                                                                                          |
| `lineBreaksBeforeProperties`      | `int`                  | `0`                 | `0`<pre>api_key: !vault prod/api_key</pre>`1`<pre>api_key:<br>  !vault prod/api_key</pre>                                                                                                                                |
| `spacesBeforeProperties`          | `?int`                 | `null`              | `null` (`api_key: !vault prod/api_key`)<br>`3` (`api_key:   !vault prod/api_key`)                                                                                                                                        |
| `lineBreaksBetweenProperties`     | `int`                  | `0`                 | `0`<pre>api_key: &key !vault prod/api_key</pre>`1`<pre>api_key: &key<br>  !vault prod/api_key</pre>                                                                                                                      |
| `spacesBetweenProperties`         | `?int`                 | `null`              | `null` (`api_key: &key !vault prod/api_key`)<br>`2` (`api_key: &key  !vault prod/api_key`)                                                                                                                               |
| `lineBreaksBeforeValue`           | `int`                  | `0`                 | `0`<pre>name: Acme Shop</pre>`1`<pre>name:<br>  Acme Shop</pre>`2`<pre>name:<br><br>  Acme Shop</pre>                                                                                                                    |
| `spacesBeforeValue`               | `?int`                 | `null`              | `null` (`name: Acme Shop`)<br>`4` (`host:    localhost`)                                                                                                                                                                 |
| `valueCommentPlacement`           | `LineCommentPlacement` | `IN_FRONT_OF_ENTRY` | `IN_FRONT_OF_ENTRY`<pre># Shop name<br>name: Acme Shop</pre>`IN_FRONT_OF_PROPERTIES`<pre>api_key:<br>  # API key<br>  !vault prod/api_key</pre>`BEHIND_PROPERTIES`<pre>api_key: !vault # API key<br>  prod/api_key</pre> |
| `isValueTrailingCommentBehindKey` | `bool`                 | `false`             | `false`<pre>limits:<br>  !quota # per day<br>  orders: 100</pre>`true`<pre>limits: # per day<br>  !quota<br>  orders: 100</pre>                                                                                          |

A new key gets the quotes it needs. A key can't be a block scalar, so `withKeyType()` throws for `LITERAL` and
`FOLDED`. A merge key (`<<`) accepts only a format with the key type `PLAIN`, in block and flow style alike, because
`"<<"` in quotes is an ordinary key.

`isValueTrailingCommentBehindKey` applies to a block collection or an empty value whose anchor or tag stands on a line
below the key. When the anchor or the tag stands on the line of the key, the comment always stands behind it.

`spacesBeforeKey` applies only to a key with a tag.

A block collection as the value always starts on a new line and takes the column of its entries from its own
`indentation`. So the parser records `lineBreaksBeforeValue` `0` for it, and the entry ignores `spacesBeforeValue`.
When you replace the collection with a scalar, the scalar stands behind the colon.

### Block Sequence Entries

An entry of a block sequence has a `SequenceItemFormat`. The example below edits this file:

```yaml
# config/locales.yaml
locales:
  - en
  - de
  - fr
```

This example writes a blank line above the second entry, so the default locale `en` stands alone at the top:

```php
$locales = new Parser()->parseFile('config/locales.yaml')[0]['locales'];

$second = $locales->data[1];
$second->format = $second->format->withBlankLinesBefore(1);
```

```diff
 locales:
   - en
+
   - de
   - fr
```

`SequenceItemFormat` has these properties:

| Property                                | Type                   | Default             | Values                                                                                                                                                                                        |
| --------------------------------------- | ---------------------- | ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `blankLinesBefore`                      | `int`                  | `0`                 | `0` (no blank line)<br>`1` (one blank line)<br>`2` (two blank lines)                                                                                                                          |
| `lineBreaksBeforeProperties`            | `int`                  | `0`                 | `0`<pre>- !vault prod/api_key</pre>`1`<pre>-<br>  !vault prod/api_key</pre>                                                                                                                   |
| `spacesBeforeProperties`                | `?int`                 | `null`              | `null` (`- !vault prod/api_key`)<br>`3` (`-   !vault prod/api_key`)                                                                                                                           |
| `lineBreaksBetweenProperties`           | `int`                  | `0`                 | `0`<pre>- &key !vault prod/api_key</pre>`1`<pre>- &key<br>  !vault prod/api_key</pre>                                                                                                         |
| `spacesBetweenProperties`               | `?int`                 | `null`              | `null` (`- &key !vault prod/api_key`)<br>`2` (`- &key  !vault prod/api_key`)                                                                                                                  |
| `lineBreaksBeforeValue`                 | `int`                  | `0`                 | `0`<pre>- en</pre>`1`<pre>-<br>  en</pre>`2`<pre>-<br><br>  en</pre>                                                                                                                          |
| `spacesBeforeValue`                     | `?int`                 | `null`              | `null` (`- en`)<br>`3` (`-   en`)                                                                                                                                                             |
| `valueCommentPlacement`                 | `LineCommentPlacement` | `IN_FRONT_OF_ENTRY` | `IN_FRONT_OF_ENTRY`<pre># Default<br>- en</pre>`IN_FRONT_OF_PROPERTIES`<pre>-<br>  # API key<br>  !vault prod/api_key</pre>`BEHIND_PROPERTIES`<pre>- !vault # API key<br>  prod/api_key</pre> |
| `isValueTrailingCommentBehindIndicator` | `bool`                 | `false`             | `false`<pre>-<br>  !quota # per day<br>  orders: 100</pre>`true`<pre>- # per day<br>  !quota<br>  orders: 100</pre>                                                                           |

The properties work like those of a [block mapping entry](#block-mapping-entries), with the `-` in place of the key.
The spaces on a new line count from the column of the `-`. A block mapping behind the `-` takes its column from its own
`indentation` too, so `-   name: Acme Shop` records an `indentation` of `4` on the mapping and no spaces on the entry.

### Flow Mapping Entries

An entry of a flow mapping has a `FlowMappingKeyValuePairFormat`. The example below edits this file:

```yaml
# config/cache.yaml
redis: {host: cache.example.com, port: 6379}
```

This example writes every key of `redis` in double quotes:

```php
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;

$redis = new Parser()->parseFile('config/cache.yaml')[0]['redis'];

foreach ($redis->data as $entry) {
    if ($entry instanceof YamlFlowMappingKeyValuePair) {
        $entry->format = $entry->format->withKeyType(StringType::DOUBLE_QUOTED);
    }
}
```

```diff
-redis: {host: cache.example.com, port: 6379}
+redis: {"host": cache.example.com, "port": 6379}
```

`FlowMappingKeyValuePairFormat` has these properties, in the order of the parts they place, from the `{` or the comma
in front of the entry to the comma or the `}` behind it:

| Property                      | Type                   | Default             | Values                                                                                                                                                                                                                                           |
| ----------------------------- | ---------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `lineBreaksBefore`            | `int`                  | `0`                 | `0`<pre>{host: cache.example.com}</pre>`1`<pre>{<br>  host: cache.example.com}</pre>                                                                                                                                                             |
| `spacesBefore`                | `?int`                 | `null`              | `null` (`{host: cache.example.com}`)<br>`1` (`{ host: cache.example.com}`)                                                                                                                                                                       |
| `keyType`                     | `StringType`           | `PLAIN`             | `PLAIN` (`{port: 6379}`)<br>`SINGLE_QUOTED` (`{'port': 6379}`)<br>`DOUBLE_QUOTED` (`{"port": 6379}`)                                                                                                                                             |
| `lineBreaksBeforeKey`         | `int`                  | `0`                 | `0`<pre>{!!str 404: Not Found}</pre>`1`<pre>{!!str<br>  404: Not Found}</pre>                                                                                                                                                                    |
| `spacesBeforeKey`             | `?int`                 | `null`              | `null` (`{!!str 404: Not Found}`)<br>`2` (`{!!str  404: Not Found}`)                                                                                                                                                                             |
| `lineBreaksBeforeColon`       | `int`                  | `0`                 | `0`<pre>{port: 6379}</pre>`1`<pre>{port<br>  : 6379}</pre>                                                                                                                                                                                       |
| `spacesBeforeColon`           | `?int`                 | `null`              | `null` (`{port: 6379}`)<br>`1` (`{port : 6379}`)                                                                                                                                                                                                 |
| `lineBreaksBeforeProperties`  | `int`                  | `0`                 | `0`<pre>{api_key: !vault prod/api_key}</pre>`1`<pre>{api_key:<br>  !vault prod/api_key}</pre>                                                                                                                                                    |
| `spacesBeforeProperties`      | `?int`                 | `null`              | `null` (`{api_key: !vault prod/api_key}`)<br>`3` (`{api_key:   !vault prod/api_key}`)                                                                                                                                                            |
| `lineBreaksBetweenProperties` | `int`                  | `0`                 | `0`<pre>{api_key: &key !vault prod/api_key}</pre>`1`<pre>{api_key: &key<br>  !vault prod/api_key}</pre>                                                                                                                                          |
| `spacesBetweenProperties`     | `?int`                 | `null`              | `null` (`{api_key: &key !vault prod/api_key}`)<br>`2` (`{api_key: &key  !vault prod/api_key}`)                                                                                                                                                   |
| `lineBreaksBeforeValue`       | `int`                  | `0`                 | `0`<pre>{port: 6379}</pre>`1`<pre>{port:<br>    6379}</pre>                                                                                                                                                                                      |
| `spacesBeforeValue`           | `?int`                 | `null`              | `null` (`{port: 6379}`)<br>`0` (`{"port":6379}`)                                                                                                                                                                                                 |
| `lineBreaksBeforeComma`       | `int`                  | `0`                 | `0`<pre>{port: 6379, db: 0}</pre>`1`<pre>{port: 6379<br>, db: 0}</pre>                                                                                                                                                                           |
| `spacesBeforeComma`           | `?int`                 | `null`              | `null` (`{port: 6379, db: 0}`)<br>`1` (`{port: 6379 , db: 0}`)                                                                                                                                                                                   |
| `valueCommentPlacement`       | `LineCommentPlacement` | `IN_FRONT_OF_ENTRY` | `IN_FRONT_OF_ENTRY`<pre>{# Cache server<br>  host: cache.example.com}</pre>`IN_FRONT_OF_PROPERTIES`<pre>{api_key:<br>  # API key<br>  !vault prod/api_key}</pre>`BEHIND_PROPERTIES`<pre>{api_key: !vault<br>  # API key<br>  prod/api_key}</pre> |

The gaps work like those of a [block mapping entry](#line-breaks-and-spaces-between-the-parts-of-an-entry). On a new
line, the spaces in front of the pair and in front of the comma count from the key, the `-` or the flow entry that
holds the mapping, and every other gap counts from the column of the pair. `null` writes no space behind the `{` and
one space behind a comma. On a new line in front of the pair, it writes the `indentation` of the mapping. This example
puts each pair and the `}` on a line of its own:

```php
$redis = new Parser()->parseFile('config/cache.yaml')[0]['redis'];

foreach ($redis->data as $entry) {
    $entry->format = $entry->format->withLineBreaksBefore(1);
}
$redis->format = $redis->format->withLineBreaksBeforeCloser(1);
```

```diff
-redis: {host: cache.example.com, port: 6379}
+redis: {
+  host: cache.example.com,
+  port: 6379
+}
```

The gap behind the last entry belongs to the mapping, as
[Flow Collections](#flow-collections) shows. Behind a key without quotes, a colon ends the key only when whitespace or
a bracket follows it. So when `spacesBeforeValue` is `0`, YAML Surgeon still writes a space behind the colon of such a
key, unless the value is a flow collection, as in `{ports:[80, 443]}`. A quoted key keeps the colon directly in front
of its value, as in `{"port":6379}`. A key can't be a block scalar here either, so `withKeyType()` throws for
`LITERAL` and `FOLDED`.

### Flow Sequence Entries

An entry of a flow sequence has a `FlowSequenceItemFormat`. This example writes a space inside each bracket of
`locales`:

```php
$locales = $config['shop']['locales'];

$first = $locales->data[0];
$first->format = $first->format->withSpacesBefore(1);
$locales->format = $locales->format->withSpacesBeforeCloser(1);
```

```diff
-  locales: [en, de, fr]
+  locales: [ en, de, fr ]
```

The space in front of the `]` belongs to the sequence, so the example sets it on the `FlowCollectionFormat`.
`FlowSequenceItemFormat` has these properties, in the order of the parts they place, from the `[` or the comma in
front of the entry to the comma or the `]` behind it:

| Property                      | Type                   | Default             | Values                                                                                                                                    |
| ----------------------------- | ---------------------- | ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `lineBreaksBefore`            | `int`                  | `0`                 | `0`<pre>[en, de]</pre>`1`<pre>[<br>  en, de]</pre>                                                                                        |
| `spacesBefore`                | `?int`                 | `null`              | `null` (`[en, de]`)<br>`1` (`[ en, de]`)                                                                                                  |
| `lineBreaksBetweenProperties` | `int`                  | `0`                 | `0`<pre>[&key !vault prod/api_key]</pre>`1`<pre>[&key<br>  !vault prod/api_key]</pre>                                                     |
| `spacesBetweenProperties`     | `?int`                 | `null`              | `null` (`[&key !vault prod/api_key]`)<br>`2` (`[&key  !vault prod/api_key]`)                                                              |
| `lineBreaksBeforeValue`       | `int`                  | `0`                 | `0`<pre>[!vault prod/api_key]</pre>`1`<pre>[!vault<br>  prod/api_key]</pre>                                                               |
| `spacesBeforeValue`           | `?int`                 | `null`              | `null` (`[!vault prod/api_key]`)<br>`2` (`[!vault  prod/api_key]`)                                                                        |
| `lineBreaksBeforeComma`       | `int`                  | `0`                 | `0`<pre>[en, de]</pre>`1`<pre>[en<br>, de]</pre>                                                                                          |
| `spacesBeforeComma`           | `?int`                 | `null`              | `null` (`[en, de]`)<br>`1` (`[en , de]`)                                                                                                  |
| `valueCommentPlacement`       | `LineCommentPlacement` | `IN_FRONT_OF_ENTRY` | `IN_FRONT_OF_ENTRY`<pre>[# API key<br>  !vault prod/api_key]</pre>`BEHIND_PROPERTIES`<pre>[!vault<br>  # API key<br>  prod/api_key]</pre> |

The gaps work like those of a [flow mapping entry](#flow-mapping-entries). An entry starts with the anchor and the
tag of its value, so its `lineBreaksBefore` and `spacesBefore` place them, and `withValueCommentPlacement()` throws for
`IN_FRONT_OF_PROPERTIES`.

## Documents and Document Collections

The format of a document collection records the byte order mark and the line breaks of the file. The format of a
document records the blank lines and spaces around its `---` and `...` lines and around its **root node**, the node
that holds the content of the document.

### Document Collections

A `YamlDocumentCollection` has a `DocumentCollectionFormat`. Some editors on Windows write a byte order mark, the
bytes `EF BB BF`, in front of the first line of a file. This example writes the file without it:

```php
use YamlSurgeon\Dumper;

$documents = new Parser()->parseFile('config/shop.yaml');

$documents->format = $documents->format->withHasByteOrderMark(false);
new Dumper()->writeFile($documents, 'config/shop.yaml');
```

The parser sets `hasByteOrderMark` when the file starts with these bytes, and `Dumper` writes them only when it is
`true`. `DocumentCollectionFormat` has these properties:

| Property           | Type        | Default | Values                                                                                              |
| ------------------ | ----------- | ------- | --------------------------------------------------------------------------------------------------- |
| `hasByteOrderMark` | `bool`      | `false` | `false` (the file starts with its first line)<br>`true` (the file starts with the bytes `EF BB BF`) |
| `lineBreak`        | `LineBreak` | `LF`    | `LF` (`\n`)<br>`CRLF` (`\r\n`)                                                                      |

The parser reads `lineBreak` from the end of the first line, and keeps `LF` for a file without a line break. `Dumper`
ends every line it writes with this line break, so change `lineBreak` to convert a file to Windows line breaks:

```php
use YamlSurgeon\Enum\LineBreak;

$documents->format = $documents->format->withLineBreak(LineBreak::CRLF);
new Dumper()->writeFile($documents, 'config/shop.yaml');
```

Every line of the file then ends with `\r\n`, including the lines of the nodes you didn't change.

### Documents

A `YamlDocument` has a `DocumentFormat`. This example adds a document with a blank line above its `---` line:

```php
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\YamlDocument;

$staging = new YamlMapping();
$staging['name'] = new YamlString('staging');

$documents[] = new YamlDocument(
    $staging,
    format: new DocumentFormat()->withBlankLinesBeforeStartMarker(1),
    hasStartMarker: true,
);
```

```diff
 database:
   host: db.example.com
   port: 5432
+...
+
+---
+name: staging
```

Without a `...` line, the blank line would belong to the document in front of it, so `Dumper` writes one.

`DocumentFormat` has these properties, in the order they appear in the file:

| Property                      | Type                   | Default             | Values                                                                                                                                      |
| ----------------------------- | ---------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `blankLinesBeforeStartMarker` | `int`                  | `0`                 | `0` (no blank line)<br>`1` (one blank line above `---`)                                                                                     |
| `lineBreaksBeforeProperties`  | `int`                  | `0`                 | `0`<pre>--- !vault prod/api_key</pre>`1`<pre>---<br>!vault prod/api_key</pre>                                                               |
| `spacesBeforeProperties`      | `?int`                 | `null`              | `null` (`--- !vault prod/api_key`)<br>`3` (`---   !vault prod/api_key`)                                                                     |
| `lineBreaksBetweenProperties` | `int`                  | `0`                 | `0`<pre>--- &key !vault prod/api_key</pre>`1`<pre>--- &key<br>!vault prod/api_key</pre>                                                     |
| `spacesBetweenProperties`     | `?int`                 | `null`              | `null` (`--- &key !vault prod/api_key`)<br>`2` (`--- &key  !vault prod/api_key`)                                                            |
| `lineBreaksBeforeRootNode`    | `int`                  | `1`                 | `0`<pre>--- Acme Shop</pre>`1`<pre>---<br>Acme Shop</pre>`2`<pre>---<br><br>Acme Shop</pre>                                                 |
| `spacesBeforeRootNode`        | `?int`                 | `null`              | `null`<pre>--- !vault<br>prod/api_key</pre>`2`<pre>--- !vault<br>  prod/api_key</pre>                                                       |
| `rootNodeCommentPlacement`    | `LineCommentPlacement` | `BEHIND_PROPERTIES` | `IN_FRONT_OF_PROPERTIES`<pre># API key<br>!vault<br>prod/api_key</pre>`BEHIND_PROPERTIES`<pre>--- !vault<br># API key<br>prod/api_key</pre> |
| `blankLinesBehindRootNode`    | `int`                  | `0`                 | `0` (no blank line)<br>`1` (one blank line below the root node)                                                                             |
| `blankLinesBehindEndMarker`   | `int`                  | `0`                 | `0` (no blank line)<br>`1` (one blank line below `...`)                                                                                     |

The properties of the root node are its anchor and its tag, as for the value of an entry. Each gap between the `---`,
the properties and the root node has a count of line breaks and a number of spaces. The `lineBreaksBefore` property
counts the line breaks in front of a part, and the `spacesBefore` property holds the spaces in front of it on the same
line, or its column on a new line. `null` writes one space on the line of the `---` and column 0 on a new line. This
example moves the root node onto the line of its tag:

```php
$documents = new Parser()->parseString("--- !vault\nprod/api_key\n");

$documents[0]->format = $documents[0]->format->withLineBreaksBeforeRootNode(0);
```

```diff
---- !vault
-prod/api_key
+--- !vault prod/api_key
```

A document without a `---` line counts as if that line stood above its first line. So `lineBreaksBeforeRootNode`
`1` puts the root node on the first line, `2` leaves one blank line on top, and `0` writes the same as `1`.

Comment lines in front of the root node always put the root node on a new line. A root block collection always starts
on a new line too. When `lineBreaksBeforeRootNode` is `0`, `spacesBeforeRootNode` counts the spaces on the line of the
`---`, so the collection starts in column 0. Otherwise the collection takes the column of its entries from
`spacesBeforeRootNode`. YAML Surgeon writes a column left of 0 as 0, and at least one space where YAML needs one, such
as behind `---`.

`rootNodeCommentPlacement` records whether the comment lines of the root node stand above its anchor and tag or below
them. A document has no entry, so `withRootNodeCommentPlacement()` throws for `IN_FRONT_OF_ENTRY`.

`blankLinesBehindRootNode` counts the blank lines behind the root node. When the document ends in comment lines, the
**closing comment**, it counts only the blank lines in front of them, as
[Comments at the End of a File](04-comments.md#comments-at-the-end-of-a-file) shows.

The `---` and `...` lines themselves are the `hasStartMarker` and `hasEndMarker` properties of the document, as
[Adding and Removing Documents](02-editing.md#adding-and-removing-documents) shows. The blank lines above a `---` line
need that line. A document without one throws an `\InvalidArgumentException` when its format has a
`blankLinesBeforeStartMarker` other than `0`:

```text
A YamlDocument without a "---" line can not have directives, nor comments or blank lines around that line.
```

A document without a `...` line throws an `\InvalidArgumentException` for a `blankLinesBehindEndMarker` other than
`0`, with the message `A YamlDocument without a "..." line can not have comments or blank lines behind that line.`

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

| Spelling                                                                                                     | In the file                                                         | YAML Surgeon writes                                               |
| ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------- | ----------------------------------------------------------------- |
| A casing other than lowercase, uppercase or capitalized                                                      | `nUlL`, `TrUe`, `0xaB`                                              | `null`, `True`, `0xab`                                            |
| Underscores in other places than every third digit                                                           | `12_34`, `1_2.3_4`, `0x1_A`                                         | `1_234`, `12.34`, `0x1A`                                          |
| Leading zeros in front of another digit                                                                      | `00.5`, `0x00FF`, `0o014`                                           | `0.5`, `0xFF`, `0o14`                                             |
| Trailing zeros behind another digit after the point                                                          | `1.50`, `1.50e3`                                                    | `1.5`, `1.5e3`                                                    |
| No digit in front of or behind the point                                                                     | `.5`, `1.`                                                          | `0.5`, `1.0`                                                      |
| An exponent in another form than `1.5e3` or `1e3`                                                            | `15e2`, `1.0e3`, `1e03`                                             | `1.5e3`, `1e3`, `1e3`                                             |
| More digits than a PHP `float` holds                                                                         | `0.12345678901234567890`                                            | `0.12345678901234568`                                             |
| An escape for a character YAML can print                                                                     | `"a\tb"`, `"\/"`, `"\x41"`, `"\u00e4"`, `"\_"`                      | The character itself                                              |
| A long escape or lowercase hex for a control character                                                       | `"\x1b"`, `"\u000a"`, `"\x7f"`                                      | `"\e"`, `"\n"`, `"\x7F"`                                          |
| A blank line in double quotes, which YAML reads as single `\n`                                               | <pre>"first<br><br>  second"</pre>                                  | `"first\nsecond"`                                                 |
| A `\` at a line end, which drops the line break from the text                                                | <pre>"first \\<br>  second"</pre>                                   | `"first second"`                                                  |
| A folded string or a string over several lines broken at another column                                      | Column 60 or 100                                                    | Column 80 or 120                                                  |
| A line break that differs from the one of the first line                                                     | `\n` when the first line ends with `\r\n`                           | `\r\n`                                                            |
| Spaces at the end of a line                                                                                  | `shop:` followed by a space                                         | `shop:`                                                           |
| A tab between two parts of a line                                                                            | `port:` followed by a tab and `5432`                                | `port: 5432`                                                      |
| Several spaces between an anchor or a tag and the comment behind it, when the value starts below the comment | <pre>api_key: !vault   # API key<br>  prod/api_key</pre>            | <pre>api_key: !vault # API key<br>  prod/api_key</pre>            |
| A `#` sign directly behind a comma or a colon in flow style                                                  | `[80,# HTTP`, `{"host":# Cache server`                              | `[80, # HTTP`, `{"host": # Cache server`                          |
| Comment lines that start in different columns                                                                | <pre># Supported locales<br>  # The first one is the default.</pre> | <pre># Supported locales<br># The first one is the default.</pre> |

In mixed case, the first letter decides the casing, and in a hexadecimal number the first letter behind `0x`. An
underscore splits the digits into groups of three, or of four in a hexadecimal number. In a comment over several
lines, the first line decides the column of every line.
[What Changes in the Output](03-writing.md#what-changes-in-the-output) explains how YAML Surgeon picks the column a
string breaks its lines at.

The table applies to every node that YAML Surgeon writes from its value and its format, which is each node you change.
A node you don't change keeps its spelling, because the dumper copies it from the file, keeping its original format.
Line breaks are the exception, because every line of the output ends with the `lineBreak` of the document collection.

## Learn More

- [Editing YAML](02-editing.md): Convert a block collection to flow style and back with `NodeConverter`.
- [Writing YAML](03-writing.md): Write every node from its format with `forceRecreate` to see what the formats keep.
- [Supported YAML](08-yaml-support.md): Check which unquoted words YAML 1.2 reads as booleans, nulls or numbers.
- [Comments](04-comments.md): Set the spaces around a `#` sign with the `withX()` methods of `LineComment` and
  `TrailingComment`.

---

<p><a href="05-anchors-and-tags.md">← Anchors, Aliases and Tags</a></p>
<p align="right"><a href="07-front-matter.md">How to Edit the Front Matter of a Markdown File →</a></p>
