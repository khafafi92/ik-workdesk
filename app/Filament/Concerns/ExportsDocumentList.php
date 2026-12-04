<?php

namespace App\Filament\Concerns;

use App\Exports\DocumentListExport;
use App\Services\SubmissionReports;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Validate;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ExportsDocumentList
{
    private const DOCUMENT_MONTH_PATTERN = '/\A(?!0000)\d{4}-(0[1-9]|1[0-2])\z/';

    #[Validate(['nullable', 'date_format:Y-m', 'regex:'.self::DOCUMENT_MONTH_PATTERN], as: 'Document month')]
    public string $documentMonth = '';

    public function updatedDocumentMonth(): void
    {
        $this->resetPage();
    }

    protected function filterDocumentMonth(Builder $query, string $column): Builder
    {
        if ($this->documentMonth === '') {
            return $query;
        }

        if (! preg_match(self::DOCUMENT_MONTH_PATTERN, $this->documentMonth)) {
            return $query->whereRaw('1 = 0');
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $this->documentMonth);

        return $query->whereDate($column, '>=', $month->toDateString())
            ->whereDate($column, '<=', $month->endOfMonth()->toDateString());
    }

    protected function canExportDocumentList(string $type): bool
    {
        $user = auth()->user();
        $reports = app(SubmissionReports::class);

        return $reports->canExport($user) && isset($reports->available($user)[$type]);
    }

    protected function downloadDocumentList(Builder $query, string $type): BinaryFileResponse
    {
        $this->validateOnly('documentMonth');

        $period = $this->documentMonth ?: 'all-months';

        return Excel::download(
            new DocumentListExport($query, $type, $this->documentMonth, app(SubmissionReports::class)),
            "{$type}-{$period}.xlsx",
            ExcelFormat::XLSX,
            ['Cache-Control' => 'private, no-store'],
        );
    }
}
