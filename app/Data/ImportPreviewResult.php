<?php

namespace App\Data;

final class ImportPreviewResult
{
    /**
     * @param  array<int, array{source_row:int, data:array<string, string|null>, errors:array<int, string>, valid:bool}>  $rows
     * @param  array<int, string>  $headers
     * @param  array<int, array{source_row:int, data:array<string, string|null>, reason:string}>  $excludedRows
     */
    public function __construct(
        public readonly array $headers,
        public readonly array $rows,
        public readonly array $errors = [],
        public readonly array $excludedRows = [],
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [] && collect($this->rows)->every(fn (array $row): bool => $row['valid']);
    }
}
