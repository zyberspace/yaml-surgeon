# Anchors, Aliases and Tags

1. [Anchors and Aliases](#anchors-and-aliases)
   1. [Changing a Value Through an Alias](#changing-a-value-through-an-alias)
   2. [Adding an Anchor and an Alias](#adding-an-anchor-and-an-alias)
   3. [Renaming or Removing an Anchor](#renaming-or-removing-an-anchor)
   4. [Aliases and Anchors on Keys](#aliases-and-anchors-on-keys)
2. [Merge Keys](#merge-keys)
3. [Tags](#tags)
   1. [Tags on Keys](#tags-on-keys)
   2. [Adding, Changing and Removing a Tag](#adding-changing-and-removing-a-tag)
   3. [Writing a Tag in Front of an Anchor](#writing-a-tag-in-front-of-an-anchor)
4. [Learn More](#learn-more)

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

`anchor` is `null` for a node without an anchor. The `data` property of an alias returns the node the alias points to.
Array access on an alias reads from that node, so you read through an alias as if the value were written in its place.
`dataOnly` returns plain PHP values, so it copies the anchored value into every alias:

```php
$config['payment_api']->dataOnly;
// ['url' => 'https://pay.example.com', 'limits' => ['timeout' => 30, 'retries' => 3]]
```

An alias points to the last node with that anchor above it. After you edit the document, the alias looks its anchor
up again on the next read, so it points to the same node as in the file you write. When no such node exists, reading
the `data` of the alias throws a `ParserException` with a message such as `Reference "defaults" does not exist.`

### Changing a Value Through an Alias

An alias has no value of its own. When you change a value through an alias, you change the anchored node, so every
alias of that anchor shows the change:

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

Assign an `Anchor` to a node to give its value a name. To reuse that value somewhere else, add a `YamlAlias` with the
same name. This example names the URL of `payment_api` and reuses `defaults` in `search_api`:

```php
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\YamlAlias;

$config['payment_api']['url']->anchor = new Anchor('payment_url');
$config['search_api']['limits'] = new YamlAlias('defaults');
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

The new alias looks its anchor up in the document that holds it. Reading its `data` before you add it to a document
throws a `ParserException` with the message `Can not resolve alias "*defaults", because no document holds it. Add
the alias, or the node that holds it, to a document before you read its data.`

Write the name of an anchor without the `&` and the name of an alias without the `*`. Neither name may be empty or
contain whitespace or any of `[]{},`. `new Anchor()`, `withName()`, `new YamlAlias()` and a write to `$alias->name`
throw an `\InvalidArgumentException` for a name that breaks these rules.

### Renaming or Removing an Anchor

You can't change the name of an `Anchor` in place. Create a renamed copy with `withName()` and assign it to the node:

```php
$config['defaults']->anchor = $config['defaults']->anchor->withName('api_defaults');
```

The aliases of the anchor keep the old name, so they no longer find it. Reading
`$config['payment_api']['limits']->data` now throws `Reference "defaults" does not exist.`, and the file you write no
longer parses. Rename each alias as well:

```php
$config['payment_api']['limits']->name = 'api_defaults';
$config['search_api']['limits']->name = 'api_defaults';
```

To remove an anchor, set `anchor` to `null`. Its aliases then throw the same `ParserException` when you read them,
and the file you write no longer parses. Replace or remove each of them as well.

### Aliases and Anchors on Keys

An alias can stand as a key, so the anchored value becomes the key. A key in braces can also have an anchor, so an
alias can reuse the key as a value:

```yaml
# config/cluster.yaml
leader: &leader node-1
weights:
  *leader : 10
  node-2: 5
regions: {&home eu-west-1: primary, us-east-1: backup}
default_region: *home
```

```php
$config = new Parser()->parseFile('config/cluster.yaml')[0];

$entry = $config['weights']->data[0];
$entry->keyAlias->name;                          // 'leader'
$entry->key;                                     // 'node-1'
$config['weights']['node-1']->data;              // 10

$config['regions']->data[0]->keyAnchor->name;    // 'home'
$config['default_region']->dataOnly;             // 'eu-west-1'
```

`$config['weights']->data[0]` is the first entry of `weights`. A key is a plain `string` or `int`, so the entry holds
the alias in its `keyAlias` property. `key` returns the key the alias points to, and it follows the alias again each
time you read it. After `$config['leader']->data = 'node-3'`, `$entry->key` returns `'node-3'`. `keyAlias` is `null`
for a key that isn't an alias.

To write an alias as a key, assign a `YamlAlias` to `keyAlias`. To replace the alias with a plain key, assign a new
`key`, or set `keyAlias` to `null` to keep the key the alias points to. When the alias points to a value that isn't a
string or an integer, such as a mapping, reading `key` throws a `ParserException` with a message such as
`Can not use alias "*leader" as a mapping key. A key has to be a string or an integer.`

The entry of a key holds its anchor in the `keyAnchor` property. The `data` of an alias of that anchor is a new
`YamlString` or `YamlNumber` that holds the key. A change to that node changes neither the key nor the file you write.
Change the `key` of the entry instead, and the alias returns the new key.

Only a key in braces can have an anchor, as
[Where the Parser Reads an Anchor](internals/02-anchor-discovery.md#where-the-parser-reads-an-anchor) shows. When
`NodeConverter` converts a flow mapping with an anchor on a key to block style, it throws an `\InvalidArgumentException`
with a message such as
`A block mapping key can not carry an anchor. Remove the anchor "&home" of the key "eu-west-1" first.`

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

$config['replica']['host']->data;            // 'replica.example.com'
$config['replica']['port']->data;            // 5432, from `database`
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
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNumber;

$replica = $config['replica'];
$replica->data = [
    ...$replica->data,
    new YamlMappingKeyValuePair('port', new YamlNumber(6543)),
];
```

```diff
 replica:
   <<: *database
   host: replica.example.com
+  port: 6543
```

The new `port` of `replica` wins over the merged one.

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

Read the tag of a node from its `tag` property:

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
value its type, so `!!str 2.0` is a string and `!!float 80` is a float. A tag never drops part of a value, so
`!!int 3.5` stays the float `3.5`. The tags `!!int`, `!!float`, `!!bool` and `!!null` also give their type to a
[block scalar](06-formatting.md#block-scalars), so `!!float |` with `1.5` on the line below is the float `1.5`. When a
value can't have the type of its tag, reading the node throws a `ParserException`, such as
`Can not parse "maybe" as a boolean.` for `!!bool maybe`.

YAML Surgeon reads a scalar with a tag it doesn't know as a string, so `port: !env 8080` holds the string `'8080'`. A
mapping or a sequence with such a tag keeps its type. The tag stays on the node, so your code can read it and act on
it. `tag` is `null` for a node without a tag.

### Tags on Keys

A key is a plain `string` or `int`, so it can't hold a tag. The entry of the key holds the tag in its `keyTag`
property:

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

A tag can also stand in front of an empty key, as in `!!str : Unknown error`. The entry then has the empty string
`''` as its key and `!!str` as its `keyTag`.

Write a space between the tag and the colon. A colon doesn't end a tag, so in `!!str: Unknown error` the colon belongs
to the tag `!!str:` and the line has no key. Below another key, YAML Surgeon then throws a `ParserException` that says
`A mapping key can not be empty.`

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

You can't change the name of a `Tag` in place. To give a node another tag, create a renamed copy with `withName()`
and assign it:

```php
$config['password']->tag = $config['password']->tag->withName('!env');
```

```diff
-password: !vault prod/db_password
+password: !env prod/db_password
```

The name of a tag must start with `!`. The other rules depend on the form of the tag:

- A **shorthand tag** such as `!!str` or `!vault` must not contain whitespace or any of `[]{},`. Only the name `!` may
  end with a `!`.
- A **verbatim tag** such as `!<tag:yaml.org,2002:str>` writes the full tag between `!<` and `>`. It may contain a
  comma, but it must not be empty and must not contain whitespace or another `<` or `>`.

`new Tag()` and `withName()` throw an `\InvalidArgumentException` for a name that breaks these rules. YAML Surgeon
reads `!<tag:yaml.org,2002:str>` as the same tag as `!!str`, and the `name` of the tag keeps the form you wrote.

To remove a tag, set `tag` to `null`:

```php
$config['password']->tag = null;
```

```diff
-password: !env prod/db_password
+password: prod/db_password
```

### Writing a Tag in Front of an Anchor

A value can carry both an anchor and a tag, in either order. The `isInFrontOfAnchor` property of the tag records which
of the two comes first:

```yaml
# config/secrets.yaml
password: !vault &db_password prod/db_password
api_key: !vault prod/api_key
```

```php
$config = new Parser()->parseFile('config/secrets.yaml')[0];

$config['password']->tag->isInFrontOfAnchor;   // true
```

When you add an anchor to a node with a tag, YAML Surgeon writes the anchor first. To write the tag first, create a
copy of the tag with `withIsInFrontOfAnchor()` and assign it:

```php
use YamlSurgeon\Node\Anchor;

$config['api_key']->anchor = new Anchor('api_key');
$config['api_key']->tag = $config['api_key']->tag->withIsInFrontOfAnchor(true);
```

```diff
-api_key: !vault prod/api_key
+api_key: !vault &api_key prod/api_key
```

Without the second line, the line becomes `api_key: &api_key !vault prod/api_key`. YAML reads both orders the same
way. `isInFrontOfAnchor` is `false` for a new tag, and it changes nothing on a node without an anchor.

## Learn More

- [Editing YAML](02-editing.md): Replace and remove nodes, and insert entries into the `data` list of a mapping.
- [Supported YAML](08-yaml-support.md): See where merge keys and tags behave differently from `symfony/yaml`.
- [Formatting](06-formatting.md): Move the anchor and the tag of a value to the line below its key.
- [Anchor Discovery](internals/02-anchor-discovery.md): See how an alias finds its anchor and which errors it can throw.

---

<p><a href="04-comments.md">← Comments</a></p>
<p align="right"><a href="06-formatting.md">Formatting →</a></p>
