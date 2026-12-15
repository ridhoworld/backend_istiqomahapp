<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ChecklistMatrixExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    /**
     * @param  Collection<int, array<int, string|int>>  $rows
     * @param  array<int, string>  $dates
     */
    public function __construct(
        private readonly Collection $rows,
        private readonly array $dates
    ) {
    }

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return array_merge(['Nama Task'], $this->dates, ['Total Selesai', 'Konsistensi (%)']);
    }
}

