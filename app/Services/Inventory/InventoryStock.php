<?php

namespace App\Services\Inventory;

use App\Models\AtkItem;
use App\Models\AtkRequest;
use App\Models\InventoryBalance;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\Scm\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryStock
{
    public function balance(InventoryWarehouse $warehouse, InventoryItem $item, ?int $departmentId): InventoryBalance
    {
        $key = $warehouse->id.'-'.$item->id.'-'.($departmentId ?? 0);
        InventoryBalance::firstOrCreate(['balance_key' => $key], ['warehouse_id' => $warehouse->id, 'inventory_item_id' => $item->id,
            'department_id' => $departmentId, 'quantity_milli' => 0]);

        return InventoryBalance::where('balance_key', $key)->lockForUpdate()->firstOrFail();
    }

    public function move(InventoryBalance $balance, int $quantity, string $type, string $key, ?User $actor, string $notes, array $reference = []): InventoryMovement
    {
        if ($existing = InventoryMovement::where('transaction_key', $key)->first()) {
            abort_unless((int) $existing->balance_id === $balance->id, 409);

            return $existing;
        }
        $before = (int) $balance->quantity_milli;
        if ($before + $quantity < 0 || abs($quantity) > 999999999999999 || abs($before + $quantity) > 999999999999999) {
            throw ValidationException::withMessages(['stock' => 'Number exceeds balance available or logging limit.']);
        }
        $balance->update(['quantity_milli' => $before + $quantity]);
        if (! in_array($type, ['opening', 'atk_sync'], true) && $balance->item->kind === 'atk') {
            AtkItem::where('inventory_item_id', $balance->inventory_item_id)->increment('current_stock', $quantity / 1000);
        }

        return InventoryMovement::create([...$reference, 'transaction_key' => $key, 'balance_id' => $balance->id, 'type' => $type,
            'quantity_milli' => $quantity, 'balance_before_milli' => $before, 'balance_after_milli' => $before + $quantity,
            'created_by' => $actor?->id, 'notes' => $notes]);
    }

    public function syncLegacyAtk(AtkItem $atk, float $before, float $after, User $actor, string $key): void
    {
        $warehouse = app(Warehouses::class)->legacyAtk();
        $item = $atk->inventoryItem()->firstOrFail();
        $balance = $this->balance($warehouse, $item, null);
        $other = (int) InventoryBalance::where('inventory_item_id', $item->id)->where('id', '!=', $balance->id)->sum('quantity_milli');
        $beforeMilli = Decimal::parse(number_format($before, 3, '.', ''), 3) - $other;
        $afterMilli = Decimal::parse(number_format($after, 3, '.', ''), 3) - $other;
        if (! InventoryMovement::where('balance_id', $balance->id)->exists() && $beforeMilli !== 0) {
            $this->move($balance, $beforeMilli, 'opening', 'opening-atk-'.$atk->id, null, 'The first balance of the office supplies main warehouse.');
        }
        if ((int) $balance->quantity_milli !== $beforeMilli) {
            throw ValidationException::withMessages(['stock' => 'The office supplies balance and inventory are different.']);
        }
        $this->move($balance, $afterMilli - $beforeMilli, 'atk_sync', $key, $actor, 'The Mutation of the Main Storage through the ATT flow.', ['reference_type' => 'atk_item', 'reference_id' => $atk->id]);
    }

    public function availableAtk(AtkItem $item, ?int $warehouseId): float
    {
        $warehouse = $warehouseId ? InventoryWarehouse::findOrFail($warehouseId) : app(Warehouses::class)->legacyAtk();
        $balances = InventoryBalance::where('warehouse_id', $warehouse->id)->where('inventory_item_id', $item->inventory_item_id);
        if ($warehouse->legacy_atk && ! (clone $balances)->exists()) {
            return (float) $item->current_stock - InventoryBalance::where('inventory_item_id', $item->inventory_item_id)->sum('quantity_milli') / 1000;
        }

        return $balances->sum('quantity_milli') / 1000;
    }

    public function atkWarehouse(AtkRequest $request): InventoryWarehouse
    {
        if ($request->inventoryWarehouse && ! $request->inventoryWarehouse->legacy_atk) {
            $warehouse = $request->inventoryWarehouse;
            if (! InventoryAccess::warehouseMatches($warehouse, $request->company?->code ?? '', $request->need_type ?? 'HO', $request->project_numbering_id)) {
                throw ValidationException::withMessages(['warehouse' => 'The warehouse doesn\'t fit the entity and needs the office supplies request.']);
            }

            return $warehouse;
        }
        if (in_array($request->company?->code, ['KPMOG', 'APCA'], true)) {
            return app(Warehouses::class)->forContext($request->company->code, $request->need_type ?? 'HO', $request->project_numbering_id);
        }

        throw ValidationException::withMessages(['warehouse' => 'Set the office supplies request entity before handing over stuff.']);
    }

    public function allocateLegacy(User $actor, AtkItem $atk, array $quantities, string $token): void
    {
        abort_unless(InventoryAccess::administer($actor) || ($actor->isActiveForAccess() && $actor->hasPermission('atk.manage')), 403);
        Validator::make(['token' => $token], ['token' => 'required|uuid'])->validate();
        DB::transaction(function () use ($actor, $atk, $quantities, $token): void {
            $atk = AtkItem::lockForUpdate()->findOrFail($atk->id);
            $item = $atk->inventoryItem()->lockForUpdate()->firstOrFail();
            $legacy = app(Warehouses::class)->legacyAtk();
            $amounts = [
                'KPMOG' => Decimal::parse($quantities['KPMOG'] ?? '0', 2) * 10,
                'APCA' => Decimal::parse($quantities['APCA'] ?? '0', 2) * 10,
            ];
            $existing = InventoryMovement::whereIn('transaction_key', [$token.'-KPMOG-out', $token.'-APCA-out'])
                ->with('balance')->get()->keyBy('transaction_key');
            if ($existing->isNotEmpty()) {
                $saved = [];
                foreach ($amounts as $company => $quantity) {
                    $movement = $existing->get($token.'-'.$company.'-out');
                    if ($movement && ($movement->type !== 'allocation_out' || (int) $movement->created_by !== $actor->id
                        || (int) $movement->balance->inventory_item_id !== $item->id || (int) $movement->balance->warehouse_id !== $legacy->id)) {
                        throw ValidationException::withMessages(['stock' => __('This transaction has already been recorded with different details. Check stock movements.')]);
                    }
                    $saved[$company] = -(int) $movement?->quantity_milli;
                }
                if ($amounts !== $saved) {
                    throw ValidationException::withMessages(['stock' => __('Allocation already recorded for KPMOG (:kpmog) and APCA (:apca). Your changes were not saved.', [
                        'kpmog' => Decimal::quantityInput($saved['KPMOG']), 'apca' => Decimal::quantityInput($saved['APCA']),
                    ])]);
                }

                return;
            }
            $this->syncLegacyAtk($atk, (float) $atk->current_stock, (float) $atk->current_stock, $actor, $token.'-sync');
            $source = $this->balance($legacy, $item, null);
            foreach ($amounts as $company => $quantity) {
                if ($quantity === 0) {
                    continue;
                }
                $warehouse = app(Warehouses::class)->forContext($company, 'HO', null);
                $this->move($source, -$quantity, 'allocation_out', $token.'-'.$company.'-out', $actor, 'Old office supplies balance mapping into '.$company.'.');
                $target = $this->balance($warehouse, $item, null);
                $this->move($target, $quantity, 'allocation_in', $token.'-'.$company.'-in', $actor, 'Old office supplies balance mapping from the main warehouse.');
            }
            if (array_sum($amounts) === 0) {
                throw ValidationException::withMessages(['stock' => 'Fill in the amount allocated to KPMOG or APCA.']);
            }
        }, 3);
    }

    public function issueAtk(AtkItem $atk, InventoryWarehouse $warehouse, float $quantity, User $actor, int $requestItemId): void
    {
        $remaining = Decimal::parse(number_format($quantity, 3, '.', ''), 3);
        $balances = InventoryBalance::where('warehouse_id', $warehouse->id)->where('inventory_item_id', $atk->inventory_item_id)->orderBy('id')->lockForUpdate()->get();
        if ($balances->sum('quantity_milli') < $remaining) {
            throw ValidationException::withMessages(['qty' => 'There\'s not enough office supplies request storage.']);
        }
        foreach ($balances as $balance) {
            $take = min($remaining, (int) $balance->quantity_milli);
            if ($take > 0) {
                $this->move($balance, -$take, 'atk_issue', (string) Str::uuid(), $actor, 'The ATT surrender from the request warehouse.', ['reference_type' => 'atk_request_item', 'reference_id' => $requestItemId]);
                $remaining -= $take;
            }
        }
    }

    public function transact(User $actor, string $operation, array $data): void
    {
        $data = Validator::make($data, ['balance_id' => 'required|integer|exists:inventory_balances,id',
            'quantity' => 'required', 'destination_id' => 'nullable|integer|exists:inventory_warehouses,id',
            'token' => 'required|uuid', 'notes' => 'required|string|max:2000'])->validate();
        abort_unless(in_array($operation, ['incoming', 'outgoing', 'transfer', 'department_transfer'], true), 422);
        $quantity = Decimal::parse($data['quantity'], 3);
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'The amount must be more than zero.']);
        }
        DB::transaction(function () use ($actor, $data, $quantity, $operation): void {
            $source = InventoryBalance::findOrFail($data['balance_id']);
            abort_unless(InventoryAccess::administer($actor) || ($operation === 'outgoing' && InventoryAccess::issueDepartment($actor, $source)), 403);
            if ($atk = AtkItem::where('inventory_item_id', $source->inventory_item_id)->first()) {
                AtkItem::whereKey($atk->id)->lockForUpdate()->firstOrFail();
            }
            $item = InventoryItem::lockForUpdate()->findOrFail($source->inventory_item_id);
            if (($item->kind === 'atk' && $quantity % 10 !== 0) || ($item->kind === 'device' && $quantity % 1000 !== 0)) {
                throw ValidationException::withMessages(['quantity' => 'The maximum number of office suppliess two decimals and devices must be intact.']);
            }
            $source = InventoryBalance::lockForUpdate()->findOrFail($source->id);
            $transfer = in_array($operation, ['transfer', 'department_transfer'], true);
            $type = $transfer ? 'transfer_out' : $operation;
            $delta = $operation === 'incoming' ? $quantity : -$quantity;
            $key = $data['token'].'-source';
            if ($existing = InventoryMovement::where('transaction_key', $key)->first()) {
                if ((int) $existing->balance_id !== $source->id || (int) $existing->created_by !== $actor->id) {
                    throw ValidationException::withMessages(['stock' => __('This transaction has already been recorded with different details. Check stock movements.')]);
                }
                if ($existing->type !== $type || (int) $existing->quantity_milli !== $delta || $existing->notes !== $data['notes']
                    || ($transfer && ! $this->sameDestination($existing, $source, $operation, $data))) {
                    throw ValidationException::withMessages(['stock' => __('A movement of :quantity has already been recorded. Your changes were not saved. Check stock movements.', [
                        'quantity' => Decimal::quantityInput(abs((int) $existing->quantity_milli)),
                    ])]);
                }

                return;
            }
            $source->load('warehouse');
            if (! $source->warehouse->is_active || ! $item->is_active || $source->warehouse->legacy_atk) {
                throw ValidationException::withMessages(['stock' => 'Use the office supplies transactions for the old main warehouse balance, the goods and warehouses must be activated.']);
            }
            if ($operation === 'incoming' && $source->warehouse->kind === 'PROJECT' && ! $source->warehouse->project?->is_active) {
                throw ValidationException::withMessages(['stock' => 'Project\'s down.']);
            }
            if ($transfer) {
                if ($operation === 'department_transfer') {
                    if (! $source->department_id) {
                        throw ValidationException::withMessages(['destination_id' => 'Saldo doesn\'t have a PR department yet.']);
                    }
                    $warehouse = app(Warehouses::class)->forDepartment($source->warehouse, $source->department()->firstOrFail());
                } else {
                    $warehouse = InventoryWarehouse::findOrFail($data['destination_id'] ?? null);
                }
                if (! $warehouse->is_active || ($warehouse->kind === 'PROJECT' && ! $warehouse->project?->is_active) || $warehouse->legacy_atk || $warehouse->company !== $source->warehouse->company || $warehouse->id === $source->warehouse_id) {
                    throw ValidationException::withMessages(['destination_id' => 'Select another destination warehouse in the same entity.']);
                }
                $reference = $operation === 'department_transfer'
                    ? ['reference_type' => 'department', 'reference_id' => $source->department_id]
                    : ['reference_type' => 'warehouse', 'reference_id' => $warehouse->id];
                $this->move($source, $delta, $type, $key, $actor, $data['notes'], $reference);
                $target = $this->balance($warehouse, $item, $source->department_id);
                $this->move($target, $quantity, 'transfer_in', $data['token'].'-destination', $actor, $data['notes']);
            } else {
                $this->move($source, $delta, $type, $key, $actor, $data['notes']);
            }
        }, 3);
    }

    private function sameDestination(InventoryMovement $existing, InventoryBalance $source, string $operation, array $data): bool
    {
        $department = $operation === 'department_transfer';
        if ($existing->reference_type !== null && $existing->reference_type !== ($department ? 'department' : 'warehouse')) {
            return false;
        }
        $target = InventoryMovement::where('transaction_key', $data['token'].'-destination')
            ->where('type', 'transfer_in')->where('created_by', $existing->created_by)
            ->where('quantity_milli', -(int) $existing->quantity_milli)->first()?->balance;
        if (! $target || (int) $target->inventory_item_id !== (int) $source->inventory_item_id) {
            return false;
        }

        return $department
            ? $target->warehouse->code === $source->warehouse->code.'-DEPT-'.$source->department_id
            : (int) $target->warehouse_id === (int) ($data['destination_id'] ?? 0);
    }
}
