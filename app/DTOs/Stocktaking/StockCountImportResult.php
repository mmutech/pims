<?php

namespace App\DTOs\Stocktaking;

final readonly class StockCountImportResult
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public int $recorded,
        public int $skipped,
        public array $errors = [],
    ) {}

    public function failed(): int
    {
        return count($this->errors);
    }

    public function summary(): string
    {
        $parts = [
            "{$this->recorded} count line".($this->recorded === 1 ? '' : 's').' recorded',
            "{$this->skipped} row".($this->skipped === 1 ? '' : 's').' skipped',
        ];

        if ($this->failed() > 0) {
            $parts[] = "{$this->failed()} row".($this->failed() === 1 ? '' : 's').' failed';
        }

        return implode('; ', $parts).'.';
    }
}
