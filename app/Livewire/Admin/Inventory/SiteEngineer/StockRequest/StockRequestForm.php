<?php

namespace App\Livewire\Admin\Inventory\SiteEngineer\StockRequest;

use App\Enums\Inventory\StockRequestPriority;
use App\Enums\Inventory\StockRequestStatus;
use App\Enums\Inventory\StoreType;
use App\Livewire\Admin\Inventory\Concerns\InteractsWithInventoryAccess;
use App\Livewire\Admin\Inventory\Concerns\SearchesProducts;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Project;
use App\Models\StockRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\Inventory\StockRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Builder; //Builder
use Livewire\Component;

class StockRequestForm extends Component
{
    use InteractsWithInventoryAccess;
    use SearchesProducts;

    public ?StockRequest $stockRequestRecord = null;

    public ?int $stockRequestId = null;

    public bool $editMode = false;

    public bool $isLocked = false;

    public string $request_no = '';

    public string $request_date = '';

    public ?int $requester_store_id = null;

    public ?int $source_store_id = null;

    public ?int $project_id = null;

    public string $priority = 'normal';

    public ?string $remarks = null;

    public string $status = 'draft';

    /**
     * product_id is null for an item typed by the engineer that isn't in the product list yet
     * (product_name then holds the typed text).
     *
     * @var array<int, array{product_id:int|string|null, product_name:?string, unit:?string, quantity:float|int|string, approved_quantity:float|int|string|null, fulfilled_quantity:float|int|string, remarks:?string}>
     */
    public array $items = [];

    public function mount(?StockRequest $stockRequest = null): void
    {
        if ($stockRequest && $stockRequest->exists) {
            $this->authorizePermission('inventory.site_engineer.stock_request.update');

            $this->editMode = true;
            $this->stockRequestRecord = $stockRequest->load('items.product:id,name,unit');
            $this->stockRequestId = $stockRequest->id;
            $this->request_no = $stockRequest->request_no;
            $this->request_date = optional($stockRequest->request_date)->format('Y-m-d') ?: now()->toDateString();
            $this->requester_store_id = $stockRequest->requester_store_id;
            $this->source_store_id = $stockRequest->source_store_id;
            $this->project_id = $stockRequest->project_id;
            $this->priority = $stockRequest->priority?->value ?? StockRequestPriority::NORMAL->value;
            $this->remarks = $stockRequest->remarks;
            $this->status = $stockRequest->status?->value ?? StockRequestStatus::DRAFT->value;
            $this->isLocked = !in_array( $stockRequest->status?->value, [StockRequestStatus::PENDING->value, StockRequestStatus::DRAFT->value]);
            $this->ensureStoreAccessible((int) $stockRequest->requester_store_id);

            $this->items = $stockRequest->items
                ->map(fn($item): array => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->name ?? $item->product_name,
                    'unit' => $item->unit_name,
                    'quantity' => (float) $item->quantity,
                    'approved_quantity' => $item->approved_quantity !== null ? (float) $item->approved_quantity : null,
                    'fulfilled_quantity' => (float) $item->fulfilled_quantity,
                    'remarks' => $item->remarks,
                ])
                ->values()
                ->all();

            if ($this->items === []) {
                $this->items[] = $this->blankItem();
            }

            return;
        }

        $this->authorizePermission('inventory.site_engineer.stock_request.create');

        $this->request_no = app(StockRequestService::class)->generateRequestNo();
        $this->request_date = now()->toDateString();
        $this->priority = StockRequestPriority::NORMAL->value;
        $this->items[] = $this->blankItem();

        $this->source_store_id = $this->onlyStoreId(StoreType::OFFICE, accessibleOnly: false);

        // Stores offered here are always those of the engineer's own projects.
        $ownStores = Store::query()->active()
            ->whereHas('project.engineers', fn (Builder $query) => $query->where('users.id', auth()->id()))
            ->limit(2)->get(['id', 'project_id']);

