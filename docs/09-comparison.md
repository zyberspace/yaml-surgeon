# Comparison with Other YAML Libraries

1. [How the Libraries Were Tested](#how-the-libraries-were-tested)
2. [PHP Libraries](#php-libraries)
3. [Libraries in Other Languages](#libraries-in-other-languages)
4. [Learn More](#learn-more)

This page compares YAML Surgeon with other libraries that read and write YAML. The tables show what each library keeps
when it changes one value in a configuration file, so you can pick the library that fits your project.

## How the Libraries Were Tested

Each library reads this file, changes `version` from `1` to `2` and writes the file back:

```yaml
# config/app.yaml
database: &database
  host: db.example.com    # internal network only
  ports: [5432, 5433]

# Production overrides


production:
    <<: *database
    version: 1
    name: 'Acme Shop'
    title: "Acme"
    retries: 0x1F
    debug: True
    password: !vault c2VjcmV0
    motd: >-
      Welcome to
      Acme Shop
    locales:
    - en
    - de
```

Like many configuration files that people edit by hand, the file holds comments, blank lines, an anchor with a merge
key, a list in brackets, quotes, a hexadecimal number, a custom tag, a folded block scalar and an indentation of two
spaces under `database` and four under `production`. Each row of the tables says whether a library writes that part
back as it was. The edit touches only `version`, so a "No" means that the library changed a part of the file that
nobody edited.

Two smaller files test two more rows. The first one holds two documents separated by `---`. The second one holds
`answer: yes`, which YAML 1.1 reads as the boolean `true` and YAML 1.2 as the string `'yes'`.

The tests used these versions:

- `aeliot/yaml-token` 0.1.0;
- `purrphp/yaml` 1.0.0;
- `symfony/yaml` 8.1.9;
- `ext-yaml` 2.3.0;
- `yaml` 2.9.1;
- `ruamel.yaml` 0.19.1;
- `yq` 4.54.1.

## PHP Libraries

|                                        | YAML Surgeon                                                   | `aeliot/yaml-token`                   | `purrphp/yaml`                               | `symfony/yaml`                                            | `ext-yaml`                                      |
| -------------------------------------- | -------------------------------------------------------------- | ------------------------------------- | -------------------------------------------- | --------------------------------------------------------- | ----------------------------------------------- |
| Changes a value                        | Yes                                                            | Yes, when you set the text of a token | No, the nodes are read-only                  | Yes, in a PHP array                                       | Yes, in a PHP array                             |
| Writes an unchanged file byte for byte | Yes                                                            | Yes                                   | No                                           | No                                                        | No                                              |
| Keeps the lines you didn't edit        | Yes                                                            | Yes                                   | No                                           | No                                                        | No                                              |
| Comment lines                          | Yes                                                            | Yes                                   | No                                           | No                                                        | No                                              |
| Comments behind a value                | Yes                                                            | Yes                                   | No                                           | No                                                        | No                                              |
| Blank lines                            | Yes                                                            | Yes                                   | No                                           | No                                                        | No                                              |
| Anchors and aliases                    | Yes                                                            | Yes                                   | Yes                                          | No, an alias becomes a copy                               | No, an alias becomes a copy                     |
| Merge key `<<`                         | Yes                                                            | Yes                                   | Yes                                          | No, the merged values are copied                          | No, the merged values are copied                |
| List in brackets `[5432, 5433]`        | Yes                                                            | Yes                                   | Yes                                          | Yes, but `locales` gets brackets too                      | No, one item per line                           |
| Quotes                                 | Yes                                                            | Yes                                   | Yes                                          | No                                                        | No                                              |
| Indentation of four spaces             | Yes                                                            | Yes                                   | No, one space                                | Yes, but `database` gets four spaces too                  | No, two spaces                                  |
| Line breaks of the folded `motd`       | Yes                                                            | Yes                                   | No, one line                                 | No, a quoted string on one line                           | No, a plain string on one line                  |
| Spelling of `0x1F` and `True`          | Yes                                                            | Yes                                   | Yes                                          | No, `31` and `true`                                       | No, `31` and `true`                             |
| Custom tag `!vault`                    | Yes                                                            | Yes                                   | No, it writes `!vaultc2VjcmV0`               | Yes, with `Yaml::PARSE_CUSTOM_TAGS`                       | No, the tag is gone                             |
| Several documents in one file          | Yes                                                            | Yes                                   | Yes                                          | No, it throws an exception                                | Reads them, writes them as one list             |
| Reads `answer: yes` as                 | The string `'yes'`                                             | Nodes only, no PHP values             | The string `'yes'`                           | The string `'yes'`                                        | `true`, as in YAML 1.1                          |
| Reads and changes comments             | Yes                                                            | Yes, when you set the text of a token | No                                           | No                                                        | No                                              |
| Requires                               | PHP 8.5, `mbstring`                                            | PHP 8.2, `ctype`                      | PHP 8.3, `purrphp/pure-collection`           | PHP 8.4.1, `symfony/polyfill-ctype`                       | The PECL extension and LibYAML                  |
| License                                | MIT                                                            | MIT                                   | MIT                                          | MIT                                                       | MIT                                             |
| Documentation                          | [Full documentation][yaml-surgeon-docs] with a guide per task. | None as of October 2026.              | A [README][purrphp-yaml-docs] with examples. | A [page in the Symfony documentation][symfony-yaml-docs]. | A [reference in the PHP manual][ext-yaml-docs]. |

`aeliot/yaml-token` turns the file into **tokens**, the smallest parts of YAML such as a key, a colon or a space. To
change `version`, you find its token and set the token's text to `2`. Every other byte stays as it was. The library
gives you no PHP values, so a token `1` doesn't tell you whether it is an integer or a string.

`purrphp/yaml` offers no way to change a node it has read, so its column shows what it writes for the unchanged file.

`symfony/yaml` and `ext-yaml` read the file into a PHP array. `symfony/yaml` writes the array back with
`Yaml::dump()` and its default arguments, `ext-yaml` with `yaml_emit()`. Both lose the comments, the blank lines and
the anchors, and `production` ends up with its own copy of `host` and `ports`. `ext-yaml` also adds the document
markers `---` and `...` around the file.

`Yaml::dump()` indents every level by four spaces and writes every list below the second level in brackets. So
`ports` keeps its brackets and `production` keeps its indentation, but `locales` gets brackets as well and `database`
gets four spaces instead of two.

## Libraries in Other Languages

|                                        | YAML Surgeon (PHP)                                             | `yaml` (JavaScript)                           | `ruamel.yaml` (Python)                                             | `yq` (command line)                            |
| -------------------------------------- | -------------------------------------------------------------- | --------------------------------------------- | ------------------------------------------------------------------ | ---------------------------------------------- |
| Changes a value                        | Yes                                                            | Yes                                           | Yes                                                                | Yes, with an expression                        |
| Writes an unchanged file byte for byte | Yes                                                            | No                                            | No                                                                 | No                                             |
| Keeps the lines you didn't edit        | Yes                                                            | No                                            | No                                                                 | No                                             |
| Comment lines                          | Yes                                                            | Yes                                           | Yes                                                                | Yes                                            |
| Comments behind a value                | Yes                                                            | Yes, with one space in front                  | Yes                                                                | Yes, with one space in front                   |
| Blank lines                            | Yes                                                            | Yes                                           | Yes                                                                | No                                             |
| Anchors and aliases                    | Yes                                                            | Yes                                           | Yes                                                                | Yes                                            |
| Merge key `<<`                         | Yes                                                            | Yes                                           | Yes                                                                | Yes                                            |
| List in brackets `[5432, 5433]`        | Yes                                                            | Yes, as `[ 5432, 5433 ]`                      | Yes                                                                | Yes                                            |
| Quotes                                 | Yes                                                            | Yes                                           | Only with `preserve_quotes`                                        | Yes                                            |
| Indentation of four spaces             | Yes                                                            | No, two spaces                                | No, two spaces                                                     | No, two spaces                                 |
| Line breaks of the folded `motd`       | Yes                                                            | No, one line                                  | Yes                                                                | No, one line                                   |
| Spelling of `0x1F` and `True`          | Yes                                                            | No, `0x1f`                                    | No, `true`                                                         | Yes                                            |
| Custom tag `!vault`                    | Yes                                                            | Yes                                           | Yes                                                                | Yes                                            |
| Several documents in one file          | Yes                                                            | Yes                                           | Yes                                                                | Yes                                            |
| Reads `answer: yes` as                 | The string `'yes'`                                             | The string `'yes'`                            | The string `'yes'`                                                 | The string `'yes'`                             |
| Reads and changes comments             | Yes                                                            | Yes, `comment` and `commentBefore`            | Yes, `yaml_add_eol_comment()`                                      | Yes, `line_comment` and `head_comment`         |
| Requires                               | PHP 8.5, `mbstring`                                            | Node.js 14.6                                  | Python 3.9                                                         | One binary                                     |
| License                                | MIT                                                            | ISC                                           | MIT                                                                | MIT                                            |
| Documentation                          | [Full documentation][yaml-surgeon-docs] with a guide per task. | A [website][yaml-docs] with an API reference. | A [website][ruamel-yaml-docs] that covers round trips on one page. | A [website][yq-docs] with a page per operator. |

`yaml`, `ruamel.yaml` and `yq` keep comments and anchors. But they write every line of the file again in their own
layout, so a file that you save with one of them also changes in lines that you didn't edit. `ruamel.yaml` keeps the
quotes when you set `preserve_quotes = True` on its `YAML` object, but the round-trip page of its documentation
doesn't mention the option.

## Learn More

- [Editing YAML](02-editing.md): See the diff that YAML Surgeon writes when you change a value.
- [Formatting](06-formatting.md): Check which spellings change in a value that you edit.
- [Supported YAML](08-yaml-support.md): Find out where YAML Surgeon reads a file differently from `symfony/yaml`.

---

<p><a href="08-yaml-support.md">← Supported YAML</a></p>
<p align="right"><a href="internals/01-architecture.md">How YAML Surgeon Works →</a></p>

[yaml-surgeon-docs]: 01-reading.md
[purrphp-yaml-docs]: https://github.com/PurrPHP/yaml#readme
[symfony-yaml-docs]: https://symfony.com/doc/current/components/yaml.html
[ext-yaml-docs]: https://www.php.net/manual/en/book.yaml.php
[yaml-docs]: https://eemeli.org/yaml/
[ruamel-yaml-docs]: https://yaml.dev/doc/ruamel.yaml/
[yq-docs]: https://mikefarah.gitbook.io/yq
