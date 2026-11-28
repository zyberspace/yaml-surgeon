# Anchor Discovery

1. [Finding the Anchor of an Alias](#finding-the-anchor-of-an-alias)
2. [Skipping Branches Without Parsing Them](#skipping-branches-without-parsing-them)
3. [Walking the Document](#walking-the-document)
4. [The Example Step by Step](#the-example-step-by-step)
   1. [The First Lookup](#the-first-lookup)
   2. [A Partly Parsed Document](#a-partly-parsed-document)
   3. [A Filled Index](#a-filled-index)
5. [Editing the Document](#editing-the-document)
6. [Where the Parser Reads an Anchor](#where-the-parser-reads-an-anchor)
7. [Nodes That Contain Themselves](#nodes-that-contain-themselves)
8. [Chains of Aliases](#chains-of-aliases)
9. [Learn More](#learn-more)

An alias such as `*shared-limits` points to the node that has the anchor `&shared-limits`. YAML Surgeon parses a
child node only when you first read it. Until then, the child is a
[lazy proxy](https://www.php.net/manual/en/language.oop5.lazy-objects.php), an object that is not parsed yet. So when
an alias needs its anchor, most of the document is often not parsed. This page explains how `YamlDocument` finds the
anchored node and parses only the parts of the document that can contain it.

## Finding the Anchor of an Alias

An alias searches for its anchored node the first time you read its `data`:

```php
$documents = new YamlSurgeon\Parser()->parseString(<<<'YAML'
    x-defaults: &base
      size: 1
    services:
      web:
        limits: &shared-limits
          cpu: 2
      api:
        limits: &shared-limits
          cpu: 4
        ports: [80, 443]
    use: *shared-limits

    YAML);

$alias = $documents[0]['use'];       // a YamlAlias, nothing resolved yet
$limits = $alias->data;              // the YamlMapping behind the second &shared-limits
echo $limits['cpu']->data;           // 4
```

When you read `$alias->data`, the alias goes up the tree to its `YamlDocument` and records its **path** on the way.
The path lists the position of each entry, counted from `0`, from the **root node** of the document down to the alias.
The root node holds the whole content of the document, here the mapping with the keys `x-defaults`, `services` and
`use`. `use` is its third entry, so the path of the alias is `[2]`. The alias then calls
`findAnchoredNode('shared-limits', [2], false)`.

The document returns the last node with the anchor `&shared-limits` whose path comes before `[2]`. In the example,
this is the mapping under `api`, so `use` gets `cpu: 4`. Section 7.1 of YAML 1.2.2 defines this rule, which says
*"The alias refers to the most recent preceding node having the same anchor."*

The document compares two paths position by position, and the first position that differs decides. `[1, 1, 0]`
comes before `[2]`, because `1` is smaller than `2`. When the path of the anchored node ends first and all its
positions match the path of the alias, the anchored node contains the alias. Its anchor is written in front of its
content, so it comes before the alias too. This is how `a: &x [*x]` finds its anchor.

An alias can also stand as a key. When `&main` anchors the string `web`, the pair `*main : 80` reads as `web: 80`. An
alias as a key has the path of its key/value pair, and the value of the pair has the same path. The value comes after
the key, so the alias can't point to it. The alias passes `true` instead of `false` as the third argument of
`findAnchoredNode()`, and the document then skips every anchor with the same path as the alias. So `*x : &x 4` throws
`Reference "x" does not exist.`

The alias builds its path from the tree as it is when you read `$alias->data`. So the path is also right for a node
you built in code or moved to another place. A byte offset into the source would be missing for the first and point
to the old place for the second.

To find a position, the alias looks for the node it comes from among the entries of each collection above it. A
parser creates the children of a node while it parses the real instance behind a lazy proxy. So the `$parent` of a
child is that real instance, while the collection above holds the proxy. For an entry that
`ReflectionClass::isUninitializedLazyObject()` reports as parsed, the alias compares the real instance that
`initializeLazyObject()` returns. On a parsed proxy, that call parses nothing. An entry that is still a proxy can't
lie on the way to the alias, so the alias skips it without parsing it.

The alias holds the anchored node itself, so every alias shows an edit of that node. Later reads don't search again
until you edit the document, as [Editing the Document](#editing-the-document) explains.

If the alias can't find its anchor, it throws a `ParserException`:

- When no document holds the alias, the message is `Can not resolve alias "*shared-limits", because no document
  holds it. Add the alias, or the node that holds it, to a document before you read its data.` This happens for an
  alias you built in code and didn't add to a document yet.
- When no anchor with this name comes before the alias, the message is `Reference "shared-limits" does not exist.`
- When the search parses a part of the document that you never read and that part is invalid YAML, the message is
  `Can not resolve alias "*shared-limits": …` with the original message behind the colon. Without this prefix, the
  error would look like it is about an unrelated part of the file.

## Skipping Branches Without Parsing Them

To save time and memory, the lookup doesn't parse branches that can't hold the anchor. Parsing the whole document for
one alias would undo the benefit of lazy parsing, where you only pay for the parts you read. So the lookup has to
decide whether a branch can hold the anchor without parsing that branch. Four pieces of the code make this possible:

- `BlockParser` collects the anchor names. Its `scanLine()` method already reads every character of a line, to find
  open quotes, open flow collections and the column of a comment. When it finds an `&` at a place where a node can
  start, it also reads the name behind it. The block stores these names in `Block::$possibleAnchors`. This page calls
  them the **possible names** of a node.
- The collection nodes keep their possible names. `YamlMapping`, `YamlSequence`, `YamlFlowMapping` and
  `YamlFlowSequence` implement `PossibleAnchorsInterface`. A parser passes the names on to its children with the
  `OPTION_RESOLVED_POSSIBLE_ANCHORS` option. `createLazyYamlNode()` sets them on the lazy proxy in advance, so
  reading `$node->possibleAnchors` parses nothing.
- `YamlDocument` holds the index. An anchor is only valid inside its own document (section 7.1), so the index lives
  there. `YamlDocument::$anchors` maps each anchor name to the list of nodes with that anchor, each with its path. The
  last node in the document comes first.
- The lookup waits until you read the alias. Parsing a `YamlAlias` only stores its name. The lookup starts when you
  read `$alias->data`.

The possible names of a node can contain too many names, but they never miss a name that the YAML holds. For
example, in a mapping below a key, the line `&x a: 1` adds `x` to the possible names. The parser reads `'&x a'` as
the key there and creates no anchor (see [Where the Parser Reads an Anchor](#where-the-parser-reads-an-anchor)). A
wrong name costs one extra step into a branch that holds nothing. A missing name would lose an anchor, and that would
be a bug.

The possible names describe the YAML that a node was parsed from. After you change a node or a node below it, they
can miss an anchor you added. A node that you built in code has no possible names at all. So the walk goes into a
changed node and into a node you built in code, whatever their possible names say.

## Walking the Document

When the index has no list for a name yet, `discoverAnchors()` walks the document from the root node down. For every
child of a collection it reaches, the walk does two things in this order:

1. It reads `$child->anchor`. If the anchor has the name it searches for, it adds the child and its path to the front
   of the list.
2. It goes into the child only when the child is a collection and its `possibleAnchors` contain the name. A
   collection that was changed or that you built in code passes this check whatever its `possibleAnchors` say.

The walk makes both checks on a lazy proxy without parsing it. `createLazyYamlNode()` sets `anchor`,
`possibleAnchors`, `wasChanged` and `yaml` on the proxy in advance, and the walk checks for a collection with
`instanceof`, which never parses a proxy. To go into a child, the walk reads the entries in its `data`, and that
parses it. A child that fails the second check stays a proxy.

The walk reads the anchor of each value and never looks for one on a key/value pair or a sequence item. It takes the
value from each pair or item, because the anchor belongs to the value. In the example, `&shared-limits` belongs to the
value of `limits`. Taking the value parses the pair or item, and its parser sets the anchor on the value.

In a flow mapping, a key can have an anchor too, as in `{&main web: 80}`. A key is a plain `string` or `int` and not a
node, so the pair holds the anchor of its key in `keyAnchor`. The walk checks `keyAnchor` before the value of the pair,
because the key comes first in the file. When the name matches, it adds a new `YamlString` or `YamlNumber` that holds
the key, with the path of the pair. So when the key and the value of one pair have the same anchor, an alias behind
the pair gets the value. An alias as the value of the pair has the same path as the key and gets the key, so
`{&x a: *x}` reads as `{a: a}`.

The walk makes the same two checks on the root node before any child. The root node takes an anchor on any line, as
in `--- &defaults` or `&defaults` above the first key. Its path is `[]`, so it contains every alias in the document
and comes before each of them. A matching root node goes into the list first, and every later match goes in front of
it.

Then the walk checks the possible names of the root node. `YamlDocumentParser` gives the root node every possible name
in the document. So in a document you haven't edited, a lookup for a name that never follows an `&` stops at the root
node and reads none of its entries.

A block collection hands each entry the possible names of the entry's own block. A flow collection splits its entries
without `BlockParser`, so it hands its own possible names to every entry. In `[[&x 1], *x]`, the inner sequence
`[&x 1]` gets the possible names of the root node. So the walk goes into it, and `*x` reads `1`.

The walk needs no guard against a second walk or a half-parsed node. It never meets a node that is half-parsed,
because the `parse()` method of a collection only creates lazy children and never reads one. It also never starts a
second walk, because it resolves no alias on its way. It reads `$child->anchor` but never `$alias->data`. It reads the
entries of a collection instead of iterating it, because iterating a mapping reads the aliases behind its merge keys.

## The Example Step by Step

The example document has two `&shared-limits` anchors. Every alias behind the second anchor resolves to that second
anchor.

| Written                 | Line | Path        |
| ----------------------- | ---- | ----------- |
| `&base`                 | 1    | `[0]`       |
| first `&shared-limits`  | 5    | `[1, 0, 0]` |
| second `&shared-limits` | 8    | `[1, 1, 0]` |
| `*shared-limits`        | 11   | `[2]`       |

The trees below show the nodes the walk visits and name each node by the key or path it sits under. `■` marks a node
that was parsed before the walk, `●` a node the walk parses and `○` a proxy that stays unparsed. `pa` is the node's
`possibleAnchors`.

### The First Lookup

The alias `*shared-limits` has the path `[2]` and starts the first lookup for the name `shared-limits`. Reading
`$documents[0]['use']` parses the root mapping and its pairs. Reading `$alias->data` parses the alias and starts the
walk. At that point all other values are still proxies:

```text
YamlDocument ■                            anchors['shared-limits'] not set, walk
└─ root node ■        -                   pa [base, shared-limits]  descend
   ├─ x-defaults ○    &base               pa [base]                 skip
   ├─ services ●      -                   pa [shared-limits]        descend
   │  ├─ web ●        -                   pa [shared-limits]        descend
   │  │  └─ limits ●  &shared-limits      pa [shared-limits]        add, descend
   │  │     └─ cpu ○  -                   -                         skip
   │  └─ api ●        -                   pa [shared-limits]        descend
   │     ├─ limits ●  &shared-limits      pa [shared-limits]        add, descend
   │     │  └─ cpu ○  -                   -                         skip
   │     └─ ports ○   -                   pa []                     skip
   └─ use ■           -                   -                         skip

anchors['shared-limits'] = [api.limits [1, 1, 0], web.limits [1, 0, 0]]
[1, 1, 0] before [2]?  yes, return api.limits
```

`x-defaults` and `ports` stay proxies, because their possible names don't contain `shared-limits`. `BlockParser`
collected these names while it split the document into blocks, and the parse needs that split anyway. Both `cpu`
values stay proxies too, because a number holds no other node and so has no possible names.

The walk finds both anchors on proxies. Reading `$child->anchor` parses nothing, because each pair set the anchor on
its value when the pair itself was parsed.

The walk still goes into both `limits` mappings and finds nothing there. A value gets the possible names of the block
it comes from, and that block includes the `&shared-limits` on the key's line. These two extra steps are the price
for possible names that can contain too many names.

### A Partly Parsed Document

The walk treats a parsed node the same way as a proxy. Suppose you read `$documents[0]['x-defaults']['size']` and
`$documents[0]['services']['web']['limits']` before the first alias lookup. These reads parsed `x-defaults`,
`services` and `web`, and returned `web.limits` as a proxy:

```text
YamlDocument ■
└─ root node ■
   ├─ x-defaults ■    &base               pa [base]                 skip
   ├─ services ■      -                   pa [shared-limits]        descend
   │  ├─ web ■        -                   pa [shared-limits]        descend
   │  │  └─ limits ●  &shared-limits      pa [shared-limits]        add, descend
   │  │     └─ cpu ○  -                   -                         skip
   │  └─ api ●        -                   pa [shared-limits]        descend
   │     ├─ limits ●  &shared-limits      pa [shared-limits]        add, descend
   │     │  └─ cpu ○  -                   -                         skip
   │     └─ ports ○   -                   pa []                     skip
   └─ use ■           -                   -                         skip
```

The walk skips `x-defaults` although it is already parsed, because only the possible names decide. The walk reads the
entries of `services` and `web` without parsing them again. It parses only `web.limits`, `api` and `api.limits`.

### A Filled Index

After a walk has filled `anchors['shared-limits']`, every later lookup for this name reads the list and walks
nothing, until the next edit of the document. Suppose the file holds two more `*shared-limits` aliases, one in a
fourth entry of the root mapping with the path `[3]` and one in a sixth entry of `web` with the path `[1, 0, 5]`.
Their lookups run like this:

```text
findAnchoredNode('shared-limits', [3], false)
  isset(anchors['shared-limits'])            yes, no walk
  api.limits   [1, 1, 0] before [3]?         yes, return it

findAnchoredNode('shared-limits', [1, 0, 5], false)
  api.limits   [1, 1, 0] before [1, 0, 5]?   no, continue
  web.limits   [1, 0, 0] before [1, 0, 5]?   yes, return it
```

The index holds a list because a document can use the same anchor name twice. With only one node per name, the index
would keep the first `&shared-limits` the walk found, and `use` would get the limits with `cpu: 2`. The walk visits
the nodes in document order and adds each match to the front, so the list starts with the last anchor in the
document. To find "the most recent preceding node", the lookup skips every anchor whose path doesn't come before the
path of the alias. So one walk answers every alias with this name, wherever it is in the document.

`isset()` on the index is the only way to know whether the walk already searched for a name. For this reason, only a
walk may write into the index. A list that is only partly filled would look like a complete one.

## Editing the Document

An edit can change which anchor an alias finds. In the example, rename the second anchor, and `use` gets the first
`&shared-limits`:

```php
$apiLimits = $documents[0]['services']['api']['limits'];
$apiLimits->anchor = $apiLimits->anchor->withName('api-limits');

echo $alias->data['cpu']->data;      // 2
```

Every edit marks the node as changed. `YamlNode::markAsChanged()` then goes up the tree and calls
`onChildNodeChanged()` on each parent. `YamlDocument` overrides this method to count `$revision` up by one and to
empty its whole index. Replacing the root node does the same through `onDataChanged()`. So the index is empty after
any edit, whether you rename an anchor, add an entry or move a node, and the next lookup for each name walks the
document again.

An alias stores the document and the revision that it resolved its anchor in. When either differs at the next read
of `$alias->data`, the alias searches again. Renaming the alias itself is an edit of the document too, so the next
read searches for the new name. The alias compares the document as well, because two documents can reach the same
revision number after you move an alias from one to the other.

## Where the Parser Reads an Anchor

`BlockParser` adds a possible name wherever an `&` could start an anchor, but only
`AbstractNodeParser::stripAnchor()` creates a real `Anchor` from the YAML. `createLazyYamlNode()` calls it through
`stripNodeProperties()` for a YAML string when the parser that created the string set `OPTION_CAN_CONTAIN_ANCHOR` to
`true`. Five classes set this option:

- `AbstractMappingKeyValuePairParser`, for `YamlMappingKeyValuePairParser` and `YamlMappingMergeKeyParser`;
- `YamlSequenceItemParser`;
- `AbstractFlowMappingKeyValuePairParser`, for `YamlFlowMappingKeyValuePairParser` and `YamlFlowMappingMergeKeyParser`;
- `YamlFlowSequenceItemParser`;
- `YamlDocumentParser`.

The four entry parsers set the option for the value of their entry, and `YamlDocumentParser` sets it for the root
node. `YamlDocumentParser` and the two flow entry parsers always set it to `true`. The block key/value pair parsers and
`YamlSequenceItemParser` set it to `true` only for a value that starts on the line of its key or its `-` indicator.
This follows Symfony's rule, and `symfony/yaml` v8.1.13 returns the same data for every row of this table:

| Written                          | Read as                    | Why                                                                  |
| -------------------------------- | -------------------------- | -------------------------------------------------------------------- |
| `k: &x 1`                        | anchor `x` on `1`          | The `&` is on the key's line.                                        |
| `- &x 1`                         | anchor `x` on `1`          | The `&` is on the indicator's line.                                  |
| <pre>k: &x<br>  b: 1</pre>       | anchor `x` on the mapping  | The `&` is on the key's line, and the node starts on the line below. |
| <pre>k:<br>  &x 1</pre>          | the plain scalar `'&x 1'`  | The `&` is on the line below the key.                                |
| <pre>-<br>  &x 1</pre>           | the plain scalar `'&x 1'`  | The `&` is on the line below the indicator.                          |
| <pre>k:<br>  &x a: 1</pre>       | the key `'&x a'`           | The `&` starts a line and is part of the key.                        |
| `&x a: 1` at the document root   | anchor `x` on the mapping  | The root node takes an anchor on any line.                           |
| `&x [1, 2]` at the document root | anchor `x` on the sequence | The root node takes an anchor on any line.                           |
| `--- &x [1, 2]`                  | anchor `x` on the sequence | The root node takes an anchor on any line.                           |
| <pre>a: [<br>&x 1,<br>*x]</pre>  | anchor `x` on `1`          | In flow style, brackets define the structure, not lines.             |
| `{&x a: 1}`                      | anchor `x` on the key `a`  | In a flow mapping, an `&` in front of a key belongs to the key.      |

The anchor of a key in a flow mapping doesn't depend on `OPTION_CAN_CONTAIN_ANCHOR`.
`AbstractFlowMappingKeyValuePairParser` calls `stripNodeProperties()` on the key itself, which cuts the anchor and the
tag off the front of the key.

So an anchor sits on the root node, on a value that a collection returns or on a key in a flow mapping. This is why
[the walk](#walking-the-document) checks the root node, those values and those keys, and nothing else.

## Nodes That Contain Themselves

In `a: &x [*x]`, the value of `a` is a flow sequence that contains itself. YAML allows this, because its data model is
a graph and not a tree (section 3.2.2.2: *"a node may appear in more than one collection"*). `$alias->data` returns
the flow sequence and goes no deeper, so resolving an alias needs no check for cycles.

`dataOnly` is the one property that can't show a cycle, because it builds plain PHP arrays. While
`YamlAlias::$dataOnly` builds the value of an alias, it sets a flag on that alias. When it reaches the same alias
again, it throws `Circular reference detected for alias "*x".` Every cycle goes through at least one alias, and
following the cycle reaches that same alias object again. So one flag per alias finds every cycle.

## Chains of Aliases

In this chain, each anchored sequence holds two aliases of the sequence above it:

```yaml
a0: &a0 [x]
a1: &a1 [*a0, *a0]
a2: &a2 [*a1, *a1]
a3: &a3 [*a2, *a2]
```

The plain value of `a3` holds eight copies of `[x]`, and each further line doubles that number. If every alias built
its value again on each read, `dataOnly` would double the work and the memory with each line too, and a chain of 20
lines would need more than 256 MB.

`YamlAlias::$dataOnly` builds the plain value of its anchored node once and keeps it. The alias keeps the value as
long as it resolves its anchor in the same document and revision, so after any edit of the document, the next read
builds the value again (see [Editing the Document](#editing-the-document)).

An anchored node still builds its value once for each alias that points to it. But when the aliases in `a2` build the
value of `a1`, the aliases in `a1` return the values they kept for `a0`. So the build of `a1` reads its two entries
and nothing below them. PHP copies an array only when code writes to it, so a parent array holds the kept array
itself and not a copy. The work and the memory grow by a fixed amount with each line.

A merge key gets the kept values too. `MergeKeyTrait::$dataOnly` reads each alias in the value of the merge key, as
in `<<: *a1` or `<<: [*a0, *a1]`, through `$alias->dataOnly`. For a collection written in place, as in
`<<: {cpu: 2}`, it reads the collection's own `dataOnly`.

The alias keeps its value only after the build has finished. A cycle reaches the same alias again before that, while
the flag from [Nodes That Contain Themselves](#nodes-that-contain-themselves) is still set, so `dataOnly` still throws.

## Learn More

- [How YAML Surgeon Works](01-architecture.md): See how the parser splits a document into blocks and makes lazy proxies.
- [Anchors, Aliases and Tags](../05-anchors-and-tags.md): See the public API for anchors, aliases and merge keys.
- [YAML 1.2.2, Alias Nodes](https://yaml.org/spec/1.2.2/#71-alias-nodes): Read the full rule that this page quotes.
- [Developing YAML Surgeon](../10-development.md): Add a test fixture that checks your parser change against
  `symfony/yaml`.

---

<p><a href="01-architecture.md">← How YAML Surgeon Works</a></p>
<p align="right"><a href="../10-development.md">Developing YAML Surgeon →</a></p>
