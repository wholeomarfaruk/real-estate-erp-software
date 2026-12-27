<?php

namespace App\Livewire\Admin\Properties;

use Livewire\Component;
use App\Models\Property;
use App\Models\PropertyFloor;
use Illuminate\Contracts\View\View;

class FloorForm extends Component
{
    public Property $property;
    public ?PropertyFloor $floorRecord = null;
    public ?int $floorId = null;
    public bool $editMode = false;

    public string $label = '';
    public ?string $code = null;
    public $sort_order = null;
    public $floor_area = null;
    public ?string $remarks = null;

    public function mount(Property $property, ?PropertyFloor $floor = null): void
    {
        $this->property = $property;

        if ($floor && $floor->exists) {
            if ($floor->property_id !== $property->id) {
                abort(404, 'Floor not found for property.');
            }

            $this->authorizeUpdate();

            $this->editMode = true;
            $this->floorRecord = $floor;
            $this->floorId = $floor->id;
            $this->label = $floor->label ?? '';
            $this->code = $floor->code;
            $this->sort_order = $floor->sort_order;
            $this->floor_area = $floor->floor_area;
            $this->remarks = $floor->remarks;

            return;
        }

        $this->authorizeCreate();
        $this->sort_order = $this->nextPosition();
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:10'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'floor_area' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string'],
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

        // Cleared number fields arrive as '' and the columns do not accept that.
        $data = array_map(fn ($value) => $value === '' ? null : $value, $validated);
        $data['property_id'] = $this->property->id;
        $data['sort_order'] ??= $this->floorRecord?->sort_order ?? $this->nextPosition();

        if ($this->editMode && $this->floorRecord) {
            $this->floorRecord->update($data);
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Floor updated successfully.']);
        } else {
            PropertyFloor::create($data);
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Floor created successfully.']);
        }

        return redirect()->route('admin.projects.properties.floors', $this->property->id);
    }

    public function render(): View
    {
        return view('livewire.admin.properties.floor-form', [
            'property' => $this->property,
        ])->layout('layouts.admin.admin');
    }

    protected function nextPosition(): int
    {
        return (int) PropertyFloor::where('property_id', $this->property->id)->max('sort_order') + 1;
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
