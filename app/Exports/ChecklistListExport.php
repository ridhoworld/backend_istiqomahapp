<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ChecklistListExport implements FromCollection, WithHeadings, ShouldAutoSize
{
    /**
     * @param  Collection<int, array<int, string>>  $rows
     */
    public function __construct(private readonly Collection $rows)
    {
    }

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['Tanggal', 'Nama Task', 'Status', 'Waktu Centang'];
    }
}

