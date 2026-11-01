# Reading YAML

1. [Parsing a File or a String](#parsing-a-file-or-a-string)
2. [Files with Several Documents](#files-with-several-documents)
3. [Reading Values](#reading-values)
   1. [Mappings](#mappings)
   2. [Sequences](#sequences)
   3. [Scalars](#scalars)
4. [Node Types](#node-types)
5. [Reading Plain PHP Values](#reading-plain-php-values)
6. [Errors in the YAML](#errors-in-the-yaml)
7. [Large Files](#large-files)
8. [Learn More](#learn-more)

`Parser` turns YAML into a tree of **nodes**. A node is an object for one value of the file, such as a mapping, a list
or a string. Each node holds its value, its comments and the way the file writes it, so you can change a node and
write the file back without losing anything. This page shows how to parse YAML and how to read values from the nodes.

## Parsing a File or a String

Parse a file with `parseFile()` and a string with `parseString()`:

```php
use YamlSurgeon\Parser;

$parser = new Parser();

$documents = $parser->parseFile('config/shop.yaml');
$documents = $parser->parseString("shop:\n  name: Acme Shop\n");
```

Both methods return a `YamlDocumentCollection`. `parseFile()` throws a `\RuntimeException` with the message
`File "config/shop.yaml" does not exist.` when the file does not exist.

`parseFile()` and `parseString()` only split the YAML into individual documents. The parser parses a node the first
time you read it, so it never parses the parts of a file that you don't read.

## Files with Several Documents

A YAML file can hold several **documents**, separated by `---` lines. So the parser always returns a **document
collection**, the list of the documents in the file, even for a file with only one:

```yaml
# config/environments.yaml
name: production
---
name: staging
```

```php
$documents = new Parser()->parseFile('config/environments.yaml');

count($documents);              // 2
$production = $documents[0];

foreach ($documents as $document) {
    echo $document['name']->data; // production, staging
}
```

Each document is a `YamlDocument`. You can use a document like an array, because it forwards array access to its
top-level value. So `$documents[0]['name']` reads the key `name` of the first document. Parsing an empty file or string
still returns one empty document, so `$documents[0]` always exists.

## Reading Values

The examples in this section read this file:

```yaml
# config/shop.yaml
shop:
  name: Acme Shop    # shown in the page title
  debug: false
  max_upload_size: 0x100000
  locales: [en, de, fr]
```

```php
$documents = new Parser()->parseFile('config/shop.yaml');
$config = $documents[0];
```

### Mappings

A **mapping** holds keys and values. Read a value with its key, as you would in a PHP array:

```php
$shop = $config['shop'];

$shop['name'];               // the YamlString node of "Acme Shop"
isset($shop['currency']);    // false
count($shop);                // 4

foreach ($shop as $key => $node) {
    // $key is 'name', 'debug', 'max_upload_size' and 'locales'
}

iterator_to_array($shop->keys); // ['name', 'debug', 'max_upload_size', 'locales']
```

Reading a key that does not exist throws an `\InvalidArgumentException` with a message such as
`Unknown key "currency" in YamlMapping with keys name, debug, max_upload_size, locales.` Use `isset()` first when a
key is optional.

A key is always a PHP `string` or `int`, the same as an array key. So the key of `8080: web` is the integer `8080`.

### Sequences

A **sequence** is a list of values. Read an entry with its position, starting at `0`:

```php
$locales = $config['shop']['locales'];

$locales[0];        // the YamlString node of "en"
count($locales);    // 3

foreach ($locales as $index => $node) {
    echo $node->data; // en, de, fr
}
```

Reading a position that does not exist throws an `\InvalidArgumentException` with a message such as
`Unknown index 5 in YamlFlowSequence with 3 items.`

### Scalars

A **scalar** is a single value: a string, a number, a boolean or a null. Its `data` property holds the PHP value:

```php
$config['shop']['name']->data;              // 'Acme Shop'
$config['shop']['debug']->data;             // false
$config['shop']['max_upload_size']->data;   // 1048576
```

`data` holds the value and nothing about how the file writes it. So `0x100000` reads as the integer `1048576`, and
`'Acme Shop'` in quotes reads as the same string as `Acme Shop` without them.

The `format` property of a node records how the file writes it:

```php
$config['shop']['max_upload_size']->format->type; // NumberType::HEXADECIMAL
$config['shop']['name']->format->type;            // StringType::PLAIN
```

Every node has a format. [Formatting](06-formatting.md) shows what the format of each node class records.

## Node Types

Each kind of YAML value has its own node class in the `YamlSurgeon\Node` namespace:

| Class              | YAML                                                           | `data`                                          |
| ------------------ | -------------------------------------------------------------- | ----------------------------------------------- |
| `YamlMapping`      | <pre>name: Acme Shop<br>locale: en</pre>                       | the entries, which you read with `$node['key']` |
| `YamlFlowMapping`  | <pre>{name: Acme Shop}</pre>                                   | the entries, which you read with `$node['key']` |
| `YamlSequence`     | <pre>- en<br>- de</pre>                                        | the entries, which you read with `$node[0]`     |
| `YamlFlowSequence` | <pre>[en, de]</pre>                                            | the entries, which you read with `$node[0]`     |
| `YamlString`       | `Acme Shop`, `'Acme Shop'`, `"Acme Shop"`, `\|` and `>` blocks | `string`                                        |
| `YamlNumber`       | `42`, `-1.5`, `0x1A`, `0o755`, `1e3`, `.inf`, `.nan`           | `int` or `float`                                |
| `YamlBoolean`      | `true`, `false`                                                | `bool`                                          |
| `YamlNull`         | `null`, `~` or no value at all, as in `key:`                   | `null`                                          |
| `YamlAlias`        | `*name`                                                        | the node the alias points to                    |

A **block** collection (`YamlMapping`, `YamlSequence`) starts each entry on a new line. A **flow** collection
(`YamlFlowMapping`, `YamlFlowSequence`) writes its entries in brackets. You read both the same way.

The `data` of a `YamlAlias` is the node that its anchor marks, such as the `YamlString` of `x` in `a: &name x`.
[Anchors, Aliases and Tags](05-anchors-and-tags.md) explains anchors and aliases.

Check the class of a node with `instanceof` when a value can have more than one type:

```php
use YamlSurgeon\Node\YamlNumber;

$size = $config['shop']['max_upload_size'];
if ($size instanceof YamlNumber) {
    // ...
}
```

## Reading Plain PHP Values

When you only need the data, read the `dataOnly` property. It returns the node and everything below it as plain PHP
values, in the shape that `symfony/yaml` returns:

```php
$config->dataOnly;
// [
//     'shop' => [
//         'name' => 'Acme Shop',
//         'debug' => false,
//         'max_upload_size' => 1048576,
//         'locales' => ['en', 'de', 'fr'],
//     ],
// ]

$config['shop']['locales']->dataOnly; // ['en', 'de', 'fr']
```

`dataOnly` parses every node below the one you read it on. The arrays it returns hold no comments and no format, so
changing these arrays changes nothing in the file. To change the file, change the nodes, as
[Editing YAML](02-editing.md) shows.

## Errors in the YAML

The parser parses a node the first time you read it. So it throws a `ParserException` for broken YAML when you read
the broken part, and not when you call `parseFile()` or `parseString()`:

```php
use YamlSurgeon\Exception\ParserException;

$documents = new Parser()->parseString(<<<'YAML'
    shop:
      name: Acme Shop
    locales: [en, de

    YAML);

$documents[0]['shop']['name']->data; // 'Acme Shop', this part is valid

try {
    $documents[0]['locales']->data;
} catch (ParserException $exception) {
    echo $exception->getMessage();
}
```

The message names the problem and repeats the YAML it is about between `"""` lines:

```text
Can not parse flow collection. "[en, de" is never closed.
"""
[en, de
"""
```

The parser splits the YAML into documents right away, so `parseFile()` and `parseString()` throw the
`ParserException` themselves for these errors:

- Content behind a `...` document end marker, as in `... foo`, throws `Invalid YAML document marker "... foo".`
- A file in UTF-16 or UTF-32 throws a message such as
  `The YAML is encoded in UTF-16LE, but YAML Surgeon reads UTF-8 only.`
- Bytes that are not valid UTF-8 throw a message such as `The YAML is not valid UTF-8 on line 3.`

[Supported YAML](08-yaml-support.md#file-encoding) explains which encodings the parser reads.

To check a whole file for errors, read `dataOnly` on the document collection, because it parses every node.

Every exception the library defines, `ParserException` included, extends
`YamlSurgeon\Exception\YamlSurgeonException`. A file that `parseFile()` can't find, open, lock or read throws a
`\RuntimeException` instead.

## Large Files

The parser loads a file of up to 20 MB into memory. A larger file stays on disk, and the nodes read their bytes from
the file when they need them. Change the limit, in bytes, with the `memoryThreshold` argument:

```php
// Always read from the file on disk
$documents = new Parser()->parseFile('var/export/products.yaml', memoryThreshold: 0);

// Always load the whole file into memory
$documents = new Parser()->parseFile('var/export/products.yaml', memoryThreshold: -1);
```

When the nodes read from the file on disk, the parser holds a shared lock on the file with `flock()`. Other processes
can still read the file, but a process that wants an exclusive lock has to wait. The lock lasts until PHP has
destroyed every node of the file.

When another process holds an exclusive lock, `parseFile()` waits up to 30 seconds for it. If the lock is still taken
then, `parseFile()` throws a `\RuntimeException` with the message
`Can not lock file var/export/products.yaml for reading.` Change the wait, in milliseconds, with the
`lockWaitTimeout` argument:

```php
// Fail right away when another process holds an exclusive lock
$documents = new Parser()->parseFile('var/export/products.yaml', memoryThreshold: 0, lockWaitTimeout: 0);
```

`parseString()` takes the `memoryThreshold` argument as well. The parser keeps a YAML string larger than the limit in
a temporary file.

## Learn More

- [Editing YAML](02-editing.md): Change the values you read here and save them to the file with `Dumper`.
- [Comments](04-comments.md): Read the comment above or behind a value, such as `# shown in the page title`.
- [Anchors, Aliases and Tags](05-anchors-and-tags.md): Read anchors and tags, and the keys that a merge key adds.
- [Supported YAML](08-yaml-support.md): Check which values differ from what `symfony/yaml` returns, such as a date.
- [How to Edit the Front Matter of a Markdown File](07-front-matter.md): Read the YAML without parsing the Markdown.

---

<p align="right"><a href="02-editing.md">Editing YAML →</a></p>
