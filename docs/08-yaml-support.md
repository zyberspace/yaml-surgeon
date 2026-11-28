# Supported YAML

1. [Supported Syntax](#supported-syntax)
2. [Mapping Keys](#mapping-keys)
3. [Directives](#directives)
4. [File Encoding](#file-encoding)
5. [Differences from `symfony/yaml`](#differences-from-symfonyyaml)
6. [Learn More](#learn-more)

YAML Surgeon reads [YAML 1.2](https://yaml.org/spec/1.2.2/), the current version of the YAML specification. It returns
the same values as `symfony/yaml` for most files, so you can switch libraries without changing your YAML. This page
shows which parts of YAML you can use and where the two libraries read a file differently.

## Supported Syntax

YAML Surgeon reads every part of YAML that a configuration file uses:

- Mappings and sequences, with each entry on a new line or with the entries in braces or brackets (`{a: 1}`, `[1, 2]`);
- Strings without quotes, in single quotes and in double quotes, and block scalars (`|`, `>`);
- Integers, floats, hexadecimal (`0x1A`) and octal (`0o14`) numbers, `.inf` and `.nan`;
- Booleans and nulls;
- Several documents in one file, separated by `---`;
- Directives above the `---` line of a document, such as `%YAML 1.2`;
- Anchors, aliases and merge keys (`<<`);
- Tags such as `!!str` and custom tags such as `!vault`;
- Comments on any line.

Values that only YAML 1.1 defines are strings in YAML Surgeon. `yes`, `no`, `on` and `off` are not booleans, and
`0755` is not an octal number. Write `true`, `false` and `0o755` instead. A date such as `2026-03-14` is a string as
well, because YAML 1.2 has no date type.

YAML Surgeon reads `null`, `true` and `false` in any letter case, as `symfony/yaml` does, so `NULL` and `nUlL` are
both `null`.

## Mapping Keys

A mapping key is a `string` or an `int`, like the key of a PHP array. YAML Surgeon throws a `ParserException` for a
key that YAML reads as another type, such as the boolean in `true: 1`, the null in `null: 1`, the float in `1.5: 1` or
the sequence in `{[a]: 1}`. Quote the key to make it a string, as in `'true': 1` or `{'[a]': 1}`.

An alias can stand as a key too, as in `*leader : 10`. The key is then the value that the alias points to, such as
`'node-1'` for `leader: &leader node-1`. YAML Surgeon throws a `ParserException` when the alias points to a value of
another type, such as a mapping. [Aliases and Anchors on Keys](05-anchors-and-tags.md#aliases-and-anchors-on-keys)
shows how to read and change the alias of a key.

A mapping must not hold the same key twice. When a second `host` key follows the first, YAML Surgeon throws
`Duplicate key "host" detected.`

## Directives

A directive is a line that starts with a `%` sign, above the `---` line of a document. It holds no data. In YAML, it
tells a parser how to read the document below it:

```yaml
%YAML 1.2
%TAG !acme! tag:example.com,2026:
---
owner: !acme!user alice
```

`%YAML 1.2` names the version of YAML that the document is written in. `%TAG` makes `!acme!` a handle, a short form of
the tag prefix `tag:example.com,2026:`. YAML Surgeon keeps every directive and writes it back, but no directive changes
how it reads a document. It doesn't expand a tag through a `%TAG` directive, so the tag of `owner` stays `!acme!user`.
It reads a document below `%YAML 1.1` by the rules of YAML 1.2 as well, so `yes` stays a string there.

A document may hold one `%YAML` directive for YAML 1, such as `%YAML 1.1` or `%YAML 1.2`, and one `%TAG` directive per
handle. For a second directive of either kind or for another YAML version, YAML Surgeon throws a `ParserException`,
such as `A YamlDocument can not have more than one %YAML directive.`

## File Encoding

YAML Surgeon reads UTF-8, with or without a byte order mark. A byte order mark is the three bytes `EF BB BF` that some
editors write at the start of a file. YAML Surgeon keeps it out of the values and writes it back when it writes the
file.

YAML Surgeon throws a `ParserException` for a file in UTF-16 or UTF-32 and names the encoding in the message, such as
`The YAML is encoded in UTF-16LE, but YAML Surgeon reads UTF-8 only.` Convert the file to UTF-8 before you read it. For
bytes that are not valid UTF-8, the message names the line of the first invalid byte, as in
`The YAML is not valid UTF-8 on line 3.`

## Differences from `symfony/yaml`

YAML Surgeon follows the YAML 1.2 specification in places where `symfony/yaml` doesn't, so the two libraries read this
YAML differently:

| YAML                                                                 | YAML Surgeon                                                             | `symfony/yaml`                                                                   |
| -------------------------------------------------------------------- | ------------------------------------------------------------------------ | -------------------------------------------------------------------------------- |
| `date: 2026-03-14`                                                   | the string `'2026-03-14'`                                                | the timestamp `1773446400`                                                       |
| `offset: -0`                                                         | the integer `0`                                                          | the string `'-0'`                                                                |
| `limit: .iNf`                                                        | the string `'.iNf'`, because only `.inf`, `.Inf` and `.INF` are infinite | `INF`                                                                            |
| `id: 100000000000000000000`                                          | the float `1.0E+20`                                                      | the string `'100000000000000000000'`                                             |
| <pre>ids: [1<br>2]</pre>                                             | `['1 2']`                                                                | `[12]`                                                                           |
| <pre>note: first<br><br>  second</pre>                               | `"first\nsecond"`                                                        | an exception                                                                     |
| <pre>name: &name db1<br>hosts: [*name : 5432]</pre>                  | `hosts` is `[['db1' => 5432]]`                                           | an exception                                                                     |
| `ports: {&http 80: web, default: *http}`                             | `default` is the integer `80`                                            | the string `'80'`                                                                |
| <pre>app:<br>  <<: &defaults {debug: false}<br>test: *defaults</pre> | `test` is `['debug' => false]`                                           | an exception, because the anchor is lost                                         |
| <pre>--- &#124;<br>  production</pre>                                | `"production\n"`                                                         | `'production'`                                                                   |
| `emoji: "\ud83d\ude00"`                                              | the emoji 😀                                                             | invalid UTF-8                                                                    |
| `region: !aws eu-west-1`                                             | `'eu-west-1'` tagged `!aws`                                              | an exception, or a `TaggedValue` with `PARSE_CUSTOM_TAGS`                        |
| `port: !env 8080`                                                    | the string `'8080'` tagged `!env`                                        | an exception, or a `TaggedValue` holding the int `8080` with `PARSE_CUSTOM_TAGS` |
| `tags: !!seq`                                                        | an empty sequence                                                        | an exception                                                                     |
| `%TAG !acme! tag:example.com,2026:` above `---`                      | the directive, written back                                              | an exception                                                                     |

YAML Surgeon also reads a file with several documents. `symfony/yaml` refuses it with
`Multiple documents are not supported`.

`symfony/yaml` reads some mistakes without a warning. YAML Surgeon throws a `ParserException` for them instead:

| YAML                                                               | YAML Surgeon                                                     | `symfony/yaml`                                      |
| ------------------------------------------------------------------ | ---------------------------------------------------------------- | --------------------------------------------------- |
| `name: Acme:`                                                      | throws, because a value without quotes must not end with a colon | the string `'Acme:'`                                |
| <pre>name: Acme # note<br>  Shop</pre>                             | throws, because a comment ends the value                         | `'Acme'`, without `Shop`                            |
| `emoji: "\ud83d"`                                                  | throws, because half of a surrogate pair is not a character      | invalid UTF-8                                       |
| <pre>leader: &leader node-1<br>weights: {&main *leader : 10}</pre> | throws, because a key that is an alias can't have an anchor      | `weights` is `['node-1' => 10]`, without the anchor |
| <pre><<: *defaults<br><<: *limits</pre>                            | throws, because the second `<<` is a duplicate key               | merges both                                         |
| <pre><<: *defaults<br>port: 80<br>port: 8080</pre>                 | throws `Duplicate key "port" detected.`                          | the last value                                      |

To merge more than one mapping, list their aliases in a sequence behind one merge key, as in
`<<: [*defaults, *limits]`.

## Learn More

- [Reading YAML](01-reading.md): Get the arrays that `symfony/yaml` returns, and see when a `ParserException` appears.
- [Anchors, Aliases and Tags](05-anchors-and-tags.md): Read a tag such as `!aws` from its node, and edit merge keys.
- [Formatting](06-formatting.md): See which spellings, such as `nUlL` or `0o014`, change when you edit a value.
- [Comparison with Other YAML Libraries](09-comparison.md): Compare what YAML Surgeon and other libraries keep when they
  write a file.

---

<p><a href="07-front-matter.md">← How to Edit the Front Matter of a Markdown File</a></p>
<p align="right"><a href="09-comparison.md">Comparison with Other YAML Libraries →</a></p>
