<div>
    <x-scm.approval-document :scm="\App\Services\Finance\RequestApprovals::canConfigure(auth()->user())" :travel="true" />
    @include('filament.pages.partials.travel-approval-settings')
</div>