        if ($ownStores->count() === 1) {
            $this->requester_store_id = $ownStores->first()->id;
            $this->project_id = $ownStores->first()->project_id;
        }
    }

    public function updatedRequesterStoreId($storeId): void
    {
        if (! $storeId) {
            $this->project_id = null;

            return;
        }

        if (! $this->canViewAllStores()) {
            $this->ensureStoreAccessible((int) $storeId);
        }

        $store = Store::query()->find($storeId);

        if (! $store) {
            return;
        }

        if ($store->type === StoreType::PROJECT) {
            $this->project_id = $store->project_id ?: $this->project_id;
        }
    }

    public function addItem(): void
    {
        if ($this->isLocked) {
            return;
        }

        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        if ($this->isLocked || count($this->items) <= 1) {
            return;
        }

        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function saveDraft()
    {
        if ($this->isLocked) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Only draft stock request can be edited.']);


            return ;
        }

        try {
            $this->save(StockRequestStatus::DRAFT);
        } catch (ValidationException $validationException) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please fix the highlighted fields.']);
            throw $validationException; // show errors under each field
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);

            return;
        }

        return redirect()->route('admin.inventory.site_engineer.stock-requests.index');
    }

    public function submitNow()
    {
        if ($this->isLocked) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Only draft stock request can be edited.']);

            return;
        }

        $this->authorizePermission('inventory.site_engineer.stock_request.submit');

        try {
            $saved = $this->save(StockRequestStatus::DRAFT);
            app(StockRequestService::class)->submitRequest($saved, (int) auth()->id());
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request submitted successfully.']);
        } catch (ValidationException $validationException) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Please fix the highlighted fields.']);
            throw $validationException; // show errors under each field
        } catch (\Throwable $throwable) {
            $this->dispatch('toast', ['type' => 'error', 'message' => $throwable->getMessage()]);

            return;
        }

        return redirect()->route('admin.inventory.site_engineer.stock-requests.index');
    }

    public function render(): View
    {
        if ($this->editMode) {
            $this->authorizePermission('inventory.site_engineer.stock_request.update');
        } else {
            $this->authorizePermission('inventory.site_engineer.stock_request.create');
        }


        $requesterStoresQuery = Store::query()->active()
            ->whereHas('project.engineers', function (Builder $query) {
                $query->where('users.id', auth()->id());
            });



        return view('livewire.admin.inventory.site-engineer.stock-request.stock-request-form', [
            'unitNames' => ProductUnit::query()->active()->orderBy('name')->pluck('name')->all(),
            'requesterStores' => $requesterStoresQuery->get(['id', 'name', 'code', 'type', 'project_id']),
            'sourceStores' => Store::query()->where('type', '=', StoreType::OFFICE)->active()->orderBy('name')->get(['id', 'name', 'code', 'type']),
            'projects' => Project::query()->whereHas('engineers', function (Builder $query) {
                $query->where('users.id', auth()->id());
            })->orderBy('name')->get(['id', 'name', 'code']),
            'priorities' => StockRequestPriority::cases(),
            'isLocked' => $this->isLocked,
        ])->layout('layouts.admin.admin');
    }

    protected function save(StockRequestStatus $status): StockRequest
    {
        if ($this->isLocked) {
            throw new \DomainException('Only draft stock request can be edited.');
        }

        if ($this->editMode) {
            $this->authorizePermission('inventory.site_engineer.stock_request.update');
        } else {
            $this->authorizePermission('inventory.site_engineer.stock_request.create');
        }

        if ($this->requester_store_id) {
            $this->ensureStoreAccessible((int) $this->requester_store_id);
        }

        $this->normalizeItems();

        if (! $this->editMode) {
            $this->request_no = app(StockRequestService::class)->freeRequestNo($this->request_no);
        }

        $validated = $this->validate($this->rules(), $this->messages());

        $this->ensureNoDuplicateItems($validated['items']);

        $this->ensureStoreAccessible((int) $validated['requester_store_id']);

        $requesterStore = Store::query()->findOrFail((int) $validated['requester_store_id']);

        if ($requesterStore->type === StoreType::PROJECT && ! $validated['project_id']) {
            $validated['project_id'] = $requesterStore->project_id;
        }

        $stockRequest = DB::transaction(function () use ($validated, $status): StockRequest {
            $header = [
                'request_no' => $validated['request_no'],
                'request_date' => $validated['request_date'],
                'requester_store_id' => $validated['requester_store_id'],
                'source_store_id' => $validated['source_store_id'],
                'project_id' => $validated['project_id'],
                'priority' => $validated['priority'],
                'remarks' => $validated['remarks'],
                'status' => $status->value,
                'requested_by' => $this->editMode && $this->stockRequestRecord
                    ? $this->stockRequestRecord->requested_by
                    : auth()->id(),
            ];

            $record = $this->stockRequestRecord;

            if ($this->editMode && $record) {
                if ($record->status !== StockRequestStatus::DRAFT && $record->status !== StockRequestStatus::PENDING) {
                    throw new \DomainException('Only draft stock request can be edited.');
                }

                $record->update($header);
                $record->items()->delete();
            } else {
                $record = StockRequest::query()->create($header);
                $this->stockRequestRecord = $record;
                $this->stockRequestId = $record->id;
                $this->editMode = true;
            }

            foreach ($validated['items'] as $item) {
                $record->items()->create([
                    'product_id' => $item['product_id'] ?: null,
                    'product_name' => $item['product_id'] ? null : trim((string) $item['product_name']),
                    'unit' => $item['unit'],
                    'quantity' => $item['quantity'],
                    'approved_quantity' => null,
                    'fulfilled_quantity' => 0,
                    'remarks' => $item['remarks'] ?? null,
                ]);
            }

            return $record->refresh();
        });

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Stock request saved successfully.']);

        return $stockRequest;
    }

    protected function rules(): array
    {
        return [
            'request_no' => ['required', 'string', 'max:100', Rule::unique('stock_requests', 'request_no')->ignore($this->stockRequestId)],
            'request_date' => ['required', 'date'],
            'requester_store_id' => ['required', 'integer', 'exists:stores,id'],
            'source_store_id' => ['nullable', 'integer', 'different:requester_store_id', 'exists:stores,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'priority' => ['required', Rule::in(array_map(fn(StockRequestPriority $priority): string => $priority->value, StockRequestPriority::cases()))],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id', 'distinct'],
            'items.*.product_name' => ['required_without:items.*.product_id', 'nullable', 'string', 'max:255'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.remarks' => ['nullable', 'string'],
        ];
    }

    protected function messages(): array
    {
        return [
            'source_store_id.different' => 'Source store must be different from requester store.',
            'items.*.product_name.required_without' => 'Type or select a product for each row.',
            'items.*.unit.required' => 'Select a unit.',
            'items.*.product_id.distinct' => 'Same product cannot be added multiple times.',
            'items.*.quantity.min' => 'Requested quantity must be at least 0.001.',
        ];
    }

    /**
     * Link typed names to an existing product when they match exactly, and keep
     * product_name in sync with the selected product.
     */
    protected function normalizeItems(): void
    {
        foreach ($this->items as $i => $item) {
            $name = trim((string) ($item['product_name'] ?? ''));
            $productId = ($item['product_id'] ?? null) ?: null;

            if ($productId) {
                $product = Product::query()->find($productId, ['id', 'name', 'unit']);

                // The text was edited after picking a product → treat it as typed text
                if (! $product || ($name !== '' && mb_strtolower($name) !== mb_strtolower($product->name))) {
                    $productId = null;
                } else {
                    $name = $product->name;
                    $this->items[$i]['unit'] = $product->unit_name ?: ($item['unit'] ?? null);
                }
            }

            if (! $productId && $name !== '') {
                $match = Product::query()->active()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->first(['id', 'name', 'unit']);

                if ($match) {
                    $productId = $match->id;
                    $name = $match->name;
                    $this->items[$i]['unit'] = $match->unit_name ?: ($item['unit'] ?? null);
                }
            }

            $this->items[$i]['product_id'] = $productId;
            $this->items[$i]['product_name'] = $name !== '' ? $name : null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function ensureNoDuplicateItems(array $items): void
    {
        $seen = [];

        foreach ($items as $i => $item) {
            $key = ! empty($item['product_id'])
                ? 'id:' . $item['product_id']
                : 'name:' . mb_strtolower(trim((string) $item['product_name']));

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    "items.$i.product_name" => 'Same product cannot be added multiple times.',
                ]);
            }

            $seen[$key] = true;
        }
    }

    /**
     * @return array{product_id:null, product_name:null, unit:null, quantity:float, approved_quantity:null, fulfilled_quantity:float, remarks:null}
     */
    protected function blankItem(): array
    {
        return [
            'product_id' => null,
            'product_name' => null,
            'unit' => null,
            'quantity' => 1,
            'approved_quantity' => null,
            'fulfilled_quantity' => 0,
            'remarks' => null,
        ];
    }
}
