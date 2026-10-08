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
[$frontMatter, $markdownContent] = $documents;

// Traverse YAML Surgeons node tree. Last entry is a YamlString object.
// Its `->data` property holds the actual string.
echo 'Title: '.$frontMatter['title']->data.PHP_EOL;
echo 'Third tag: '.$frontMatter['tags'][2]->data.PHP_EOL;

# Alternatively, convert to a plain PHP array via `->dataOnly`, similar to the Symfony YAML parser.
$data = $frontMatter->dataOnly;
echo 'Title: '.$data['title'].PHP_EOL;
echo 'Third tag: '.$data['tags'][2].PHP_EOL;
print_r($data);
// [
//     'title' => 'Test Blog Post',
//     'date' => '2026-03-14',
//     'author' => 'Eric Enold',
//     'tags' => ['markdown', 'yaml', 'tutorial'],
// ]
```
