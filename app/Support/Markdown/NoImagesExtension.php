<?php

namespace App\Support\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Zeigt statt Bildern nur deren Alternativtext. Ein Bild in einer KI-Antwort würde der Browser
 * sofort laden und könnte so Prüfdaten in der Adresse an einen fremden Server geben.
 */
final class NoImagesExtension implements ExtensionInterface, NodeRendererInterface
{
    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addRenderer(Image::class, $this, 100);
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        return $childRenderer->renderNodes($node->children());
    }
}
