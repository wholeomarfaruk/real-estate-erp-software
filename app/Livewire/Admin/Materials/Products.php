<?php
namespace App\Livewire\Admin\Materials;

use App\Livewire\Traits\WithMediaPicker;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\StockBalance;
use App\Models\Store;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class Products extends Component
{
    use WithPagination, WithMediaPicker;
    public $search = '';
    public $name;
    public $category_id;
    public $brand_id;
    public $unit;
    public $description;
    public $image_id;
    public $editingId = null;
    public $addCategoryModalOpen = false;
    public $categoryName, $categoryParentId;
    public $addBrandModalOpen = false;
    public $brandName, $brandDescription, $brandImageId;
    public $addUnitModalOpen = false;
    public $unitName;
    protected $paginationTheme = 'tailwind';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $products = Product::query()
            ->with(['category', 'brand', 'stockBalances.store'])
            ->when($this->search, function ($query) {
                $query->where('name', 'like', '%' . $this->search . '%');
            })
            ->orderByDesc('id')
            ->paginate(10);

        $categories = ProductCategory::with('children')->whereNull('parent_id')->orderBy('name')->get();
        $brands = ProductBrand::orderBy('name')->get();
        $units= ProductUnit::orderBy('name')->get();

        return view('livewire.admin.materials.products', compact('products', 'categories', 'brands', 'units'))
            ->layout('layouts.admin.admin');
    }

    public function editProduct(int $id): void
    {
        $product = Product::findOrFail($id);
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->category_id = $product->category_id;
        $this->brand_id = $product->brand_id;
        $this->unit = $product->unit;
        $this->description = $product->description;
        $this->image_id = $product->image_id;
    }

    public function saveProduct(): void
    {
        abort_unless(auth()->user()?->can('inventory.product.' . ($this->editingId ? 'update' : 'create')), 403);
        $data = $this->validate($this->productRules());
      
        Product::updateOrCreate(
            ['id' => $this->editingId],
            $data
        );

        $this->resetProductForm();
     
        $this->dispatch('toast', ['type' => 'success', 'message' => 'Product saved successfully.']);
    }

    public function deleteProduct(int $id): void
    {
        abort_unless(auth()->user()?->can('inventory.product.delete'), 403);
        $product = Product::find($id);
        if (!$product) {
            return;
        }

        $product->delete();
       
        $this->dispatch('toast', ['type' => 'success', 'message' => 'Product deleted.']);
    }
    protected function productRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:product_categories,id',
            'brand_id' => 'nullable|exists:product_brands,id',
            'unit' => 'required|string|max:50',
            'description' => 'nullable|string',
            'image_id' => 'nullable|exists:files,id',
        ];
    }

    protected function resetProductForm(): void
    {
        $this->reset(['name', 'category_id', 'brand_id', 'unit', 'description', 'image_id', 'editingId']);
    }
    public function saveCategory(): void
    {
        abort_unless(auth()->user()?->can('inventory.product_category.create'), 403);
        $this->validate([
            'categoryName' => 'required|string|max:255',
            'categoryParentId' => 'nullable|exists:product_categories,id',
        ]);
        $slug = Str::slug($this->categoryName);
        if ($slug === '' || ProductCategory::where('slug', $slug)->exists()) {
            $slug = ltrim($slug . '-' . Str::lower(Str::random(5)), '-');
        }

        ProductCategory::create(
            [
                'name' => $this->categoryName,
                'parent_id' => $this->categoryParentId,
                'slug' => $slug,
            ]
        );

        $this->reset(['categoryName', 'categoryParentId']);
        $this->addCategoryModalOpen = false;

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Category created successfully.']);
    }
        public function saveBrand(): void
        {
            abort_unless(auth()->user()?->can('inventory.product.create'), 403);
            $this->validate([
                'brandName' => 'required|string|max:255',
                'brandDescription' => 'nullable|string',
                'brandImageId' => 'nullable|exists:files,id',
            ]);
            $slug = Str::slug($this->brandName);
            if ($slug === '' || ProductBrand::where('slug', $slug)->exists()) {
                $slug = ltrim($slug . '-' . Str::lower(Str::random(5)), '-');
            }
    
            ProductBrand::create(
                [
                    'name' => $this->brandName,
                    'description' => $this->brandDescription,
                    'image_id' => $this->brandImageId,
                    'slug' => $slug,
                ]
            );
    
            $this->reset(['brandName', 'brandDescription', 'brandImageId']);
            $this->addBrandModalOpen = false;
    
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Brand created successfully.']);
        }
        public function saveUnit(): void
        {
            abort_unless(auth()->user()?->can('inventory.product_unit.create'), 403);
            $this->unitName = Str::slug((string) $this->unitName);
            $this->validate([
                'unitName' => 'required|string|max:255|unique:product_units,name',
            ]);
    
            ProductUnit::create(
                [
                    'name' => $this->unitName,
                ]
            );
    
            $this->reset(['unitName']);
            $this->addUnitModalOpen = false;
            $this->dispatch('toast', ['type' => 'success', 'message' => 'Unit created successfully.']);
        }
}
