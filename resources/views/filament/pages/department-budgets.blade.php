<x-filament-panels::page>
@vite('resources/css/scm.css')
<div class="scm-workspace">
    @if($missing)
        <section class="scm-panel"><p role="alert">{{ __('Budget data is not set up. Contact administrator.') }}</p></section>
    @else
        <section class="scm-panel"><h2>{{ __('Department budget') }}</h2>
            <p>{{ __('Budget allocation for departments you can access, separated by company, year, HO/project, COA and currency.') }}</p>
            <p role="status">{{ __('The balance takes into account the PO created and filing of the SPD. PO Payment converts commitment to realization. The approved LPJ replaces SPD commitment at actual cost.') }}</p>
            <div class="scm-grid">
                <x-scm.select model="companyFilter" label="{{ __('Company') }}" :options="collect(config('scm.companies'))->mapWithKeys(fn ($item, $code) => [$code => $code])->all()" :live="true" placeholder="{{ __('All companies') }}" />
                <x-scm.select model="yearFilter" label="{{ __('Year') }}" :options="$years->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all()" :live="true" placeholder="{{ __('All years') }}" />
                <x-scm.select model="needTypeFilter" label="HO / project" :options="['HO' => 'HO', 'PROJECT' => 'Project']" :live="true" placeholder="{{ __('All') }}" />
                <x-scm.field model="search" label="{{ __('Search project, department, or COA') }}" :live="true" />
            </div>
            @if($companyFilter !== '' || $yearFilter !== '' || $needTypeFilter !== '' || $search !== '')
                <div class="scm-actions"><button type="button" wire:click="resetFilters">{{ __('Reset filters') }}</button></div>
            @endif
            <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Department budget list') }}" tabindex="0"><table><thead><tr><th scope="col">{{ __('Company / year') }}</th><th scope="col">HO / project</th><th scope="col">{{ __('Department') }}</th><th scope="col">COA</th><th scope="col">{{ __('Allocation') }}</th><th scope="col">{{ __('Actual spending') }}</th><th scope="col">{{ __('Commitment') }}</th><th scope="col">{{ __('Remaining') }}</th><th scope="col">{{ __('Action') }}</th></tr></thead><tbody>
                @forelse($lines as $line)@php($usage = $line->budget_usage)<tr wire:key="department-budget-{{ $line->id }}"><td>{{ $line->scope->budget->company }} / {{ $line->scope->budget->year }}@if($line->scope->is_multi_year)–{{ $line->scope->end_year ?: '...' }}@endif</td><td>{{ $line->scope->need_type === 'HO' ? 'HO' : ($line->scope->project?->code.' · '.$line->scope->project?->name) }}</td><td>{{ $line->department->name }}</td><td>{{ $line->account->code }} · {{ $line->account->name }}</td><td>{{ \App\Services\Scm\Decimal::money($line->amount_minor, $line->scope->budget->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($usage['realized_minor'], $line->scope->budget->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($usage['committed_minor'], $line->scope->budget->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($usage['available_minor'], $line->scope->budget->currency) }}</td><td><button type="button" wire:click="selectLine({{ $line->id }})">{{ $selectedLineId === $line->id ? __('Hide details') : __('View details') }}</button></td></tr>
                @empty<tr><td colspan="9">{{ __('There\'s no budget allocation for departments that you can access.') }}</td></tr>@endforelse
            </tbody></table></div>{{ $lines->links() }}
        </section>
        @if($selectedLine)
        <section class="scm-panel"><h2>{{ __('Budget usage details') }} · {{ $selectedLine->department->name }} · {{ $selectedLine->account->code }}</h2>
            <p>{{ $selectedLine->scope->budget->company }} / {{ $selectedLine->scope->budget->year }} · {{ $selectedLine->scope->need_type === 'HO' ? 'HO' : ($selectedLine->scope->project?->code.' · '.$selectedLine->scope->project?->name) }} · {{ __('Remaining') }}: {{ \App\Services\Scm\Decimal::money($selectedUsage['available_minor'], $selectedLine->scope->budget->currency) }}</p>
            <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Details of PR, SR, and SPD usage') }}" tabindex="0"><table><thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Type / document number') }}</th><th scope="col">{{ __('Purpose') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Document value') }}</th><th scope="col">{{ __('Actual spending') }}</th><th scope="col">{{ __('Commitment') }}</th></tr></thead><tbody>
                @forelse($selectedEntries as $entry)<tr><td>{{ $entry['date']->format('d/m/Y') }}</td><td>{{ $entry['kind'] }} · {{ $entry['number'] }}@if($entry['related_number'])<br>{{ $entry['kind'] === 'SPD' ? 'LPJ' : 'PO' }} · {{ $entry['related_number'] }}@endif</td><td>{{ $entry['purpose'] }}</td><td>{{ $entry['status'] }}</td><td>{{ \App\Services\Scm\Decimal::money($entry['amount_minor'], $selectedLine->scope->budget->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($entry['realized_minor'], $selectedLine->scope->budget->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($entry['committed_minor'], $selectedLine->scope->budget->currency) }}</td></tr>
                @empty<tr><td colspan="7">{{ __('No PO or SPD has yet used this budget allocation.') }}</td></tr>@endforelse
            </tbody></table></div>
        </section>
        @endif
    @endif
</div>
</x-filament-panels::page>
