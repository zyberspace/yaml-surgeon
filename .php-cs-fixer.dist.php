<?php

declare(strict_types=1);

$finder = new PhpCsFixer\Finder()
    ->in(__DIR__)
    // Ignore files currently not readable by PHP-CS-Fixer due heavily relying on PHP 8.4 features
    ->notPath('YamlStructure.php')
    ->notPath('Block.php')
    ->notPath('BlockCollection.php')
    ->notPath('YamlDocument.php')
;

return new PhpCsFixer\Config()
    ->setParallelConfig(PhpCsFixer\Runner\Parallel\ParallelConfigFactory::detect())
    ->setRiskyAllowed(true)
    ->setCacheFile(__DIR__.'/quality/.php-cs-fixer.cache')
    ->setFinder($finder)
    ->setRules([
        '@PhpCsFixer' => true,
        '@PhpCsFixer:risky' => true,
        '@PHP84Migration' => true,
        '@PHP82Migration:risky' => true, // There is no `@PHP84Migration:risky` rule set yet
        'single_line_empty_body' => false,
        'attribute_empty_parentheses' => false,
        'increment_style' => ['style' => 'post'],
        'phpdoc_annotation_without_dot' => false,
        // Configure phpunit rules
        'php_unit_attributes' => true,
        'php_unit_test_class_requires_covers' => false,
        'php_unit_strict' => false,
        'php_unit_test_case_static_method_calls' => ['call_type' => 'this'],
        // Force non Yoda style (`$var !== null`)
        'yoda_style' => ['equal' => false, 'identical' => false, 'less_and_greater' => false],
    ])
;
