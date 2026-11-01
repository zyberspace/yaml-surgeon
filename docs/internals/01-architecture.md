# How YAML Surgeon Works

1. [The Source of Each Node](#the-source-of-each-node)
2. [Parsing](#parsing)
3. [Lazy Nodes](#lazy-nodes)
4. [Recording How a Node Is Written](#recording-how-a-node-is-written)
5. [Recording Line Breaks and Spaces](#recording-line-breaks-and-spaces)
6. [Tracking Changes](#tracking-changes)
7. [Dumping](#dumping)
8. [Reading and Writing Comments](#reading-and-writing-comments)
9. [Learn More](#learn-more)

YAML Surgeon parses a file into a tree of nodes that remember their source bytes. When it dumps the tree, it copies
every unchanged node from those bytes and writes only the changed nodes again. This page explains the parser and the
dumper for people who want to change them. You don't need it to use the library.

## The Source of Each Node

`YamlDataHolder` holds the YAML as a stream, and this stream is the only copy of the bytes. YAML up to the memory
threshold (20 MB by default) stays in memory. `YamlDataHolder` reads a larger file from the disk and writes a larger
string into a temporary file. It holds a shared `flock()` lock on a file it reads from the disk for as long as it
exists, because the nodes keep reading from the file after `parseFile()` has returned.

Each node holds a `YamlReference`, which is a start offset and a length in that stream. The offset is the position of
the first byte of the node, counted in bytes from the start of the YAML. `(string) $node->yaml` returns exactly the
bytes the node was parsed from, comments included.

The dumper copies an unchanged node from its reference. A node whose reference misses part of its source therefore
corrupts the output.

## Parsing

The parser reads the YAML in three steps:

1. `YamlDocumentCollectionParser` splits the file into documents at the `---` and `...` markers. Every byte of the file
   belongs to exactly one document.
2. `BlockParser` splits a document into **blocks** by indentation. A line that is not indented deeper than the current
   block starts a new block, apart from a few exceptions such as a line inside an open flow collection. Blank lines
   and comment lines join the block that follows them, so a comment stays with the node it describes.
3. For each value and for the root node of a document, the parser of the parent node picks a node parser. It asks the
   parsers in `NodeParserCollection` in a fixed order of priority, from `YamlNullParser` down to `YamlStringParser`.
   The first parser whose `supports()` accepts the first line of the value wins. `YamlStringParser` comes last and
   accepts almost every line. A value with a tag goes first to the parsers that name this tag in `getTags()`. When
   no parser names the tag, only the parsers whose `parsesUnclaimedTags()` returns `true` are asked. So `!env 8080`
   is the string `'8080'`, while `!env {port: 8080}` is still a mapping.

A node parser receives a **YAML string**, the part of the YAML that holds its node. It cuts the parts of its own node
out of this YAML string, such as a key, a `- ` indicator or a comment, and hands the rest to the parser of the child.
`createLazyYamlNode()` cuts the anchor and the tag off the YAML string of the child, when the parser of the parent
allows them in that place. A node parser also fills the format of its node, which
[Recording How a Node Is Written](#recording-how-a-node-is-written) explains.

`Parser` takes a `NodeParserCollection` in its constructor, so you can register a parser of your own with
`addParser()`. The collection holds one parser per node class, and a parser for an existing class replaces the default
one.

## Lazy Nodes

A node parser doesn't parse the children of its node. It creates each child as a PHP
[lazy proxy](https://www.php.net/manual/en/language.oop5.lazy-objects.php), an object that runs its parser on the
first read of a property. So `parseFile()` only splits the file into documents, and a node you never read is never
parsed. For the same reason, a `ParserException` appears when you first read the broken node, and not when you call
`parseFile()`.

`createLazyYamlNode()` sets some properties on the proxy in advance: its reference, its parent, its anchor, its tag
and the comments its entry cut off. Reading these properties doesn't parse the node. This is how `YamlDocument::$raw`
returns the source of a document without parsing it.

A parser creates the children of a node while it parses the real instance behind the proxy of that node. So the
`$parent` of a parsed child is that real instance, while the `data` of the collection above holds the proxy. Code that
looks for a node among the entries of its parent must compare both. `ReflectionClass::initializeLazyObject()` returns
the real instance of a proxy that is already parsed. An alias compares both to find its place in the document, as
[Anchor Discovery](02-anchor-discovery.md#finding-the-anchor-of-an-alias) explains.

## Recording How a Node Is Written

Every node holds a **format** in its `format` property. The format records how the node is written, so the dumper can
write a changed node in the same style. Each node class has its own format class in `src/Format/`, such as
`StringFormat` for `YamlString`:

```php
use YamlSurgeon\Parser;

$documents = new Parser()->parseString("name: Acme Shop\n");
$name = $documents[0]['name'];

$name->format->type;    // StringType::PLAIN
$name->format = $name->format->asSingleQuoted();
$name->wasChanged;      // true
```

A format takes no constructor arguments. Each of its properties starts with the default value on its declaration and
is `public private(set)`, so code outside the class can't write it. Each method of a format returns a changed copy,
and the code assigns this copy to the node. The setter of `format` checks the class of the new format and marks the
node as changed. A format of the wrong class throws an `\InvalidArgumentException` such as
`YamlString format must be a StringFormat.` The `AliasFormat` of a `YamlAlias` has no properties, because an alias is
always written as `*name`.

An `asX()` method, such as `asSingleQuoted()`, switches the type and changes the other properties of the format so
that they fit the new type. There is one for each case of the type enum. A `withX()` method sets one property and
throws an `\InvalidArgumentException` when the type doesn't allow the new value, such as
`StringFormat $chomping must be null when $type is PLAIN.` `Anchor`, `Tag`, `LineComment` and `TrailingComment` in
`src/Node/` are built the same way. `Anchor` and `Tag` take their name in the constructor, and the two comment classes
take their text. `LineComment` switches its `isAtLineStart` with the `asX()` methods `asLineStart()` and
`asIndented()`, as [Reading and Writing Comments](#reading-and-writing-comments) explains. You set every other
property of the four classes with a `withX()` method.

An `Anchor` and a `Tag` hold no byte offset and no whitespace. When a node has both, `Tag::$isInFrontOfAnchor` records
which one is written first. `AbstractNodeParser::stripNodeProperties()` sets it to `true` for `!Acme &limits`, and the
dumper then writes the tag in front of the anchor.

Setting `data` changes the format to fit the new data as well. When the text of a plain string becomes `true`, the
string gets single quotes, because a plain `true` reads as a boolean. Each node class does this in
`fitFormatToData()`, which writes the format without its setter. A node built in code has no reference, so its
constructor calls `fitFormatToData()` once.

## Recording Line Breaks and Spaces

The formats of entries and documents record each **gap**, the whitespace between two parts of the YAML, such as the
colon and the value. A gap is a count of line breaks and a number of spaces:

```php
use YamlSurgeon\Parser;

$documents = new Parser()->parseString(<<<'YAML'
    server:
      host:    localhost
      port:
          6379
      user: admin

    YAML);
$pairs = $documents[0]['server']->data;

// host:    localhost
$pairs[0]->format->lineBreaksBeforeValue;  // 0
$pairs[0]->format->spacesBeforeValue;      // 4

// port:
//     6379
$pairs[1]->format->lineBreaksBeforeValue;  // 1
$pairs[1]->format->spacesBeforeValue;      // 4

// user: admin
$pairs[2]->format->lineBreaksBeforeValue;  // 0
$pairs[2]->format->spacesBeforeValue;      // null
```

`localhost` stands four spaces behind its colon. `6379` stands one line below its key and four columns right of it,
because the spaces of a gap on a new line count from a base column, here the column of the key. `admin` has the usual
spacing of one space, which the parser records as `null`.

The node parsers read each gap with `AbstractNodeParser::readGap()`. It takes the whitespace, the spaces the dumper
writes for `null` on the same line, the base column and the columns right of the base column the dumper writes for
`null` on a new line. It returns `null` when the spaces match that usual spacing. The dumpers write the gap back with
`WriteGapTrait::writeGap()`, which takes the same values and the spaces the syntax needs on the same line, such as the
one space behind a `-`. The default formats hold `null` spaces, so an entry built in code gets the usual spacing. An
entry that moves to another column keeps its gaps, because the spaces on a new line count from a column that moves
with it, such as the column of its key.

`stripAnchor()`, `stripTag()` and `stripNodeProperties()` return the whitespace behind each property they cut, and the
parser of the entry or the document reads its gaps from that whitespace. The gap behind the last entry of a flow
collection belongs to the collection. In `[1, 2 ]`, the `yaml` of the last item is ` 2`, and
`FlowCollectionFormat::$spacesBeforeCloser` is `1`.
[Formatting](../06-formatting.md#line-breaks-and-spaces-between-the-parts-of-an-entry) lists the gaps of each format.

## Tracking Changes

Each node has a `wasChanged` flag. Setting `data`, a format, a comment, an anchor, a tag or the name of an alias sets
the flag on the node and on every parent above it, up to the document collection:

```php
use YamlSurgeon\Parser;

$documents = new Parser()->parseString(<<<'YAML'
    defaults:
      cpu: 2
    api:
      cpu: 4

    YAML);
$document = $documents[0];
$document['defaults']['cpu']->data = 3;

$document['defaults']->wasChanged;  // true
$document['api']->wasChanged;       // false
$document->revision;                // 1
```

The dumper can't copy a collection with a changed child from its source, because its bytes no longer match. So
`defaults` is written again, while `api` is still copied.

Each of these setters calls `YamlNode::markAsChanged()`. This method sets the flag, calls `onChildNodeChanged()` on
the parent and then calls itself on the parent. It is `final`, so a node class can't stop the flag on its way up. A
node class reacts to an edit through three protected hooks instead, which do nothing in `YamlNode`:

- `onDataChanged()`: Runs after the setter of `data` stored the new data. A collection adopts its new entries here.
- `onChildNodeChanged()`: Runs on every parent above a changed node.
- `onParentChanged()`: Runs when the node gets a new parent, as described below.

`YamlDocument` uses the first two hooks to keep its anchor index up to date. On every edit below it, and when you
replace its root node, it counts `$revision` up by one and empties the index. An alias stores the revision of the
document it found its anchor in, and searches again on the next read of its `data` when the revision has changed.
[Anchor Discovery](02-anchor-discovery.md#editing-the-document) explains the search and the index.

When a node moves into a collection, the entry that holds it there adopts it. This entry is a key/value pair or a
sequence item. The entry becomes the parent of the node and calls `onParentChanged()` on it, so the node can change its
format to fit its new place. For example, the plain string `x, y` gets single quotes when it moves into a flow
sequence. `originalParent` keeps the parent the node was parsed under, so the dumper can still find where the node sat
in the source.

## Dumping

`Dumper` hands a node to the dumper that `NodeDumperCollection` holds for the class of the node. Each node dumper
decides on its own how to write its node:

- It copies an unchanged node from its reference. When the node now sits at another indentation, every copied line
  moves by the same number of columns.
- It writes a changed node from its data and its format.

A changed collection writes its own structure and hands each child to the dumper of that child. So the unchanged
children inside a changed collection are still copied. `Dumper` turns the arguments of `asString()` and `writeFile()`
into one `DumpOptions` object, and each node dumper passes this object to the dumpers of its children. One of these
options is `forceRecreate`, which makes every dumper write its node from its data and its format, even an unchanged
node.

The dumpers yield the YAML in chunks, so `writeFile()` never holds a large file in memory. The node dumpers write `\n`
line breaks, while a copied line still ends with the line break of their source YAML. `Dumper` turns every `\n` and
`\r\n` in these chunks into the line break set in the parent document collection, in
`DocumentCollectionFormat::$lineBreak`. The parser reads this line break from the first line of the file. So a file
with `\r\n` line breaks keeps them in the lines a dumper writes as well. A node without a document collection above it,
such as a node built in code, gets `\n` line breaks.

## Reading and Writing Comments

A comment on lines that hold nothing else is a `LineComment` in the `lineComment` property of a node. A comment behind
content on the same line is a `TrailingComment` in the `trailingComment` property of the node. A `LineComment` records
no column, so it moves with the line below it. Its `indentation` counts the spaces from the indentation of that line
to the `#` sign:

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\Parser;

$documents = new Parser()->parseString(<<<'YAML'
    shop:
        # Shown in the page title
      name: Acme Shop
    # locales: [en, de]
      currency: EUR

    YAML);
$shop = $documents[0]['shop'];

$shop['name']->lineComment->indentation;          // 2
$shop['currency']->lineComment->isAtLineStart;    // true

$shop['country'] = new YamlString('DE', lineComment: new LineComment('ISO 3166 code'));
echo new Dumper()->asString($documents);
```

The comment above `name` sits two spaces deeper than `name`, so its `indentation` is `2`. The commented-out `locales`
line starts in column 0 above an indented line, so `isAtLineStart` is `true` and the comment stays in column 0
wherever the line below it moves. The new comment keeps the default `indentation` of `0`, so the dumper writes it in
the column of `country`:

```yaml
shop:
    # Shown in the page title
  name: Acme Shop
# locales: [en, de]
  currency: EUR
  # ISO 3166 code
  country: DE
```

To pin any `LineComment` to column 0, call `asLineStart()`, which also sets its `indentation` to `0`. `asIndented()`
makes the comment count from the line below again and keeps its `indentation`. While a comment is at the line start,
`withIndentation()` throws for any value other than `0`.

A node parser cuts comments off its YAML string with the methods of `CommentParserTrait`. `stripLineComments()` takes
the blank lines and the comment lines off the front, and `stripTrailingComment()` takes the trailing comment off the
first line with content. The scalar parsers call `stripScalarComment()` instead, because a scalar that spans lines
carries its trailing comment on its last line. Each method returns the shorter YAML string and the comment. The `yaml`
of the node still covers the comment, so a copy of the node writes it back. The innermost node whose YAML string holds
a comment cuts it, so no two nodes record the same comment.

`stripLineComments()` takes the first line that is neither blank nor a comment as the line below the comment. The
comment counts its `indentation` from the indentation of that line. When the YAML string holds no such line, the
comment counts from the spaces at the end of the YAML string, because they start the line below. Without those spaces,
it counts from the `$indentationBelow` argument, which is `0` by default. A flow collection passes the indentation of
its `]` or `}` there, for the comment lines above the closer. A comment in column 0 above an indented line
becomes a comment at the line start.

Each dumper passes the indentation of the line it writes below a comment to `WriteCommentsTrait::writeLineComment()`:

- A key/value pair passes the indentation of its key, and a sequence item that of its `-`.
- An entry of a flow collection passes the indentation of the line below the comment, which starts with its key, its
  value or the anchor and tag of its value.
- A flow collection passes the indentation of its closer.
- A document passes the indentation of its root node for the comment lines above the root node. It passes `0` for its
  closing comment, for the comment lines below a `...` marker and for the comment lines above a directive or a `---`
  marker.

So a comment moves with the line below it when that line moves to another indentation, and a new comment needs no
column at all.

`writeTrailingComment()` writes the `spacesBefore` of a `TrailingComment` behind the content, then the `#` sign and the
text. It starts each further line of the comment with its `#` sign in the column of the first one, so the parser reads
the lines back as one comment.

## Learn More

- [Anchor Discovery](02-anchor-discovery.md): See how an alias finds its anchor and skips the nodes that can't hold it.
- [Writing YAML](../03-writing.md): Make every dumper write its node again with `forceRecreate`, as the tests do.
- [Comments](../04-comments.md): See which node holds each comment of a file before you change how the parser cuts it.
- [Formatting](../06-formatting.md): Look up what each format class records and which spellings it doesn't keep.
- [Supported YAML](../08-yaml-support.md): Check if a result that differs from `symfony/yaml` is a listed difference.
- [Contributing](../10-contributing.md): Set up the project and run the checks that a change to the code must pass.

---

<p><a href="../09-comparison.md">← Comparison with Other YAML Libraries</a></p>
<p align="right"><a href="02-anchor-discovery.md">Anchor Discovery →</a></p>
