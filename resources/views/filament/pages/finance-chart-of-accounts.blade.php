<x-filament-panels::page>
    @vite('resources/css/scm.css')
    <div class="scm-workspace">
        @if($errors->any())<div class="scm-error" role="alert"><h2>{{ __('Check the chart of accounts') }}</h2><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <p role="status" wire:loading.delay>{{ __('Loading or storing COA data...') }}</p>
        @if($missing)
            <section class="scm-panel"><p role="alert">{{ __('The Administrator needs to run migration.') }}</p></section>
        @elseif($loadError)
            <section class="scm-panel"><p role="alert">{{ __('COA data has not been loaded. Retry or contact administrator.') }}</p><button type="button" wire:click="$refresh">{{ __('Try again') }}</button></section>
        @else
            <section class="scm-panel ik-list-section">
                <header class="scm-heading">
                    <div><h2>Master COA</h2><p>{{ __('Manage account codes for each company.') }}</p></div>
                    <div class="scm-actions">
                        <button type="button" wire:click="exportCoa" wire:loading.attr="disabled" wire:target="exportCoa">{{ __('Export Excel') }}</button>
                        <x-filament::button type="button" wire:click="newAccount">{{ __('Add COA') }}</x-filament::button>
                    </div>
                </header>
                @php($companies = array_keys(config('scm.companies', [])))
                @php($totalAccounts = array_sum($companyCounts))
                <div class="scm-entity-switcher" role="group" aria-label="{{ __('Select COA entity') }}">
                    <button type="button" wire:click="selectCompany('')" aria-pressed="{{ $companyFilter === '' ? 'true' : 'false' }}">
                        {{ __('All companies') }} ({{ $totalAccounts }})
                    </button>
                    @foreach($companies as $companyCode)
                        <button type="button" wire:click="selectCompany('{{ $companyCode }}')" aria-pressed="{{ $companyFilter === $companyCode ? 'true' : 'false' }}">
                            {{ $companyCode }} ({{ $companyCounts[$companyCode] ?? 0 }})
                        </button>
                    @endforeach
                </div>
                <div class="ik-list-toolbar">
                    <x-scm.field model="search" type="search" label="{{ __('Find an account code or name') }}" :live="true" />
                </div>
                <div class="scm-scroll ik-list-table" role="region" aria-label="{{ __('COA List') }}" tabindex="0"><table><thead><tr><th scope="col">{{ __('Company') }}</th><th scope="col">Kode COA</th><th scope="col">{{ __('Account name') }}</th><th scope="col">{{ __('Parent') }}</th><th scope="col">{{ __('Level') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Action') }}</th></tr></thead><tbody>
                    @forelse($accounts as $row)
                        <tr wire:key="coa-{{ $row->id }}">
                            <td>{{ $row->company }}</td>
                            <td><span class="ik-board-task-no">{{ $row->code }}</span></td>
                            <td>{{ $row->name }}</td>
                            <td>{{ $row->parent ? $row->parent->code.' · '.$row->parent->name : __('Parent account') }}</td>
                            <td>{{ $row->parent ? ($row->parent->parent ? 3 : 2) : 1 }}</td>
                            <td class="ik-list-state" data-state="{{ $row->is_active ? 'done' : 'neutral' }}">{{ $row->is_active ? __('Active') : __('Inactive') }}</td>
                            <td><button type="button" wire:click="editAccount({{ $row->id }})">{{ __('Edit') }} {{ $row->code }}</button></td>
                        </tr>
                    @empty<tr><td colspan="7">{{ $companyFilter !== '' ? __('No COA yet for :company. Add an account in the form below.', ['company' => $companyFilter]) : __('No suitable COAs yet, add accounts to the Finance list.') }}</td></tr>@endforelse
                </tbody></table></div>{{ $accounts->links() }}
            </section>
            <section class="scm-panel ik-record-panel"><h2>{{ $accountId ? 'Edit COA' : __('Add COA') }}</h2>
                <form wire:submit="saveAccount"><fieldset wire:loading.attr="disabled" wire:target="saveAccount"><legend>{{ __('Account data') }}</legend><div class="scm-grid">
                    <x-scm.select model="account.company" label="{{ __('Company') }}" :options="collect(config('scm.companies'))->mapWithKeys(fn ($item, $code) => [$code => $code])->all()" placeholder="{{ __('Select entity (KPMOG / APCA)') }}" :live="true" required />
                    <x-scm.field model="account.code" label="Kode COA" required />
                    <x-scm.field model="account.name" label="{{ __('Account name') }}" required />
                    <x-scm.select model="account.parent_id" label="{{ __('Parent account') }}" placeholder="{{ __('No parent (level 1)') }}" :options="$parents->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name])->all()" help="{{ __('Leave blank for a top-level account. You can use accounts at any of the three levels.') }}" />
                    <x-scm.check model="account.is_active" label="{{ __('Active account') }}" />
                </div><div class="scm-actions"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveAccount">{{ __('Save COA') }}</x-filament::button>@if($accountId)<button type="button" wire:click="newAccount">{{ __('Cancel edit') }}</button>@endif</div></fieldset></form>
            </section>
            <section class="scm-panel ik-record-panel">
                <header class="scm-heading">
                    <div><h2>{{ __('Import COA') }}</h2><p>{{ __('Upload an Excel or CSV file with columns: Company, Kode COA, Account Name, Parent Code, Account Type, Active.') }}</p></div>
                    <button type="button" wire:click="downloadImportTemplate" wire:loading.attr="disabled" wire:target="downloadImportTemplate">{{ __('Download template') }}</button>
                </header>
                @if($importSummary)
                    <div class="scm-doc-card" role="status">
                        <p>
                            {{ __('Import result:') }}
                            {{ $importSummary['created'] }} {{ __('created') }},
                            {{ $importSummary['skippedExisting'] }} {{ __('existing skipped') }},
                            {{ $importSummary['skippedDuplicate'] }} {{ __('duplicates skipped') }},
                            {{ $importSummary['skippedInvalid'] }} {{ __('invalid skipped') }}.
                        </p>
                        @if(! empty($importSummary['messages']))
                            <ul>
                                @foreach(array_slice($importSummary['messages'], 0, 20) as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
                <form wire:submit="importCoa">
                    <fieldset wire:loading.attr="disabled" wire:target="importCoa,importFile">
                        <legend>{{ __('Import file') }}</legend>
                        <div class="scm-grid">
                            <x-scm.select model="importCompany" label="{{ __('Target entity (optional)') }}" :options="collect(config('scm.companies'))->mapWithKeys(fn ($item, $code) => [$code => $code])->all()" placeholder="{{ __('Use Company column from file') }}" help="{{ __('Select KPMOG or APCA to restrict import to that entity, or leave blank to read the Company column per row.') }}" />
                            <div class="scm-field">
                                <label for="scm-importFile">{{ __('COA file (.xlsx, .xls, .csv)') }} *</label>
                                <input id="scm-importFile" type="file" wire:model="importFile" accept=".xlsx,.xls,.csv" required />
                            </div>
                        </div>
                        <div class="scm-actions">
                            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="importCoa,importFile">{{ __('Import COA') }}</x-filament::button>
                        </div>
                    </fieldset>
                </form>
            </section>
        @endif
    </div>
</x-filament-panels::page>
