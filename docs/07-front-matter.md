# How to Edit the Front Matter of a Markdown File

1. [Reading the Front Matter](#reading-the-front-matter)
2. [Changing the Front Matter](#changing-the-front-matter)
3. [Files Without Front Matter](#files-without-front-matter)
4. [Checking the Result](#checking-the-result)
5. [Learn More](#learn-more)

This page shows how to change the front matter of a Markdown file and leave the Markdown below it untouched, byte
for byte. **Front matter** is a block of YAML at the top of the file. Static site generators and blog engines read the
title, date and tags of a page from it.

## Reading the Front Matter

Front matter starts and ends with a `---` line:

```markdown
---
title: Hello YAML
date: 2026-03-14
author: Alex Doe
tags: [markdown, yaml, tutorial]
---
# Hello YAML

This post keeps its *metadata* in front matter.
```

In YAML, a `---` line starts a new document. So the parser reads the front matter as the first document and the
Markdown as the second one:

```php
use YamlSurgeon\Parser;

$documents = new Parser()->parseFile('blog/posts/2026-03-14-hello-yaml.md');

[$frontMatter, $markdown] = $documents;

echo $frontMatter['title']->data;     // Hello YAML
echo $frontMatter['tags'][2]->data;   // tutorial

$frontMatter->dataOnly;
// [
//     'title' => 'Hello YAML',
//     'date' => '2026-03-14',
//     'author' => 'Alex Doe',
//     'tags' => ['markdown', 'yaml', 'tutorial'],
// ]
```

The parser splits the file into documents but parses a document only when you read a value from it. As long as you
don't read a value from the second document, the parser never reads the Markdown as YAML. Read `dataOnly` on the
front matter and not on `$documents`, because `$documents->dataOnly` parses every document, including the Markdown.
When the Markdown is not valid YAML, `$documents->dataOnly` throws a `ParserException`.

`$markdown->raw` returns the second document as it is in the file, without parsing it. This string starts with the
`---` line that ends the front matter:

```php
echo $markdown->raw;
// ---
// # Hello YAML
//
// This post keeps its *metadata* in front matter.
```

## Changing the Front Matter

Change the values in the front matter, then write all documents to the same file:

```php
use YamlSurgeon\Dumper;
use YamlSurgeon\Node\YamlString;

$frontMatter['title']->data = 'Hello Again, YAML';
$frontMatter['tags'][] = new YamlString('php');

new Dumper()->writeFile($documents, 'blog/posts/2026-03-14-hello-yaml.md');
```

Setting `data` replaces the title, and `[]` appends a new string to the tags. The file now differs in two lines:

```diff
 ---
-title: Hello YAML
+title: Hello Again, YAML
 date: 2026-03-14
 author: Alex Doe
-tags: [markdown, yaml, tutorial]
+tags: [markdown, yaml, tutorial, php]
 ---
 # Hello YAML
```

The tags keep their `[...]` style. The dumper copies the Markdown from the file, because you didn't change it.

## Files Without Front Matter

Check that the file starts with front matter before you read values from it:

```php
$documents = new Parser()->parseFile('blog/posts/2026-03-14-hello-yaml.md');

if (count($documents) < 2 || !str_starts_with($documents[0]->raw, '---')) {
    throw new \RuntimeException('The post has no front matter.');
}
```

The first half of the check catches a file that opens its front matter with `---` but never closes it. Without the
closing `---` line, the whole file is one document, so `count($documents)` is `1` and the Markdown is part of the
first document. In the example post, reading `title` from that document throws a `ParserException`, because the
parser tries to read the Markdown as YAML too.

The second half of the check catches a file without front matter. The parser reads such a file too, and its first
document is the Markdown itself. A `---` line in the Markdown, such as a horizontal rule, can still split the file
into two documents, so the number of documents alone doesn't prove that the file has front matter. `raw` returns the
first document as it is in the file, and in a file with front matter, it starts with the `---` line that opens the
front matter.

The count comes first, because `raw` reads the whole first document into a string. In a file without a `---` line,
that document is the whole Markdown.

Don't check the `hasStartMarker` property of the first document instead of `raw`. When only headings and blank lines
stand above the first `---` line, the parser reads the headings as YAML comments in front of a start marker. Then
`hasStartMarker` is `true`, although the file has no front matter.

## Checking the Result

Parse the file again and compare the values with the ones you set:

```php
$documents = new Parser()->parseFile('blog/posts/2026-03-14-hello-yaml.md');

echo $documents[0]['title']->data; // Hello Again, YAML
```

Run `git diff` on the file to see that only the lines you changed differ.

## Learn More

- [Editing YAML](02-editing.md): Remove an entry from `tags`, rename a key or add a new key to the front matter.
- [Reading YAML](01-reading.md): Check with `isset()` for a key that not every post has, such as `tags`.
- [Supported YAML](08-yaml-support.md): Find out why `date: 2026-03-14` reads as a string and not as a timestamp.
- [Writing YAML](03-writing.md): Learn why `writeFile()` needs write access to the directory of the post.

---

<p><a href="06-formatting.md">← Formatting</a></p>
<p align="right"><a href="08-yaml-support.md">Supported YAML →</a></p>
