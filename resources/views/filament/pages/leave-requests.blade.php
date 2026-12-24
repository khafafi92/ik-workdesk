<x-filament-panels::page>
    <div class="ik-hr space-y-6">
        {{-- Saldo Cuti --}}
        @if ($employee && $balances->isNotEmpty())
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($balances as $balance)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs">
                        <div class="text-xs font-medium text-gray-500">{{ $balance->leaveType->name }} ({{ $balance->year }})</div>
                        <div class="mt-1 text-2xl font-bold text-gray-900">{{ rtrim(rtrim(number_format($balance->remaining(), 1), '0'), '.') }} hari</div>
                        <div class="mt-1 text-xs text-gray-500">Kuota: {{ $balance->quota }} | Terpakai: {{ $balance->used }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Approval Inbox (Atasan / HR) --}}
        @if ($pendingApprovals->isNotEmpty())
            <div class="rounded-xl border border-blue-200 bg-white p-5 shadow-xs space-y-4">
                <h2 class="text-base font-semibold text-gray-900">Menunggu Persetujuan Anda ({{ $pendingApprovals->count() }})</h2>
                <div class="space-y-3">
                    @foreach ($pendingApprovals as $req)
                        <div class="rounded-lg border border-gray-200 p-4 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <div class="font-semibold text-gray-900">{{ $req->employee->name }} <span class="text-xs font-normal text-gray-500">({{ $req->employee->department?->name ?? '-' }})</span></div>
                                    <div class="text-sm text-gray-700">
                                        <strong>{{ $req->leaveType->name }}</strong> • {{ $req->start_date->format('d M Y') }} – {{ $req->end_date->format('d M Y') }} ({{ $req->total_days }} hari kerja)
                                    </div>
                                    <p class="mt-1 text-xs text-gray-600">Alasan: {{ $req->reason }}</p>
                                </div>
                                <span class="rounded bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-900">
                                    {{ $req->status === 'pending_supervisor' ? 'Tahap 1: Atasan' : 'Tahap 2: HR' }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <input
                                    type="text"
                                    wire:model="decisionNotes.{{ $req->id }}"
                                    aria-label="Catatan keputusan untuk {{ $req->employee->name }}"
                                    placeholder="Catatan (wajib jika menolak)"
                                    class="min-h-11 flex-1 min-w-48 rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                >
                                <button type="button" wire:click="approveRequest({{ $req->id }})" class="min-h-11 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">
                                    Setujui
                                </button>
                                <button type="button" wire:click="rejectRequest({{ $req->id }})" class="min-h-11 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">
                                    Tolak
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Form Pengajuan Cuti --}}
        @if ($employee)
            <div class="grid gap-6 lg:grid-cols-2">
                <form wire:submit="submit" class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs space-y-4">
                    <h2 class="text-base font-semibold text-gray-900">Ajukan Cuti / Izin</h2>
                    <div>
                        <label for="leave-type" class="block text-sm font-medium text-gray-700 mb-1">Jenis Cuti / Izin</label>
                        <select id="leave-type" wire:model="leaveTypeId" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            @foreach ($leaveTypes as $type)
                                <option value="{{ $type->id }}">{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid gap-3 hr-date-range">
                        <div>
                            <label for="leave-start" class="block text-sm font-medium text-gray-700 mb-1">Tanggal Mulai</label>
                            <input id="leave-start" type="date" wire:model="startDate" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="leave-end" class="block text-sm font-medium text-gray-700 mb-1">Tanggal Selesai</label>
                            <input id="leave-end" type="date" wire:model="endDate" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        </div>
                    </div>
                    <div>
                        <label for="leave-reason" class="block text-sm font-medium text-gray-700 mb-1">Alasan</label>
                        <textarea id="leave-reason" wire:model="reason" rows="3" placeholder="Tuliskan alasan cuti atau izin" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
                        @error('reason') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="leave-attachment" class="block text-sm font-medium text-gray-700 mb-1">Lampiran (Surat Dokter, dll.)</label>
                        <input id="leave-attachment" type="file" wire:model="attachment" class="block w-full text-sm text-gray-700 file:min-h-11 file:rounded-lg file:bg-gray-100 file:px-3">
                    </div>
                    <button type="submit" class="min-h-11 w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
                        Kirim Pengajuan
                    </button>
                </form>

                {{-- Riwayat Pengajuan Saya --}}
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs space-y-3">
                    <h2 class="text-base font-semibold text-gray-900">Riwayat Pengajuan Saya</h2>
                    <div class="space-y-2.5">
                        @forelse ($myRequests as $item)
                            <div class="rounded-lg border border-gray-100 p-3 text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <strong>{{ $item->leaveType->name }}</strong>
                                    @if ($item->status === 'approved')
                                        <span class="rounded bg-emerald-700 px-2 py-0.5 text-xs font-medium text-white">Disetujui</span>
                                    @elseif ($item->status === 'rejected')
                                        <span class="rounded bg-red-600 px-2 py-0.5 text-xs font-medium text-white">Ditolak</span>
                                    @elseif ($item->status === 'pending_supervisor')
                                        <span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">Menunggu Atasan</span>
                                    @else
                                        <span class="rounded bg-blue-600 px-2 py-0.5 text-xs font-medium text-white">Menunggu HR</span>
                                    @endif
                                </div>
                                <div class="text-xs text-gray-600 mt-1">
                                    {{ $item->start_date->format('d M Y') }} – {{ $item->end_date->format('d M Y') }} ({{ $item->total_days }} hari)
                                </div>
                                <div class="text-xs text-gray-500 mt-1">{{ $item->reason }}</div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Belum ada pengajuan cuti/izin.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
