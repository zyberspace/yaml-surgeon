# Contributing

1. [Setting Up](#setting-up)
2. [Running the Tests](#running-the-tests)
3. [What a Pull Request Needs](#what-a-pull-request-needs)
4. [Adding a Test Fixture](#adding-a-test-fixture)
5. [Writing Documentation](#writing-documentation)
6. [Further Links](#further-links)

Thank you for helping with YAML Surgeon. This page explains how to run the tests and what a pull request needs. Report
bugs and send pull requests on [GitHub](https://github.com/zyberspace/yaml-surgeon).

## Setting Up

The tests compare the results of YAML Surgeon with those of the `yaml` PHP extension. The coverage report and Infection
need Xdebug. The `Dockerfile` builds an image with PHP 8.5 and both extensions, so run everything in it:

```bash
git clone https://github.com/zyberspace/yaml-surgeon.git
cd yaml-surgeon
docker compose run --rm app composer install
```

The library itself needs neither extension, so you can try a change with your own PHP 8.5 outside Docker. The command
below loads the `vendor/autoload.php` file that the install created:

```bash
php -r 'require "vendor/autoload.php"; var_dump(new YamlSurgeon\Parser()->parseString("a: 1\n")->dataOnly);'
```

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
default. `composer testall` turns it on for PHPUnit and Infection. It writes the coverage report to `quality/coverage/`
and the Infection report to `quality/infection/`. `composer fixcs` runs PHP-CS-Fixer and normalizes `composer.json`.

## What a Pull Request Needs

A pull request needs a green `composer testall`. This command checks four things:

- PHP-CS-Fixer finds no coding style issue, and `composer.json` is normalized and valid;
- PHPStan passes at level `max`, for `src/` and `tests/`;
- All tests pass;
- Infection kills every mutant in the code that the tests run, so each small change to that code makes a test fail.

The tests must also cover every line and every branch of `src/`. `composer testall` doesn't check this, so read the
coverage report in `quality/coverage/`.

A parser decides how to read each byte of a file. A small change to the parser can make it read valid YAML in another
way, and only the tests notice this. That is why the checks above are this strict.

YAML Surgeon reads YAML 1.2 and uses `symfony/yaml` as its benchmark. A file that `symfony/yaml` reads differently is
a bug, unless [Supported YAML](08-yaml-support.md) lists the difference.

## Adding a Test Fixture

`tests/Functional/ParserTest.php` parses each file in `tests/Functional/fixtures/parser/` with YAML Surgeon,
`symfony/yaml` and the `yaml` extension, and expects the same data from all three. `tests/Functional/DumperTest.php`
then generates each fixture again from its nodes and expects the file itself back. A `.recreated.yaml` file next to a
fixture holds a different result only where a documented decision demands it, such as a spelling that YAML Surgeon
doesn't keep.

Add a fixture for each new kind of YAML that YAML Surgeon supports. Name it with the next free number and a short
description, such as `0072_tags_on_flow_collections.yaml`. A fixture that holds JSON gets the `.json` extension. When a
benchmark can't parse a fixture, or reads it differently for a documented reason, add the file name to `SKIP_SYMFONY`
or `SKIP_YAML_EXTENSION` in `tests/Functional/ParserTest.php`, with a comment that says why.

## Writing Documentation

The pages in `docs/` follow the style of the [Symfony documentation][symfony-docs-standards]: second person, present
tense and an example before each explanation. Use simple English, because many readers don't speak English as their
first language. Each page starts with a numbered table of contents and ends with a `## Further Links` section, followed
by links to the previous and the next page. Run every example before you add it to a page.

## Further Links

- [How YAML Surgeon Works](internals/01-architecture.md)
- [Anchor Discovery](internals/02-anchor-discovery.md)
- [Supported YAML](08-yaml-support.md)

---

<p><a href="internals/02-anchor-discovery.md">← Anchor Discovery</a></p>

[symfony-docs-standards]: https://symfony.com/doc/current/contributing/documentation/standards.html
