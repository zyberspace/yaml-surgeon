# Anchor Discovery

1. [Finding the Anchor of an Alias](#finding-the-anchor-of-an-alias)
2. [Skipping Branches Without Parsing Them](#skipping-branches-without-parsing-them)
3. [Walking the Document](#walking-the-document)
4. [The Example Step by Step](#the-example-step-by-step)
   1. [The First Lookup](#the-first-lookup)
   2. [A Partly Parsed Document](#a-partly-parsed-document)
   3. [A Filled Index](#a-filled-index)
5. [Editing an Anchor](#editing-an-anchor)
6. [Where the Parser Reads an Anchor](#where-the-parser-reads-an-anchor)
7. [Nodes That Contain Themselves](#nodes-that-contain-themselves)
8. [Learn More](#learn-more)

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

When you read `$alias->data`, the alias goes up the tree to its `YamlDocument` and calls
`findAnchoredNode('shared-limits', 158)`. The number `158` is the offset of the alias, which is the position of its
`*` in the file, counted in bytes. The document returns the last node with the anchor `&shared-limits` that starts
before this offset. In the example, this is the mapping under `api`, so `use` gets `cpu: 4`. Section 7.1 of YAML
1.2.2 defines this rule, which says *"The alias refers to the most recent preceding node having the same anchor."*

The alias keeps the node it found. Later reads don't search again, and when you edit the anchored node, every alias
shows the change. When you set `$alias->name`, the alias forgets the node, and the next read searches for the new
name.

If the search fails, the alias throws a `ParserException`:

- When no anchor with this name comes before the alias, the message is `Reference "shared-limits" does not exist.`
- The search may parse parts of the document that you never read. When one of these parts is invalid YAML, the alias
  throws `Can not resolve alias "*shared-limits": …` with the original message behind the colon. Without this
  prefix, the error would look like it is about an unrelated part of the file.

## Skipping Branches Without Parsing Them

To save time and memory, the lookup doesn't parse branches that can't hold the anchor. Parsing the whole document for
one alias would undo the benefit of lazy parsing, where you only pay for the parts you read. So the lookup has to
decide whether a branch can hold the anchor without parsing that branch. Four parts of the parser make this possible:

- `BlockParser` collects the anchor names. Its `scanLine()` method already reads every character of a line, to find
  open quotes, open flow collections and the column of a comment. When it finds an `&` at a place where a node can
  start, it also reads the name behind it. The block stores these names in `Block::$possibleAnchors`. This page calls
  them the **possible names** of a node.
- The collection nodes keep their possible names. `YamlMapping`, `YamlSequence`, `YamlFlowMapping` and
  `YamlFlowSequence` implement `PossibleAnchorsInterface`. A parser passes the names on to its children with the
  `OPTION_RESOLVED_POSSIBLE_ANCHORS` option. `createLazyYamlNode()` sets them on the lazy proxy in advance, so
  reading `$node->possibleAnchors` parses nothing.
- `YamlDocument` holds the index. An anchor is only valid inside its own document (section 7.1), so the index lives
  there. `YamlDocument::$anchors` maps each anchor name to the list of nodes with that anchor. The last node in the
  file comes first.
- The lookup waits until you read the alias. Parsing a `YamlAlias` only stores its name. The lookup starts the first
  time you read `$alias->data`.

The possible names of a node can contain too many names, but they never miss a name that the YAML holds. For
example, `&x a: 1` adds `x` to the possible names, although the parser reads no anchor there (see
[Where the Parser Reads an Anchor](#where-the-parser-reads-an-anchor)). A wrong name costs one extra step into a
branch that holds nothing. A missing name would lose an anchor, and that would be a bug.

## Walking the Document

When the index has no list for a name yet, `discoverAnchors()` walks through the document body. For every child of a
collection it reaches, the walk does two things in this order:

1. It reads `$child->anchor`. If the anchor has the name it searches for, it adds the child to the front of the list.
2. It goes into the child only when the child implements `PossibleAnchorsInterface` and its `possibleAnchors`
   contain the name.

The walk makes both checks on a lazy proxy without parsing it. `createLazyYamlNode()` sets `anchor` and
`possibleAnchors` on the proxy in advance, and `instanceof` never parses a proxy. To go into a child, the walk reads
the entries in its `data`, and that parses it. A child that fails the second check stays a proxy.

The walk only checks values, never key/value pairs or sequence items. From each pair or item, it takes the value,
because the anchor belongs to the value. In the example, `&shared-limits` belongs to the value of `limits`. When the
walk takes the value, the pair or item is parsed, and its parser sets the anchor on the value.

The document body has no possible names. The body is the whole document, so its list would contain every anchor in
the file. The walk always goes into the body, but first it reads the anchor of the body itself. The body has one when
its `&` sits behind the `---` marker, as in `--- &defaults`. No other anchor in the document starts before that one, so
the body goes into the list first and every later match goes in front of it.

The walk needs no guard against a second walk or a half-parsed node. It never meets a node that is half-parsed,
because the `parse()` method of a collection only creates lazy children and never reads one. It also never starts a
second walk, because it resolves no alias on its way. It reads `$child->anchor` but never `$alias->data`. It reads the
entries of a collection instead of iterating it, because iterating a mapping reads the aliases behind its merge keys.

## The Example Step by Step

The example document has two `&shared-limits` anchors. Every alias behind the second anchor resolves to that second
anchor.

| Written                 | Line | Offset |
| ----------------------- | ---- | ------ |
| `&base`                 | 1    | `12`   |
| first `&shared-limits`  | 5    | `57`   |
| second `&shared-limits` | 8    | `104`  |
| `*shared-limits`        | 11   | `158`  |

The trees below name each node by the key or path it sits under. `■` marks a node that was parsed before the lookup,
`●` a node the walk parses and `○` a proxy that stays unparsed. `pa` is the node's `possibleAnchors`.

### The First Lookup

The first lookup searches for `&shared-limits`, the anchor that the alias `*shared-limits` at offset `158` names.
Reading `$documents[0]['use']` parses the body mapping and its pairs. Reading `$alias->data` parses the alias and
starts the walk. At that point all other values are still proxies:

```text
YamlDocument ■                            anchors['shared-limits'] not set, walk
└─ body ■                                 entered unconditionally
   ├─ x-defaults ○    &base               pa [base]           skip
   ├─ services ●      -                   pa [shared-limits]  descend
   │  ├─ web ●        -                   pa [shared-limits]  descend
   │  │  └─ limits ●  &shared-limits 57   pa [shared-limits]  add, descend
   │  │     └─ cpu ○  -                   -                   skip
   │  └─ api ●        -                   pa [shared-limits]  descend
   │     ├─ limits ●  &shared-limits 104  pa [shared-limits]  add, descend
   │     │  └─ cpu ○  -                   -                   skip
   │     └─ ports ○   -                   pa []               skip
   └─ use ■           -                   -                   skip

anchors['shared-limits'] = [api.limits (104), web.limits (57)]
104 > 158?  no, return api.limits
```

`x-defaults`, `ports` and both `cpu` values stay proxies, because their possible names don't contain
`shared-limits`. `BlockParser` collected these names while it split the document into blocks, and the parse needs
that split anyway.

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
└─ body ■
   ├─ x-defaults ■    &base               pa [base]           skip
   ├─ services ■      -                   pa [shared-limits]  descend
   │  ├─ web ■        -                   pa [shared-limits]  descend
   │  │  └─ limits ●  &shared-limits 57   pa [shared-limits]  add, descend
   │  │     └─ cpu ○  -                   -                   skip
   │  └─ api ●        -                   pa [shared-limits]  descend
   │     ├─ limits ●  &shared-limits 104  pa [shared-limits]  add, descend
   │     │  └─ cpu ○  -                   -                   skip
   │     └─ ports ○   -                   pa []               skip
   └─ use ■           -                   -                   skip
```

The walk skips `x-defaults` although it is already parsed, because only the possible names decide. The walk reads the
entries of `services` and `web` without parsing them again. It parses only `web.limits`, `api` and `api.limits`.

### A Filled Index

After a walk has filled `anchors['shared-limits']`, every later lookup for this name reads the list and walks
nothing. The second lookup below is for an alias at offset `70`, between the two anchors:

```text
findAnchoredNode('shared-limits', 158)
  isset(anchors['shared-limits'])   yes, no walk
  api.limits   104 > 158?           no, return it

findAnchoredNode('shared-limits', 70)
  api.limits   104 > 70?            yes, continue
  web.limits    57 > 70?            no, return it
```

The index holds a list because a document can use the same anchor name twice. With only one node per name, the index
would keep the first `&shared-limits` the walk found, and `use` would get the limits with `cpu: 2`. The walk visits
the nodes in document order and adds each match to the front, so the list starts with the last anchor in the file. To
find "the most recent preceding node", the lookup skips every anchor that starts after the alias. So one walk answers
every alias with this name, wherever it is in the document.

`isset()` on the index is the only way to know whether the walk already searched for a name. For this reason, only a
walk may write into the index. A list that is only partly filled would look like a complete one.

## Editing an Anchor

You can't change the properties of an `Anchor`, so to change an anchor, you set a new one on the node:

```php
$node->anchor = $node->anchor->withName('api-limits');
```

The `YamlNode::$anchor` setter marks the node as changed and calls `YamlDocument::forgetAnchors()` with the old and
the new name. The next lookup for either name walks the document again. The setter doesn't know where the other
anchors with these names sit, so it deletes both lists instead of updating them. Removing an anchor
(`$node->anchor = null`) and replacing it use the same setter.

## Where the Parser Reads an Anchor

`BlockParser` adds a possible name wherever an `&` could start an anchor. Only `AbstractNodeParser::stripAnchor()`
creates a real `Anchor`. `createLazyYamlNode()` calls it through `stripNodeProperties()` for a YAML string when the
parser that created the string passed `OPTION_CAN_CONTAIN_ANCHOR`. Five classes pass this option, each for a value
that it cuts out of a line it is still reading:

- `AbstractMappingKeyValuePairParser`, for `YamlMappingKeyValuePairParser` and `YamlMappingMergeKeyParser`;
- `YamlSequenceItemParser`;
- `AbstractFlowMappingKeyValuePairParser`, for `YamlFlowMappingKeyValuePairParser` and `YamlFlowMappingMergeKeyParser`;
- `YamlFlowSequenceItemParser`;
- `YamlDocumentParser`, for a document body that starts on the line of its `---` marker.

The option follows Symfony's rule, measured against `symfony/yaml` v8.1.6. What matters is the line the `&` is
on, not the line where the node starts:

| Written                          | Read as                        | Why                                                      |
| -------------------------------- | ------------------------------ | -------------------------------------------------------- |
| `k: &x 1`                        | anchor `x` on `1`              | The `&` is on the key's line.                            |
| `- &x 1`                         | anchor `x` on `1`              | The `&` is on the indicator's line.                      |
| <pre>k: &x<br>  b: 1</pre>       | anchor `x` on the mapping      | The `&` is on the key's line, the node starts below it.  |
| <pre>k:<br>  &x 1</pre>          | the plain scalar `'&x 1'`      | The `&` starts a line of its own.                        |
| <pre>-<br>  &x 1</pre>           | the plain scalar `'&x 1'`      | The `&` starts a line of its own.                        |
| <pre>k:<br>  &x a: 1</pre>       | the key `'&x a'`               | The `&` starts a line and is part of the key.            |
| `&x a: 1` at the document root   | the key `'&x a'`               | The `&` starts a line and is part of the key.            |
| `&x [1, 2]` at the document root | the plain scalar `'&x [1, 2]'` | The `&` starts a line of its own.                        |
| `--- &x [1, 2]`                  | anchor `x` on the sequence     | The `&` is on the marker's line.                         |
| <pre>a: [<br>&x 1,<br>*x]</pre>  | anchor `x` on `1`              | In flow style, brackets define the structure, not lines. |

The `---` row is the one place where the parser differs from Symfony. Symfony drops the whole marker line and reads
`--- &x [1, 2]` as `null`. The parser follows the spec there.

So the document body has an anchor only when its `&` is on the line of the `---` marker. Every other anchor sits on a
value that a collection returns. This is why the walk checks the body and those values, and nothing else.

## Nodes That Contain Themselves

In `a: &x [*x]`, the value of `a` is a flow sequence that contains itself. YAML allows this, because its data model is
a graph and not a tree (section 3.2.2.2: *"a node may appear in more than one collection"*). `$alias->data` returns
the flow sequence and goes no deeper, so resolving an alias needs no check for cycles.

`dataOnly` is the one property that can't show a cycle, because it builds plain PHP arrays. While
`YamlAlias::$dataOnly` reads through an alias, it sets a flag on that alias. When it reaches the same alias again, it
throws `Circular reference detected for alias "*x".` Every cycle goes through at least one alias, and following the
cycle reaches that same alias object again. So one flag per alias finds every cycle.

## Learn More

- [How YAML Surgeon Works](01-architecture.md): See how the parser splits a document into blocks and makes lazy proxies.
- [Anchors, Aliases and Tags](../05-anchors-and-tags.md): See the public API for anchors, aliases and merge keys.
- [YAML 1.2.2, Alias Nodes](https://yaml.org/spec/1.2.2/#71-alias-nodes): Read the full rule that this page quotes.
- [Contributing](../10-contributing.md): Add a test fixture that checks your parser change against `symfony/yaml`.

---

<p><a href="01-architecture.md">← How YAML Surgeon Works</a></p>
<p align="right"><a href="../10-contributing.md">Contributing →</a></p>
