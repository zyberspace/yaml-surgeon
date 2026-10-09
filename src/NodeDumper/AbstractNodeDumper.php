<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

abstract class AbstractNodeDumper
{
    protected ?NodeDumperCollection $nodeDumpers = null;

    public function setNodeDumpers(NodeDumperCollection $nodeDumpers): static
    {
        $this->nodeDumpers = $nodeDumpers;

        return $this;
    }
}
