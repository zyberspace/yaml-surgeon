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
10. [Further Links](#further-links)

You edit YAML by changing the nodes that `Parser` returns. When you save the file, `Dumper` writes every node you
changed again and copies every other node from the file as it was. The examples on this page edit this file:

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

The node keeps its comment and the way it is written. A hexadecimal number stays hexadecimal, so setting
`max_upload_size` to `0x200000` writes `max_upload_size: 0x200000`.

When the old way of writing can't hold the new value, the node switches to a way that can. A string without quotes
gets quotes when the new text would mean something else without them:

| You set `name` to | The file gets |
| --- | --- |
| `'Acme Store'` | `name: Acme Store` |
| `'true'` | `name: 'true'`, because `true` without quotes is a boolean |
| `'Acme: Store'` | `name: 'Acme: Store'`, because `: ` would start a mapping |
| `"Acme\nStore"` | `name: "Acme\nStore"`, because only double quotes can write a line break |

The node only ever adds quotes and never removes them. After `name` is `"Acme\nStore"`, setting it to `'Acme Store'`
writes `name: "Acme Store"`. [Formatting](06-formatting.md) shows how to choose the quotes yourself.

Numbers work the same way. When you set the hexadecimal `0x100000` to `-5`, the file gets the integer `-5`, because a
hexadecimal number can't be negative. When you set it to `1.5`, the file gets the float `1.5`.

The new value must have the PHP type of the node: a `string` for a `YamlString`, an `int` or a `float` for a
`YamlNumber` and a `bool` for a `YamlBoolean`. Any other type throws an `\InvalidArgumentException` with a message
such as `YamlString data must be a string`. To give a key a value of another type, replace the node, as
[Replacing a Value](#replacing-a-value) shows.

## Creating Nodes

To add a value, you create a node for it. The constructor of each node takes a **format**, the value and the parent:

```php
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;

$currency = new YamlString(new StringFormat(), 'EUR', null);
$timeout = new YamlNumber(new NumberFormat(), 30, null);
$ssl = new YamlBoolean(new BooleanFormat(), true, null);
$maintenance = new YamlNull(new NullFormat(), null, null);

$cache = new YamlMapping(new BlockCollectionFormat(), [], null);
$tags = new YamlSequence(new BlockCollectionFormat(), [], null);
$limits = new YamlFlowMapping(new FlowCollectionFormat(), [], null);
$ports = new YamlFlowSequence(new FlowCollectionFormat(), [], null);
```

The format says how the node is written. A format created without arguments gives the plainest form of the value,
such as `EUR`, `30`, `true` or `null`. [Formatting](06-formatting.md) lists the formats and their options.

Pass `null` as the parent. When you add the node to a collection, the collection becomes its parent. Create a
collection with an empty array and add its entries afterwards, as the next sections show.

## Replacing a Value

Assign a new node to an existing key to replace its value:

```php
$config['shop']['max_upload_size'] = new YamlString(new StringFormat(), '1M', null);
```

```diff
-  max_upload_size: 0x100000
+  max_upload_size: 1M
```

The comments of a value belong to its node, so replacing the node also removes its comments from the file. Move them
to the new node before you replace the old one:

```php
$oldName = $config['shop']['name'];

$newName = new YamlString(new StringFormat(), 'Acme Store', null);
$newName->lineComment = $oldName->lineComment;
$newName->trailingComment = $oldName->trailingComment;

$config['shop']['name'] = $newName;
```

The new node gets the comment lines above the key in `lineComment` and the comment behind the value in
`trailingComment`, so `name: Acme Store` keeps `# shown in the page title`. [Comments](04-comments.md) explains the two
properties.

In a sequence, you replace a value by its position instead of its key, as in
`$config['shop']['locales'][1] = $node`.

## Adding Values

Assign a node to a new key to add it to a mapping. Use `[]` to add an entry to the end of a sequence:

```php
$config['shop']['currency'] = new YamlString(new StringFormat(), 'EUR', null);
$config['shop']['locales'][] = new YamlString(new StringFormat(), 'nl', null);

$cache = new YamlMapping(new BlockCollectionFormat(), [], null);
$cache['ttl'] = new YamlNumber(new NumberFormat(), 3600, null);
$cache['enabled'] = new YamlBoolean(new BooleanFormat(), true, null);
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

A new key goes to the end of its mapping. A **flow collection** such as `[en, de, fr]` writes its entries inside
brackets, so a new entry goes inside the brackets too. A **block collection** such as `shop` writes each entry on a
line of its own, so a new entry gets a new line.

A flow collection can't hold a block collection. Adding a `YamlMapping` or a `YamlSequence` to a `YamlFlowMapping` or
a `YamlFlowSequence` throws an `\InvalidArgumentException` with a message such as
`YamlFlowSequenceItem can not hold a YamlMapping. Convert it with NodeConverter::blockMappingToFlowMapping() first.`
[Switching Between Block and Flow Style](#switching-between-block-and-flow-style) shows the conversion.

### Adding a Value at a Position

The `data` property of a mapping holds its entries as a list. Each entry is a `YamlMappingKeyValuePair`, which holds
the key and the value. To add a key at a position other than the end, create the entry and insert it into that list:

```php
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\YamlMappingKeyValuePair;

$shop = $config['shop'];

$pair = new YamlMappingKeyValuePair(
    new MappingKeyValuePairFormat(),
    'currency',
    new YamlString(new StringFormat(), 'EUR', null),
    null,
);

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

`array_splice()` inserts the entry at position `1`, behind `name`. Read the list into a variable, change it and assign
it back. PHP doesn't allow you to change the list in place, so `$shop->data[] = $pair` throws an `\Error`.

The entries of a sequence are `YamlSequenceItem` objects. To insert a value into a sequence, wrap it in a
`YamlSequenceItem` with `new SequenceItemFormat()` and insert the item into the list in the same way.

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

The key belongs to the entry, the `YamlMappingKeyValuePair` that holds the key and the value. Find the entry in the
`data` list of the mapping and set its `key`:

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

Remove a document with `unset()`:

```php
unset($documents[1]);
```

The documents behind it move up, so the former `$documents[2]` is `$documents[1]`.

To add a document, create a `YamlDocument` with the node that holds its content and add it with `[]`:

```php
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\YamlDocument;

$staging = new YamlMapping(new BlockCollectionFormat(), [], null);
$staging['name'] = new YamlString(new StringFormat(), 'staging', null);

$documents[] = new YamlDocument(new DocumentFormat(), "---\n", '', $staging, $documents);
```

```diff
 database:
   host: db.example.com
   port: 5432
+---
+name: staging
```

The second argument is the text in front of the content, here the `---` line that separates two documents. The third
argument is the text behind the content, which can hold a `...` line that ends the document. The fourth argument is
the content, and the last argument is the document collection the document belongs to.

## Creating a File from Scratch

Parse an empty string to get a document collection with one empty document. Set the content of that document, then
write the collection to a new file:

```php
$documents = new Parser()->parseString('');

$shop = new YamlMapping(new BlockCollectionFormat(), [], null);
$shop['name'] = new YamlString(new StringFormat(), 'Acme Shop', null);

$locales = new YamlSequence(new BlockCollectionFormat(), [], null);
$locales[] = new YamlString(new StringFormat(), 'en', null);
$locales[] = new YamlString(new StringFormat(), 'de', null);
$shop['locales'] = $locales;

$documents[0]->data = $shop;

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

The new file holds:

```yaml
name: Acme Shop
locales:
  - en
  - de
```

## Further Links

- [Reading YAML](01-reading.md)
- [Writing YAML](03-writing.md)
- [Formatting](06-formatting.md)
- [Comments](04-comments.md)
- [Anchors, Aliases and Tags](05-anchors-and-tags.md)
- [How to Edit the Front Matter of a Markdown File](07-front-matter.md)
