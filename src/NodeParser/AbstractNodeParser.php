<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

abstract class AbstractNodeParser
{
    use CommentParserTrait;

    protected ?NodeParserCollection $nodeParsers = null;

    public function setNodeParsers(NodeParserCollection $nodeParsers): static
    {
        $this->nodeParsers = $nodeParsers;

        return $this;
    }

    /**
     * Creates a lazy yaml node. Returns the lazy node and a callable to set the parent.
     *
     *     [$childNode, $setChildNodeParent] = $this->createLazyYamlNode($yaml);
     *     $setParent($parent);
     *
     * @param ?NodeParserInterface<YamlNode<mixed>> $parser        The parser to use. If null, a parser that supports
     *                                                             the provided YAML will be chosen automatically.
     * @param array<string, mixed>                  $parserOptions Passed on to {@see NodeParserInterface::parse()}.
     *
     * @return array{0: YamlNode<mixed>, 1: callable}
     */
    protected function createLazyYamlNode(
        YamlReference $yaml,
        ?NodeParserInterface $parser = null,
        array $parserOptions = [],
    ): array {
        $parser ??= $this->findParserForYaml($yaml);
        $reflection = new \ReflectionClass($parser->willReturn());

        /** @var YamlNode<mixed> $lazy */
        $lazy = $reflection->newLazyProxy(
            static fn (YamlNode $lazy): YamlNode => $parser->parse($yaml, $lazy->parent, $parserOptions),
        );
        $reflection->getProperty('yaml')->setRawValueWithoutLazyInitialization($lazy, $yaml);
        $reflection->getProperty('wasChanged')->setRawValueWithoutLazyInitialization($lazy, false);

        $setParent = static function (YamlNode $parent) use ($reflection, $lazy): void {
            $reflection->getProperty('parent')->setRawValueWithoutLazyInitialization($lazy, $parent);
        };

        return [$lazy, $setParent];
    }

    /**
     * @return NodeParserInterface<YamlNode<mixed>>
     */
    protected function findParserForYaml(YamlReference $yaml): NodeParserInterface
    {
        // Detection reads the first line, so it has to be handed the first line that carries content, without its
        // trailing comment
        [$contentYaml] = $this->stripLineComments($yaml);
        [$detectionYaml] = $this->stripTrailingComment($contentYaml);

        foreach ($this->nodeParsers ?? [] as $nodeParser) {
            if ($nodeParser->supports($detectionYaml)) {
                return $nodeParser;
            }
        }

        throw new ParserException(
            'No parser found for the given YAML:',
            $yaml,
        );
    }
}
