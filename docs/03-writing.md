# Writing YAML

1. [Writing to a File](#writing-to-a-file)
2. [Getting the YAML as a String](#getting-the-yaml-as-a-string)
3. [What Changes in the Output](#what-changes-in-the-output)
4. [Writing One Node](#writing-one-node)
5. [Writing Every Node Again](#writing-every-node-again)
6. [Further Links](#further-links)

`Dumper` turns nodes back into YAML. It copies every node you did not change from the original file, byte for byte,
and writes only the nodes you changed. So the output differs from the input only where you edited it.

## Writing to a File

Pass the document collection that `Parser` returned and the name of the file to `writeFile()`:

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Parser;

$documents = new Parser()->parseFile('config/shop.yaml');
$documents[0]['shop']['name']->data = 'Acme Store';

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

`writeFile()` replaces the file in one step. It writes the YAML into a temporary file next to the target, named like
`config/shop.yaml.1a2b3c4d.tmp`, and then renames that file to `config/shop.yaml`. The part between the two dots is
random. Another process that reads the file at the same time sees either the old file or the new one, and never half
a file.

When the write fails, `writeFile()` leaves the old file as it was, removes the temporary file and throws a
`YamlSurgeon\Exception\DumperException`. When the file already exists, the message names the temporary file with its
full path, such as `Can not create temporary file "/srv/acme/config/shop.yaml.1a2b3c4d.tmp".`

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

Use it to send YAML in a response, to compare it in a test or to store it somewhere other than a file.

## What Changes in the Output

The output keeps everything you did not change:

- Comments and blank lines;
- Indentation, quotes and the spelling of every value, such as `0x1A`, `1_000`, `~` or `True`;
- The style of each collection, with its entries in brackets or on lines of their own;
- Anchors, aliases, merge keys and tags;
- The line breaks of the file.

When the first line of the file ends with `\r\n`, every line that the dumper writes ends with `\r\n` as well.

The dumper writes a node you changed in the style it had before, as [Editing YAML](02-editing.md) shows. It writes a new
node in the style that its [format](06-formatting.md) describes. A new entry gets the same indentation as the other
entries of its collection.

When you change a folded string (`>`) or a string that spans several lines, the dumper breaks the new text into lines
again. YAML Surgeon guesses the column where the file breaks such strings, which is 80 or 120, and breaks the new text
at the same column:

```yaml
description: >
  Acme sells tools for people who build things with their own hands, from
  hammers to laser cutters, and has done so since 1987 without a single day off.
```

All lines of this string fit into 80 columns, so the dumper breaks the new text before column 80. The column counts
from the start of the line, so a string that moves to a deeper indentation gets new line breaks as well. A literal
string (`|`) keeps its lines as you wrote them.

## Writing One Node

You can pass any node to the dumper, not only a document collection. It writes the YAML of that node alone. Take this
file, after the edit from [Writing to a File](#writing-to-a-file) changed the name:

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

## Writing Every Node Again

While YAML Surgeon normally copies every node you did not change from the original file, `forceRecreate: true` allows
you to disable this feature and write every node from only its value and format settings instead:

```php
$yaml = new Dumper()->asString($documents, forceRecreate: true);
```

The format of each node records how the node is written, so the result is nearly always the same YAML. It differs
where the format doesn't record a spelling. For example, `nUlL` comes back as `null`, `1.` as `1.0` and the escape
`"a\tb"` as a real tab. `writeFile()` takes the same option. This option exists to test YAML Surgeon itself. You will
normally not need it.

## Further Links

- [Comments](04-comments.md)
- [Editing YAML](02-editing.md)
- [Formatting](06-formatting.md)
- [Reading YAML](01-reading.md)

---

<p><a href="02-editing.md">← Editing YAML</a></p>
<p align="right"><a href="04-comments.md">Comments →</a></p>
