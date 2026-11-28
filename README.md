[![Minimum PHP version: 8.5](https://img.shields.io/badge/php-8.5%2B-blue.svg)](https://packagist.org/packages/zyberspace/yaml-surgeon)
[![CI Status](https://github.com/zyberspace/yaml-surgeon/workflows/CI/badge.svg)](https://github.com/zyberspace/yaml-surgeon/actions)
[![codecov](https://codecov.io/gh/zyberspace/yaml-surgeon/graph/badge.svg?token=GRQ2RXWM02)](https://codecov.io/gh/zyberspace/yaml-surgeon)
[![Mutation testing badge](https://img.shields.io/endpoint?style=flat&url=https%3A%2F%2Fbadge-api.stryker-mutator.io%2Fgithub.com%2Fzyberspace%2Fyaml-surgeon%2Fmain)](https://dashboard.stryker-mutator.io/reports/github.com/zyberspace/yaml-surgeon/main)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen.svg)](https://phpstan.org/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

YAML Surgeon
============

Update YAML files while preserving comments, references and formatting.

*This project was finished with the help of AI. Read the [AI disclaimer](#ai-disclaimer) if you are uncertain about
using open source projects that contain AI-generated code.*

> [!NOTE]
> YAML Surgeon is feature complete for now and ready for public review. I'm already using it in my own projects. As I
> incorporate learnings from real-world usage, the API might change aggressively from one alpha release to the next
> (`v0.1.0-alpha1`, `v0.1.0-alpha2` and so on). `v0.1.0` will be released once the API is more battle tested. Feedback
> is very much welcome.

1. [Introduction](#introduction)
2. [Installation](#installation)
3. [Why YAML Surgeon](#why-yaml-surgeon)
4. [Usage](#usage)
5. [Documentation](#documentation)
   1. [Reading YAML](docs/01-reading.md)
   2. [Editing YAML](docs/02-editing.md)
   3. [Writing YAML](docs/03-writing.md)
   4. [Comments](docs/04-comments.md)
   5. [Anchors, Aliases and Tags](docs/05-anchors-and-tags.md)
   6. [Formatting](docs/06-formatting.md)
   7. [How to Edit the Front Matter of a Markdown File](docs/07-front-matter.md)
   8. [Supported YAML](docs/08-yaml-support.md)
6. [Test Coverage](#test-coverage)
7. [Related Projects](#related-projects)
8. [Contributing](#contributing)
9. [Security Issues](#security-issues)
10. [License](#license)
11. [AI Disclaimer](#ai-disclaimer)

Introduction
------------

YAML Surgeon edits YAML files via PHP. You change one or two values, and every other byte of the file stays as it
was. That includes comments, anchors and aliases, indentation, quotes and the layout of lists and mappings. Take this
file:

```yaml
# config/shop.yaml
shop:
  name: Acme Shop    # shown in the page title
  locales: [en, de]

database: &database
  host: db.example.com
  port: 5432

replica:
  <<: *database
  host: replica.example.com
```

This script renames the shop and adds the locale `fr`:

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\Parser;

$documents = new Parser()->parseFile('config/shop.yaml');
$config = $documents[0];

$config['shop']['name']->data = 'Acme Store';
$config['shop']['locales'][] = new YamlString('fr');

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

Only the two lines that hold the edited values change. The comment behind `name`, the blank lines and the `&database`
anchor with its alias stay as they were. This is the full diff:

```diff
 # config/shop.yaml
 shop:
-  name: Acme Shop    # shown in the page title
-  locales: [en, de]
+  name: Acme Store    # shown in the page title
+  locales: [en, de, fr]

 database: &database
   host: db.example.com
   port: 5432

 replica:
   <<: *database
   host: replica.example.com
```

Installation
------------

YAML Surgeon requires PHP 8.5 or later and the `mbstring` extension. It has no other dependencies.

```bash
composer require "zyberspace/yaml-surgeon:^0.1@alpha"
```

*The `@alpha` flag lets Composer install an alpha release even when the `minimum-stability` of your project is
`stable`. The constraint `^0.1` also accepts `0.1.0` and every later `0.1.x` release, so you can keep it once `0.1.0`
is out.*

Why YAML Surgeon
----------------

Other PHP YAML libraries turn the YAML file into plain PHP arrays and write only those arrays back. They lose
everything that is not data. This is what `symfony/yaml` writes for the same edit as above when you call `Yaml::dump()`
with an inline level of `3` and an indentation of `2`:

```yaml
shop:
  name: 'Acme Store'
  locales:
    - en
    - de
    - fr
database:
  host: db.example.com
  port: 5432
replica:
  host: replica.example.com
  port: 5432
```

The comments and the blank lines are gone. The anchor `&database` is gone too, and `replica` holds a copy of the
values that `<<: *database` merged. The list `[en, de]` now spans three lines, and `Acme Store` is suddenly wrapped in
quotes. A configuration file filled with important comments loses these comments and its structure every time you save
it this way.

YAML Surgeon reads the file into a tree of nodes. Each node stores its original YAML. When you write the file, `Dumper`
copies every node you didn't change straight from the original file. It writes new YAML only for the nodes you changed,
and those in the same style they had before.

Usage
-----

`Parser` reads YAML into nodes, and `Dumper` writes the nodes back. Between the two, you read and change the nodes:

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Parser;

$documents = new Parser()->parseFile('config/shop.yaml');

// A YAML file can hold several documents, so you always get a list
$config = $documents[0];

// Each value is a node. Its `data` property holds the PHP value.
echo $config['database']['host']->data; // db.example.com

// Use `dataOnly` if you only need the data. This is the closest to what other YAML parsers do.
$shop = $config['shop']->dataOnly; // ['name' => 'Acme Shop', 'locales' => ['en', 'de']]

// Change, add and remove values
$config['database']['port']->data = 5433;
$config['database']['timeout'] = new YamlNumber(30);
unset($config['replica']['host']);

new Dumper()->writeFile($documents, 'config/shop.yaml');
```

`writeFile()` changes the `port` line, adds a `timeout` line and removes the `host` line of `replica`. Every other
line stays as it was. This is the full diff:

```diff
 database: &database
   host: db.example.com
-  port: 5432
+  port: 5433
+  timeout: 30

 replica:
   <<: *database
-  host: replica.example.com
```

Documentation
-------------

New to YAML Surgeon? Start with [Reading YAML](docs/01-reading.md) and browse through the docs by clicking the link to
the next doc page at the end of each page.

Otherwise, jump straight to the pages you need:

- [Reading YAML](docs/01-reading.md): Parse a file or a string and read its values.
- [Editing YAML](docs/02-editing.md): Change, add and remove values, rename keys and create new nodes.
- [Writing YAML](docs/03-writing.md): Save your changes to a file or get them as a string.
- [Comments](docs/04-comments.md): Read, change, add and remove comments.
- [Anchors, Aliases and Tags](docs/05-anchors-and-tags.md): Read and change `&anchors`, `*aliases`, merge keys and
  `!tags`.
- [Formatting](docs/06-formatting.md): Choose how YAML Surgeon writes a new or changed value, such as its quotes or
  its indentation.
- [How to Edit the Front Matter of a Markdown File](docs/07-front-matter.md): Change the YAML at the top of a
  Markdown file, where static site generators read the title and date of a page.
- [Supported YAML](docs/08-yaml-support.md): Check which YAML version YAML Surgeon reads and where it differs from
  `symfony/yaml`.

### Internals

These pages explain how the parser and the dumper work, for anyone who wants to change them. You don't need them to
use the library.

- [How YAML Surgeon Works](docs/internals/01-architecture.md): See how the parser turns a file into nodes that remember
  their source bytes, and how the dumper copies every unchanged node from those bytes.
- [Anchor Discovery](docs/internals/02-anchor-discovery.md): See how an alias finds its anchor without parsing the
  whole document.

Test Coverage
-------------

YAML Surgeon has over 4,000 tests with more than 14,000 assertions to make sure it reads your YAML files correctly and
changes only what you edit. You wouldn't expect a surgeon to cut off your legs while working on your spine, and the
same is true for YAML Surgeon. Every change to the code has to pass these checks:

- **PHPStan at level `max`.** PHPStan checks the library and the tests at its strictest level.
- **100% line coverage.** Every line of the library runs in at least one test. Every `if` statement, every function
  call, every line of code gets tested.
- **Automatic tests against the two standard YAML parsers for PHP.** For over 90 sample YAML files, YAML Surgeon must
  return the same data as `symfony/yaml` and the `yaml` PHP extension, unless [Supported YAML](docs/08-yaml-support.md)
  lists the difference.
- **Stress-tested with full rewrites.** The tests make YAML Surgeon write each of these files again from its nodes
  alone, without copying a single byte from the original. The result must be the original file. This is strictly for
  testing. When you work on your own files, YAML Surgeon still writes only the values you changed.
  [Writing Every Node Again](docs/03-writing.md#writing-every-node-again) describes the option the tests use.
- **100% mutation coverage.** [Infection](https://infection.github.io/) tests the tests. It makes more than 8,000 small
  changes to a copy of the code, such as turning a `<` into a `<=`, and runs the tests against each changed copy. The
  tests catch every one of these changes. A change that no test notices would point to a bug that the tests could miss.
  Infection runs only during the tests, so the code you install never changes.

Related Projects
----------------

Looking for another approach? These PHP libraries work on problems similar to the ones YAML Surgeon solves:

- [purrphp/yaml](https://github.com/PurrPHP/yaml): Reads YAML 1.2 into objects that keep the style, tag and anchor of
  each node, and writes them back in that style. The objects are read-only, and comments are left out when it writes.
- [aeliot/yaml-token](https://github.com/Aeliot-Tm/yaml-token): Comes closest to YAML Surgeon. A real lexer and a
  concrete syntax tree write YAML back byte for byte, with visitors in the style of `nikic/php-parser`. Sadly, it has
  no usable documentation yet.

Outside PHP, these tools keep comments and anchors when they edit a file:

- *JavaScript*: [yaml](https://github.com/eemeli/yaml) writes back comments, blank lines, anchors and quotes, but
  redoes the indentation, the spacing and the line breaks of folded text.
- *Python*: [ruamel.yaml](https://pypi.org/project/ruamel.yaml/) writes back comments, blank lines, anchors and flow
  style, but redoes the indentation and drops quotes unless you turn on `preserve_quotes`.
- *Command line*: [yq](https://github.com/mikefarah/yq) writes back comments, anchors and quotes, but drops blank lines
  and redoes the indentation and the line breaks of folded text.

The [comparison with other YAML libraries](docs/09-comparison.md) tests each of them against YAML Surgeon.

Contributing
------------

Report bugs, share ideas and send pull requests on [GitHub](https://github.com/zyberspace/yaml-surgeon). Every
contribution is welcome, even a small or incomplete one. A pull request can fail the tests or have none. I pick it up
from there, and your commits stay in the history under your name.

The [contributing guide](CONTRIBUTING.md) explains how to report a bug, where to ask a question and what happens to
your pull request.

Security Issues
---------------

If you discover a security vulnerability in YAML Surgeon, please follow the [security policy](SECURITY.md).

License
-------

YAML Surgeon is released under the [MIT license](LICENSE). You can use, change and share it in any project, open
source or commercial, as long as you keep the copyright notice and the license text.

AI Disclaimer
-------------

YAML Surgeon was initially built without AI, and that for a long time in fact. The commit
[`9de48ed`](https://github.com/zyberspace/yaml-surgeon/commit/9de48ed37796d80fbcf1c8349e2f49c729a73deb) on August 9,
2026, was the first one made with AI. That's almost 1.5 years of development without AI.

The need to edit YAML files, while keeping their exact formatting and especially their comments, comes from another
project, a CMS-like editor for YAML files, meaning config, game settings, movie data, etc. But every PHP YAML parser at
that time deleted the comments and reset the formatting when it dumped the YAML data back into the file. So I started
writing my own YAML library, with YAML Surgeon actually being my third attempt over the last few years.

However, progress was slow. If you look at the commit history, you'll see the project stalling again and again, often
for months at a time. Between October 2025 and February 2026, the only commit is a one-line grammar fix. Between April
and August 2026, there is only a single commit, and that only added a test.

I did try AI multiple times for this project, but the models were not good enough yet. They were not able to fully
understand the rather unique parser architecture I chose, and always fell back to the way existing projects like the
Symfony YAML parser parse their files. They butchered the `supports()` regexes needed for selecting the correct parser,
made them much longer and more complex than needed, added edge cases not relevant to that specific parser, and so on,
even after I gave them really detailed instructions. At this time I knew the basics, such as `CLAUDE.md` / `AGENTS.md`
and skills, but not the many tricks that make Claude work well on a project like this one. Together, those two problems
made AI useless for this project. And even once I knew more, the models were still not good enough.

That changed with the release of Claude Opus 5. After realizing the capabilities of this new model at my day-to-day
work, I spent a long weekend writing instructions and skills together with Claude to explain the project to it. Then,
for the first time, Claude could actually work on the project without producing completely useless garbage code. It
still had its problems. Often only reaching working code through sheer brute force. Meaning it built code, the tests
failed, and it simply altered the code (not the tests) until they passed. Without the strict tests, that would never
have worked in the first place. From that moment project progress finally picked up. Opus 5.5 made
it even better. It does a very good job now, still thanks to the detailed instructions, and only sometimes needs more
than one attempt.

About three months after that first commit with AI, YAML Surgeon is now feature complete. The architecture is still
mine, and it was already written before any AI ever saw the code. Most of my time now goes into planning the
architecture for new features and reviewing every change in detail before it's committed.

**TL;DR:** AI didn't write this library for me. It finally let me finish it. The architecture is mine, and I review
every change before it gets committed. Every change is backed by tests. Old tests are hardly touched to enforce
consistency.
