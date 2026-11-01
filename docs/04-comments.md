# Comments

1. [Where a Comment Belongs](#where-a-comment-belongs)
   1. [Comments in Flow Collections](#comments-in-flow-collections)
   2. [Comments at the End of a File](#comments-at-the-end-of-a-file)
   3. [Comments Next to the Document Markers](#comments-next-to-the-document-markers)
2. [Properties of a Comment](#properties-of-a-comment)
3. [Changing a Comment](#changing-a-comment)
4. [Adding a Comment](#adding-a-comment)
5. [Removing a Comment](#removing-a-comment)
6. [Indentation of a Line Comment](#indentation-of-a-line-comment)
   1. [Comments at the Start of a Line](#comments-at-the-start-of-a-line)
7. [Comments Over Several Lines](#comments-over-several-lines)
8. [Learn More](#learn-more)

YAML Surgeon keeps every comment in a file, and you can read and change each one. A comment belongs to the node it
describes, so you read, change, add and remove it on that node.

## Where a Comment Belongs

A node has two kinds of comments. Its `lineComment` property holds the **line comment**, the comment on the lines
above the node. Its `trailingComment` property holds the **trailing comment**, the comment behind the node on the same
line:

```yaml
# config/shop.yaml
shop:   # one shop per file
  name: Acme Shop    # shown in the page title

  # Languages the shop is translated into
  locales: [en, de]
```

```php
$documents = new Parser()->parseFile('config/shop.yaml');
$shop = $documents[0]['shop'];

$shop->lineComment->text;                // 'config/shop.yaml'
$shop->trailingComment->text;            // 'one shop per file'
$shop['name']->trailingComment->text;    // 'shown in the page title'
$shop['locales']->lineComment->text;     // 'Languages the shop is translated into'
$shop['name']->lineComment;              // null
```

A comment above a key belongs to the **value** of that key, because the value is the node you read with
`$shop['locales']`. So the first line of the file, `# config/shop.yaml`, is the line comment of the value of `shop`.

A comment on lines that hold nothing else is a `YamlSurgeon\Node\LineComment` object, and a comment behind content on
the same line is a `YamlSurgeon\Node\TrailingComment` object. So `lineComment` holds a `LineComment` and
`trailingComment` a `TrailingComment`, or `null` when the node has no such comment. The comments of flow collections,
documents and directives in the sections below use the same two classes.
[Properties of a Comment](#properties-of-a-comment) lists what they record.

### Comments in Flow Collections

A **flow collection** writes its entries inside brackets, such as `[en, de]`. In a flow collection, a comment behind a
comma belongs to the entry in front of the comma. The comment lines above the closing `]` or `}` are the
`closingComment` of the collection:

```yaml
ports: [
  80,   # HTTP
  443,  # HTTPS
  # 8080 for local tests
]
```

```php
$ports = $documents[0]['ports'];

$ports[0]->trailingComment->text; // 'HTTP'
$ports[1]->trailingComment->text; // 'HTTPS'
$ports->closingComment->text;     // '8080 for local tests'
```

A block collection has no closing comment. When you convert the flow collection to block style, the closing comment
becomes the trailing comment of the last value:

```php
use YamlSurgeon\NodeConverter;

$documents[0]['ports'] = new NodeConverter()->flowSequenceToBlockSequence($documents[0]['ports']);
```

```yaml
ports:
  - 80   # HTTP
  - 443  # HTTPS
         # 8080 for local tests
```

The value `443` already has a trailing comment, so the closing comment continues it on the line below, and
`$documents[0]['ports'][1]->trailingComment->text` is `"HTTPS\n8080 for local tests"`. When the last value has no
trailing comment, the closing comment becomes one, so the line reads `- 443 # 8080 for local tests`.

### Comments at the End of a File

Comment lines at the end of a file describe no node, so they are the **closing comment** of the document:

```yaml
shop:
  name: Acme Shop

# Removed in version 2:
# legacy: true
```

```php
$documents[0]->closingComment->text; // "Removed in version 2:\nlegacy: true"
```

### Comments Next to the Document Markers

The `---` line starts a document and the `...` line ends it. The comments next to these two lines belong to the
document:

```yaml
# Production settings
--- # main
host: example.com
... # end
# Generated, do not edit
```

```php
$documents[0]->startMarkerLineComment->text;     // 'Production settings'
$documents[0]->startMarkerTrailingComment->text; // 'main'
$documents[0]->endMarkerTrailingComment->text;   // 'end'
$documents[0]->endMarkerClosingComment->text;    // 'Generated, do not edit'
```

Comment lines below the `...` line of the last document are its `endMarkerClosingComment`, while comment lines above
that `...` line stay its `closingComment`. Below any other `...` line, comment lines belong to the document that
follows, the same way as comment lines at the top of a file.

Each [directive](08-yaml-support.md#directives) above the `---` line, such as `%YAML 1.2`, is a
`YamlSurgeon\Node\Directive` object in `$documents[0]->directives`. A directive has a `lineComment` and a
`trailingComment` of its own. You can't assign them on the directive. Call `withLineComment()` or
`withTrailingComment()` instead, and assign a list with the copy to `directives`. This example starts from a document
with `%YAML 1.2` above its `---` line:

```php
use YamlSurgeon\Node\TrailingComment;

$directives = $documents[0]->directives;
$directives[0] = $directives[0]->withTrailingComment(new TrailingComment('needs 1.2'));
$documents[0]->directives = $directives;
```

```diff
-%YAML 1.2
+%YAML 1.2 # needs 1.2
 ---
 host: example.com
```

## Properties of a Comment

A `LineComment` records a comment on lines that hold nothing else. In `config/shop.yaml`, the line comment of
`locales` has these values:

| Property        | Holds                                                                          | Line comment of `locales`                 |
| --------------- | ------------------------------------------------------------------------------ | ----------------------------------------- |
| `text`          | The comment without the `#` sign and the spaces behind it                      | `'Languages the shop is translated into'` |
| `isAtLineStart` | Whether the `#` sign stands in the first column, whatever the line below       | `false`                                   |
| `indentation`   | The spaces in front of the `#` sign, counted from the line below               | `0`                                       |
| `leadingSpaces` | The spaces between the `#` sign and the text                                   | `1`                                       |
| `blankLines`    | The number of blank lines in front of each comment line and below the last one | `[]`                                      |

A `TrailingComment` records a comment behind content on the same line. The trailing comment of `name` has these
values:

| Property        | Holds                                                     | Trailing comment of `name`  |
| --------------- | --------------------------------------------------------- | --------------------------- |
| `text`          | The comment without the `#` sign and the spaces behind it | `'shown in the page title'` |
| `spacesBefore`  | The spaces between the content and the `#` sign           | `4`                         |
| `leadingSpaces` | The spaces between the `#` sign and the text              | `1`                         |

A trailing comment has no `blankLines`, because a blank line ends it.
[Comments Over Several Lines](#comments-over-several-lines) shows how both kinds continue on the lines below.

## Changing a Comment

You can't change a `LineComment` or a `TrailingComment` object in place. Call `withText()` with the new text
instead, and assign the copy it returns to the node:

```php
$shop['name']->trailingComment = $shop['name']->trailingComment->withText('used in the page title');
$shop['locales']->lineComment = $shop['locales']->lineComment->withText('Languages of the shop');
```

```diff
 shop:   # one shop per file
-  name: Acme Shop    # shown in the page title
+  name: Acme Shop    # used in the page title

-  # Languages the shop is translated into
+  # Languages of the shop
   locales: [en, de]
```

The copy keeps the other properties of the old comment, so only the text changes. Assigning the copy counts as a
change to the node, so `Dumper` writes the node again with the new comment. The other properties have methods that
work the same way:

- `LineComment`: `withIndentation()`, `withLeadingSpaces()` and `withBlankLines()`, plus `asIndented()` and
  `asLineStart()` for `isAtLineStart`.
- `TrailingComment`: `withSpacesBefore()` and `withLeadingSpaces()`.

A `#` sign without a space in front of it starts no comment, so `withSpacesBefore()` with a value below `1` throws an
`\InvalidArgumentException` with the message `TrailingComment $spacesBefore must be at least 1.`

## Adding a Comment

Create a `LineComment` or a `TrailingComment` and assign it to the node. This example starts from `config/shop.yaml`
without its comments and its blank line:

```php
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;

$shop->trailingComment = new TrailingComment('one shop per file');
$shop['name']->trailingComment = new TrailingComment('shown in the page title')->withSpacesBefore(4);
$shop['locales']->lineComment = new LineComment('Languages the shop is translated into');
```

```yaml
shop: # one shop per file
  name: Acme Shop    # shown in the page title
  # Languages the shop is translated into
  locales: [en, de]
```

The constructor takes the text without the `#` sign. Every other property gets its default value. By default, a
trailing comment stands one space behind its value, with one space between the `#` sign and the text. A line comment
has an `indentation` of `0` by default, so it lines up with the key below it, wherever that key stands. To change a
default, call the `withX()` methods from [Changing a Comment](#changing-a-comment), as `withSpacesBefore(4)` does for
the comment behind `Acme Shop`.

To add comment lines at the end of a file, set the closing comment of the document:

```php
$documents[0]->closingComment = new LineComment('End of the shop settings');
```

The closing comment counts from the first column, so the line `# End of the shop settings` starts there, below
`locales`.

## Removing a Comment

Set the comment to `null`. This example starts from `config/shop.yaml` as it is at the top of this page:

```php
$shop['name']->trailingComment = null;
$shop['locales']->lineComment = null;
```

```diff
 shop:   # one shop per file
-  name: Acme Shop    # shown in the page title
+  name: Acme Shop

-  # Languages the shop is translated into
   locales: [en, de]
```

The first statement removes `# shown in the page title` and the spaces in front of it. The second one removes the line
`# Languages the shop is translated into`, but the blank line above it stays, because that blank line belongs to the
entry of `locales` and not to the comment.

Removing a node also removes its comments. Replacing a node removes them too, so copy them to the new node first, as
[Replacing a Value](02-editing.md#replacing-a-value) shows.

## Indentation of a Line Comment

The `indentation` of a line comment counts from the indentation of the line below the comment. `0` lines the comment
up with that line, `2` indents it two spaces deeper and `-2` two spaces less:

```php
$shop['locales']->lineComment = $shop['locales']->lineComment->withIndentation(2);
```

```diff
-  # Languages the shop is translated into
+    # Languages the shop is translated into
   locales: [en, de]
```

Because the comment counts from the line below it, it moves with that line. When `locales` moves to another
indentation, its comment moves the same number of spaces. The line below a comment depends on where the comment
stands:

- Above a key or a `-`: The line of the key or the `-`.
- Between a key and its value: The line of the value.
- Above the closing `]` or `}` of a flow collection: The line of the `]` or `}`.
- Above a directive or a `---` line, below a `...` line or at the end of a document: The first column.

The `# 8080 for local tests` line in [Comments in Flow Collections](#comments-in-flow-collections) has an
`indentation` of `2`, because it stands two spaces deeper than the `]` below it.

### Comments at the Start of a Line

A comment that starts in the first column above an indented line is often a line of YAML that someone commented out.
YAML Surgeon reads such a comment with `isAtLineStart` set to `true`, so it stays in the first column when the line
below it moves:

```yaml
stores:
  acme:
    name: Acme Shop
    # Languages the shop is translated into
    locales: [en, de]
#    debug: true
    debug: false
```

```php
$documents[0]['shop'] = $documents[0]['stores']['acme'];
unset($documents[0]['stores']);
```

```yaml
shop:
  name: Acme Shop
  # Languages the shop is translated into
  locales: [en, de]
#    debug: true
  debug: false
```

The comment above `locales` moves two spaces to the left with its key, while `#    debug: true` stays in the first
column. The four spaces behind its `#` sign are its `leadingSpaces`, and they stay as well. A comment at the start
of a line always has an `indentation` of `0`.

Call `asIndented()` to line the comment up with the line below it, and `asLineStart()` to put it back in the first
column:

```php
$debug = $documents[0]['shop']['debug'];
$debug->lineComment = $debug->lineComment->asIndented();
```

```diff
-#    debug: true
+  #    debug: true
   debug: false
```

`asIndented()` keeps the `indentation` of the comment, and `asLineStart()` sets it to `0`. Calling
`withIndentation()` with a value other than `0` on a comment at the start of a line throws an
`\InvalidArgumentException`:

```text
LineComment $indentation must be 0 when the comment is at the start of its line.
```

## Comments Over Several Lines

A line comment over several lines is one `LineComment`. Its `text` property joins the lines with `"\n"`:

```php
$shop['locales']->lineComment = new LineComment("Languages the shop is translated into\nAdd a locale here first");
```

```yaml
  # Languages the shop is translated into
  # Add a locale here first
  locales: [en, de]
```

A trailing comment can span several lines too. YAML Surgeon reads a comment line as part of the trailing comment above
it when its `#` sign stands in the same column:

```yaml
  name: Acme Shop    # shown in the page title
                     # keep it short
```

```php
$shop['name']->trailingComment->text; // "shown in the page title\nkeep it short"
```

`Dumper` puts the `#` sign of each further line of a trailing comment below the `#` sign of the first line, so
`new TrailingComment("shown in the page title\nkeep it short")->withSpacesBefore(4)` writes the two lines above.

The `blankLines` property of a line comment counts the blank lines in front of each of its lines and below the last
one:

```yaml
shop:
  # Shown in the page title


  # Keep it short
  name: Acme Shop
  # Languages the shop is translated into
  # Add a locale here first

  locales: [en, de]
```

```php
$shop['name']->lineComment->text;          // "Shown in the page title\nKeep it short"
$shop['name']->lineComment->blankLines;    // [1 => 2]
$shop['locales']->lineComment->blankLines; // [2 => 1]
```

Each key of the array is the index of the comment line that the blank lines stand in front of, counted from `0`, and
each value is the number of blank lines. So `[1 => 2]` means two blank lines in front of `# Keep it short`. The blank
lines between the last comment line and the key take the number of comment lines as their key, so the blank line
above `locales` is `[2 => 1]`. To change them, call `withBlankLines()` with an array of the same shape. A negative
number throws an `\InvalidArgumentException`.

## Learn More

- [Formatting](06-formatting.md): Change the blank line above a key, which stays when you remove the comment above it.
- [Editing YAML](02-editing.md): See which edits keep the comments of a node and which remove them.

---

<p><a href="03-writing.md">← Writing YAML</a></p>
<p align="right"><a href="05-anchors-and-tags.md">Anchors, Aliases and Tags →</a></p>
