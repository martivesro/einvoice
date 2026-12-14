<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Where the oracle keeps things. Everything under var/oracle is git-ignored:
 * the downloaded artefacts are not ours to commit (see docs/oracle.md).
 */
final readonly class Paths
{
    public function __construct(
        public string $root,
    ) {}

    public function manifest(): string
    {
        return $this->root . '/tools/oracle/manifest.json';
    }

    public function knownDifferences(): string
    {
        return $this->root . '/tools/oracle/known-differences.php';
    }

    public function rulesDoc(): string
    {
        return $this->root . '/docs/rules.md';
    }

    public function var(): string
    {
        return $this->root . '/var/oracle';
    }

    /** Verified downloads and their unpacked contents. */
    public function cache(): string
    {
        return $this->var() . '/cache';
    }

    /** The jars mounted into the container. */
    public function lib(): string
    {
        return $this->cache() . '/lib';
    }

    public function unpacked(string $artifact): string
    {
        return $this->cache() . '/' . $artifact;
    }

    /** Compiled stylesheets, one directory mounted into the container. */
    public function xslt(): string
    {
        return $this->var() . '/xslt';
    }

    /** Every test document, one flat directory so Saxon reads it in one run. */
    public function documents(): string
    {
        return $this->var() . '/documents';
    }

    public function svrl(string $stylesheet = ''): string
    {
        return $this->var() . '/svrl' . ($stylesheet === '' ? '' : '/' . $stylesheet);
    }

    public function index(): string
    {
        return $this->var() . '/documents.json';
    }

    /** Rule ID => the stylesheet that checks it. */
    public function owners(): string
    {
        return $this->var() . '/rules.json';
    }

    public function results(): string
    {
        return $this->var() . '/results.json';
    }

    public function report(): string
    {
        return $this->var() . '/report.json';
    }
}
