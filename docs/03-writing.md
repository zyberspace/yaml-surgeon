# Writing YAML

1. [Writing to a File](#writing-to-a-file)
2. [Getting the YAML as a String](#getting-the-yaml-as-a-string)
3. [What Changes in the Output](#what-changes-in-the-output)
4. [Writing One Node](#writing-one-node)
   1. [Writing a Node Without the Directives of Its Document](#writing-a-node-without-the-directives-of-its-document)
5. [Writing Every Node Again](#writing-every-node-again)
6. [Learn More](#learn-more)

`Dumper` turns nodes back into YAML. It copies every node you did not change from the original file, byte for byte,
and writes new YAML only for the nodes you changed. So the output differs from the input only where you edited it.

## Writing to a File

`writeFile()` saves your changes to a file. It takes the **document collection**, the list of documents that `Parser`
returned, and the name of the file:

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Parser;

$documents = new Parser()->parseFile('config/shop.yaml');
$documents[0]['shop']['name']->data = 'Acme Store';

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

`writeFile()` replaces the file in one step. It writes the YAML into a temporary file in the same directory, such as
`config/shop.yaml.1a2b3c4d.tmp`, and then renames the temporary file to `config/shop.yaml`. The eight characters
before `.tmp` are random. Another process that reads the file at the same time sees either the old file or the new
one, and never half a file.

When the write fails, `writeFile()` leaves the old file as it was, removes the temporary file and throws a
`YamlSurgeon\Exception\DumperException`. The message names the temporary file. When the file already exists, that name
is a full path, such as `Can not create temporary file "/srv/acme/config/shop.yaml.1a2b3c4d.tmp".` You get this
message when you have no permission to write to the directory of the file, because `writeFile()` creates the
temporary file there. Permission to write the file alone is not enough.

The new file gets the permissions of the old one. When `config/shop.yaml` is a symbolic link, `writeFile()` replaces
the file that the link points to and keeps the link.

The file does not have to exist, and it does not have to be the file you parsed. Pass another file name to save a
copy:

```php
new Dumper()->writeFile($documents, 'config/shop.local.yaml');
```

After `writeFile()` returns, you can edit the nodes again and call `writeFile()` a second time.

## Getting the YAML as a String

`asString()` returns the YAML instead of writing it to a file:

```php
$yaml = new Dumper()->asString($documents);
```

Use `asString()` to send the YAML in a response, compare it in a test or store it somewhere other than a file.

## What Changes in the Output

The output keeps everything you did not change:

- Comments and blank lines;
- Indentation, quotes and the spelling of every value, such as `0x1A`, `1_000`, `~` or `True`;
- The style of each collection, with its entries in brackets or each entry on a new line;
- Anchors, aliases, merge keys and tags;
- The line break of the file, `\n` or `\r\n`.

Every line of the output ends with the line break set in the
[format of the document collection](06-formatting.md#document-collections). The parser reads it from the end of the
first line of the file. So a file with mixed line breaks comes back with that one line break on every line, in the
nodes you did not change as well.

The dumper writes a node you changed in the style it had before, as [Editing YAML](02-editing.md) shows. It writes a
new node in the style that its [format](06-formatting.md) describes. A new entry gets the same indentation as the other
entries of its collection.

When you change a folded string (`>`) or a string that spans several lines, the dumper breaks the new text into lines
again. Take this file:

```yaml
# config/about.yaml
description: >
  Acme sells tools for people who build things with their own hands, from
  hammers to laser cutters, and has done so since 1987 without a single day off.
```

Add a few words to the description:

```php
$about = new Parser()->parseFile('config/about.yaml');
$description = $about[0]['description'];
$description->data = str_replace('laser cutters', 'laser cutters and 3D printers', $description->data);

new Dumper()->writeFile($about, 'config/about.yaml');
```

```diff
 description: >
   Acme sells tools for people who build things with their own hands, from
-  hammers to laser cutters, and has done so since 1987 without a single day off.
+  hammers to laser cutters and 3D printers, and has done so since 1987 without a
+  single day off.
```

The dumper breaks the text at a column that YAML Surgeon guesses when it reads the file. It picks 80 when every line
of the original string fits into 80 columns, and 120 otherwise. Every line of the original description fits into 80
columns, so the new text fits into 80 columns too. The column counts from the start of the line, so a string that moves
to a deeper indentation gets new line breaks. A literal string (`|`) keeps its lines as you wrote them.

To break the text at another column, set it on the format of the string before you write the file:

```php
$description->format = $description->format->withLineBreakColumn(120);
```

```yaml
description: >
  Acme sells tools for people who build things with their own hands, from hammers to laser cutters and 3D printers, and
  has done so since 1987 without a single day off.
```

[Block Scalars](06-formatting.md#block-scalars) describes `lineBreakColumn` and the other properties of a string format.

## Writing One Node

`asString()` and `writeFile()` take any node, not only a document collection, and write the YAML of that node alone.
Take this file, after the edit from [Writing to a File](#writing-to-a-file) changed the name:

```yaml
# config/shop.yaml
shop:
  name: Acme Store    # shown in the page title
  locales: [en, de]

database: &database
  host: db.example.com
```

Pass the `shop` node to `asString()`:

```php
echo new Dumper()->asString($documents[0]['shop']);
```

```yaml
# config/shop.yaml
name: Acme Store    # shown in the page title
locales: [en, de]
```

The dumper removes the indentation that the node has in the file, so `name` starts in the first column. The output
also holds the comments that belong to the node. Comment lines above a key belong to its value, as
[Where a Comment Belongs](04-comments.md#where-a-comment-belongs) explains. So the `# config/shop.yaml` line at the top
of the file is part of the output for `shop`.

### Writing a Node Without the Directives of Its Document

[Directives](08-yaml-support.md#directives) are the lines that start with a `%` sign above the `---` line of a
document, such as `%YAML 1.2`. A `%TAG` directive makes a handle such as `!acme!` a short form of a tag prefix, so a
tag in the node can depend on it. That's why the output of a node starts with the directives of its document and a
`---` line. Take this file:

```yaml
# config/shop.yaml
%YAML 1.2
%TAG !acme! tag:example.com,2026:
---
shop:
  name: Acme Store
  owner: !acme!user ada
```

Parse the file and pass the `shop` node to `asString()`:

```php
$documents = new Parser()->parseFile('config/shop.yaml');

echo new Dumper()->asString($documents[0]['shop']);
```

```yaml
# config/shop.yaml
%YAML 1.2
%TAG !acme! tag:example.com,2026:
---
name: Acme Store
owner: !acme!user ada
```

Comment lines above a directive belong to that directive, so the `# config/shop.yaml` line stays above `%YAML 1.2`.
Pass `withDirectives: false` to write the node without the directives and their comments:

```php
echo new Dumper()->asString($documents[0]['shop'], withDirectives: false);
```

```yaml
name: Acme Store
owner: !acme!user ada
```

`writeFile()` takes the `withDirectives` argument too. It works the same way when you write a document or a document
collection, so `withDirectives: false` leaves out the directives of every document in the output.

## Writing Every Node Again

By default, the dumper copies every node you did not change from the original file. Pass `forceRecreate: true` to
write every node from its value and its format instead:

```php
$yaml = new Dumper()->asString($documents, forceRecreate: true);
```

The format of each node records how the node is written, so the output differs from the file only where a format
records no spelling. For example, `nUlL` comes back as `null`, `1.` as `1.0` and the escape `"a\tb"` as a tab
character. [Spellings YAML Surgeon Does Not Keep](06-formatting.md#spellings-yaml-surgeon-does-not-keep) lists them
all. `writeFile()` takes the same option.

Apart from those spellings, `forceRecreate` is meant to write each file back the way it was written. If it changes a
spelling or a layout that you think the format should keep, please open an issue on
[GitHub](https://github.com/zyberspace/yaml-surgeon/issues).

YAML Surgeon uses this option in its own tests, to check that the formats record enough to write each file again. To
save your edits, leave it off.

## Learn More

- [Formatting](06-formatting.md): Choose the style in which the dumper writes a new or changed node.
- [How to Edit the Front Matter of a Markdown File](07-front-matter.md): Save a blog post with only two lines changed.
- [Anchors, Aliases and Tags](05-anchors-and-tags.md): See which anchor and tag edits break the file or change a value.
- [How YAML Surgeon Works](internals/01-architecture.md): See how the dumper decides which nodes to copy from the file.

---

<p><a href="02-editing.md">← Editing YAML</a></p>
<p align="right"><a href="04-comments.md">Comments →</a></p>
