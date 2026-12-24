<x-filament-panels::page>
    <div
        class="ik-hr space-y-6"
        x-data="{
            step: 'home',
            mode: 'clockIn',
            clockText: '',
            locating: false,
            submitting: false,
            cameraActive: false,
            cameraError: '',
            countdownText: '',
            stream: null,
            previewUrl: '',
            initClock() {
                const tick = () => {
                    const now = new Date()
                    this.clockText = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false })
                }
                tick()
                setInterval(tick, 1000)
            },
            detectGps() {
                if (! navigator.geolocation) {
                    $wire.setGpsError('Browser tidak mendukung GPS.')
                    return
                }
                this.locating = true
                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        this.locating = false
                        $wire.setCoordinates(pos.coords.latitude, pos.coords.longitude)
                    },
                    (err) => {
                        this.locating = false
                        $wire.setGpsError('Gagal mengambil lokasi GPS (' + err.message + '). Pastikan izin lokasi aktif.')
                    },
                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                )
            },
            startFlow(actionMode) {
                this.mode = actionMode
                this.step = 'location'
                this.cameraError = ''
                this.previewUrl = ''
                this.detectGps()
            },
            cancelFlow() {
                this.stopCamera()
                this.step = 'home'
                this.submitting = false
                this.countdownText = ''
            },
            async goToCameraAndAutoCapture() {
                if (this.submitting) return
                this.step = 'camera'
                this.cameraError = ''
                this.countdownText = 'Menyalakan kamera...'

                if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) {
                    this.cameraError = 'Browser tidak mendukung kamera langsung. Gunakan tombol pilih foto di bawah.'
                    this.countdownText = ''
                    return
                }

                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                        audio: false,
                    })
                    this.cameraActive = true
                    this.$nextTick(() => {
                        const video = this.$refs.video
                        if (! video) return
                        video.srcObject = this.stream

                        const waitForFrame = () => {
                            if (this.step !== 'camera') return
                            if (video.videoWidth > 0 && video.readyState >= 2) {
                                this.countdownText = 'Mengambil foto otomatis...'
                                setTimeout(() => {
                                    if (this.step === 'camera' && ! this.submitting) {
                                        this.captureAndSubmit()
                                    }
                                }, 900)
                            } else {
                                requestAnimationFrame(waitForFrame)
                            }
                        }
                        requestAnimationFrame(waitForFrame)
                    })
                } catch (err) {
                    this.cameraError = 'Gagal membuka kamera (' + err.message + '). Pastikan izin kamera aktif.'
                    this.countdownText = ''
                }
            },
            async captureAndSubmit() {
                if (this.submitting) return
                this.submitting = true
                this.countdownText = 'Menyimpan absensi...'
                try {
                    const video = this.$refs.video
                    const canvas = this.$refs.canvas
                    if (video && canvas && video.videoWidth) {
                        canvas.width = video.videoWidth
                        canvas.height = video.videoHeight
                        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height)
                        const dataUrl = canvas.toDataURL('image/jpeg', 0.82)
                        this.previewUrl = dataUrl
                        await $wire.set('capturedPhotoData', dataUrl)
                    }
                    this.stopCamera()
                    await $wire[this.mode]()
                } finally {
                    this.submitting = false
                    this.countdownText = ''
                }
            },
            async submitFallbackPhoto() {
                if (this.submitting) return
                this.submitting = true
                try {
                    await $wire[this.mode]()
                } finally {
                    this.submitting = false
                }
            },
            stopCamera() {
                if (this.stream) {
                    this.stream.getTracks().forEach((t) => t.stop())
                    this.stream = null
                }
                this.cameraActive = false
            },
            onAttendanceRecorded() {
                this.stopCamera()
                this.previewUrl = ''
                this.cameraError = ''
                this.countdownText = ''
                this.submitting = false
                this.step = 'home'
            }
        }"
        x-init="initClock(); detectGps()"
        x-on:attendance-recorded.window="onAttendanceRecorded()"
    >
        @if (! $employee)
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                Akun Anda belum terhubung ke data <strong>Employee</strong>. Hubungi HR untuk menghubungkan akun ke profil karyawan agar bisa melakukan absensi.
            </div>
        @else
            {{-- LAYAR UTAMA --}}
            <div x-show="step === 'home'" class="space-y-6">
                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs space-y-4">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900">{{ $employee->name }}</h2>
                                <p class="text-sm text-gray-600">
                                    Shift: <strong>{{ $shift->name }}</strong>
                                </p>
                            </div>
                            <div class="text-right">
                                <div class="text-2xl font-bold tabular-nums text-gray-900" x-text="clockText"></div>
                                <div class="text-xs text-gray-500">{{ now()->translatedFormat('D, d M Y') }}</div>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-3 pt-2">
                            @if (! $todayLog || $todayLog->clock_in_at === null)
                                <button
                                    type="button"
                                    x-on:click="startFlow('clockIn')"
                                    class="min-h-12 flex-1 rounded-xl bg-blue-600 px-5 py-3 text-base font-semibold text-white hover:bg-blue-700"
                                >
                                    Clock In
                                </button>
                            @elseif ($todayLog->clock_out_at === null)
                                <button
                                    type="button"
                                    x-on:click="startFlow('clockOut')"
                                    class="min-h-12 flex-1 rounded-xl bg-emerald-700 px-5 py-3 text-base font-semibold text-white hover:bg-emerald-800"
                                >
                                    Clock Out
                                </button>
                            @else
                                <div class="w-full rounded-xl bg-gray-100 px-4 py-3 text-center text-sm font-medium text-gray-700">
                                    Absensi hari ini sudah lengkap (Masuk {{ $todayLog->clock_in_at->format('H:i') }} — Pulang {{ $todayLog->clock_out_at->format('H:i') }}).
                                </div>
                            @endif

                            @if ($todayLog && app()->environment('local') && auth()->user()?->isSystemAdministrator())
                                <button
                                    type="button"
                                    wire:click="resetTodayForTesting"
                                    class="min-h-11 rounded-xl border border-red-300 bg-red-50 px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-100"
                                >
                                    Reset Test Hari Ini
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- Ringkasan Hari Ini --}}
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs space-y-3">
                        <h3 class="text-base font-semibold text-gray-900">Status Kehadiran Hari Ini</h3>
                        @if ($todayLog)
                            <dl class="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <dt class="text-gray-500">Jam Masuk</dt>
                                    <dd class="font-semibold text-gray-900">{{ $todayLog->clock_in_at?->format('H:i:s') ?? '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Status</dt>
                                    <dd>
                                        @if ($todayLog->status === 'late')
                                            <span class="inline-flex rounded-md bg-red-600 px-2.5 py-0.5 text-xs font-semibold text-white">
                                                Terlambat ({{ $todayLog->late_minutes }} mnt)
                                            </span>
                                        @elseif ($todayLog->status === 'leave')
                                            <span class="inline-flex rounded-md bg-blue-600 px-2.5 py-0.5 text-xs font-semibold text-white">Cuti / Izin</span>
                                        @else
                                            <span class="inline-flex rounded-md bg-emerald-700 px-2.5 py-0.5 text-xs font-semibold text-white">Tepat Waktu</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Target Jam Pulang</dt>
                                    <dd class="font-medium text-gray-900">{{ $todayLog->expected_clock_out_at?->format('H:i') ?? '-' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Jam Pulang</dt>
                                    <dd class="font-semibold text-gray-900">{{ $todayLog->clock_out_at?->format('H:i:s') ?? '-' }}</dd>
                                </div>
                            </dl>
                            @if ((int) $todayLog->overtime_leave_earned > 0)
                                <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs font-medium text-emerald-900">
                                    Lembur ≥ 5 jam tercapai: +{{ $todayLog->overtime_leave_earned }} saldo Overtime Leave ditambahkan.
                                </div>
                            @endif
                        @else
                            <p class="text-sm text-gray-600">Belum ada catatan absensi hari ini.</p>
                        @endif
                    </div>
                </div>

                {{-- Riwayat 7 Hari Terakhir --}}
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs">
                    <h3 class="text-base font-semibold text-gray-900 mb-3">Riwayat 7 Hari Terakhir</h3>
                <div class="overflow-x-auto" role="region" aria-label="Riwayat 7 hari terakhir" tabindex="0">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <tr>
                                    <th class="py-2 pr-4">Tanggal</th>
                                    <th class="py-2 pr-4">Masuk</th>
                                    <th class="py-2 pr-4">Pulang</th>
                                    <th class="py-2 pr-4">Status</th>
                                    <th class="py-2 pr-4">Lokasi / Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($recentLogs as $item)
                                    <tr>
                                        <td class="py-2.5 pr-4 whitespace-nowrap">{{ $item->attendance_date->format('d M Y') }}</td>
                                        <td class="py-2.5 pr-4 whitespace-nowrap">{{ $item->clock_in_at?->format('H:i') ?? '-' }}</td>
                                        <td class="py-2.5 pr-4 whitespace-nowrap">{{ $item->clock_out_at?->format('H:i') ?? '-' }}</td>
                                        <td class="py-2.5 pr-4 whitespace-nowrap">
                                            @if ($item->status === 'late')
                                                <span class="inline-flex rounded bg-red-600 px-2 py-0.5 text-xs font-medium text-white">Telat {{ $item->late_minutes }}m</span>
                                            @elseif ($item->status === 'leave')
                                                <span class="inline-flex rounded bg-blue-600 px-2 py-0.5 text-xs font-medium text-white">Cuti/Izin</span>
                                            @else
                                                <span class="inline-flex rounded bg-emerald-700 px-2 py-0.5 text-xs font-medium text-white">Tepat Waktu</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 pr-4 text-xs text-gray-600">
                                            {{ $item->clockInLocation?->name ?? '-' }}
                                            @if (! $item->clock_in_within_radius)
                                                <span class="text-amber-700 font-medium">(Di luar radius)</span>
                                            @endif
                                            @if ($item->clock_in_note)
                                                — {{ $item->clock_in_note }}
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-4 text-center text-gray-500">Belum ada riwayat absensi.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- STEP 1: POSISI, KOORDINAT & JAM --}}
            <div x-show="step === 'location'" x-cloak class="mx-auto max-w-lg rounded-xl border border-gray-200 bg-white p-5 shadow-xs space-y-5">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-blue-600" x-text="mode === 'clockIn' ? 'Clock In — Langkah 1/2' : 'Clock Out — Langkah 1/2'"></div>
                        <h2 class="text-lg font-semibold text-gray-900">Konfirmasi Posisi &amp; Jam</h2>
                    </div>
                    <div class="text-right">
                        <div class="text-2xl font-bold tabular-nums text-gray-900" x-text="clockText"></div>
                        <div class="text-xs text-gray-500">{{ now()->translatedFormat('d M Y') }}</div>
                    </div>
                </div>

                <div class="rounded-lg border p-4 text-sm space-y-2 {{ $geo['within_radius'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold">Koordinat GPS</span>
                        <button type="button" x-on:click="detectGps()" class="min-h-11 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-800">
                            <span x-show="! locating">Refresh GPS</span>
                            <span x-show="locating" x-cloak>Mencari...</span>
                        </button>
                    </div>
                    <div class="font-mono text-xs">
                        @if ($latitude !== null && $longitude !== null)
                            {{ number_format($latitude, 6) }}, {{ number_format($longitude, 6) }}
                        @else
                            Menunggu koordinat GPS...
                        @endif
                    </div>
                    <div class="text-xs pt-1">
                        @if ($latitude !== null && $longitude !== null)
                            @if ($geo['location']?->is_flexible)
                                <strong>Flexible Location</strong> — Bebas radius diizinkan.
                            @elseif ($geo['within_radius'])
                                <strong>Dalam Radius:</strong> {{ $geo['location']?->name }} ({{ $geo['distance_meters'] }} m / maks {{ $geo['location']?->radius_meters }} m)
                            @else
                                <strong>Di Luar Radius:</strong> {{ $geo['location']?->name ?? 'Lokasi tidak ditemukan' }}
                                @if ($geo['distance_meters'] !== null)
                                    ({{ $geo['distance_meters'] }} m / maks {{ $geo['location']?->radius_meters }} m)
                                @endif
                            @endif
                        @endif
                    </div>
                    @if ($gpsError)
                        <p class="text-xs font-medium text-red-700">{{ $gpsError }}</p>
                    @endif
                </div>

                <div>
                    <label for="attendance-note" class="block text-sm font-medium text-gray-700 mb-1">
                        Catatan @if (! $geo['within_radius']) <span class="text-red-600">* (Wajib karena di luar radius)</span> @endif
                    </label>
                    <textarea
                        id="attendance-note"
                        wire:model.live="note"
                        rows="2"
                        placeholder="Contoh: Di luar jangkauan / GPS error"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:border-blue-600 focus:outline-none"
                    ></textarea>
                </div>

                <div class="flex gap-3">
                    <button
                        type="button"
                        x-on:click="cancelFlow()"
                        class="min-h-12 rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        x-on:click="goToCameraAndAutoCapture()"
                        @disabled(! $geo['within_radius'] && mb_strlen(trim($note)) < 3)
                        class="min-h-12 flex-1 rounded-xl bg-blue-600 px-5 py-3 text-base font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                    >
                        Next → Ambil Foto
                    </button>
                </div>
            </div>

            {{-- STEP 2: KAMERA OTOMATIS FOTO --}}
            <div x-show="step === 'camera'" x-cloak class="mx-auto max-w-lg rounded-xl border border-gray-200 bg-white p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-blue-600" x-text="mode === 'clockIn' ? 'Clock In — Langkah 2/2' : 'Clock Out — Langkah 2/2'"></div>
                        <h2 class="text-lg font-semibold text-gray-900">Verifikasi Foto Selfie</h2>
                    </div>
                    <span class="text-xs font-medium text-blue-700" x-text="countdownText"></span>
                </div>

                <div x-show="cameraActive" class="overflow-hidden rounded-xl border border-gray-300 bg-black" wire:ignore>
                    <video x-ref="video" autoplay playsinline muted class="w-full max-h-80 object-cover -scale-x-100"></video>
                </div>
                <canvas x-ref="canvas" class="hidden"></canvas>

                <div x-show="previewUrl" class="overflow-hidden rounded-xl border border-emerald-300">
                    <img :src="previewUrl" alt="Hasil foto absensi" class="w-full max-h-80 object-cover">
                </div>

                <p x-show="cameraError" x-text="cameraError" class="text-xs font-medium text-amber-700"></p>

                <div x-show="cameraError" class="space-y-2">
                    <label for="attendance-photo-fallback">Foto absensi</label>
                    <input
                        id="attendance-photo-fallback"
                        type="file"
                        accept="image/*"
                        capture="user"
                        wire:model="photo"
                        class="block w-full text-xs text-gray-600 file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-xs file:font-medium file:text-gray-800"
                    >
                    <button
                        type="button"
                        x-on:click="submitFallbackPhoto()"
                        x-bind:disabled="submitting"
                        class="min-h-12 w-full rounded-xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700"
                    >
                        Kirim Absensi
                    </button>
                </div>

                <div class="flex gap-3">
                    <button
                        type="button"
                        x-on:click="cancelFlow()"
                        x-bind:disabled="submitting"
                        class="min-h-11 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        x-show="cameraActive && ! submitting"
                        x-on:click="captureAndSubmit()"
                        class="min-h-11 flex-1 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800"
                    >
                        Ambil Foto Sekarang
                    </button>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
