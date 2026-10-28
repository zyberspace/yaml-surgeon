# How YAML Surgeon Works

1. [The Source of Each Node](#the-source-of-each-node)
2. [Parsing](#parsing)
3. [Lazy Nodes](#lazy-nodes)
4. [Recording How a Node Is Written](#recording-how-a-node-is-written)
5. [Tracking Changes](#tracking-changes)
6. [Dumping](#dumping)
7. [Learn More](#learn-more)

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
   accepts almost every line. A value with a tag goes first to the parsers that name this tag in `getTags()`.

A node parser receives a **YAML string**, the part of the YAML that holds its node. It cuts the parts of its own node
out of this YAML string, such as a key, a `- ` indicator or a comment, and hands the rest to the parser of the child.
`createLazyYamlNode()` cuts the anchor and the tag off the child. A node parser also fills the format of its node,
which [Recording How a Node Is Written](#recording-how-a-node-is-written) explains.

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
and the code assigns this copy to the node. The setter of `format` checks the class of the new format and
marks the node as changed. A format of the wrong class throws an `\InvalidArgumentException` such as
`YamlString format must be a StringFormat.` The `AliasFormat` of a `YamlAlias` has no properties, because an alias is
always written as `*name`.

An `asX()` method, such as `asSingleQuoted()`, switches the type and changes the other properties of the format so
that they fit the new type. There is one for each case of the type enum. A `withX()` method sets one property and
throws an `\InvalidArgumentException` when the type doesn't allow the new value, such as
`StringFormat $chomping must be null when $type is PLAIN.` `Anchor`, `Tag` and `Comment` in `src/Node/` are built the
same way. `Anchor` and `Tag` take their name and their start offset in the constructor, and `Comment` takes its
text. You set every other property of the three with a `withX()` method.

Setting `data` changes the format to fit the new data as well. When the text of a plain string becomes `true`, the
string gets single quotes, because a plain `true` reads as a boolean. Each node class does this in
`fitFormatToData()`, which writes the format without its setter. A node built in code has no reference, so its
constructor calls `fitFormatToData()` once.

## Tracking Changes

Each node has a `wasChanged` flag. Setting `data`, a format, a comment, an anchor or a tag sets the flag on the node
and on every parent above it, up to the document collection. The dumper can't copy a collection with a changed child
from its source, because its bytes no longer match.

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

## Learn More

- [Anchor Discovery](02-anchor-discovery.md): See how an alias finds its anchor and skips the nodes that can't hold it.
- [Contributing](../10-contributing.md): Set up the project and run the checks that a change to the code must pass.
- [Formatting](../06-formatting.md): Look up what each format class records and which spellings it doesn't keep.
- [Writing YAML](../03-writing.md): Make every dumper write its node again with `forceRecreate`, as the tests do.
- [Supported YAML](../08-yaml-support.md): Check if a result that differs from `symfony/yaml` is a listed difference.

---

<p><a href="../09-comparison.md">← Comparison with Other YAML Libraries</a></p>
<p align="right"><a href="02-anchor-discovery.md">Anchor Discovery →</a></p>
