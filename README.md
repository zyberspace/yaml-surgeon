[![Minimum PHP version: 8.5](https://img.shields.io/badge/php-8.5%2B-blue.svg)](https://packagist.org/packages/zyberspace/yaml-surgeon)
[![CI Status](https://github.com/zyberspace/yaml-surgeon/workflows/CI/badge.svg)](https://github.com/zyberspace/yaml-surgeon/actions)
[![codecov](https://codecov.io/gh/zyberspace/yaml-surgeon/graph/badge.svg?token=GRQ2RXWM02)](https://codecov.io/gh/zyberspace/yaml-surgeon)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen.svg)](https://phpstan.org/)

YAML Surgeon
============

Update YAML files while preserving comments, references and formatting.

> [!NOTE]
> YAML Surgeon is feature complete for now and ready for public review. I'm using it in my own projects right now. As I
> incorporate learnings from real-world usage, the API might change from one alpha release to the next
> (`v0.1.0-alpha1`, `v0.1.0-alpha2` and so on). `v0.1.0` will be released once the API is more battle tested. Feedback
> is very much welcome.

1. [Introduction](#introduction)
2. [Installation](#installation)
3. [Why YAML Surgeon](#why-yaml-surgeon)
4. [Usage](#usage)
5. [Documentation](#documentation)
6. [Test Coverage](#test-coverage)
7. [Contributing](#contributing)

Introduction
------------

YAML Surgeon edits YAML files via PHP. You change one or two values, and every other byte of the file stays as it
was. That includes comments, anchors and aliases, indentation, quotes and the layout of lists and mappings.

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

The `@alpha` flag lets Composer install an alpha release even when the `minimum-stability` of your project is
`stable`. The constraint `^0.1` also accepts `0.1.0` and every later `0.1.x` release, so you can keep it once `0.1.0`
is out.

Why YAML Surgeon
----------------

Other PHP YAML libraries turn a file into plain PHP arrays and write the arrays back. They lose everything that is not
data. This is what `symfony/yaml` writes for the same edit when you call `Yaml::dump()` with an inline level of `3` and
an indentation of `2`:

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
values that `<<: *database` merged. The list `[en, de]` now spans three lines. A configuration file that people edit
by hand loses its comments and its structure every time you save it this way.

YAML Surgeon reads the file into a tree of nodes. Each node stores where its bytes start in the file and how many there
are. When you write the file, `Dumper` copies every node you didn't change from those bytes. It creates new YAML only
for the nodes you changed, in the style they had before.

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

// `dataOnly` returns plain PHP arrays, as other YAML parsers do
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

Without its own `host`, `replica` now takes `db.example.com` from the merge key.

Documentation
-------------

- [Reading YAML](docs/01-reading.md): Parse files and strings and find your way through the nodes.
- [Editing YAML](docs/02-editing.md): Change, add, remove and rename values, and create new nodes.
- [Writing YAML](docs/03-writing.md): Save your changes to a file or get them as a string.
- [Comments](docs/04-comments.md): Read, change, add and remove comments.
- [Anchors, Aliases and Tags](docs/05-anchors-and-tags.md): Work with `&anchors`, `*aliases`, merge keys and `!tags`.
- [Formatting](docs/06-formatting.md): Choose how new and changed values are written.
- [How to Edit the Front Matter of a Markdown File](docs/07-front-matter.md): Change the YAML at the top of a Markdown
  file and leave the Markdown alone.
- [Supported YAML](docs/08-yaml-support.md): The YAML version YAML Surgeon reads, and where it differs from
  `symfony/yaml`.

### Internals

If you are interested in the internals, these pages explain how the parser and the dumper work.

- [How YAML Surgeon Works](docs/internals/01-architecture.md): How the parser turns a file into nodes that remember
  their source bytes, and how the dumper copies every unchanged node from those bytes.
- [Anchor Discovery](docs/internals/02-anchor-discovery.md): How an alias finds its anchor without parsing the whole
  document.

Test Coverage
-------------

YAML Surgeon uses over 3,700 tests with more than 13,000 assertions to make sure it reads your YAML files correctly
and changes nothing it wasn't supposed to. Only the best work is expected from a surgeon, and the same is true for
YAML Surgeon. Every change to the code has to pass these checks:

- **Three times more test code than library code.** The tests are more than three times as long as the library.
- **100% line coverage.** Every line of the library runs in a test. Every `if` statement, every function call, every
  line of code gets tested.
- **100% mutation coverage.** [Infection](https://infection.github.io/) tests the tests. It makes more than 7,000
  small changes to a copy of the code, such as turning a `<` into a `<=`, and runs the tests against each changed
  copy. Every one of these changes makes a test fail. A change that no test notices would show a bug the tests can
  miss. Infection only runs during test runs, so the code you install never changes.
- **Automatic tests against the two existing benchmarks in the PHP world.** For 71 fixed YAML files, YAML Surgeon must
  return the same data as `symfony/yaml` and the `yaml` PHP extension, unless [Supported YAML](docs/08-yaml-support.md)
  lists the difference.
- **Stress-tested with full rewrites.** The tests make YAML Surgeon write each of these files again from its nodes
  alone, without copying a single byte from the original. The result must be the original file. When you save your
  own files, YAML Surgeon still writes only the values you changed.
  [Writing Every Node Again](docs/03-writing.md#writing-every-node-again) describes the option the tests use.
- **PHPStan at level `max`.** PHPStan checks the library and the tests at its strictest level.

Contributing
------------

Report bugs and send pull requests on [GitHub](https://github.com/zyberspace/yaml-surgeon). The tests run in a Docker
container, which has every PHP extension they need:

```bash
docker compose run --rm app composer install
docker compose run --rm app composer testall
```

A pull request needs a green `composer testall`, which includes 100% mutation coverage. Read the
[contributing guide](docs/09-contributing.md) before you start.
