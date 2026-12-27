<?php

namespace App\Livewire\Admin\Properties;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\PropertyUnit;
use App\Models\Property;
use App\Models\PropertyFloor;

class UnitList extends Component
{
    use WithPagination;

    public $search = '';
    public Property $property;
    public $selectedFloor;
    public $floors = [];

    public function mount(Property $property)
    {
        if (!auth()->user()->can('property.view')) {
            abort(403, 'Unauthorized action.');
        }

        $this->property = $property;
        $this->floors = PropertyFloor::where('property_id', $this->property->id)->orderBy('sort_order')->orderBy('id')->get();
    }

    public function updatedSelectedFloor()
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        if (!auth()->user()->can('property.view')) {
            abort(403, 'Unauthorized action.');
        }

        $units = PropertyUnit::query()
            ->where('property_id', $this->property->id)
            ->when($this->selectedFloor, function ($query) {
                $query->where('property_floor_id', $this->selectedFloor);
            })
            ->when($this->search, function ($query) {
                $query->where(fn ($q) => $q->where('code', 'like', '%' . $this->search . '%')
                    ->orWhere('unit_number', 'like', '%' . $this->search . '%')
                    ->orWhere('type', 'like', '%' . $this->search . '%'));
            })
            ->with('floor')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('livewire.admin.properties.unit-list', compact('units'))
            ->layout('layouts.admin.admin');
    }

    public function deleteUnit($id)
    {
        if (!auth()->user()->can('property.edit')) {
            abort(403, 'Unauthorized action.');
        }

        $unit = PropertyUnit::where('property_id', $this->property->id)->find($id);
        if (!$unit) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Unit not found.']);
            return;
        }

        if ($unit->hasSales()) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'This unit has a sale and cannot be deleted.']);
            return;
        }

        $unit->delete();
        $this->dispatch('toast', ['type' => 'success', 'message' => 'Unit deleted successfully.']);
    }
}
