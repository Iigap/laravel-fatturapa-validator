<?php

declare(strict_types=1);

namespace Iigap\FatturaPaValidator\Tests;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Piccolo helper per modificare le fixture nei test.
 */
final class Dom
{
    public readonly DOMXPath $xpath;

    public function __construct(public readonly DOMDocument $dom)
    {
        $this->xpath = new DOMXPath($dom);
    }

    public function el(string $path, int $index = 0): DOMElement
    {
        $node = $this->xpath->query('/*/' . $path)->item($index);
        if (! $node instanceof DOMElement) {
            throw new \RuntimeException("Elemento non trovato: {$path}[{$index}]");
        }

        return $node;
    }

    public function set(string $path, string $value, int $index = 0): void
    {
        $this->el($path, $index)->textContent = $value;
    }

    public function remove(string $path, int $index = 0): void
    {
        $node = $this->el($path, $index);
        $node->parentNode?->removeChild($node);
    }

    /** Inserisce un elemento <$name> con $value prima di $beforePath (o in coda a $parentPath). */
    public function insertBefore(string $beforePath, string $name, string $value = '', int $index = 0): DOMElement
    {
        $before = $this->el($beforePath, $index);
        $new = $this->dom->createElement($name, $value);
        $before->parentNode?->insertBefore($new, $before);

        return $new;
    }

    public function append(string $parentPath, string $name, string $value = '', int $index = 0): DOMElement
    {
        $new = $this->dom->createElement($name, $value);
        $this->el($parentPath, $index)->appendChild($new);

        return $new;
    }

    public function appendXml(string $parentPath, string $xml, int $index = 0): void
    {
        $fragment = $this->dom->createDocumentFragment();
        $fragment->appendXML($xml);
        $this->el($parentPath, $index)->appendChild($fragment);
    }

    public function insertXmlBefore(string $beforePath, string $xml, int $index = 0): void
    {
        $before = $this->el($beforePath, $index);
        $fragment = $this->dom->createDocumentFragment();
        $fragment->appendXML($xml);
        $before->parentNode?->insertBefore($fragment, $before);
    }
}
