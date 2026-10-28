# Comments

1. [Where a Comment Belongs](#where-a-comment-belongs)
   1. [Comments in Flow Collections](#comments-in-flow-collections)
   2. [Comments at the End of a File](#comments-at-the-end-of-a-file)
   3. [Comments Next to the Document Markers](#comments-next-to-the-document-markers)
2. [Changing a Comment](#changing-a-comment)
3. [Adding a Comment](#adding-a-comment)
4. [Removing a Comment](#removing-a-comment)
5. [Comments Over Several Lines](#comments-over-several-lines)
6. [Learn More](#learn-more)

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

$shop->lineComment->comment;                // 'config/shop.yaml'
$shop->trailingComment->comment;            // 'one shop per file'
$shop['name']->trailingComment->comment;    // 'shown in the page title'
$shop['locales']->lineComment->comment;     // 'Languages the shop is translated into'
$shop['name']->lineComment;                 // null
```

A comment above a key belongs to the **value** of that key, because the value is the node you read with
`$shop['locales']`. So the first line of the file, `# config/shop.yaml`, is the line comment of the value of `shop`.

Both properties hold a `YamlSurgeon\Node\Comment` object, or `null` when the node has no such comment. A `Comment` has
four properties. The last column shows their values for the trailing comment of `name` in the file above:

| Property        | Holds                                                         | Trailing comment of `name`  |
| --------------- | ------------------------------------------------------------- | --------------------------- |
| `comment`       | the text, without the `#` sign and the spaces behind it       | `'shown in the page title'` |
| `spacesBefore`  | the spaces in front of the `#` sign                           | `4`                         |
| `leadingSpaces` | the spaces between the `#` sign and the text                  | `1`                         |
| `blankLines`    | the blank lines between the lines of the comment and below it | `[]`                        |

For a line comment, `spacesBefore` is the column of the `#` sign, so `  # Languages ...` has `spacesBefore` `2`.

### Comments in Flow Collections

A **flow collection** writes its entries inside brackets, such as `[en, de]`. In a flow collection, a comment behind a
comma belongs to the entry in front of the comma:

```yaml
ports: [
  80,   # HTTP
  443,  # HTTPS
]
```

```php
$documents[0]['ports'][0]->trailingComment->comment; // 'HTTP'
$documents[0]['ports'][1]->trailingComment->comment; // 'HTTPS'
```

### Comments at the End of a File

Comment lines at the end of a file describe no node. They are the **closing comment** of the document:

```yaml
shop:
  name: Acme Shop

# Removed in version 2:
# legacy: true
```

```php
$documents[0]->closingComment->comment; // "Removed in version 2:\nlegacy: true"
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
$documents[0]->startMarkerLineComment->comment;     // 'Production settings'
$documents[0]->startMarkerTrailingComment->comment; // 'main'
$documents[0]->endMarkerTrailingComment->comment;   // 'end'
$documents[0]->endMarkerClosingComment->comment;    // 'Generated, do not edit'
```

Comment lines below the `...` line of the last document are its `endMarkerClosingComment`, while comment lines above
that `...` line stay its `closingComment`. Below any other `...` line, comment lines belong to the document that
follows, the same way as comment lines at the top of a file.

Each [directive](08-yaml-support.md#directives) above the `---` line, such as `%YAML 1.2`, is a
`YamlSurgeon\Node\Directive` object in `$documents[0]->directives`. A directive has a `lineComment` and a
`trailingComment` of its own.

## Changing a Comment

You can't change a `Comment` object in place. Call `withComment()` with the new text instead, and assign the copy it
returns to the node:

```php
$shop['name']->trailingComment = $shop['name']->trailingComment->withComment('used in the page title');
$shop['locales']->lineComment = $shop['locales']->lineComment->withComment('Languages of the shop');
```

```diff
 shop:   # one shop per file
-  name: Acme Shop    # shown in the page title
+  name: Acme Shop    # used in the page title

-  # Languages the shop is translated into
+  # Languages of the shop
   locales: [en, de]
```

The copy keeps the spaces and the blank lines of the old comment, so only the text changes. Assigning the copy counts
as a change to the node, so `Dumper` writes the node again with the new comment. `withSpacesBefore()`,
`withLeadingSpaces()` and `withBlankLines()` work the same way for the other three properties of a `Comment`.

## Adding a Comment

Create a `Comment` and assign it to the node. This example starts from `config/shop.yaml` without its comments and
its blank line:

```php
use YamlSurgeon\Node\Comment;

$shop->trailingComment = new Comment('one shop per file');
$shop['name']->trailingComment = new Comment('shown in the page title')->withSpacesBefore(4);
$shop['locales']->lineComment = new Comment('Languages the shop is translated into')->withSpacesBefore(2);
```

```yaml
shop: # one shop per file
  name: Acme Shop    # shown in the page title
  # Languages the shop is translated into
  locales: [en, de]
```

The constructor takes the text without the `#` sign. `spacesBefore` and `leadingSpaces` both default to `1`, so a
trailing comment stands one space behind its value, with one space between the `#` sign and the text. For a line
comment, `spacesBefore` is the column of the `#` sign. Pass the indentation of the key below the comment to
`withSpacesBefore()`, or the `#` sign stands one space from the start of the line.

To add comment lines at the end of a file, set the closing comment of the document:

```php
$documents[0]->closingComment = new Comment('End of the shop settings')->withSpacesBefore(0);
```

With `withSpacesBefore(0)`, the line `# End of the shop settings` starts in the first column, below `locales`.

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

Removing a node also removes its comments. Replacing a node removes them too, so move them to the new node first, as
[Replacing a Value](02-editing.md#replacing-a-value) shows.

## Comments Over Several Lines

A line comment over several lines is one `Comment`. Its `comment` property joins the lines with `"\n"`:

```php
$shop['locales']->lineComment = new Comment("Languages the shop is translated into\nAdd a locale here first")
    ->withSpacesBefore(2);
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
$shop['name']->trailingComment->comment; // "shown in the page title\nkeep it short"
```

The `blankLines` property keeps the blank lines between the lines of a comment. Each key of the array is the index
of the line that the blank lines stand in front of, counted from `0`. For `# Acme`, a blank line and `# Shop` above a
key, `comment` is `"Acme\nShop"` and `blankLines` is `[1 => "\n"]`. The blank lines between the last line and the key
take the number of lines as their key, so `# Acme` over a blank line over the key gives `[1 => "\n"]` as well.

## Learn More

- [Formatting](06-formatting.md): Change the blank line above a key, which stays when you remove the comment above it.
- [Editing YAML](02-editing.md): See which edits keep the comments of a node and which remove them.

---

<p><a href="03-writing.md">← Writing YAML</a></p>
<p align="right"><a href="05-anchors-and-tags.md">Anchors, Aliases and Tags →</a></p>
