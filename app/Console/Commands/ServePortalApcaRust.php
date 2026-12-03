<?php

namespace App\Console\Commands;

use App\Services\PortalApcaRust;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class ServePortalApcaRust extends Command
{
    protected $signature = 'portal-apca:serve-rust {--release : Run the release build}';

    protected $description = 'Run the local Portal APCA Rust backend using the WorkDesk PostgreSQL connection';

    public function handle(PortalApcaRust $portal): int
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'pgsql') {
            $this->error('The Portal APCA Rust backend requires the WorkDesk PostgreSQL connection.');

            return self::FAILURE;
        }

        $root = base_path('services/portal-apca-rust');
        $build = $this->option('release') ? 'release' : 'debug';
        $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $binary = "{$root}/target/{$build}/portal-apca{$suffix}";
        if (! is_file($binary)) {
            $this->error("The Portal APCA Rust {$build} build is missing. Build services/portal-apca-rust/Cargo.toml first.");

            return self::FAILURE;
        }

        $config = $db->getConfig();
        $process = new Process([$binary], $root, [
            'PORTAL_APCA_RUST_BIND' => '127.0.0.1:'.parse_url($portal->url(), PHP_URL_PORT),
            'PORTAL_APCA_RUST_TOKEN' => $portal->token(),
            'PORTAL_APCA_RUST_STORAGE' => Storage::disk('local')->path(''),
            'PORTAL_APCA_DB_HOST' => (string) $config['host'],
            'PORTAL_APCA_DB_PORT' => (string) ($config['port'] ?? 5432),
            'PORTAL_APCA_DB_NAME' => (string) $config['database'],
            'PORTAL_APCA_DB_USER' => (string) $config['username'],
            'PORTAL_APCA_DB_PASSWORD' => (string) ($config['password'] ?? ''),
            'PORTAL_APCA_DB_SSLMODE' => (string) ($config['sslmode'] ?? 'prefer'),
            'PORTAL_APCA_DB_SEARCH_PATH' => implode(',', (array) ($config['search_path'] ?? 'public')),
            'PORTAL_APCA_DB_TIMEZONE' => (string) ($config['timezone'] ?? config('app.timezone')),
        ]);
        $process->setTimeout(null);

        return $process->run(fn ($type, $output) => $this->output->write($output));
    }
}
