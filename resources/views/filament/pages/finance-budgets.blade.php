<x-filament-panels::page>
@vite('resources/css/scm.css')
<div class="scm-workspace">
    @if($errors->any())<div class="scm-error" role="alert"><h2>{{ __('Check the budget') }}</h2><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <p role="status" wire:loading.delay>{{ __('Loading or saving budget...') }}</p>
    @if($missing)<section class="scm-panel"><p role="alert">{{ __('Administrator needs to run migrations.') }}</p></section>
    @else
    <section class="scm-panel"><h2>{{ __('The annual primary budget') }}</h2><p>{{ __('Allocate the company\'s budget to the HO or project, then to the department and the COA.') }}</p>
        <p role="status">PR/SR menjadi komitmen saat PO dibuat. Pembayaran memindahkan nilai komitmen menjadi realisasi. SPD menjadi komitmen saat diajukan, lalu memakai nilai LPJ setelah LPJ disetujui. Pembatalan PO melepas komitmennya.</p>
        <form wire:submit="createBudget"><fieldset wire:loading.attr="disabled"><legend>{{ __('Add primary budget') }}</legend><div class="scm-grid">
            <x-scm.select model="budget.company" label="{{ __('Company') }}" :options="collect(config('scm.companies'))->mapWithKeys(fn ($item, $code) => [$code => $code])->all()" required />
            <x-scm.field model="budget.year" label="{{ __('Year') }}" type="number" min="2000" max="2100" required />
            <x-scm.select model="budget.currency" label="{{ __('Currency') }}" :options="collect(config('scm.currencies'))->mapWithKeys(fn ($currency) => [$currency => $currency])->all()" required />
            <x-scm.field model="budget.amount" label="{{ __('Main budget') }}" inputmode="decimal" required help="{{ __('Use a comma for decimals and omit thousands separators.') }}" />
        </div><div class="scm-actions"><x-filament::button type="submit">{{ __('Save budget') }}</x-filament::button></div></fieldset></form>
        <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Main budget list') }}" tabindex="0"><table><thead><tr><th>{{ __('Company') }}</th><th>{{ __('Year') }}</th><th>{{ __('Main budget') }}</th><th>{{ __('Action') }}</th></tr></thead><tbody>
        @forelse($budgets as $row)<tr><td>{{ $row->company }}</td><td>{{ $row->year }}</td><td>{{ \App\Services\Scm\Decimal::money($row->amount_minor, $row->currency) }}</td><td><button type="button" wire:click="openBudget({{ $row->id }})">{{ __('Open') }} {{ $row->company }} {{ $row->year }} {{ $row->currency }}</button></td></tr>@empty<tr><td colspan="4">{{ __('No major budget yet.') }}</td></tr>@endforelse
        </tbody></table></div>
    </section>
    @if($current)
    @php($budgetReportByLine = $budgetReport->keyBy(fn ($row) => $row['line']->id))
    <section class="scm-panel"><h2>{{ __('Allocation') }} {{ $current->company }} {{ $current->year }} · {{ $current->currency }}</h2>
        <p>{{ __('Main budget:') }} {{ \App\Services\Scm\Decimal::money($current->amount_minor, $current->currency) }} {{ __('· Unallocated to HO/project:') }} {{ \App\Services\Scm\Decimal::money($current->amount_minor - $current->scopes->sum('amount_minor'), $current->currency) }}</p>
        <div class="scm-actions"><button type="button" wire:click="editAmount('budget', {{ $current->id }})">{{ __('Change primary budget') }}</button></div>
        @if($editLevel)<form wire:submit="saveAmount"><fieldset wire:loading.attr="disabled"><legend>{{ __('Edit amount') }} {{ ['budget' => 'primary budget', 'scope' => 'HO / project', 'line' => 'departemen / COA'][$editLevel] }}</legend><div class="scm-grid"><x-scm.field model="editAmount" label="Nominal baru ({{ $current->currency }})" inputmode="decimal" required /></div><div class="scm-actions"><x-filament::button type="submit">{{ __('Save changes') }}</x-filament::button><button type="button" wire:click="cancelEdit">{{ __('Cancel') }}</button></div></fieldset></form>@endif
        <form wire:submit="createScope"><fieldset wire:loading.attr="disabled"><legend>{{ __('Add HO / project allocation') }}</legend><div class="scm-grid">
            <x-scm.select model="scope.need_type" label="{{ __('The kind of needs') }}" :options="['HO' => 'HO', 'PROJECT' => 'Project']" :live="true" required />
            @if(($scope['need_type'] ?? '') === 'PROJECT')
                <x-scm.select model="scope.project_numbering_id" label="{{ __('Project') }}" :options="$projects->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->name])->all()" required />
                <label class="scm-check"><input type="checkbox" wire:model.live="scope.is_multi_year"><span>{{ __('Multi-year project budget') }}</span></label>
                @if($scope['is_multi_year'] ?? false)
                    <x-scm.field model="scope.end_year" label="{{ __('Valid until year (optional)') }}" type="number" min="{{ $current->year }}" max="2100" help="{{ __('Leave blank if open-ended.') }}" />
                @endif
            @endif
            <x-scm.field model="scope.amount" label="Anggaran HO / project ({{ $current->currency }})" inputmode="decimal" required />
        </div><div class="scm-actions"><x-filament::button type="submit">{{ __('Save allocation') }}</x-filament::button></div></fieldset></form>
        @forelse($current->scopes as $item)<div class="scm-item"><h3>{{ $item->need_type === 'HO' ? 'HO' : ($item->project?->code.' · '.$item->project?->name) }}@if($item->is_multi_year) · {{ __('Multi-year') }} ({{ $current->year }}–{{ $item->end_year ?: __('ongoing') }})@endif</h3>
            <p>{{ __('Budgets:') }} {{ \App\Services\Scm\Decimal::money($item->amount_minor, $current->currency) }} {{ __('· Unallocated to department:') }} {{ \App\Services\Scm\Decimal::money($item->amount_minor - $item->lines->sum('amount_minor'), $current->currency) }}</p>
            <div class="scm-actions">
                <button type="button" wire:click="editAmount('scope', {{ $item->id }})">{{ __('Change budget') }} {{ $item->need_type === 'HO' ? 'HO' : $item->project?->code }}</button>
                @if($item->lines->isEmpty())
                    <button type="button" wire:click="deleteScope({{ $item->id }}, {{ $item->version }})" wire:confirm="{{ __('Delete this HO / project allocation?') }}">{{ __('Delete') }} {{ $item->need_type === 'HO' ? 'HO' : $item->project?->code }}</button>
                @endif
            </div>
            <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Department and COA allocation') }}" tabindex="0"><table><thead><tr><th>{{ __('Department') }}</th><th>COA</th><th>{{ __('Allocation') }}</th><th>{{ __('Actual spending') }}</th><th>{{ __('Commitment') }}</th><th>{{ __('Remaining') }}</th><th>{{ __('Action') }}</th></tr></thead><tbody>
            @forelse($item->lines as $allocation)@php($usage = $budgetReportByLine->get($allocation->id))<tr><td>{{ $allocation->department->name }}</td><td>{{ $allocation->account->code }} · {{ $allocation->account->name }}</td><td>{{ \App\Services\Scm\Decimal::money($allocation->amount_minor, $current->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($usage['realized_minor'] ?? 0, $current->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($usage['committed_minor'] ?? 0, $current->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($usage['available_minor'] ?? $allocation->amount_minor, $current->currency) }}</td><td><div class="scm-actions"><button type="button" wire:click="editAmount('line', {{ $allocation->id }})">Ubah {{ $allocation->department->name }} · {{ $allocation->account->code }}</button><button type="button" wire:click="deleteLine({{ $allocation->id }}, {{ $allocation->version }})" wire:confirm="{{ __('Delete this department allocation?') }}">{{ __('Delete') }}</button></div></td></tr>@empty<tr><td colspan="7">Belum ada alokasi departemen.</td></tr>@endforelse
            </tbody></table></div></div>@empty<p>{{ __('No HO or project allocation yet.') }}</p>@endforelse
        <form wire:submit="createLine"><fieldset wire:loading.attr="disabled"><legend>{{ __('Add department and COA allocation') }}</legend><div class="scm-grid">
            <x-scm.select model="line.scope_id" label="HO / project" :options="$current->scopes->mapWithKeys(fn ($s) => [$s->id => $s->need_type === 'HO' ? 'HO' : ($s->project?->code.' · '.$s->project?->name)])->all()" required />
            <x-scm.select model="line.department_id" label="{{ __('Department') }}" :options="$departments->pluck('name', 'id')" required />
            <x-scm.select model="line.account_id" label="COA" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name])->all()" required />
            <x-scm.field model="line.amount" label="Anggaran departemen / COA ({{ $current->currency }})" inputmode="decimal" required />
        </div><div class="scm-actions"><x-filament::button type="submit">{{ __('Save department allocation') }}</x-filament::button></div></fieldset></form>
        @php($transferLineOptions = $current->scopes->flatMap(fn ($s) => $s->lines->mapWithKeys(function ($l) use ($s, $budgetReportByLine, $current): array {
            $avail = $budgetReportByLine->get($l->id)['available_minor'] ?? $l->amount_minor;
            $scopeLabel = $s->need_type === 'HO' ? 'HO' : ($s->project?->code ?? 'Project');

            return [$l->id => $scopeLabel.' · '.$l->department->name.' · '.$l->account->code.' ('.__('Remaining').' '.\App\Services\Scm\Decimal::money($avail, $current->currency).')'];
        }))->all())
        @if(count($transferLineOptions) >= 2)
        <form wire:submit="transferLine"><fieldset wire:loading.attr="disabled"><legend>{{ __('Reallocate / transfer budget') }}</legend><div class="scm-grid">
            <x-scm.select model="transfer.source_line_id" label="{{ __('From allocation') }}" :options="$transferLineOptions" required />
            <x-scm.select model="transfer.target_line_id" label="{{ __('To allocation') }}" :options="$transferLineOptions" required />
            <x-scm.field model="transfer.amount" label="{{ __('Transfer amount') }} ({{ $current->currency }})" inputmode="decimal" required />
        </div><div class="scm-actions"><x-filament::button type="submit">{{ __('Transfer budget') }}</x-filament::button></div></fieldset></form>
        @endif
    </section>
    <section class="scm-panel"><h2>{{ __('Budget usage details') }}</h2>
        <p>{{ __('The active pos are listed as commitment until paid. and switch to actual value after LPJ is approved.') }}</p>
        <div class="scm-grid ik-list-toolbar">
            <x-scm.select model="reportFilters.department" :label="__('Department')" :options="$reportDepartments->pluck('name', 'id')" :placeholder="__('All departments')" :live="true" />
            <x-scm.field model="reportFilters.from" :label="__('Start Date')" type="date" :live="true" />
            <x-scm.field model="reportFilters.until" :label="__('End Date')" type="date" :live="true" />
            <x-filament::button color="gray" wire:click="exportBudget" wire:loading.attr="disabled" wire:target="reportFilters.department,reportFilters.from,reportFilters.until,exportBudget" :disabled="filled($reportFilterError)">
                {{ __('Export to Excel') }}
            </x-filament::button>
        </div>
        <p class="scm-help">{{ __('The period filters the dates shown in this table. Remaining budget reflects all recorded usage.') }}</p>
        @if($reportFilterError && ! $errors->hasAny(['reportFilters.department', 'reportFilters.from', 'reportFilters.until']))
            <p role="alert">{{ $reportFilterError }}</p>
        @endif
        <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('Details of PR, SR, and SPD usage') }}" tabindex="0"><table><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Division') }}</th><th>{{ __('Formation') }}</th><th>{{ __('Type / document number') }}</th><th>{{ __('Project') }}</th><th>{{ __('Status') }}</th><th>{{ __('Document value') }}</th><th>{{ __('Actual spending') }}</th><th>{{ __('Commitment') }}</th></tr></thead><tbody>
            @forelse($reportEntries as $entry)<tr><td>{{ $entry['date']?->format('d/m/Y') ?? '–' }}<br>{{ $entry['date']?->format('m/Y') }}</td><td>{{ $entry['department'] }}</td><td>{{ $entry['account'] }}</td><td>{{ $entry['kind'] }} · {{ $entry['number'] }}@if($entry['related_number'])<br>{{ $entry['kind'] === 'SPD' ? 'LPJ' : 'PO' }} · {{ $entry['related_number'] }}@endif</td><td>{{ $entry['project'] ?: 'HO' }}</td><td>{{ $entry['status'] }}</td><td>{{ \App\Services\Scm\Decimal::money($entry['amount_minor'], $current->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($entry['realized_minor'], $current->currency) }}</td><td>{{ \App\Services\Scm\Decimal::money($entry['committed_minor'], $current->currency) }}</td></tr>
            @empty
                @unless($reportFilterError)<tr><td colspan="9">{{ __('No budget usage matches the selected filters.') }}</td></tr>@endunless
            @endforelse
        </tbody></table></div>
    </section>
    @endif
    @endif
</div>
</x-filament-panels::page>
