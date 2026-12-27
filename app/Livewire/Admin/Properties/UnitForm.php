<?php

namespace App\Livewire\Admin\Properties;

use Livewire\Component;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\PropertyFloor;
use App\Models\UnitType;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;

class UnitForm extends Component
{
    public Property $property;
    public ?PropertyUnit $unitRecord = null;
    public ?int $unitId = null;
    public bool $editMode = false;

    public $property_floor_id = null;
    public $code = '';
    public $type = '';
    public $status = 'available';
    public $purpose = '';
    public $down_payment_percentage = null;
    public $deposit_amount = null;
    public $area = null;
    public $price = null;
    public $rate_per_sqft = null;
    public $service_charge = null;
    public $utility_charge = null;
    public $facing = '';
    public $notes = null;

    public function mount(Property $property, ?PropertyUnit $unit = null): void
    {
        $this->property = $property;

        if ($unit && $unit->exists) {
            if ($unit->property_id !== $property->id) {
                abort(404, 'Unit not found for property.');
            }

            $this->authorizeUpdate();

            $this->editMode = true;
            $this->unitRecord = $unit;
            $this->unitId = $unit->id;
            $this->property_floor_id = $unit->property_floor_id;
            $this->code = $unit->effective_code;
            $this->type = $unit->effective_type;
            $this->status = $unit->effective_status;
            $this->purpose = $unit->purpose ?? '';
            $this->down_payment_percentage = $unit->down_payment_percentage;
            $this->deposit_amount = $unit->deposit_amount;
            $this->area = $unit->effective_area ?: null;
            $this->price = $unit->effective_price ?: null;
            $this->rate_per_sqft = (float) $unit->rate_per_sqft ?: null;
            $this->service_charge = (float) $unit->service_charge ?: null;
            $this->utility_charge = (float) $unit->utility_charge ?: null;
            $this->facing = $unit->facing ?? '';
            $this->notes = $unit->notes;

            return;
        }

        $this->authorizeCreate();
    }

    public function rules(): array
    {
        return [
            'property_floor_id' => ['required', 'integer', Rule::exists('property_floors', 'id')->where('property_id', $this->property->id)],
            'code' => ['required', 'string', 'max:30'],
            'type' => ['required', 'exists:unit_types,slug'],
            'status' => ['required', Rule::in(['available', 'booked', 'sold', 'rented'])],
            'purpose' => ['nullable', Rule::in(['sell', 'rent'])],
            'down_payment_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'area' => ['nullable', 'numeric', 'min:0'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'rate_per_sqft' => ['nullable', 'numeric', 'min:0'],
            'service_charge' => ['nullable', 'numeric', 'min:0'],
            'utility_charge' => ['nullable', 'numeric', 'min:0'],
            'facing' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function save()
    {
        if ($this->editMode) {
            $this->authorizeUpdate();
        } else {
            $this->authorizeCreate();
        }

        $validated = $this->validate();
        // Cleared fields arrive as ''; money columns need 0 and the rest null.
        $data = array_map(fn ($value) => $value === '' ? null : $value, $validated);
        foreach (['price', 'rate_per_sqft', 'service_charge', 'utility_charge'] as $money) {
            $data[$money] ??= 0;
        }
        $data['down_payment_percentage'] = $this->purpose === 'sell' ? $data['down_payment_percentage'] : null;
        $data['deposit_amount'] = $this->purpose === 'rent' ? $data['deposit_amount'] : null;
        $data['property_id'] = $this->property->id;

        if ($this->editMode && $this->unitRecord) {
            $this->unitRecord->update($data);
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Unit updated successfully.']);
        } else {
            $data['sort_order'] = (int) PropertyUnit::where('property_floor_id', $data['property_floor_id'])->max('sort_order') + 1;
            PropertyUnit::create($data);
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Unit created successfully.']);
        }

        return redirect()->route('admin.projects.properties.units', $this->property->id);
    }

    public function render(): View
    {
        return view('livewire.admin.properties.unit-form', [
            'property' => $this->property,
            'floors' => PropertyFloor::where('property_id', $this->property->id)->orderBy('sort_order')->orderBy('id')->get(),
            'types' => UnitType::orderBy('name')->get(['slug', 'name']),
        ])->layout('layouts.admin.admin');
    }

    protected function authorizeCreate(): void
    {
        abort_unless(auth()->user()?->can('property.create'), 403, 'Unauthorized action.');
    }

    protected function authorizeUpdate(): void
    {
        abort_unless(auth()->user()?->can('property.edit'), 403, 'Unauthorized action.');
    }
}
