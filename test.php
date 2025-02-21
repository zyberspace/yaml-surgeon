<?php

declare(strict_types=1);

use YamlSurgeon\Parser;

require_once 'vendor/autoload.php';

$parser = new Parser();
$structure = $parser->parse(<<<YAML
    key: value
    YAML);

var_dump($structure);

var_dump($structure->data);

var_dump($structure);

$structure->data = ['key' => 'new value'];

var_dump($structure);
