# How YAML Surgeon Works

1. [The Source of Each Node](#the-source-of-each-node)
2. [Parsing](#parsing)
3. [Lazy Nodes](#lazy-nodes)
4. [Tracking Changes](#tracking-changes)
5. [Dumping](#dumping)
6. [Further Links](#further-links)

YAML Surgeon parses a file into a tree of nodes that remember their source bytes. When it dumps the tree, it copies
every unchanged node from those bytes and writes only the changed nodes again. This page explains the parser and the
dumper for people who want to change them. You don't need it to use the library.

## The Source of Each Node

`YamlDataHolder` holds the YAML as a stream, and this stream is the only copy of the bytes. YAML up to the memory
threshold (20 MB by default) stays in memory. `YamlDataHolder` reads a larger file from the disk and writes a larger
string into a temporary file.

Each node holds a `YamlReference`, which is a start offset and a length in that stream. The offset is the position of
the first byte of the node, counted in bytes from the start of the YAML. `(string) $node->yaml` returns exactly the
bytes the node was parsed from, comments included.

The dumper copies an unchanged node from its reference. So a node whose reference doesn't cover all of its source
would corrupt the output.

## Parsing

The parser reads the YAML in three steps:

1. `YamlDocumentCollectionParser` splits the file into documents at the `---` and `...` markers. Every byte of the file
   belongs to exactly one document.
2. `BlockParser` splits a document into **blocks** by indentation. A line that is not indented deeper than the current
   block starts a new block. Blank lines and comment lines join the block that follows them, so a comment stays with
   the node it describes.
3. A node parser picks the parser for each value and for the root node of a document. It asks the parsers in
   `NodeParserCollection` in a fixed order of priority, from `YamlNullParser` down to `YamlStringParser`. The first
   parser whose `supports()` accepts the first line of the value wins. `YamlStringParser` comes last and accepts almost
   every line. A value with a tag goes first to the parsers that name this tag in `getTags()`.

Each node parser cuts the parts of its own node out of its YAML string, such as a key, a `- ` indicator or a comment.
It hands the rest to the parser of the child. `createLazyYamlNode()` cuts the anchor and the tag off the child. A node
parser also records how its node is written in a format object from `src/Format/`, so the dumper can write a changed
node in the same style.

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
children inside a changed collection are still copied. The dumpers yield the YAML in chunks, so `writeFile()` never
holds a large file in memory. Every line break a dumper generates is the line break of the first line of the file,
which `DocumentCollectionFormat` records. A copied line keeps its own line break.

## Further Links

- [Anchor Discovery](02-anchor-discovery.md)
- [Contributing](../09-contributing.md)
- [Writing YAML](../03-writing.md)

---

<p><a href="../08-yaml-support.md">← Supported YAML</a></p>
<p align="right"><a href="02-anchor-discovery.md">Anchor Discovery →</a></p>
