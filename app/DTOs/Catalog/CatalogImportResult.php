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
        public int $updated,
        public int $skipped,
        public array $errors = [],
    ) {}

    public function failed(): int
    {
        return count($this->errors);
    }

    public function summary(string $label): string
    {
        $singular = Str::singular($label);

        $parts = [
            "{$this->created} ".($this->created === 1 ? $singular : $label).' created',
            "{$this->updated} ".($this->updated === 1 ? $singular : $label).' updated',
        ];

        if ($this->skipped > 0) {
            $parts[] = "{$this->skipped} duplicate code".($this->skipped === 1 ? '' : 's').' skipped';
        }

        if ($this->failed() > 0) {
            $parts[] = "{$this->failed()} row".($this->failed() === 1 ? '' : 's').' failed';
        }

        return implode('; ', $parts).'.';
    }
}
