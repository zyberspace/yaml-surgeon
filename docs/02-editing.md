# Editing YAML

1. [Changing a Value](#changing-a-value)
2. [Creating Nodes](#creating-nodes)
3. [Replacing a Value](#replacing-a-value)
4. [Adding Values](#adding-values)
   1. [Adding a Value at a Position](#adding-a-value-at-a-position)
5. [Removing Values](#removing-values)
6. [Renaming a Key](#renaming-a-key)
7. [Switching Between Block and Flow Style](#switching-between-block-and-flow-style)
8. [Adding and Removing Documents](#adding-and-removing-documents)
9. [Creating a File from Scratch](#creating-a-file-from-scratch)
10. [Learn More](#learn-more)

You edit YAML by changing the nodes that `Parser` returns. When you save the file, `Dumper` writes the nodes you
changed from their new values and copies every other node unchanged from the file. The examples on this page edit this
file:

```yaml
# config/shop.yaml
shop:
  name: Acme Shop    # shown in the page title
  debug: false
  max_upload_size: 0x100000
  locales: [en, de, fr]

database:
  host: db.example.com
  port: 5432
```

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Parser;

$documents = new Parser()->parseFile('config/shop.yaml');
$config = $documents[0];

// ... the edits shown on this page

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

`parseFile()` returns a **document collection**, the list of documents in the file. A file can hold several documents
separated by `---` lines, and a file without them holds one. `$documents[0]` is the first document, and
`writeFile()` writes the whole collection back to the file.

## Changing a Value

Set the `data` property of a scalar node to change its value. A **scalar** is a single value: a string, a number, a
boolean or a null.

```php
$config['shop']['name']->data = 'Acme Store';
$config['shop']['debug']->data = true;
$config['database']['port']->data = 5433;
```

```diff
 shop:
-  name: Acme Shop    # shown in the page title
-  debug: false
+  name: Acme Store    # shown in the page title
+  debug: true
   max_upload_size: 0x100000
   locales: [en, de, fr]

 database:
   host: db.example.com
-  port: 5432
+  port: 5433
```

The node keeps its comments and the way it is written. A hexadecimal number stays hexadecimal, so setting
`max_upload_size` to `0x200000` writes `max_upload_size: 0x200000`.

When the old way of writing can't hold the new value, the node switches to a way that can. A string without quotes
gets quotes when the new text would mean something else without them:

| You set `name` to | The file gets                                                            |
| ----------------- | ------------------------------------------------------------------------ |
| `'Acme Store'`    | `name: Acme Store`                                                       |
| `'true'`          | `name: 'true'`, because `true` without quotes is a boolean               |
| `'Acme: Store'`   | `name: 'Acme: Store'`, because `: ` would start a mapping                |
| `"Acme\nStore"`   | `name: "Acme\nStore"`, because only double quotes can write a line break |

The node adds quotes but never removes them. Once `name` holds `"Acme\nStore"`, setting it to `'Acme Store'` writes
`name: "Acme Store"`. [Formatting](06-formatting.md) shows how to choose the quotes yourself.

Numbers work the same way. When you set the hexadecimal `0x100000` to `-5`, the file gets the integer `-5`, because a
hexadecimal number can't be negative. When you set it to `1.5`, the file gets the float `1.5`.

The new value must have the PHP type of the node: a `string` for a `YamlString`, an `int` or a `float` for a
`YamlNumber` and a `bool` for a `YamlBoolean`. Any other type throws an `\InvalidArgumentException` with a message
such as `YamlString data must be a string`. To give a key a value of another type, replace the node, as
[Replacing a Value](#replacing-a-value) shows.

## Creating Nodes

To add a value, create a node for it. Each constructor takes the value as its first argument:

```php
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;

$currency = new YamlString('EUR');
$timeout = new YamlNumber(30);
$ssl = new YamlBoolean(true);
$maintenance = new YamlNull();

$cache = new YamlMapping();
$tags = new YamlSequence();
$limits = new YamlFlowMapping();
$ports = new YamlFlowSequence();
```

`new YamlNull()` needs no argument, because its value is always `null`. A collection created without an argument is
empty, and you add its entries afterwards, as the next sections show.

The other arguments are optional. Pass them by name. One of them is the **format**, which says how the node is
written:

```php
use YamlSurgeon\Format\StringFormat;

$slogan = new YamlString(
    'Tools for people who build things',
    format: new StringFormat()->asSingleQuoted(),
);
```

This format writes the slogan in single quotes, although it doesn't need them. Without the `format` argument, a node
gets a default format that writes the plainest form of its value, such as `EUR`, `30`, `true` or `null`. The node
changes that form where the value needs it, so `new YamlString('true')` writes `'true'` in quotes and
`new YamlNumber(-5)` writes `-5` with its sign. [Formatting](06-formatting.md) lists the formats and their options.

## Replacing a Value

Assign a new node to an existing key to replace its value:

```php
$config['shop']['max_upload_size'] = new YamlString('1M');
```

```diff
-  max_upload_size: 0x100000
+  max_upload_size: 1M
```

The comments of a value belong to its node, so replacing the node also removes the comments from the file. Copy them
to the new node before you replace the old one:

```php
$oldName = $config['shop']['name'];

$newName = new YamlString('Acme Store');
$newName->lineComment = $oldName->lineComment;
$newName->trailingComment = $oldName->trailingComment;

$config['shop']['name'] = $newName;
```

`lineComment` holds the comment lines above the key and `trailingComment` holds the comment behind the value. Copying
both keeps `# shown in the page title` behind `name: Acme Store`. [Comments](04-comments.md) explains the two
properties.

In a sequence, you replace a value by its position instead of its key. For example,
`$config['shop']['locales'][1] = new YamlString('nl')` turns `[en, de, fr]` into `[en, nl, fr]`.

## Adding Values

Assign a node to a new key to add it to a mapping. Use `[]` to add an entry to the end of a sequence:

```php
$config['shop']['currency'] = new YamlString('EUR');
$config['shop']['locales'][] = new YamlString('nl');

$cache = new YamlMapping();
$cache['ttl'] = new YamlNumber(3600);
$cache['enabled'] = new YamlBoolean(true);
$config['cache'] = $cache;
```

```diff
 shop:
   name: Acme Shop    # shown in the page title
   debug: false
   max_upload_size: 0x100000
-  locales: [en, de, fr]
+  locales: [en, de, fr, nl]
+  currency: EUR

 database:
   host: db.example.com
   port: 5432
+cache:
+  ttl: 3600
+  enabled: true
```

A new key goes to the end of its mapping. A **flow collection** such as `[en, de, fr]` holds its entries inside
brackets or braces, so a new entry goes inside them too. A **block collection** such as `shop` starts each entry on a
new line, so a new entry starts a new line too.

A flow collection can't hold a block collection. Adding a `YamlMapping` or a `YamlSequence` to a `YamlFlowMapping` or
a `YamlFlowSequence` throws an `\InvalidArgumentException` with a message such as
`YamlFlowSequenceItem can not hold a YamlMapping. Convert it with NodeConverter::blockMappingToFlowMapping() first.`
[Switching Between Block and Flow Style](#switching-between-block-and-flow-style) shows the conversion.

### Adding a Value at a Position

The `data` property of a mapping holds its entries as a list. Each entry is a `YamlMappingKeyValuePair`, which holds
the key and the value. To add a key at a position other than the end, create the entry and insert it into that list:

```php
use YamlSurgeon\Node\YamlMappingKeyValuePair;

$shop = $config['shop'];

$pair = new YamlMappingKeyValuePair('currency', new YamlString('EUR'));

$entries = $shop->data;
array_splice($entries, 1, 0, [$pair]);
$shop->data = $entries;
```

```diff
 shop:
   name: Acme Shop    # shown in the page title
+  currency: EUR
   debug: false
```

`array_splice()` inserts the entry at position `1`, behind `name`. The example copies the list into `$entries` and
assigns it back to `data`, because PHP doesn't let you change the list in place. `$shop->data[] = $pair` throws an
`\Error` with the message `Indirect modification of YamlSurgeon\Node\YamlMapping::$data is not allowed`.

The entries of a block sequence are `YamlSequenceItem` objects, and the entries of a flow sequence are
`YamlFlowSequenceItem` objects. To insert a value into a sequence, wrap it in the item class of that sequence, as in
`new YamlSequenceItem(new YamlString('nl'))`, and insert the item into the list in the same way.

## Removing Values

Remove a key or an entry with `unset()`:

```php
unset($config['shop']['debug']);
unset($config['shop']['locales'][2]);
```

```diff
 shop:
   name: Acme Shop    # shown in the page title
-  debug: false
   max_upload_size: 0x100000
-  locales: [en, de, fr]
+  locales: [en, de]
```

Removing a value also removes its comments from the file. The entries behind a removed sequence entry move up, so
after `unset($locales[0])`, the former `$locales[1]` is `$locales[0]`.

## Renaming a Key

`$config['database']['host']` returns the value node, and the key isn't part of that node. The key belongs to the
entry, the `YamlMappingKeyValuePair` that holds the key and the value. Find the entry in the `data` list of the
mapping and set its `key`:

```php
use YamlSurgeon\Node\YamlMappingKeyValuePair;

foreach ($config['database']->data as $entry) {
    if ($entry instanceof YamlMappingKeyValuePair && $entry->key === 'host') {
        $entry->key = 'hostname';
    }
}
```

```diff
 database:
-  host: db.example.com
+  hostname: db.example.com
   port: 5432
```

The value, its comments and the position of the entry stay the same. The `instanceof` check skips a merge key
(`<<: *base`), which has no key of its own.
[Anchors, Aliases and Tags](05-anchors-and-tags.md#merge-keys) explains merge keys.

## Switching Between Block and Flow Style

`NodeConverter` converts a block collection into a flow collection and back. It returns a new node, so assign the result
to the key of the old one:

```php
use YamlSurgeon\NodeConverter;

$converter = new NodeConverter();

$config['shop']['locales'] = $converter->flowSequenceToBlockSequence($config['shop']['locales']);
$config['database'] = $converter->blockMappingToFlowMapping($config['database']);
```

```diff
 shop:
   name: Acme Shop    # shown in the page title
   debug: false
   max_upload_size: 0x100000
-  locales: [en, de, fr]
+  locales:
+    - en
+    - de
+    - fr

-database:
-  host: db.example.com
-  port: 5432
+database: {host: db.example.com, port: 5432}
```

The converter has four methods: `blockMappingToFlowMapping()`, `blockSequenceToFlowSequence()`,
`flowMappingToBlockMapping()` and `flowSequenceToBlockSequence()`. The new collection keeps the values, the comments,
the anchor and the tag of the old one.

Converting to flow style also converts every block collection inside the collection, because a flow collection can't
hold one. Converting to block style also converts every flow collection inside it, unless you pass
`deepConvert: false`:

```php
// worker: {limits: {cpu: 2}}
$config['worker'] = $converter->flowMappingToBlockMapping($config['worker'], deepConvert: false);
// worker:
//   limits: {cpu: 2}
```

## Adding and Removing Documents

Remove a document with `unset()`. In a file with three documents, this removes the second one:

```php
unset($documents[1]);
```

The documents behind it move up, so the former `$documents[2]` is now `$documents[1]`.

To add a document, create a `YamlDocument` with the node that holds its content and add it with `[]`:

```php
use YamlSurgeon\Node\YamlDocument;

$staging = new YamlMapping();
$staging['name'] = new YamlString('staging');

$documents[] = new YamlDocument($staging);
```

```diff
 database:
   host: db.example.com
   port: 5432
+---
+name: staging
```

The new document has no `---` line, because `hasStartMarker` is `false` by default. `Dumper` still writes a `---` line
in front of it, to separate it from the document above. Set `hasStartMarker` to `true` when the `---` line belongs to
the document, and `hasEndMarker` to `true` for a `...` line that ends it. Each comment next to these two lines has a
property on the document, as
[Comments Next to the Document Markers](04-comments.md#comments-next-to-the-document-markers) shows. This example adds
a comment line above the `---` line:

```php
use YamlSurgeon\Node\LineComment;

$documents[] = new YamlDocument(
    $staging,
    hasStartMarker: true,
    startMarkerLineComment: new LineComment('Staging'),
);
```

```diff
 database:
   host: db.example.com
   port: 5432
+...
+# Staging
+---
+name: staging
```

A `LineComment` records comment lines, the lines that hold only a comment. A new one has an `indentation` of `0`, so
it lines up with the `---` line below it. `Dumper` also writes a `...` line, because without it the parser would read
the comment as the last line of the document in front of it.

The [directives](08-yaml-support.md#directives) of a document, such as `%YAML 1.2`, the comments next to the `---`
line and the blank lines above it need the `---` line. Creating a document without a `---` line that holds one of them
throws an `\InvalidArgumentException`, and so does setting `hasStartMarker` to `false` on such a document:

```text
A YamlDocument without a "---" line can not have directives, nor comments or blank lines around that line.
```

Remove them before you set `hasStartMarker` to `false`. In the same way, the comments and the blank lines behind the
`...` line need `hasEndMarker`.

## Creating a File from Scratch

Create a document collection with one document that holds the content, then write the collection to a new file:

```php
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;

$shop = new YamlMapping();
$shop['name'] = new YamlString('Acme Shop');

$locales = new YamlSequence();
$locales[] = new YamlString('en');
$locales[] = new YamlString('de');
$shop['locales'] = $locales;

$documents = new YamlDocumentCollection([new YamlDocument($shop)]);

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

The new file holds:

```yaml
name: Acme Shop
locales:
  - en
  - de
```

## Learn More

- [Formatting](06-formatting.md): Choose the quotes, number style or indentation of a value you change or add.
- [Writing YAML](03-writing.md): See what `Dumper` writes for a changed node, and where it breaks a folded string.
- [Comments](04-comments.md): Give a new node a comment, or change or remove the comment of an existing one.
- [Anchors, Aliases and Tags](05-anchors-and-tags.md): Change a value through an alias or a merged key, or give it a
  value of its own.

---

<p><a href="01-reading.md">← Reading YAML</a></p>
<p align="right"><a href="03-writing.md">Writing YAML →</a></p>
