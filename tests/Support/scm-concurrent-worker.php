<?php

use App\Models\User;
use App\Services\Finance\PoPayments;
use App\Services\Finance\Requests;
use App\Services\Finance\TransferReconciliation;
use App\Services\Inventory\InventoryStock;
use App\Services\Inventory\ProcurementReceipt;
use App\Services\Scm\Approvals;
use App\Services\Scm\CbeApprovals;
use App\Services\Scm\ServiceReceipts;
use App\Services\Scm\VendorPublicPortal;
use App\Services\Scm\Workflow;
use App\Services\Travel\TravelWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = getenv('SCM_TEST_DATABASE');
if (! $app->environment('testing') || ! preg_match('/^ik_scm_test_[a-f0-9]{16}$/', (string) $database)
    || DB::connection()->getDatabaseName() !== $database) {
    throw new RuntimeException('Database uji SCM diperlukan.');
}
$job = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$decision = in_array($job['mode'], ['finance_decision', 'travel_decision', 'scm_decision'], true);
if ($decision || in_array($job['mode'], ['cancel_order', 'inventory_receipt', 'review_transfer'], true)) {
    DB::statement("SET lock_timeout = '15s'");
    file_put_contents($job['ready'].'.tmp', DB::selectOne('select pg_backend_pid() as pid')->pid);
    rename($job['ready'].'.tmp', $job['ready']);
} else {
    touch($job['ready']);
}
$started = microtime(true);
while (! is_file($job['gate'])) {
    if (microtime(true) - $started > 15) {
        throw new RuntimeException('Barrier timeout.');
    }
    usleep(10000);
}
$actor = User::findOrFail($job['actor_id']);
try {
    if ($decision) {
        $id = $job['request_id'];
        $version = $job['version'];
        $record = match ($job['mode']) {
            'finance_decision' => app(Requests::class)->decide($actor, $id, $version, $job['approve'], 'QA'),
            'travel_decision' => app(TravelWorkflow::class)->decide($actor, $id, $version, true),
            'scm_decision' => app(Approvals::class)->decide($actor, $id, $version, $job['step_id'], 'sign'),
        };
        echo json_encode(['result' => 'decided', 'version' => $record->version]), PHP_EOL;
    } elseif ($job['mode'] === 'review_transfer') {
        Storage::set('scm', Storage::persistentFake('scm-'.$database));
        app(TransferReconciliation::class)->save($actor, $job['order_id'], $job['payment_id'], $job['version'], '750', 'QA');
        echo json_encode(['result' => 'reviewed']), PHP_EOL;
    } elseif ($job['mode'] === 'cancel_order') {
        app(PoPayments::class)->cancelOrder($actor, $job['order_id'], 'Pembatalan pesanan QA');
        echo json_encode(['result' => 'cancelled']), PHP_EOL;
    } elseif ($job['mode'] === 'inventory_receipt') {
        $receipt = app(ProcurementReceipt::class)->receive($actor, $job['request_id'], $job['data']);
        echo json_encode(['result' => 'received', 'id' => $receipt->id]), PHP_EOL;
    } elseif ($job['mode'] === 'service_receipt') {
        $receipt = app(ServiceReceipts::class)->receive($actor, $job['order_id'], $job['data']);
        echo json_encode(['result' => 'received', 'id' => $receipt->id]), PHP_EOL;
    } elseif ($job['mode'] === 'inventory_stock') {
        app(InventoryStock::class)->transact($actor, 'outgoing', $job['data']);
        echo json_encode(['result' => 'stock_moved']), PHP_EOL;
    } elseif ($job['mode'] === 'resume_public_vendor') {
        [$registration] = app(VendorPublicPortal::class)->resume($job['access_code']);
        echo json_encode(['result' => 'resumed', 'registration_id' => $registration->id]), PHP_EOL;
    } elseif ($job['mode'] === 'save_cbe_policy') {
        $synchronized = false;
        DB::listen(function ($query) use ($job, &$synchronized): void {
            if ($synchronized || ! str_starts_with($query->sql, 'select')
                || ! str_contains($query->sql, '"scm_cbe_approval_policies"') || ! str_contains($query->sql, 'for update')) {
                return;
            }
            $synchronized = true;
            touch($job['policy_ready']);
            $started = microtime(true);
            while (! is_file($job['policy_peer'])) {
                if (microtime(true) - $started > 15) {
                    throw new RuntimeException('CBE master read barrier timeout.');
                }
                usleep(10000);
            }
        });
        app(CbeApprovals::class)->savePolicy($actor, $job['data']);
        echo json_encode(['result' => 'saved']), PHP_EOL;
    } elseif ($job['mode'] === 'skip_manager_crosscheck') {
        $adjusted = app(Approvals::class)->skipManagerCrosscheck($actor, $job['request_id'], true);
        echo json_encode(['result' => $adjusted ? 'adjusted' : 'unchanged']), PHP_EOL;
    } elseif ($job['mode'] === 'sign_cbe') {
        app(CbeApprovals::class)->sign($actor, $job['cbe_id'], $job['version']);
        echo json_encode(['result' => 'signed']), PHP_EOL;
    } elseif ($job['mode'] === 'finalize') {
        $r = app(Workflow::class)->saveCbe($actor, $job['request_id'], $job['version'], $job['data'], true);
        echo json_encode(['result' => 'finalized', 'id' => $r->cbe->id]), PHP_EOL;
    } else {
        $r = app(Workflow::class)->saveDraft($actor, $job['data']);
        echo json_encode(['result' => 'created', 'number' => $r->number]), PHP_EOL;
    }
} catch (ValidationException $e) {
    if ($decision) {
        echo json_encode(['result' => 'conflict', 'fields' => array_keys($e->errors())]), PHP_EOL;
        exit;
    }
    echo json_encode(['result' => 'conflict']), PHP_EOL;
}
