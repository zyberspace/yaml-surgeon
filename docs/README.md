# YAML Surgeon Documentation

YAML Surgeon is a PHP library that edits YAML files. You change one or two values, and every other byte of the file
stays as it was, including comments, anchors and the layout of lists and mappings. The project's [README](../README.md)
shows how to install the library and gives a first example.

Start with [Reading YAML](01-reading.md) if YAML Surgeon is new to you. Each page ends with a link to the next one, so
you can read the pages below in order.

## Using YAML Surgeon

These pages show how to read, change and write YAML files, and how YAML Surgeon compares with other YAML libraries:

- [Reading YAML](01-reading.md): Parse a file or a string and read its values.
- [Editing YAML](02-editing.md): Change, add and remove values, rename keys and create new nodes.
- [Writing YAML](03-writing.md): Save your changes to a file or get them as a string.
- [Comments](04-comments.md): Read, change, add and remove comments.
- [Anchors, Aliases and Tags](05-anchors-and-tags.md): Read and change `&anchors`, `*aliases`, merge keys and `!tags`.
- [Formatting](06-formatting.md): Choose how YAML Surgeon writes a new or changed value, such as its quotes or its
  indentation.
- [How to Edit the Front Matter of a Markdown File](07-front-matter.md): Change the YAML at the top of a Markdown
  file, where static site generators read the title and date of a page.
- [Supported YAML](08-yaml-support.md): Check which YAML version YAML Surgeon reads and where it differs from
  `symfony/yaml`.
- [Comparison with Other YAML Libraries](09-comparison.md): Compare what YAML Surgeon and other libraries keep when
  they change one value in a file.

## Internals

These pages explain how the parser and the dumper work, for anyone who wants to change them. You don't need them to
use the library.

- [How YAML Surgeon Works](internals/01-architecture.md): See how the parser turns a file into nodes that remember
  their source bytes, and how the dumper copies every unchanged node from those bytes.
- [Anchor Discovery](internals/02-anchor-discovery.md): See how an alias finds its anchor without parsing the whole
  document.

## Contributing

Every contribution is welcome, even a small or incomplete pull request.

- [Developing YAML Surgeon](10-development.md): Set up the project, run the checks and write tests and documentation.
- [Contributing to YAML Surgeon](../CONTRIBUTING.md): Report a bug, ask a question or send a pull request.
