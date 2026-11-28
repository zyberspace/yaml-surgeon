# Developing YAML Surgeon

1. [Setting Up](#setting-up)
2. [Running the Tests](#running-the-tests)
3. [What the Checks Test](#what-the-checks-test)
4. [Writing a Unit Test](#writing-a-unit-test)
5. [Adding a Test Fixture](#adding-a-test-fixture)
6. [Changing a Base Class](#changing-a-base-class)
7. [Writing Documentation](#writing-documentation)
8. [Learn More](#learn-more)

This page shows how to set up the project and run the tests and the other checks yourself. It also shows how to
write tests, change a base class and write documentation. A pull request doesn't have to pass the checks, because the
maintainer finishes incomplete pull requests. The [contributing guide](../CONTRIBUTING.md) explains how to report a
bug and send a pull request.

## Setting Up

The functional tests compare YAML Surgeon with the `yaml` PHP extension, and the coverage report and the mutation tests
need Xdebug. The `Dockerfile` builds an image with PHP 8.5 and both extensions. Fork the repository on
[GitHub](https://github.com/zyberspace/yaml-surgeon), clone your fork and install the dependencies in that image:

```bash
git clone https://github.com/<your-username>/yaml-surgeon.git
cd yaml-surgeon
docker compose run --rm app composer install
```

`compose.yaml` mounts your copy of the project into the container, so the install writes the `vendor/` directory into
your copy as well.

The library itself needs only PHP 8.5 and the `mbstring` extension. You can try a change with your own PHP outside
Docker:

```bash
php -r 'require "vendor/autoload.php"; var_dump(new YamlSurgeon\Parser()->parseString("a: 1\n")->dataOnly);'
```

The command loads the `vendor/autoload.php` file that the install created, parses the YAML and prints the data of each
document as plain PHP arrays.

## Running the Tests

Every test command runs in the Docker container:

```bash
# Run the tests
docker compose run --rm app vendor/bin/phpunit

# Run one test
docker compose run --rm app vendor/bin/phpunit \
    --filter testParseFileCreatesYamlDocumentCollection tests/Unit/ParserTest.php

# Run everything the CI runs: coding style, PHPStan, PHPUnit with coverage and Infection
docker compose run --rm app composer testall

# Fix the coding style
docker compose run --rm app composer fixcs
```

`vendor/bin/phpunit` runs the unit and the functional tests without coverage, because the image turns Xdebug off by
default. `composer testall` turns Xdebug on for its PHPUnit run, and Infection turns it on for its own. The coverage
report goes to `quality/coverage/` and the Infection report to `quality/infection/`. `composer fixcs` runs
PHP-CS-Fixer and normalizes `composer.json`.

## What the Checks Test

`composer testall` checks five things:

- PHP-CS-Fixer finds no coding style issue, and `composer.json` is normalized and valid;
- PHPStan passes at level `max`, for `src/` and `tests/`;
- All tests pass;
- The line coverage of `src/` is 100%;
- Infection finds no change to the tested code that the tests miss.

GitHub Actions runs the same checks on every push and pull request, except the check for 100% line coverage.

**Line coverage** is the share of the lines in `src/` that at least one test executes. The tests must cover every
line and every branch, including guard clauses and exceptions. `composer testall` fails when the line coverage is
below 100%, and the coverage report in `quality/coverage/` marks the lines that no test executes. GitHub Actions
sends the line coverage to [Codecov](https://codecov.io/gh/zyberspace/yaml-surgeon) instead, which fails its check
when the line coverage goes down.

[Infection](https://infection.github.io/) makes small changes to a copy of the code, such as turning a `<` into a
`<=`, and runs the tests against each changed copy. `infection.json5` sets `minCoveredMsi` to `100`, so one change in
a tested line that no test notices fails the run. Infection lists such a change as an escaped mutant in
`quality/infection/infection.log`. Fix it with an assertion that notices the change. `infection.json5` ignores only
changes that no test can ever notice, and each ignore has a comment that says why.

A parser decides how to read each byte of a file. A small change to the parser can make it read valid YAML in another
way, and only the tests notice this. That is why the checks above are this strict.

YAML Surgeon reads YAML 1.2 and uses `symfony/yaml` as its benchmark. A file that `symfony/yaml` reads differently is
a bug, unless [Supported YAML](08-yaml-support.md) lists the difference.

## Writing a Unit Test

PHPUnit checks which classes each test runs. Give each test class a `#[CoversClass]` attribute for the class it tests
and a `#[UsesClass]` attribute for every other class whose code the test runs:

```php
#[CoversClass(YamlString::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlDocument::class)]
final class AcmeStringTest extends TestCase
{
    public function testAnEditedStringIsChanged(): void
    {
        $document = $this->createStub(YamlDocument::class);
        new \ReflectionProperty(YamlNode::class, 'parent')->setValue($document, null);

        $string = new YamlString('Acme', parent: $document);
        $string->data = 'Acme Shop';

        $this->assertTrue($string->wasChanged, 'An edited string is changed.');
    }
}
```

A test double from `createStub()` or `createMock()` replaces the public methods of its class, so it needs no
`#[UsesClass]`. Its protected methods keep their real code. The edit of the string calls the protected
`onChildNodeChanged()` method on its parent, and that method runs the code of `YamlDocument`, so the test needs
`#[UsesClass(YamlDocument::class)]` although the document is a stub. An attribute for a class also covers the code of
its parent classes, so `YamlNode` needs no attribute of its own. A stub is created without its constructor, so its
`parent` property is not set, and the test sets it to `null` before the edit reads it.

`vendor/bin/phpunit` runs without coverage and doesn't notice a missing attribute. `composer testall` collects the
coverage, marks the test as risky with `This test executed code that is not listed as code to be covered or used` and
fails.

## Adding a Test Fixture

`tests/Functional/ParserTest.php` parses each file in `tests/Functional/fixtures/parser/` with YAML Surgeon,
`symfony/yaml` and the `yaml` extension, and expects the same data from all three. `symfony/yaml` can't read a file
with more than one document, so the test compares its result with the first document only.

`tests/Functional/DumperTest.php` dumps each fixture twice. The first dump changes nothing and expects the file back
byte for byte. This dump also covers the Markdown files in `tests/Functional/fixtures/frontmatter/`. The second dump
uses the `forceRecreate` option from [Writing Every Node Again](03-writing.md#writing-every-node-again), so every
node is written from its value and its format instead of being copied from the file. It expects the file itself
back as well, unless a `.recreated.yaml` file holds a different result, such as `0003_numbers.recreated.yaml` next to
`0003_numbers.yaml`. Such a file is allowed only where a documented decision demands it, such as a spelling that
YAML Surgeon doesn't keep. Document each new decision of that
kind in [Spellings YAML Surgeon Does Not Keep](06-formatting.md#spellings-yaml-surgeon-does-not-keep). When a fixture
comes back wrong because of a bug in a dumper, fix the dumper instead of adding a `.recreated.yaml` file.

Add a fixture for each new kind of YAML that YAML Surgeon supports, once the parser reads it. Name it with the next
free number and a short description, such as `0075_tags_on_flow_collections.yaml`. A fixture that holds JSON gets the
`.json` extension. When a benchmark can't parse a fixture, or reads it differently for a documented reason, add the
file name to `SKIP_SYMFONY` or `SKIP_YAML_EXTENSION` in `tests/Functional/ParserTest.php`, with a comment that says
why.

## Changing a Base Class

Projects that use YAML Surgeon can extend it with their own node types, parsers and dumpers. A base class such as
`YamlNode` enforces what every subclass has to do and offers protected hooks for the rest:

```php
// src/Node/YamlDocument.php
protected function onChildNodeChanged(): void
{
    $this->revision++;
    $this->anchors = [];
}
```

`YamlNode::markAsChanged()` is `final`, so no node can stop the change flag on its way up. It calls
`onChildNodeChanged()` on each parent, and `YamlDocument` overrides that hook to count its `$revision` up and to empty
its anchor index. [Tracking Changes](internals/01-architecture.md#tracking-changes) lists the hooks of `YamlNode`
that let a node react to an edit.

When your change needs a subclass to act at a point that has no hook yet, add a hook to the base class. Don't remove a
`final` to change behavior, because the base class can then no longer enforce what every subclass has to do.

## Writing Documentation

The pages in `docs/` explain how to use the library, for readers who know PHP but not YAML Surgeon. The pages in
`docs/internals/` explain the architecture to readers who want to change the parser or the dumper, or who want to
know how YAML Surgeon works inside. When your change alters public behavior, an API or a message, update every page
in `docs/` and `README.md` that shows it.

The pages follow the style of the [Symfony documentation][symfony-docs-standards]: second person, present tense and
an example before each explanation. Use simple English, because many readers don't speak English as their first
language, and explain each term where it first appears. Run every example before you add it to a page.

Each page starts with a numbered table of contents and ends with a `## Learn More` section, followed by links to the
previous and the next page. Each link in `## Learn More` carries one short sentence that says why a reader of this
page would follow it.

## Learn More

- [Contributing to YAML Surgeon](../CONTRIBUTING.md): Send a pull request, even one that fails these checks.
- [How YAML Surgeon Works](internals/01-architecture.md): See how the parser and the dumper work before you change them.
- [Supported YAML](08-yaml-support.md): Check the listed differences from `symfony/yaml` before you skip a fixture.

---

<p><a href="internals/02-anchor-discovery.md">← Anchor Discovery</a></p>

[symfony-docs-standards]: https://symfony.com/doc/current/contributing/documentation/standards.html
