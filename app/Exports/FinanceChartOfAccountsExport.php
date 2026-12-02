<?php

namespace App\Exports;

use App\Models\FinanceAccount;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FinanceChartOfAccountsExport extends StringValueBinder implements FromQuery, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        private readonly string $companyFilter = '',
        private readonly string $search = '',
        private readonly bool $templateOnly = false,
    ) {}

    public function query(): Builder
    {
        if ($this->templateOnly) {
            return FinanceAccount::query()->whereRaw('1 = 0');
        }

        return FinanceAccount::query()
            ->with('parent')
            ->when($this->companyFilter !== '', fn (Builder $query) => $query->where('company', $this->companyFilter))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $scope) => $scope
                ->where('code', 'like', '%'.trim($this->search).'%')
                ->orWhere('name', 'like', '%'.trim($this->search).'%')))
            ->orderBy('company')
            ->orderBy('code');
    }

    public function headings(): array
    {
        return ['Company', 'Kode COA', 'Account Name', 'Parent Code', 'Account Type', 'Active'];
    }

    public function map($account): array
    {
        return [
            $account->company,
            $account->code,
            $account->name,
            $account->parent?->code ?? '',
            $account->account_type ?? '',
            $account->is_active ? 'Yes' : 'No',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }
}
