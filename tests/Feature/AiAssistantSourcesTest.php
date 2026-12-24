<?php

namespace Tests\Feature;

use App\Filament\Pages\AiAssistantChat;
use App\Filament\Pages\AiAssistantSettingsPage;
use App\Filament\Pages\AiAssistantSourcesPage;
use App\Jobs\RecognizeAiAssistantSource;
use App\Models\AiAssistantMessage;
use App\Models\AiAssistantSettings;
use App\Models\AiAssistantSource;
use App\Models\User;
use App\Services\AiAssistantSourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiAssistantSourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_status_and_retries_are_private_and_deleted_sources_stay_deleted(): void
    {
        Storage::fake('local');
        Queue::fake();
        config(['services.tanya_aku_ocr.enabled' => true]);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->configureProvider();
        $service = app(AiAssistantSourceService::class);
        $source = $service->saveFile($owner, new UploadedFile(base_path('tests/Fixtures/tanya-aku/scanned-sop.pdf'), 'Pindai.pdf', test: true), '');
        Queue::assertPushedOn('tanya-aku-ocr', RecognizeAiAssistantSource::class);
        $this->assertSame('pending', $source->ocr_status);
        $this->assertSame([], $service->findExcerpts($owner, 'Pindai'));
        Livewire::actingAs($other)->test(AiAssistantChat::class)->assertDontSee('sedang membaca PDF Anda');
        Livewire::actingAs($owner)->test(AiAssistantChat::class)->assertSee('sedang membaca PDF Anda')
            ->assertSet('answerSource', 'model');
        $job = new RecognizeAiAssistantSource($source->id);
        $job->failed(null);
        Livewire::actingAs($owner)->test(AiAssistantChat::class)->assertSee('gagal membaca PDF Anda');
        Livewire::actingAs($other)->test(AiAssistantSourcesPage::class)
            ->call('retryOcr', $source->id)->assertNotFound();
        Livewire::actingAs($owner)->test(AiAssistantSourcesPage::class)
            ->assertSee('PDF gagal dibaca')->call('retryOcr', $source->id)->assertSee('Menunggu hasil')
            ->call('retryOcr', $source->id);
        Queue::assertPushed(RecognizeAiAssistantSource::class, 2);
        $service->delete($owner, $source->id);
        app()->call([$job, 'handle']);
        $this->assertDatabaseCount('ai_assistant_source_chunks', 0);
    }

    public static function scannedDocuments(): array
    {
        return [
            'scan' => ['scanned-sop.pdf'],
            'digital heading above a scan' => ['mixed-sop.pdf'],
        ];
    }

    #[DataProvider('scannedDocuments')]
    public function test_real_ocr_worker_finds_the_last_scanned_page_and_preserves_the_original_pdf(string $filename): void
    {
        if (! getenv('TANYA_AKU_TEST_OCR')) {
            $this->markTestSkipped('Set TANYA_AKU_TEST_OCR=1 to exercise the installed OCR container.');
        }
        config(['services.tanya_aku_ocr.enabled' => true]);
        Storage::fake('local');
        $owner = User::factory()->create();
        $service = app(AiAssistantSourceService::class);
        $original = base_path('tests/Fixtures/tanya-aku/'.$filename);
        $source = $service->saveFile($owner, new UploadedFile($original, 'Petunjuk.pdf', test: true), '');
        $this->assertSame('pending', $source->ocr_status);
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'tanya-aku-ocr', '--once' => true, '--sleep' => 0]);
        $this->assertNull($source->refresh()->ocr_status, Artisan::output());
        $this->assertSame(hash_file('sha256', $original), hash_file('sha256', Storage::disk('local')->path($source->file_path)));
        if ($filename === 'mixed-sop.pdf') {
            $this->assertStringContainsString('SOP-GD-42', $service->findExcerpts($owner, 'Kode dokumen asli')[0]['text']);
        }
        $this->configureProvider();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/v1/chat/completions' => Http::response($this->response('Setiap Kamis [S1].'))]);
        Livewire::actingAs($owner)->test(AiAssistantChat::class)
            ->set('answerSource', 'personal')->set('question', 'Kapan pemeriksaan katup darurat?')
            ->call('send')->assertHasNoErrors()->assertSee('Halaman 2')->assertSee('Kamis');
        $reply = AiAssistantMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(2, $reply->source_references['S1']['page']);
        $this->assertStringContainsString('Kamis', $reply->source_quotes['S1']);
    }

    public function test_uploaded_sources_are_private_to_the_owner_and_deleted_with_their_file(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $text = 'Batas persetujuan pengadaan adalah Rp 75 juta.';

        Livewire::actingAs($owner)->test(AiAssistantSourcesPage::class)
            ->set('document', UploadedFile::fake()->createWithContent('Aturan Pengadaan.pdf', $this->pdf($text)))
            ->call('saveSource')
            ->assertHasNoErrors()
            ->assertSee('Aturan Pengadaan.pdf');

        $source = AiAssistantSource::query()->sole();
        $this->assertSame($owner->id, $source->user_id);
        $this->assertStringContainsString($text, $source->content);
        $this->assertStringNotContainsString($text, DB::table('ai_assistant_sources')->value('content'));
        $this->assertStringStartsWith("ai-assistant-sources/{$owner->id}/", $source->file_path);
        Storage::disk('local')->assertExists($source->file_path);

        $url = route('ai-assistant.source.download', $source);
        $this->actingAs($owner)->get($url)->assertOk()->assertDownload('Aturan Pengadaan.pdf');
        $this->actingAs($admin)->get($url)->assertNotFound();
        Livewire::actingAs($admin)->test(AiAssistantSourcesPage::class)
            ->assertDontSee('Aturan Pengadaan.pdf')
            ->call('deleteSource', $source->id)
            ->assertNotFound();

        Livewire::actingAs($owner)->test(AiAssistantSourcesPage::class)
            ->call('deleteSource', $source->id)
            ->assertSee('Belum ada sumber.');
        $this->assertModelMissing($source);
        Storage::disk('local')->assertMissing($source->file_path);
        $this->actingAs($owner)->get($url)->assertNotFound();
    }

    public function test_reference_text_can_be_saved_and_an_unreadable_file_is_removed(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $page = Livewire::actingAs($owner)->test(AiAssistantSourcesPage::class)
            ->set('sourceType', 'text')
            ->set('sourceTitle', 'Aturan Cuti')
            ->set('referenceText', 'Cuti tahunan terdiri dari dua belas hari kerja.')
            ->call('saveSource')
            ->assertHasNoErrors()
            ->assertSee('Aturan Cuti');

        $this->actingAs($owner)->get(route('ai-assistant.source.download', AiAssistantSource::query()->sole()))
            ->assertDownload('aturan-cuti.txt');

        $page->set('sourceType', 'file')
            ->set('document', UploadedFile::fake()->createWithContent('Pindai.pdf', $this->pdf('')))
            ->call('saveSource')
            ->assertHasErrors('document')
            ->assertSee('Teks sumber tidak dapat dibaca.');
        $this->assertDatabaseCount('ai_assistant_sources', 1);
        $this->assertSame([], Storage::disk('local')->allFiles('ai-assistant-sources'));
    }

    public function test_opt_in_sends_matching_owned_excerpts_and_model_mode_omits_source_history(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->configureProvider();
        $service = app(AiAssistantSourceService::class);
        $mine = $service->saveText($user, 'Panduan lembur', 'Lembur disetujui Bagian Operasional dengan tanda OT-ABC.');
        $service->saveText($other, 'Panduan lembur', 'Lembur disetujui dengan tanda RAHASIA-AKUN-LAIN.');
        $service->saveText($user, 'Peminjaman kendaraan', 'Kunci tersimpan di tempat KENDARAAN-ABC.');

        Http::preventStrayRequests();
        Http::fake(['api.openai.com/v1/chat/completions' => Http::sequence()
            ->push($this->response('Gunakan kode OT-ABC [S1].'))
            ->push($this->response('Contoh jawaban umum.'))]);

        $page = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->assertSet('answerSource', 'model')
            ->set('answerSource', 'personal')
            ->set('question', 'Siapa yang menyetujui lembur?')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Sumber yang dikirim')
            ->assertSee('Panduan lembur')
            ->assertSee(route('ai-assistant.source.download', $mine));

        $page->set('answerSource', 'model')
            ->set('question', 'Jelaskan siklus air')
            ->call('send')
            ->assertHasNoErrors();

        [$grounded, $ordinary] = Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->all();
        $sources = json_decode($grounded['messages'][1]['content'], true)['sources'];
        $this->assertSame(['S1'], array_keys($sources));
        $this->assertStringContainsString('OT-ABC', $sources['S1']['text']);
        $this->assertSame('gpt-4o-mini', $grounded['model']);
        $this->assertSame(['role' => 'user', 'content' => 'Jelaskan siklus air'], $ordinary['messages'][1]);
        $this->assertCount(2, $ordinary['messages']);
        $this->assertDatabaseCount('ai_assistant_messages', 4);
        $this->assertSame($mine->id, AiAssistantMessage::query()->where('role', 'assistant')
            ->oldest('id')->firstOrFail()->source_references['S1']['id']);
    }

    public function test_no_match_and_a_disabled_provider_do_not_send_documents(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->configureProvider();
        app(AiAssistantSourceService::class)->saveText($user, 'Peraturan cuti', 'Cuti tahunan diberikan dua belas hari kerja.');

        Http::preventStrayRequests();
        Http::fake(['api.openai.com/v1/chat/completions' => Http::response($this->response('Jawaban model.'))]);

        Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('answerSource', 'personal')
            ->set('question', 'Berapa batas pengadaan?')
            ->call('send')
            ->assertHasErrors('question')
            ->assertSee('belum menemukan sumber yang relevan')
            ->assertSet('question', 'Berapa batas pengadaan?');
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_assistant_threads', 0);

        Livewire::actingAs($admin)->test(AiAssistantSettingsPage::class)
            ->set('allowsPersonalSources', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDontSee('Peraturan cuti');
        $this->assertFalse(AiAssistantSettings::current()->allows_personal_sources);

        $page = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('answerSource', 'personal')
            ->set('question', 'Berapa lama cuti tahunan?')
            ->call('send')
            ->assertHasErrors('question')
            ->assertSee('menonaktifkan sumber pribadi');
        Http::assertNothingSent();
        $page->set('answerSource', 'model')->call('send')->assertHasNoErrors();
        Http::assertSentCount(1);
    }

    public function test_disabling_personal_sources_applies_to_a_chat_that_is_already_open(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->configureProvider();
        $this->assertTrue(AiAssistantSettings::current()->allows_personal_sources);
        $user = User::factory()->create();
        app(AiAssistantSourceService::class)->saveText($user, 'Cuti tahunan', 'Cuti tahunan berlaku selama dua belas hari.');
        $page = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('answerSource', 'personal')
            ->set('question', 'Berapa lama cuti tahunan?');

        AiAssistantSettings::current()->update(['allows_personal_sources' => false]);
        $page->call('send')->assertHasErrors('question')->assertSee('menonaktifkan sumber pribadi');
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_assistant_messages', 0);
    }

    public function test_regeneration_rechecks_owned_sources_and_keeps_previous_reply_when_source_is_removed(): void
    {
        $user = User::factory()->create();
        $this->configureProvider();
        $service = app(AiAssistantSourceService::class);
        $source = $service->saveText($user, 'Aturan lembur', 'Lembur wajib mendapat persetujuan manajer.');

        Http::fake(['api.openai.com/v1/chat/completions' => Http::sequence()
            ->push($this->response('Jawaban pertama [S1].'))
            ->push($this->response('Jawaban ulang [S1].'))]);

        $page = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('answerSource', 'personal')
            ->set('question', 'Siapa yang menyetujui lembur?')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Jawab ulang dengan sumber');
        $page->set('answerSource', 'model')->call('regenerate')
            ->assertHasNoErrors()
            ->assertSee('Jawaban ulang [S1].');

        $service->delete($user, $source->id);
        $page->call('regenerate')
            ->assertHasErrors('question')
            ->assertSee('Jawaban ulang [S1].')
            ->assertSee('Aturan lembur (dihapus)')
            ->assertDontSee(route('ai-assistant.source.download', $source));
        Http::assertSentCount(2);
    }

    public function test_uploaded_and_legacy_pdfs_find_the_last_page_and_preserve_the_exact_quote(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->configureProvider();
        $pages = array_fill(0, 50, str_repeat('Keterangan umum. ', 60));
        $pages[] = '';
        $quote = 'Kode palka darurat berlaku sampai Kamis.';
        $pages[] = $quote;
        $service = app(AiAssistantSourceService::class);
        $file = UploadedFile::fake()->createWithContent('Manual.pdf', $this->pdf(...$pages));
        $source = $service->saveFile($user, $file, '');
        $this->assertSame(52, $source->chunks()->max('page'));
        $this->assertStringNotContainsString($quote, $source->chunks()->where('page', 52)->toBase()->value('content'));

        $source->chunks()->delete();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/v1/chat/completions' => Http::response($this->response('Sampai Kamis [S1].'))]);
        $chat = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('answerSource', 'personal')->set('question', 'Kapan kode palka darurat berakhir?')
            ->call('send')->assertHasNoErrors()->assertSee('Halaman 52')->assertSee($quote);
        $reply = AiAssistantMessage::query()->where('role', 'assistant')->sole();
        $document = json_decode(Http::recorded()->first()[0]['messages'][1]['content'], true)['sources']['S1'];
        $this->assertSame($quote, $document['text']);
        $this->assertSame(52, $document['page']);
        $this->assertSame($document['text'], $reply->source_quotes['S1']);
        $this->assertStringNotContainsString($quote, $reply->getRawOriginal('source_quotes'));

        $service->delete($user, $source->id);
        $this->assertDatabaseCount('ai_assistant_source_chunks', 0);
        $chat->call('$refresh')->assertSee('Manual.pdf (dihapus)')->assertSee($quote);
    }

    public function test_long_text_and_docx_uploads_can_find_passages_after_the_old_limit(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $service = app(AiAssistantSourceService::class);
        $filler = str_repeat('Rekapitulasi rutin. ', 3000);
        $quote = 'Pemutus cadangan tersimpan di ruang timur.';
        foreach (['txt', 'md', 'csv', 'docx'] as $extension) {
            $file = UploadedFile::fake()->createWithContent("Petunjuk.{$extension}", $filler.$quote);
            if ($extension === 'docx') {
                $zip = new \ZipArchive;
                $fixturePath = Storage::disk('local')->path('fixture.docx');
                $this->assertTrue($zip->open($fixturePath, \ZipArchive::CREATE));
                $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>'.$filler.'</w:t></w:r></w:p><w:p><w:r><w:t>'.$quote.'</w:t></w:r></w:p></w:body></w:document>');
                $zip->close();
                $file = new UploadedFile($fixturePath, 'Petunjuk.docx', test: true);
            }
            $source = $service->saveFile($user, $file, 'Petunjuk');
            $matches = $service->findExcerpts($user, 'Pemutus cadangan');
            $this->assertStringContainsString($quote, $matches[0]['text'], $extension);
            $this->assertNull($matches[0]['page']);
            $service->delete($user, $source->id);
        }
    }

    public function test_old_sources_with_a_missing_original_remain_searchable_from_saved_text(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        AiAssistantSource::query()->create([
            'user_id' => $user->id, 'title' => 'Manual', 'file_name' => 'Manual.pdf', 'file_path' => 'missing.pdf',
            'content' => 'Katup cadangan berada di gudang.',
        ]);
        $result = app(AiAssistantSourceService::class)->findExcerpts($user, 'katup');
        $this->assertSame('Katup cadangan berada di gudang.', $result[0]['text']);
        $this->assertNull($result[0]['page']);
    }

    private function configureProvider(): void
    {
        AiAssistantSettings::current()->update([
            'model' => 'gpt-4o-mini',
            'api_key' => 'fake-openai-key',
            'monthly_token_limit' => 50000,
            'is_enabled' => true,
        ]);
    }

    private function response(string $answer): array
    {
        return [
            'choices' => [['message' => ['content' => $answer]]],
            'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 10],
        ];
    }

    private function pdf(string ...$pages): string
    {
        $kids = [];
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        foreach ($pages as $text) {
            $page = count($objects) + 1;
            $contents = $page + 1;
            $kids[] = "{$page} 0 R";
            $stream = "BT /F1 12 Tf 20 700 Td ({$text}) Tj ET";
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contents} 0 R >>";
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';
        $size = count($objects) + 1;
        $pdf = "%PDF-1.4\n";
        $xref = "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        return $pdf.$xref."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
