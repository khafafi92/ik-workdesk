<?php

namespace App\Services\Finance;

use App\Imports\FinanceChartOfAccountsRowsImport;
use App\Models\FinanceAccount;
use App\Models\User;
use App\Services\Scm\Workflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class ChartOfAccountsImportService
{
    /**
     * @return array{created: int, skippedExisting: int, skippedDuplicate: int, skippedInvalid: int, messages: array<int, string>}
     */
    public function import(string|UploadedFile|TemporaryUploadedFile $path, User $actor, string $defaultCompany = ''): array
    {
        $resolvedPath = $this->resolveImportPath($path);
        $reader = new FinanceChartOfAccountsRowsImport;
        Excel::import($reader, $resolvedPath);

        $rows = ($reader->rows ?? collect())
            ->filter(fn ($row): bool => collect($row)->contains(fn ($value): bool => filled($value)))
            ->values();

        $result = [
            'created' => 0,
            'skippedExisting' => 0,
            'skippedDuplicate' => 0,
            'skippedInvalid' => 0,
            'messages' => [],
        ];

        if ($rows->isEmpty()) {
            $result['messages'][] = __('File has no data rows.');

            return $result;
        }

        $validCompanies = array_keys(config('scm.companies', []));
        $defaultCompany = mb_strtoupper(trim($defaultCompany));
        if ($defaultCompany !== '' && ! in_array($defaultCompany, $validCompanies, true)) {
            $result['messages'][] = __('Selected entity is invalid.');

            return $result;
        }

        $prepared = [];
        $seenInFile = [];
        $companiesToLock = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $rawCompany = $this->value($row, 'company', 'entitas', 'perusahaan');
            $company = $rawCompany !== null ? mb_strtoupper($rawCompany) : $defaultCompany;

            if ($company === '' || ! in_array($company, $validCompanies, true)) {
                $result['skippedInvalid']++;
                $result['messages'][] = "Row {$rowNumber}: Company must be one of: ".implode(', ', $validCompanies).'.';

                continue;
            }

            if ($defaultCompany !== '' && $rawCompany !== null && $company !== $defaultCompany) {
                $result['skippedInvalid']++;
                $result['messages'][] = "Row {$rowNumber}: Company {$company} does not match selected entity {$defaultCompany}.";

                continue;
            }

            $rawCode = $this->value($row, 'kode_coa', 'code', 'kode', 'kode_akun');
            $code = $rawCode !== null ? mb_strtoupper($rawCode) : '';
            $name = $this->value($row, 'account_name', 'name', 'nama_akun', 'nama');

            if ($code === '' || $name === null || $name === '') {
                $result['skippedInvalid']++;
                $result['messages'][] = "Row {$rowNumber}: Kode COA and Account Name are required.";

                continue;
            }

            if (mb_strlen($code) > 100 || mb_strlen($name) > 255) {
                $result['skippedInvalid']++;
                $result['messages'][] = "Row {$rowNumber}: Kode COA or Account Name exceeds maximum length.";

                continue;
            }

            $fileKey = $company.'|'.$code;
            if (isset($seenInFile[$fileKey])) {
                $result['skippedDuplicate']++;
                $result['messages'][] = "Row {$rowNumber}: {$company} {$code} duplicates row {$seenInFile[$fileKey]} and was skipped.";

                continue;
            }
            $seenInFile[$fileKey] = $rowNumber;

            $rawParent = $this->value($row, 'parent_code', 'kode_induk', 'parent');
            $parentCode = $rawParent !== null ? mb_strtoupper($rawParent) : null;
            if ($parentCode === $code) {
                $result['skippedInvalid']++;
                $result['messages'][] = "Row {$rowNumber}: {$code} cannot be its own parent.";

                continue;
            }

            $accountType = $this->value($row, 'account_type', 'tipe_akun', 'type');
            if ($accountType !== null && mb_strlen($accountType) > 255) {
                $accountType = mb_substr($accountType, 0, 255);
            }

            $isActive = $this->parseActive($this->value($row, 'active', 'is_active', 'status', 'aktif'));
            $companiesToLock[$company] = true;

            $prepared[] = [
                'rowNumber' => $rowNumber,
                'company' => $company,
                'code' => $code,
                'name' => $name,
                'parent_code' => $parentCode,
                'account_type' => $accountType,
                'is_active' => $isActive,
            ];
        }

        if ($prepared === []) {
            return $result;
        }

        $companies = array_keys($companiesToLock);
        sort($companies);

        DB::transaction(function () use ($companies, $prepared, $actor, &$result): void {
            $locks = DB::table('finance_account_hierarchy_locks')
                ->whereIn('company', $companies)
                ->orderBy('company')
                ->lockForUpdate()
                ->get();

            if ($locks->count() !== count($companies)) {
                $result['messages'][] = __('The COA company\'s arrangement is incomplete.');

                return;
            }

            $existingByCompany = [];
            $depthsByCompany = [];
            foreach ($companies as $company) {
                $all = FinanceAccount::where('company', $company)->get();
                $byId = $all->keyBy('id');
                $existingByCompany[$company] = $all->keyBy('code');
                foreach ($all as $item) {
                    $depthsByCompany[$company][$item->code] = $this->resolveDepth($item, $byId);
                }
            }

            $pending = [];
            foreach ($prepared as $item) {
                if (isset($existingByCompany[$item['company']][$item['code']])) {
                    $result['skippedExisting']++;
                    $result['messages'][] = "Row {$item['rowNumber']}: {$item['company']} {$item['code']} already exists and was skipped.";

                    continue;
                }
                $pending[] = $item;
            }

            $workflow = app(Workflow::class);

            while ($pending !== []) {
                $nextPending = [];
                $progressed = false;

                foreach ($pending as $item) {
                    $company = $item['company'];
                    $parentCode = $item['parent_code'];

                    if ($parentCode !== null && ! isset($existingByCompany[$company][$parentCode])) {
                        $nextPending[] = $item;

                        continue;
                    }

                    $parent = $parentCode !== null ? $existingByCompany[$company][$parentCode] : null;
                    $depth = $parent ? (($depthsByCompany[$company][$parentCode] ?? 1) + 1) : 1;

                    if ($depth > 3) {
                        $result['skippedInvalid']++;
                        $result['messages'][] = "Row {$item['rowNumber']}: {$company} {$item['code']} exceeds maximum three COA levels.";
                        $progressed = true;

                        continue;
                    }

                    $account = FinanceAccount::create([
                        'company' => $company,
                        'code' => $item['code'],
                        'name' => $item['name'],
                        'account_type' => $item['account_type'],
                        'parent_id' => $parent?->id,
                        'is_active' => $item['is_active'],
                        'version' => 1,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);

                    $existingByCompany[$company][$account->code] = $account;
                    $depthsByCompany[$company][$account->code] = $depth;
                    $workflow->audit($actor, $account, 'impor_coa', [
                        'after' => $account->getAttributes(),
                        'source' => 'excel_import',
                    ]);
                    $result['created']++;
                    $progressed = true;
                }

                if (! $progressed) {
                    foreach ($nextPending as $unresolved) {
                        $result['skippedInvalid']++;
                        $result['messages'][] = "Row {$unresolved['rowNumber']}: Parent code {$unresolved['parent_code']} for {$unresolved['company']} {$unresolved['code']} was not found or forms a cycle.";
                    }
                    break;
                }

                $pending = $nextPending;
            }
        });

        return $result;
    }

    private function resolveDepth(FinanceAccount $account, Collection $byId): int
    {
        $depth = 1;
        $seen = [$account->id => true];
        $parentId = $account->parent_id;

        while ($parentId && ! isset($seen[$parentId])) {
            $seen[$parentId] = true;
            $parent = $byId->get($parentId);
            if (! $parent) {
                break;
            }
            $depth++;
            $parentId = $parent->parent_id;
        }

        return $depth;
    }

    private function parseActive(?string $value): bool
    {
        if ($value === null) {
            return true;
        }

        return ! in_array(mb_strtolower($value), ['0', 'false', 'no', 'tidak', 'nonaktif', 'inactive'], true);
    }

    private function resolveImportPath(string|UploadedFile|TemporaryUploadedFile $path): string
    {
        if ($path instanceof TemporaryUploadedFile) {
            $realPath = $path->getRealPath();
            if (is_string($realPath) && $realPath !== '' && file_exists($realPath)) {
                return $realPath;
            }
        }

        if ($path instanceof UploadedFile) {
            $realPath = $path->getRealPath();
            if (is_string($realPath) && $realPath !== '' && file_exists($realPath)) {
                return $realPath;
            }
        }

        if (is_string($path) && ! str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $storagePath = Storage::disk('local')->path($path);
            if (file_exists($storagePath)) {
                return $storagePath;
            }
        }

        return is_string($path) ? $path : $path->getPathname();
    }

    private function value(array|Collection $row, string ...$keys): ?string
    {
        $values = $row instanceof Collection ? $row : collect($row);

        foreach ($keys as $key) {
            $value = $values->get($key);
            if (filled($value)) {
                return trim((string) $value);
            }
        }

        return null;
    }
}
