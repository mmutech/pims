<?php

namespace App\DTOs\Stocktaking;

use App\Domain\Stocktaking\Models\StockAdjustment;

final readonly class StockAdjustmentBulkPostResult
{
    /**
     * @param  list<StockAdjustment>  $posted
     * @param  list<string>  $errors
     */
    public function __construct(
        public array $posted = [],
        public array $errors = [],
    ) {}

    public function postedCount(): int
    {
        return count($this->posted);
    }

    public function failedCount(): int
    {
        return count($this->errors);
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
