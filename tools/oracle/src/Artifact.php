<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** One pinned download of the manifest. */
final readonly class Artifact
{
    public function __construct(
        public string $name,
        public string $title,
        public string $version,
        public string $licence,
        /** "jar" (kept as is), "zip" or "tar.gz" (unpacked). */
        public string $type,
        public string $url,
        public string $sha256,
        public ?string $commit = null,
    ) {}

    public function describe(): string
    {
        return \sprintf(
            '%s %s%s (%s)',
            $this->title,
            $this->version,
            $this->commit === null ? '' : ', commit ' . \substr($this->commit, 0, 12),
            $this->licence,
        );
    }
}
