@if($record->approval_round)
<section class="scm-panel"><h2>{{ __('Riwayat persetujuan :type', ['type' => $record->need_type === 'PROJECT' ? 'Project' : 'HO']) }}</h2>
    @foreach($record->approvals->groupBy('round')->sortKeysDesc() as $round => $steps)
        <h3>{{ __((int) $round === (int) $record->approval_round ? 'Pengajuan :round (terakhir)' : 'Pengajuan :round', ['round' => $round]) }}</h3>
        @foreach($steps as $step)<p><strong>{{ __(\App\Services\Scm\Approvals::ROLE_LABELS[$step->role]) }}</strong>: {{ $step->signed_name ?? $step->user->name }} · {{ __(\App\Services\Scm\Approvals::STATUSES[$step->status]) }}{{ $step->acted_at ? ' · '.$step->acted_at->format('d/m/Y H:i') : '' }}@if($step->notes)<br>{{ $step->notes }}@endif</p>@endforeach
    @endforeach
    @if($next = app(\App\Services\Scm\Approvals::class)->next($record))<p role="status">{{ __('Menunggu :role oleh :name.', ['role' => __(\App\Services\Scm\Approvals::ROLE_LABELS[$next->role]), 'name' => $next->user->name]) }}</p>@endif
</section>
@endif
