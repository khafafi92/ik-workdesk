<?php

namespace App\Exports;

use App\Models\Scm\Procurement;
use App\Services\Scm\Workflow;
use App\Services\SubmissionReports;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DocumentListExport extends StringValueBinder implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithMapping, WithPreCalculateFormulas, WithStrictNullComparison, WithStyles
{
    private const HEADER_ROW = 5;

    public function __construct(
        private readonly Builder $documents,
        private readonly string $type,
        private readonly string $month,
        private readonly SubmissionReports $reports,
    ) {
        $this->setNumericConversion(false);
    }

    public function query(): Builder
    {
        return (clone $this->documents)->with(in_array($this->type, ['pr', 'sr'], true)
            ? ['department:id,name', 'requester:id,name']
            : ['department:id,name', 'spd:id,number']);
    }

    public function headings(): array
    {
        return [
            [__('Document Type'), strtoupper($this->type)],
            [__('Document month'), $this->month ?: __('All months')],
            [__('Total documents')],
            [null],
            array_map('__', SubmissionReports::COLUMNS),
        ];
    }

    public function map($record): array
    {
        [$number, , $company, $department, $requester, $purpose, $reference, , $amount, $currency] = $this->reports->row($record, $this->type);
        $date = $record instanceof Procurement ? $record->date : $record->issued_on;
        $status = $record instanceof Procurement
            ? (Workflow::REQUEST_STATUS_LABELS[$record->displayStatus()] ?? $record->status)
            : $record->statusLabel();

        return [
            $number, $date ? Date::PHPToExcel($date) : null, $company, $department, $requester, $purpose,
            $reference, __($status), $amount === null ? null : $amount / 100, $currency,
        ];
    }

    public function columnFormats(): array
    {
        return ['B' => 'yyyy-mm-dd', 'I' => '#,##0.00'];
    }

    public function columnWidths(): array
    {
        return ['A' => 31, 'B' => 17, 'F' => 45];
    }

    public function styles(Worksheet $sheet): array
    {
        $firstDataRow = self::HEADER_ROW + 1;
        $lastDataRow = max($firstDataRow, $sheet->getHighestDataRow('A'));

        $sheet->getCell('B3')->setValueExplicit("=COUNTA(A{$firstDataRow}:A{$lastDataRow})", DataType::TYPE_FORMULA);
        $sheet->getStyle('B3')->getNumberFormat()->setFormatCode('0');
        $sheet->freezePane('A'.$firstDataRow);
        $sheet->setAutoFilter('A'.self::HEADER_ROW.':J'.$lastDataRow);

        return [3 => ['font' => ['bold' => true]], self::HEADER_ROW => ['font' => ['bold' => true]]];
    }
}
