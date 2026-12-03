<?php

namespace App\DTOs\Catalog;

use Illuminate\Support\Str;

final readonly class CatalogImportResult
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public int $created,
        public int $skipped,
        public array $errors = [],
    ) {}

    public function failed(): int
    {
        return count($this->errors);
    }

    public function summary(string $label): string
    {
        $noun = $this->created === 1 ? Str::singular($label) : $label;

        $parts = [
            "{$this->created} {$noun} created",
            "{$this->skipped} duplicate code".($this->skipped === 1 ? '' : 's').' skipped',
        ];

        if ($this->failed() > 0) {
            $parts[] = "{$this->failed()} row".($this->failed() === 1 ? '' : 's').' failed';
        }

        return implode('; ', $parts).'.';
    }
}
