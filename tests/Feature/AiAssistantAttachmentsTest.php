<?php

namespace Tests\Feature;

use App\Filament\Pages\AiAssistantChat;
use App\Filament\Pages\AiAssistantSettingsPage;
use App\Models\AiAssistantMessage;
use App\Models\AiAssistantSettings;
use App\Models\User;
use App\Services\AiAttachmentProcessor;
use App\Services\AiChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AiAssistantAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
    }

    public function test_user_can_attach_photo_and_ask_gemini_multimodal_api(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('gemini', 'gemini-2.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Ini foto panel listrik di lokasi proyek.']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 15],
            ]),
        ]);

        $photo = UploadedFile::fake()->image('panel.png', 200, 200);

        Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'gemini')
            ->set('question', 'Tolong cek foto panel ini')
            ->set('attachments', [$photo])
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Ini foto panel listrik di lokasi proyek.')
            ->assertSee('panel.png');

        Http::assertSent(function (Request $request): bool {
            $parts = $request['contents'][0]['parts'] ?? [];

            return str_contains($request->url(), 'generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent')
                && ($parts[0]['text'] ?? null) === 'Tolong cek foto panel ini'
                && ($parts[1]['inlineData']['mimeType'] ?? null) === 'image/png'
                && is_string($parts[1]['inlineData']['data'] ?? null)
                && $parts[1]['inlineData']['data'] !== '';
        });

        $userMessage = AiAssistantMessage::query()->where('role', 'user')->firstOrFail();
        $this->assertCount(1, $userMessage->attachmentsList());
        Storage::disk('local')->assertExists($userMessage->attachmentsList()[0]['path']);
    }

    public function test_user_can_attach_pdf_and_text_document_to_openai_and_claude(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');
        $this->configureProvider('anthropic', 'claude-sonnet-4-6');

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Ringkasan dokumen PDF dan catatan.']]],
                'usage' => ['prompt_tokens' => 90, 'completion_tokens' => 20],
            ]),
            'api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Analisa Claude untuk PDF.']],
                'usage' => ['input_tokens' => 80, 'output_tokens' => 18],
            ]),
        ]);

        $pdf = UploadedFile::fake()->create('sop-hse.pdf', 32, 'application/pdf');
        $notes = UploadedFile::fake()->createWithContent('catatan.txt', 'Isi catatan inspeksi lapangan.');

        Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('attachments', [$pdf, $notes])
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Ringkasan dokumen PDF dan catatan.');

        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== 'https://api.openai.com/v1/chat/completions') {
                return false;
            }
            $content = $request['messages'][1]['content'] ?? [];

            return is_array($content)
                && str_contains($content[0]['text'] ?? '', 'Isi catatan inspeksi lapangan.')
                && ($content[1]['type'] ?? null) === 'file'
                && ($content[1]['file']['filename'] ?? null) === 'sop-hse.pdf';
        });

        Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'anthropic')
            ->set('question', 'Analisa PDF ini')
            ->set('attachments', [UploadedFile::fake()->create('laporan.pdf', 20, 'application/pdf')])
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Analisa Claude untuk PDF.');

        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== 'https://api.anthropic.com/v1/messages') {
                return false;
            }
            $content = $request['messages'][0]['content'] ?? [];

            return is_array($content)
                && ($content[1]['type'] ?? null) === 'document'
                && ($content[1]['source']['media_type'] ?? null) === 'application/pdf';
        });
    }

    public function test_attachment_download_is_private_to_message_owner_and_failed_calls_clean_up_files(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [['message' => ['content' => 'Siap.']]],
                    'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 5],
                ])
                ->push(['error' => ['message' => 'Server error']], 500),
        ]);

        Livewire::actingAs($owner)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('question', 'Baca file ini')
            ->set('attachments', [UploadedFile::fake()->image('bukti.png')])
            ->call('send')
            ->assertHasNoErrors();

        $message = AiAssistantMessage::query()->where('role', 'user')->firstOrFail();
        $url = route('ai-assistant.attachment', ['message' => $message->id, 'index' => 0]);

        $this->actingAs($otherUser)->get($url)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));

        Livewire::actingAs($owner)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('question', 'Coba lagi')
            ->set('attachments', [UploadedFile::fake()->image('gagal.png')])
            ->call('send')
            ->assertHasErrors('question');

        $userDir = app(AiAttachmentProcessor::class)->userDirectory($owner);
        $this->assertStringStartsWith($userDir.'/', $message->attachmentsList()[0]['path']);
        $this->assertSame([$message->attachmentsList()[0]['path']], Storage::disk('local')->files($userDir));
    }

    public function test_user_can_manage_multiple_threads_and_render_markdown_safely(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [['message' => ['content' => "## Ringkasan\n\n```php\necho 'halo';\n```\n\n<script>alert(1)</script>"]]],
                    'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 15],
                ])
                ->push([
                    'choices' => [['message' => ['content' => 'Jawaban thread kedua.']]],
                    'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 10],
                ]),
        ]);

        $page = Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('question', 'Topik Pertama')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('<h2>Ringkasan</h2>', false)
            ->assertSee('<pre><code class="language-php">', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $firstThreadId = $page->get('threadId');
        $this->assertNotNull($firstThreadId);

        $page->call('newThread')
            ->assertSet('threadId', null)
            ->set('question', 'Topik Kedua')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Jawaban thread kedua.')
            ->assertDontSee('Ringkasan');

        $secondThreadId = $page->get('threadId');
        $this->assertNotSame($firstThreadId, $secondThreadId);

        $page->call('selectThread', $firstThreadId)
            ->assertSet('threadId', $firstThreadId)
            ->assertSee('Ringkasan');

        $page->call('deleteThread', $firstThreadId)
            ->assertSet('threadId', $secondThreadId);

        $this->assertDatabaseMissing('ai_assistant_threads', ['id' => $firstThreadId]);
        $this->assertSame(60, app(AiChatService::class)->monthlyTokenUsage('openai'));
    }

    public function test_user_can_rename_search_regenerate_and_export_thread(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [['message' => ['content' => 'Jawaban awal.']]],
                    'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 8],
                ])
                ->push([
                    'choices' => [['message' => ['content' => 'Jawaban baru yang lebih ringkas.']]],
                    'usage' => ['prompt_tokens' => 22, 'completion_tokens' => 10],
                ]),
        ]);

        $page = Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('responseMode', 'concise')
            ->set('question', 'Evaluasi laporan proyek')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Jawaban awal.');

        $threadId = $page->get('threadId');

        $page->call('startRenameThread', $threadId)
            ->set('editingThreadTitle', 'Audit Proyek Q4')
            ->call('saveThreadTitle')
            ->assertHasNoErrors()
            ->assertSee('Audit Proyek Q4');

        $page->set('threadSearch', 'TidakAda')
            ->assertDontSee('Audit Proyek Q4')
            ->assertSee('Judul percakapan tidak ditemukan.')
            ->set('threadSearch', 'Audit')
            ->assertSee('Audit Proyek Q4');

        $page->call('regenerate')
            ->assertHasNoErrors()
            ->assertSee('Jawaban baru yang lebih ringkas.')
            ->assertDontSee('Jawaban awal.');

        Http::assertSent(fn (Request $request): bool => str_contains(
            (string) ($request['messages'][0]['content'] ?? ''),
            'short bullet points',
        ));

        $page->call('exportThread')
            ->assertFileDownloaded('audit-proyek-q4.md');

        $page->assertSee('Sisa kuota bulan ini (OpenAI):')
            ->assertSee('32 token');
        $this->assertSame(60, app(AiChatService::class)->monthlyTokenUsage('openai'));

        $admin = User::factory()->create(['is_admin' => true]);
        Livewire::actingAs($admin)->test(AiAssistantSettingsPage::class)
            ->assertViewHas('userUsage', fn ($usage): bool => (int) $usage->first()->total_tokens === 60
                && (int) $usage->first()->reply_count === 2);
    }

    public function test_user_can_pin_thread_and_set_custom_thread_instructions(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Baik, dicatat sesuai instruksi.']]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 12],
            ]),
        ]);

        $page = Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('threadInstruction', 'Fokus pada standar ISO 9001:2015')
            ->call('saveThreadInstruction')
            ->set('question', 'Cek dokumen mutu')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Instruksi khusus (Aktif)')
            ->assertSee('Thread: 42 token');

        $threadId = $page->get('threadId');
        $page->call('togglePinThread', $threadId)
            ->assertSee('Disematkan');

        Http::assertSent(fn (Request $request): bool => str_contains(
            (string) ($request['messages'][0]['content'] ?? ''),
            'Fokus pada standar ISO 9001:2015',
        ));
    }

    public function test_user_can_generate_images_with_openai_and_gemini_saved_in_user_directory(): void
    {
        $user = User::factory()->create(['name' => 'Budi Santoso']);
        $this->configureProvider('openai', 'gpt-4o-mini');
        $this->configureProvider('gemini', 'gemini-2.5-flash-image');
        $this->configureProvider('deepseek', 'deepseek-chat');

        $image = UploadedFile::fake()->image('poster.png');
        $pngBase64 = base64_encode(file_get_contents($image->getPathname()));

        Http::fake([
            'api.openai.com/v1/images/generations' => Http::response([
                'data' => [['b64_json' => $pngBase64, 'revised_prompt' => 'Poster keselamatan kerja K3 modern.']],
                'usage' => ['input_tokens' => 25, 'output_tokens' => 50],
            ]),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [
                            ['text' => 'Ini desain poster yang dibuat.'],
                            ['inlineData' => ['mimeType' => 'image/png', 'data' => $pngBase64]],
                        ],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 20, 'candidatesTokenCount' => 40],
            ]),
        ]);

        Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'openai')
            ->set('responseMode', 'image')
            ->set('question', 'Buatkan poster K3')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Poster keselamatan kerja K3 modern.')
            ->assertSee('openai-');

        Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'gemini')
            ->set('responseMode', 'image')
            ->set('question', 'Buatkan ikon safety')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Ini desain poster yang dibuat.')
            ->assertSee('gemini-');

        $userDir = app(AiAttachmentProcessor::class)->userDirectory($user);
        $this->assertStringContainsString('budi-santoso-'.$user->id, $userDir);
        $this->assertCount(2, Storage::disk('local')->files($userDir));

        Livewire::actingAs($user)
            ->test(AiAssistantChat::class)
            ->set('provider', 'deepseek')
            ->set('responseMode', 'image')
            ->set('question', 'Buatkan gambar')
            ->call('send')
            ->assertHasErrors('question');
    }

    public function test_image_regeneration_reuses_reference_and_removes_replaced_image_after_success(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');
        $reference = UploadedFile::fake()->image('referensi.png');
        $image = base64_encode(file_get_contents($reference->getPathname()));
        $response = [
            'data' => [['b64_json' => $image]],
            'usage' => ['input_tokens' => 6, 'output_tokens' => 10],
        ];

        Http::fake(['api.openai.com/v1/images/edits' => Http::sequence()
            ->push($response)
            ->pushStatus(429)
            ->push($response)]);

        $page = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('responseMode', 'image')
            ->set('question', 'Ubah latar gambar')
            ->set('incomingAttachments', [$reference])
            ->call('send')
            ->assertHasNoErrors();

        $oldImage = AiAssistantMessage::query()->where('role', 'assistant')->firstOrFail();
        $oldPath = $oldImage->attachmentsList()[0]['path'];

        $page->set('responseMode', 'default')
            ->call('regenerate')
            ->assertHasErrors('question');
        Storage::disk('local')->assertExists($oldPath);
        $this->assertModelExists($oldImage);

        $page->call('regenerate');
        $this->assertModelMissing($oldImage);
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertSame(32, app(AiChatService::class)->monthlyTokenUsage('openai'));
        $this->assertCount(2, Storage::disk('local')->allFiles());
        Http::assertSentCount(3);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('https://api.openai.com/v1/images/edits', $request->url());
            $this->assertSame("data:image/png;base64,{$image}", $request['images'][0]['image_url']);
        }
    }

    public function test_excess_attachments_are_reported_and_existing_selection_is_preserved(): void
    {
        $user = User::factory()->create();
        $this->configureProvider('openai', 'gpt-4o-mini');
        $files = array_map(fn (int $index) => UploadedFile::fake()->image("foto-{$index}.png"), range(1, 5));

        $page = Livewire::actingAs($user)->test(AiAssistantChat::class)
            ->set('incomingAttachments', $files)
            ->assertHasNoErrors()
            ->set('incomingAttachments', [UploadedFile::fake()->image('foto-6.png')])
            ->assertHasErrors('attachments')
            ->assertSee('Maksimal 5 lampiran per pesan.')
            ->assertDontSee('foto-6.png');

        $this->assertCount(5, $page->get('attachments'));
        $page->call('removeAttachment', 0)->assertHasNoErrors();
        $this->assertCount(4, $page->get('attachments'));
    }

    private function configureProvider(string $provider, string $model): AiAssistantSettings
    {
        $settings = AiAssistantSettings::current($provider);
        $settings->forceFill([
            'model' => $model,
            'api_key' => "{$provider}-secret",
            'monthly_token_limit' => 50000,
            'is_enabled' => true,
            'is_default' => $provider === 'openai',
        ])->save();

        return $settings;
    }
}
