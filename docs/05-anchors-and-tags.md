# Anchors, Aliases and Tags

1. [Anchors and Aliases](#anchors-and-aliases)
   1. [Changing a Value Through an Alias](#changing-a-value-through-an-alias)
   2. [Adding an Anchor and an Alias](#adding-an-anchor-and-an-alias)
   3. [Renaming or Removing an Anchor](#renaming-or-removing-an-anchor)
2. [Merge Keys](#merge-keys)
3. [Tags](#tags)
   1. [Tags on Keys](#tags-on-keys)
   2. [Adding, Changing and Removing a Tag](#adding-changing-and-removing-a-tag)
4. [Further Links](#further-links)

An **anchor** (`&name`) gives a value a name, and an **alias** (`*name`) reuses the value with that name somewhere
else. A **tag** (`!!str`, `!vault`) says what type a value has. Other YAML libraries resolve anchors and tags while
they read the file and lose them. YAML Surgeon keeps them, so they are still in the file after you write it.

## Anchors and Aliases

Read the anchor of a node from its `anchor` property. An alias is a `YamlAlias` node:

```yaml
# config/services.yaml
defaults: &defaults
  timeout: 30
  retries: 3

payment_api:
  url: https://pay.example.com
  limits: *defaults
search_api:
  url: https://search.example.com
```

```php
$documents = new Parser()->parseFile('config/services.yaml');
$config = $documents[0];

$config['defaults']->anchor->name;                   // 'defaults'

$alias = $config['payment_api']['limits'];           // a YamlAlias
$alias->name;                                        // 'defaults'
$alias->data;                                        // the YamlMapping of `defaults`
$config['payment_api']['limits']['timeout']->data;   // 30
```

`anchor` is `null` for a node without an anchor. The `data` property of an alias returns the node the alias points to,
and array access on an alias reads from that node. So you read through an alias as if the value were written in its
place. `dataOnly` returns plain PHP values, so it copies the anchored value into every alias:

```php
$config['payment_api']->dataOnly;
// ['url' => 'https://pay.example.com', 'limits' => ['timeout' => 30, 'retries' => 3]]
```

An alias points to the last node with that anchor above it. When no such node exists, reading the alias throws a
`ParserException` with the message `Reference "defaults" does not exist.`

### Changing a Value Through an Alias

An alias has no value of its own, because it points to the anchored node. A change through the alias changes the
anchored node, and every other alias with the same name shows the change:

```php
$config['payment_api']['limits']['timeout']->data = 60;
```

```diff
 defaults: &defaults
-  timeout: 30
+  timeout: 60
   retries: 3
```

To change the value in one place only, replace the alias with a node of its own, as
[Editing YAML](02-editing.md#replacing-a-value) shows.

### Adding an Anchor and an Alias

Assign an `Anchor` to a node, and add a `YamlAlias` with the same name where you want to reuse the value:

```php
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\YamlAlias;

$config['payment_api']['url']->anchor = new Anchor('payment_url');
$config['search_api']['limits'] = new YamlAlias('defaults', null);
```

```diff
 payment_api:
-  url: https://pay.example.com
+  url: &payment_url https://pay.example.com
   limits: *defaults
 search_api:
   url: https://search.example.com
+  limits: *defaults
```

Write the name of an anchor without the `&` and the name of an alias without the `*`. Pass `null` as the parent of
the alias, because the mapping becomes its parent when you assign it. The name of an anchor must not be empty and must
not contain whitespace or any of `[]{},`, or the `Anchor` throws an `\InvalidArgumentException`.

### Renaming or Removing an Anchor

An `Anchor` can't be changed. Create a renamed copy with `withName()` and assign it to the node:

```php
$config['defaults']->anchor = $config['defaults']->anchor->withName('api_defaults');
```

The aliases keep the old name. Rename every alias of the anchor as well, or the file you write no longer parses:

```php
$config['payment_api']['limits']->name = 'api_defaults';
```

To remove an anchor, set `anchor` to `null`. For the same reason, replace or remove every alias of the anchor.

## Merge Keys

A **merge key** (`<<`) copies the keys of another mapping into a mapping. A key the mapping sets itself wins over a
merged one:

```yaml
# config/database.yaml
database: &database
  host: db.example.com
  port: 5432

replica:
  <<: *database
  host: replica.example.com
```

```php
$config = new Parser()->parseFile('config/database.yaml')[0];

$config['replica']['host']->data;          // 'replica.example.com'
$config['replica']['port']->data;          // 5432, from `database`
iterator_to_array($config['replica']->keys); // ['host', 'port']
```

The mapping returns its merged keys together with its own keys. A merged key still belongs to the mapping it comes
from, so when you change the value of a merged key, you change that mapping:

```php
$config['replica']['port']->data = 6543;
```

```diff
 database: &database
   host: db.example.com
-  port: 5432
+  port: 6543
```

When you assign a node to a merged key or remove the key with `unset()`, you change `database` as well. To give
`replica` its own `port` and leave `database` as it is, add an entry to the `data` list of `replica`:

```php
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNumber;

$replica = $config['replica'];
$replica->data = [
    ...$replica->data,
    new YamlMappingKeyValuePair(
        new MappingKeyValuePairFormat(),
        'port',
        new YamlNumber(new NumberFormat(), 6543, null),
        null,
    ),
];
```

```diff
 replica:
   <<: *database
   host: replica.example.com
+  port: 6543
```

Now `replica` has its own `port`, which wins over the merged one, and `database` still has `port: 5432`.

The merge key itself is a `YamlMappingMergeKey` entry in the `data` list. Its `value` property holds the alias, or
the sequence of aliases in `<<: [*database, *defaults]`. When you rename the anchor `database` to `primary`, rename
the alias of the merge key as well:

```php
$mergeKey = $config['replica']->data[0];
$mergeKey->value->name = 'primary';
```

Read the entry into a variable first. The `data` property has hooks, so PHP throws an `Error` when you write through
`->data[0]` in one chain.

## Tags

A tag in front of a value decides its type. Read it from the `tag` property:

```yaml
# config/app.yaml
version: !!str 2.0
port: !!float 80
password: !vault prod/db_password
api_key: prod/api_key
```

```php
$config = new Parser()->parseFile('config/app.yaml')[0];

$config['version']->data;        // '2.0', a string and not the float 2.0
$config['version']->tag->name;   // '!!str'
$config['port']->data;           // 80.0
$config['password']->data;       // 'prod/db_password'
$config['password']->tag->name;  // '!vault'
```

YAML defines the tags `!!str`, `!!int`, `!!float`, `!!bool`, `!!null`, `!!seq` and `!!map`. Each of them gives the
value its type, so `!!str 2.0` is a string and `!!float 80` is a float. A tag never cuts a value short, so `!!int 3.5`
stays the float `3.5` and doesn't lose its `.5`.

YAML Surgeon reads a value with a tag it doesn't know, such as `!vault`, as if the tag were not there. The tag stays on
the node, so your code can read it and act on it. `tag` is `null` for a node without a tag.

### Tags on Keys

A key is a plain `string` or `int` and not a node, so the entry of the key holds its tag in the `keyTag` property:

```yaml
# config/errors.yaml
!!str 404: Not Found
```

```php
$config = new Parser()->parseFile('config/errors.yaml')[0];

foreach ($config->data->data as $entry) {
    $entry->key;             // '404'
    $entry->keyTag->name;    // '!!str'
}
```

`$config->data` is the root mapping, and its `data` list holds the entries. Without the tag, the key would be the
integer `404`. `keyTag` is `null` for a key without a tag.

### Adding, Changing and Removing a Tag

Assign a `Tag` to add a tag. Its name includes the `!` signs, because `!!str` and `!str` are two different tags:

```php
use YamlSurgeon\Node\Tag;

$config['api_key']->tag = new Tag('!vault');
```

```diff
-api_key: prod/api_key
+api_key: !vault prod/api_key
```

YAML Surgeon writes the tag in front of the value and leaves the data of the node as it is.

A `Tag` can't be changed. To change the tag of a node, create a renamed copy with `withName()` and assign it:

```php
$config['password']->tag = $config['password']->tag->withName('!env');
```

```diff
-password: !vault prod/db_password
+password: !env prod/db_password
```

The name of a tag must start with `!` and must not contain whitespace or any of `[]{},`. Only the name `!` may end
with a `!`. A name that breaks these rules makes the `Tag` throw an `\InvalidArgumentException`.

To remove a tag, set `tag` to `null`. The data of the node stays as it is, but when you parse the file again, YAML
Surgeon reads the value without the tag. `version: !!str 2.0` without its tag reads as the float `2.0`, so keep the tag
or give the node a value that means the same without it.

## Further Links

- [Editing YAML](02-editing.md)
- [Reading YAML](01-reading.md)
- [Writing YAML](03-writing.md)
- [Anchor Discovery](internals/02-anchor-discovery.md)
