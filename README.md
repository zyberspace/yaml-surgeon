[![Minimum PHP version: 8.5](https://img.shields.io/badge/php-8.5%2B-blue.svg)](https://packagist.org/packages/zyberspace/yaml-surgeon)
[![CI Status](https://github.com/zyberspace/yaml-surgeon/workflows/CI/badge.svg)](https://github.com/zyberspace/yaml-surgeon/actions)
[![codecov](https://codecov.io/gh/zyberspace/yaml-surgeon/graph/badge.svg?token=GRQ2RXWM02)](https://codecov.io/gh/zyberspace/yaml-surgeon)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen.svg)](https://phpstan.org/)

YAML Surgeon
============

Update YAML files while preserving comments, references, and formatting.

Installation
------------

```bash
composer require zyberspace/yaml-surgeon
```

Usage
-----

1. [Parse Frontmatter of Markdown file](#parse_frontmatter_of_a_markdown_file)

### Parse Frontmatter of a Markdown file

A YAML file can contain multiple YAML "documents". Thanks to this fact and the lazy-load-by-default feature, YAML
surgeon can parse and update the Frontmatter in Markdown files:

```Markdown
---
# 2026-03-14-test-blog-post.md
title: Test Blog Post
date: 2026-03-14
author: Eric Enold
tags: [markdown, yaml, tutorial]
---
# Test blog post

This is a *test* blog post with embedded `frontmatter` at the start of the file.
```

```php
use YamlSurgeon\Parser;
use YamlSurgeon\Node as Node;

$parser = new Parser();
$documents = $parser->parseFile('blog/posts/2026-03-14-test-blog-post.md');
\assert($documents instanceof Node\YamlDocumentCollection);

// Parse file returns a collection of the found YAML documents, even when only one document was found.
// We use the `->raw` property to retrieve the actual Markdown content as is, without doing any YAML parsing on it. 
[$frontMatter, $markdownContent] = match (count($documents)) {
    // If only one document was found, we assume the first document is the Markdown file and there is no front matter
    // in the file. 
    1 => [null, $documents[0]->raw],

    // Else use the first document as front matter, the second as the actual Markdown.
    2 => [$documents[0], $documents[1]->raw],

    // All other amounts of YAML documents are not supported.
    default => throw new \RuntimeException('Unsupported amount of YAML documents found in markdown file.'),
};

if ($frontMatter === null) {
    echo 'No Frontmatter found in blog post!'.PHP_EOL;
    exit(1);
}

\assert($frontMatter instanceof Node\YamlDocument);

// Manually traverse YAML nodes to the actual data
\assert($frontMatter->data instanceof Node\YamlMapping);
// YamlDocument -> YamlMapping -> 'title' -> YamlString -> Actual string
echo 'Title: '.$frontMatter->data['title']->data.PHP_EOL;
// YamlDocument -> YamlMapping -> 'tags' -> YamlSequence -> 2 -> YamlString -> Actual string
echo 'Third tag: '.$frontMatter->data['tags'][2]->data.PHP_EOL;

# Alternatively, output YAML data only, similar to Symfony YAML parser
$data = $frontMatter->dataOnly;
echo 'Title: '.$data['title'].PHP_EOL;
print_r($data);
// [
//     'title' => 'Test Blog Post',
//     'date' => '2026-03-14',
//     'author' => 'Eric Enold',
//     'tags' => ['markdown', 'yaml', 'tutorial'],
// ]
```
