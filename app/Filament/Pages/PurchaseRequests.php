<?php

namespace App\Filament\Pages;

use App\Models\InventoryItem;
use App\Services\Inventory\InventoryCatalogue;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PurchaseRequests extends ScmProcurement
{
    protected static ?string $slug = 'permintaan/pr';

    protected static ?string $navigationLabel = 'PR';

    protected static string|UnitEnum|null $navigationGroup = 'Permintaan';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'PR';

    protected static ?string $requestKind = 'PR';

    public function getTitle(): string
    {
        return __(static::getNavigationLabel());
    }

    public function materialSelectors(Schema $schema): Schema
    {
        return $schema->components(function (): array {
            if (! $this->editing || ! static::canAccess() || ! InventoryCatalogue::installed()) {
                return [];
            }

            $items = $this->draft['items'] ?? [];
            $options = $this->materialOptions();
            $selected = array_diff(array_filter(array_column($items, 'inventory_item_id')), array_keys($options));
            $labels = $selected ? $this->materialOptions(ids: $selected) : [];
            $fields = [];

            foreach ($items as $index => $item) {
                $id = $item['inventory_item_id'] ?? null;
                $select = Select::make("draft.items.{$index}.inventory_item_id")
                    ->label(__('Cari material baris :row', ['row' => $index + 1]))->hiddenLabel()
                    ->placeholder(__('Cari barang'))->searchable()->searchDebounce(300)->live()
                    ->searchPrompt(__('Kata kunci'))
                    ->searchingMessage(__('Mencari barang...'))
                    ->noSearchResultsMessage(__('Barang tidak ditemukan. Coba kata lain atau isi Material secara manual.'))
                    ->options(isset($labels[$id]) ? [$id => $labels[$id]] + $options : $options)
                    ->getSearchResultsUsing(fn (string $search): array => $this->materialOptions($search));
                $fields[] = Group::make([$select])->extraAttributes(['class' => 'scm-material-search']);
            }

            return $fields;
        });
    }

    private function materialOptions(string $search = '', array $ids = []): array
    {
        $search = mb_substr(trim($search), 0, 255);

        return InventoryItem::where('is_active', true)
            ->when($ids, fn (Builder $query) => $query->whereKey($ids))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                foreach (['code', 'name', 'brand', 'model'] as $column) {
                    $query->orWhereLike($column, '%'.$search.'%');
                }
            }))
            ->orderBy('name')->orderBy('id')->limit($ids ? count($ids) : 50)
            ->get(['id', 'code', 'name', 'unit'])
            ->mapWithKeys(fn (InventoryItem $item) => [$item->id => $item->code.' / '.$item->name.' / '.$item->unit])->all();
    }
}
