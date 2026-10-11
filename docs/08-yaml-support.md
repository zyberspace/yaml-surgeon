# Supported YAML

1. [YAML 1.2](#yaml-12)
2. [Keys](#keys)
3. [Differences from `symfony/yaml`](#differences-from-symfonyyaml)
4. [Further Links](#further-links)

YAML Surgeon reads [YAML 1.2](https://yaml.org/spec/1.2.2/), the current version of the YAML specification. It reads
the same values as `symfony/yaml` for almost every file, so you can switch from `symfony/yaml` without changes to your
YAML. This page lists the cases where the two libraries read a file differently.

## YAML 1.2

YAML Surgeon reads every part of YAML that a configuration file uses:

- Mappings and sequences, both on lines of their own and in brackets (`{a: 1}`, `[1, 2]`);
- Strings without quotes, in single quotes and in double quotes, and block scalars (`|`, `>`);
- Integers, floats, hexadecimal (`0x1A`) and octal (`0o14`) numbers, `.inf` and `.nan`;
- Booleans and nulls;
- Several documents in one file, separated by `---`;
- Anchors, aliases and merge keys (`<<`);
- Tags such as `!!str` and custom tags such as `!vault`;
- Comments on any line.

The values that only YAML 1.1 knows are strings. `yes`, `no`, `on` and `off` are not booleans, and `0755` is not an
octal number. Write `true`, `false` and `0o755` instead. A date such as `2026-03-14` is a string as well, because
YAML 1.2 has no date type.

YAML Surgeon matches the words `null`, `true` and `false` in any letter case, as `symfony/yaml` does. So `NULL` and
`nUlL` are both `null`.

## Keys

A key is a PHP `string` or `int`, the same as the key of a PHP array. YAML Surgeon throws a `ParserException` for a
key that YAML reads as another type, such as `true: 1`, `null: 1` or `1.5: 1`. Quote the key to make it a string, as
in `'true': 1`.

When a mapping holds the key `host` twice, YAML Surgeon throws `Duplicate key "host" detected.`

## Differences from `symfony/yaml`

YAML Surgeon follows the YAML 1.2 specification in places where `symfony/yaml` doesn't. When you move a file from
`symfony/yaml` to YAML Surgeon, these values change:

| YAML | YAML Surgeon | `symfony/yaml` |
| --- | --- | --- |
| `date: 2026-03-14` | the string `'2026-03-14'` | the timestamp `1773446400` |
| `offset: -0` | the integer `0` | the string `'-0'` |
| `limit: .iNf` | the string `'.iNf'`, because only `.inf`, `.Inf` and `.INF` are infinite | `INF` |
| `id: 100000000000000000000` | the float `1.0E+20` | the string `'100000000000000000000'` |
| <pre>ids: [1<br>2]</pre> | `['1 2']` | `[12]` |
| `'<<': {x: 1}` | the key `'<<'`, because only `<<` without quotes is a merge key | the merged key `x` |
| `--- production` | the string `'production'` | `null` |
| `emoji: "\ud83d\ude00"` | the emoji 😀 | invalid UTF-8 |
| `region: !aws eu-west-1` | `'eu-west-1'` tagged `!aws` | an exception, or a `TaggedValue` with `PARSE_CUSTOM_TAGS` |
| `tags: !!seq` | an empty sequence | an exception |

`symfony/yaml` reads some mistakes without a warning and returns a changed value. YAML Surgeon throws a
`ParserException` for them instead:

| YAML | YAML Surgeon | `symfony/yaml` |
| --- | --- | --- |
| `name: Acme:` | throws, because a value must not end with a colon | the string `'Acme:'` |
| <pre>name: Acme # note<br>  Shop</pre> | throws, because a comment ends the value | `'Acme'`, without `Shop` |
| <pre><<: *defaults<br><<: *limits</pre> | throws, because it is a duplicate key | merges both |
| <pre><<: *defaults<br>port: 80<br>port: 8080</pre> | throws `Duplicate key "port" detected.` | the last value |

YAML Surgeon also reads files with several documents. `symfony/yaml` refuses them with
`Multiple documents are not supported.`

## Further Links

- [Reading YAML](01-reading.md)
- [Anchors, Aliases and Tags](05-anchors-and-tags.md)
- [The YAML 1.2.2 specification](https://yaml.org/spec/1.2.2/)

---

<p><a href="07-front-matter.md">← How to Edit the Front Matter of a Markdown File</a></p>
<p align="right"><a href="internals/01-architecture.md">How YAML Surgeon Works →</a></p>
