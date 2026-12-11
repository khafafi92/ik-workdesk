<?php

namespace App\Services\Finance;

use App\Models\Department;
use App\Models\FinanceRequest;
use App\Services\DocumentNumberGenerator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VoucherNumbers
{
    public function next(Department $department, string $company): string
    {
        $code = Str::upper(trim($department->code));
        if ($code === '' || str_contains($code, '/') || Str::length($code) > 50) {
            throw ValidationException::withMessages(['input.department_id' => 'Periksa kode departemen di Master Departemen sebelum membuat nomor PV.']);
        }

        $suffix = $code.'-'.$company;
        $number = app(DocumentNumberGenerator::class)->reserve('PV/'.$suffix, fn (): int => $this->afterExistingNumbers($company, $suffix));

        return str_pad((string) $number, 2, '0', STR_PAD_LEFT).'/'.$suffix;
    }

    private function afterExistingNumbers(string $company, string $suffix): int
    {
        $pattern = '~^0*(\d{1,18})/'.preg_quote($suffix, '~').'$~iD';
        $last = 0;
        $references = FinanceRequest::where('company', $company)->whereLike('invoice_reference', '%/'.$suffix)
            ->select('invoice_reference')->cursor();

        foreach ($references as $record) {
            if (preg_match($pattern, $record->invoice_reference, $parts)) {
                $last = max($last, (int) $parts[1]);
            }
        }

        return $last + 1;
    }
}
