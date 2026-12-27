<div x-data x-init="$store.pageName = { name: '{{ $editMode ? 'Update Unit' : 'Create New Unit' }}' }">
    <div class="flex flex-wrap justify-between gap-6 ">
        <h1 class="text-gray-500 text-lg font-bold" x-cloak x-text="$store.pageName?.name ?? ''"></h1>
    </div>

    <div class="flex-1 w-full bg-white rounded-lg min-h-[60vh]">
        <div class="rounded-2xl border border-gray-200 bg-white">
            <div class="px-5 py-4 sm:px-6 sm:py-5">
                <x-form-section submit="save">
                    <x-slot name="title">{{ $editMode ? 'Update Unit' : 'Create New Unit' }}</x-slot>
                    <x-slot name="description">Provide unit details for {{ $property->name }}.</x-slot>

                    <x-slot name="form">
                        {{-- Floor --}}
                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="property_floor_id" value="Floor *" />
                            <x-searchable-select>
                                <select wire:model="property_floor_id" id="property_floor_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                    <option value="">Select Floor</option>
                                    @foreach($floors as $f)
                                        <option value="{{ $f->id }}">{{ $f->label }}</option>
                                    @endforeach
                                </select>
                            </x-searchable-select>
                            <x-input-error for="property_floor_id" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="code" value="Unit Code *" />
                            <x-input wire:model="code" id="code" type="text" class="mt-1 block w-full" maxlength="30" placeholder="e.g. A1" />
                            <x-input-error for="code" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="type" value="Type *" />
                            <select wire:model="type" id="type" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                <option value="">Select Type</option>
                                @foreach($types as $t)
                                    <option value="{{ $t->slug }}">{{ $t->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error for="type" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="status" value="Status *" />
                            <select wire:model="status" id="status" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                @foreach(['available', 'booked', 'sold', 'rented'] as $option)
                                    <option value="{{ $option }}">{{ ucfirst($option) }}</option>
                                @endforeach
                            </select>
                            <x-input-error for="status" class="mt-2" />
                        </div>

                        {{-- Purpose --}}
                        <div class="col-span-6 sm:col-span-3" x-data="{ purpose: $wire.entangle('purpose') }">
                            <x-label for="purpose" value="Purpose" />
                            <select wire:model.live="purpose" x-model="purpose" id="purpose" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                <option value="">Not specified</option>
                                <option value="sell">Sell</option>
                                <option value="rent">Rent</option>
                            </select>
                            <x-input-error for="purpose" class="mt-2" />

                            {{-- Sell-only: Down Payment % --}}
                            <div x-show="purpose === 'sell'" x-cloak class="mt-4">
                                <x-label for="down_payment_percentage" value="Down Payment (%)" />
                                <x-input wire:model="down_payment_percentage" id="down_payment_percentage" type="number" step="0.01" min="0" max="100" class="mt-1 block w-full" placeholder="e.g. 20" />
                                <x-input-error for="down_payment_percentage" class="mt-2" />
                            </div>

                            {{-- Rent-only: Deposit Amount --}}
                            <div x-show="purpose === 'rent'" x-cloak class="mt-4">
                                <x-label for="deposit_amount" value="Security Deposit" />
                                <x-input wire:model="deposit_amount" id="deposit_amount" type="number" step="0.01" min="0" class="mt-1 block w-full" placeholder="e.g. 50000" />
                                <x-input-error for="deposit_amount" class="mt-2" />
                            </div>
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="area" value="Size (sqft)" />
                            <x-input wire:model="area" id="area" type="number" class="mt-1 block w-full" step="0.01" min="0" />
                            <x-input-error for="area" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="price" value="Price (৳)" />
                            <x-input wire:model="price" id="price" type="number" class="mt-1 block w-full" step="0.01" min="0" />
                            <x-input-error for="price" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="rate_per_sqft" value="Rate per sqft (৳)" />
                            <x-input wire:model="rate_per_sqft" id="rate_per_sqft" type="number" class="mt-1 block w-full" step="0.01" min="0" />
                            <x-input-error for="rate_per_sqft" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="service_charge" value="Service Charge (৳)" />
                            <x-input wire:model="service_charge" id="service_charge" type="number" class="mt-1 block w-full" step="0.01" min="0" />
                            <x-input-error for="service_charge" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="utility_charge" value="Utility Charge (৳)" />
                            <x-input wire:model="utility_charge" id="utility_charge" type="number" class="mt-1 block w-full" step="0.01" min="0" />
                            <x-input-error for="utility_charge" class="mt-2" />
                        </div>

                        <div class="col-span-6 sm:col-span-3">
                            <x-label for="facing" value="Facing" />
                            <x-input wire:model="facing" id="facing" type="text" class="mt-1 block w-full" placeholder="e.g. South" />
                            <x-input-error for="facing" class="mt-2" />
                        </div>

                        {{-- Notes --}}
                        <div class="col-span-6">
                            <x-label for="notes" value="Notes" />
                            <textarea wire:model="notes" id="notes" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>
                            <x-input-error for="notes" class="mt-2" />
                        </div>
                    </x-slot>

                    <x-slot name="actions">
                        <x-button type="submit" class="ml-3">{{ $editMode ? 'Update Unit' : 'Create Unit' }}</x-button>
                        <a href="{{ route('admin.projects.properties.units', $property->id) }}" class="ml-3 inline-flex items-center px-4 py-2 border rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Cancel</a>
                    </x-slot>
                </x-form-section>
            </div>
        </div>
    </div>
</div>
