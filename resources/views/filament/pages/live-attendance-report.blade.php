<x-filament-panels::page>
    <div class="ik-hr space-y-6">
        {{-- Filter --}}
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs">
            <div class="grid gap-3 hr-report-filters items-end">
                <div>
                    <label for="report-start" class="block text-xs font-medium text-gray-600 mb-1">Dari Tanggal</label>
                    <input id="report-start" type="date" wire:model.live="startDate" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="report-end" class="block text-xs font-medium text-gray-600 mb-1">Sampai Tanggal</label>
                    <input id="report-end" type="date" wire:model.live="endDate" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="report-department" class="block text-xs font-medium text-gray-600 mb-1">Departemen</label>
                    <select id="report-department" wire:model.live="departmentId" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <option value="">Semua Departemen</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-status" class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                    <select id="report-status" wire:model.live="statusFilter" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <option value="all">Semua Status</option>
                        <option value="on_time">Tepat Waktu</option>
                        <option value="late">Terlambat (&gt; 09:00)</option>
                        <option value="out_of_radius">Di Luar Radius</option>
                        <option value="leave">Cuti / Izin</option>
                    </select>
                </div>
                <div>
                    <button type="button" wire:click="exportCsv" class="min-h-11 w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">
                        Export CSV / Excel
                    </button>
                </div>
            </div>
        </div>

        {{-- Ringkasan --}}
        <div class="grid gap-4 grid-cols-2 lg:grid-cols-5">
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Total Catatan</div>
                <div class="text-2xl font-bold text-gray-900">{{ $summary['total'] }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Tepat Waktu</div>
                <div class="text-2xl font-bold text-emerald-700">{{ $summary['on_time'] }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Terlambat (&gt; 09:00)</div>
                <div class="text-2xl font-bold text-red-600">{{ $summary['late'] }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Di Luar Radius</div>
                <div class="text-2xl font-bold text-amber-800">{{ $summary['out_of_radius'] }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Overtime Leave Earned</div>
                <div class="text-2xl font-bold text-blue-600">+{{ $summary['overtime_leave'] }}</div>
            </div>
        </div>

        {{-- Tabel Laporan --}}
        <div role="region" aria-label="Laporan kehadiran" tabindex="0" class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2.5 pr-4">Tanggal</th>
                        <th class="py-2.5 pr-4">Karyawan</th>
                        <th class="py-2.5 pr-4">Masuk</th>
                        <th class="py-2.5 pr-4">Pulang</th>
                        <th class="py-2.5 pr-4">Status</th>
                        <th class="py-2.5 pr-4">Lokasi</th>
                        <th class="py-2.5 pr-4">Overtime</th>
                        <th class="py-2.5 pr-4">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($logs as $row)
                        <tr class="{{ $row->status === 'late' ? 'bg-red-50/60' : '' }}">
                            <td class="py-2.5 pr-4 whitespace-nowrap">{{ $row->attendance_date->format('d M Y') }}</td>
                            <td class="py-2.5 pr-4">
                                <div class="font-medium text-gray-900">{{ $row->employee?->name }}</div>
                                <div class="text-xs text-gray-500">{{ $row->employee?->department?->name ?? '-' }}</div>
                            </td>
                            <td class="py-2.5 pr-4 whitespace-nowrap font-medium {{ $row->status === 'late' ? 'text-red-700' : 'text-gray-900' }}">
                                {{ $row->clock_in_at?->format('H:i') ?? '-' }}
                            </td>
                            <td class="py-2.5 pr-4 whitespace-nowrap">{{ $row->clock_out_at?->format('H:i') ?? '-' }}</td>
                            <td class="py-2.5 pr-4 whitespace-nowrap">
                                @if ($row->status === 'late')
                                    <span class="inline-flex rounded bg-red-600 px-2 py-0.5 text-xs font-medium text-white">Telat {{ $row->late_minutes }}m</span>
                                @elseif ($row->status === 'leave')
                                    <span class="inline-flex rounded bg-blue-600 px-2 py-0.5 text-xs font-medium text-white">Cuti/Izin</span>
                                @else
                                    <span class="inline-flex rounded bg-emerald-700 px-2 py-0.5 text-xs font-medium text-white">Tepat Waktu</span>
                                @endif
                            </td>
                            <td class="py-2.5 pr-4 text-xs">
                                <div>{{ $row->clockInLocation?->name ?? '-' }}</div>
                                @if (! $row->clock_in_within_radius)
                                    <span class="inline-flex rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-900">Di Luar Radius ({{ $row->clock_in_distance_meters }}m)</span>
                                @endif
                            </td>
                            <td class="py-2.5 pr-4 whitespace-nowrap text-xs">
                                @if ((int) $row->overtime_leave_earned > 0)
                                    <span class="inline-flex rounded bg-blue-600 px-2 py-0.5 font-medium text-white">+{{ $row->overtime_leave_earned }} Saldo</span>
                                @elseif ($row->overtime_minutes > 0)
                                    <span class="text-gray-600">{{ $row->overtime_minutes }}m</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="py-2.5 pr-4 text-xs text-gray-600">{{ $row->clock_in_note ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-gray-500">Belum ada data kehadiran pada rentang tanggal ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
