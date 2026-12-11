<?php

namespace App\Domain\Administration\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    protected $fillable = [
        'document_type',
        'prefix',
        'year',
        'next_number',
        'padding',
        'reset_policy',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'next_number' => 'integer',
            'padding' => 'integer',
        ];
    }

    public function preview(?int $nextNumber = null, ?int $padding = null, ?int $month = null): string
    {
        $nextNumber ??= $this->next_number;
        $padding ??= $this->padding;
        $month ??= (int) now()->format('n');

        return sprintf(
            '%s/%s/%02d/%s',
            $this->prefix,
            $this->year,
            $month,
            str_pad((string) $nextNumber, $padding, '0', STR_PAD_LEFT),
        );
    }
}
