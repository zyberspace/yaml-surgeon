# Comments

1. [Where a Comment Belongs](#where-a-comment-belongs)
   1. [Comments in Flow Collections](#comments-in-flow-collections)
   2. [Comments at the End of a File](#comments-at-the-end-of-a-file)
2. [Changing a Comment](#changing-a-comment)
3. [Adding a Comment](#adding-a-comment)
4. [Removing a Comment](#removing-a-comment)
5. [Comments Over Several Lines](#comments-over-several-lines)
6. [Further Links](#further-links)

YAML Surgeon keeps every comment in a file, and you can read and change each one. A comment belongs to a node, so you
read, change and add a comment on the node it describes.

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
four properties. The last column shows them for the trailing comment of `name` in the file above:

| Property | Holds | Trailing comment of `name` |
| --- | --- | --- |
| `comment` | the text behind the `#` sign and the spaces after it | `'shown in the page title'` |
| `spacesBefore` | the spaces in front of the `#` sign | `4` |
| `leadingSpaces` | the spaces between the `#` sign and the text | `1` |
| `blankLines` | the blank lines between the lines of the comment | `[]` |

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

Comment lines below the last entry of a file belong to no entry. They are the **closing comment** of the collection
at the top of the document:

```yaml
shop:
  name: Acme Shop

# Removed in version 2:
# legacy: true
```

```php
$documents[0]->data->closingComment->comment; // "Removed in version 2:\nlegacy: true"
```

`$documents[0]->data` is the node at the top of the document, here the mapping that holds `shop`. When that node is a
scalar or a flow collection, the comment lines below it belong to the document instead, in
`$documents[0]->closingComment`.

## Changing a Comment

A `Comment` object is read-only. To change a comment, call `withComment()` with the new text and assign the copy it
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

The constructor takes only the text, without the `#` sign. `spacesBefore` defaults to `1`, which puts a trailing
comment one space behind its value. For a line comment, `spacesBefore` is the column of the `#` sign, so pass the
indentation of the key the comment stands above to `withSpacesBefore()`. `leadingSpaces` defaults to `1`, the space
between the `#` sign and the text.

To add comment lines below the last entry of a file, set the closing comment:

```php
$documents[0]->data->closingComment = new Comment('End of the shop settings')->withSpacesBefore(0);
```

With `withSpacesBefore(0)`, the line `# End of the shop settings` starts in the first column, below `locales`.

## Removing a Comment

Set the comment to `null`:

```php
$shop['name']->trailingComment = null;
$shop['locales']->lineComment = null;
```

The first line removes `# shown in the page title` and the spaces in front of it. The second line removes the line
`# Languages the shop is translated into`, but the blank line above it stays.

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

A trailing comment can also span several lines, when the `#` sign of each line stands in the same column. YAML
Surgeon reads these lines as one trailing comment:

```yaml
  name: Acme Shop    # shown in the page title
                     # keep it short
```

```php
$shop['name']->trailingComment->comment; // "shown in the page title\nkeep it short"
```

The `blankLines` property keeps the blank lines between the lines of a comment. Its key is the index of the line
they stand in front of, counted from `0`. For `# Acme`, a blank line and `# Shop` above a key, `comment` is
`"Acme\nShop"` and `blankLines` is `[1 => "\n"]`.

## Further Links

- [Editing YAML](02-editing.md)
- [Reading YAML](01-reading.md)
- [Writing YAML](03-writing.md)

---

<p><a href="03-writing.md">← Writing YAML</a></p>
<p align="right"><a href="05-anchors-and-tags.md">Anchors, Aliases and Tags →</a></p>
