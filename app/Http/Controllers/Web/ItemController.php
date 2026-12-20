<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Item\WebStoreItemRequest;
use App\Http\Requests\Item\WebToggleItemActiveRequest;
use App\Http\Requests\Item\WebUpdateItemRequest;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class ItemController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): View
    {
        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        $categories = Category::orderBy('id')->get();

        $search = $request->input('search');
        $categoryFilter = $request->input('category', 'ALL');
        $statusFilter = $request->input('status', 'ALL');
        $perPage = $request->input('per_page', self::PER_PAGE);
        $sortBy = $request->input('sort_by', 'name');
        $sortOrder = $request->input('sort_order', 'asc');

        $query = Item::with('category');

        if ($search) {
            $query->where('name', $like, "%{$search}%");
        }

        if ($categoryFilter !== 'ALL') {
            $query->whereHas('category', function ($q) use ($categoryFilter) {
                $q->where('name', $categoryFilter);
            });
        }

        if ($statusFilter !== 'ALL') {
            $isActive = $statusFilter === 'ACTIVE' ? true : false;
            $query->where('is_active', $isActive);
        }

        $allowedSorts = ['name', 'default_price', 'created_at', 'id'];
        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortOrder === 'desc' ? 'desc' : 'asc');
        } else {
            $query->orderBy('name', 'asc');
        }

        $items = $query->paginate($perPage)->withQueryString();

        if ($items->isEmpty() && $items->total() > 0) {
            $items = $query->paginate($perPage, ['*'], 'page', $items->lastPage())->withQueryString();
        }

        $itemsByCategory = $categories->mapWithKeys(function (Category $category) {
            $pageName = "category_{$category->id}_page";
            $query = Item::where('category_id', $category->id)->orderBy('name');

            $items = $query->paginate(self::PER_PAGE, ['*'], $pageName);

            if ($items->isEmpty() && $items->total() > 0) {
                $items = $query->paginate(self::PER_PAGE, ['*'], $pageName, $items->lastPage());
            }

            return [$category->id => $items->withQueryString()->fragment("tab-{$category->id}")];
        });

        return view('items.index', compact('categories', 'itemsByCategory', 'items', 'search', 'categoryFilter', 'statusFilter', 'sortBy', 'sortOrder', 'perPage'));
    }

    public function store(WebStoreItemRequest $request): RedirectResponse
    {
        $item = Item::create([...$request->validated(), 'is_active' => true]);

        return redirect()->to(route('items.index') . '#tab-' . $item->category_id)
            ->with('status', "{$item->name} added.");
    }

    public function update(WebUpdateItemRequest $request, Item $item): RedirectResponse
    {
        $item->fill($request->validated());
        $categoryChanged = $item->isDirty('category_id');
        $item->save();

        // Stay on the same page of the list, unless the item moved to another category.
        $base = $categoryChanged ? route('items.index') : $this->previousPage();

        return redirect()->to($base . '#tab-' . $item->category_id)
            ->with('status', "{$item->name} updated.");
    }

    public function toggleActive(WebToggleItemActiveRequest $request, Item $item): JsonResponse
    {
        $item->update(['is_active' => $request->boolean('is_active')]);

        return response()->json(['is_active' => $item->is_active]);
    }

    public function destroy(Item $item): RedirectResponse
    {
        // Deleting an item cascades to its menu entries and, from there, to the
        // order lines that reference them. Don't wipe sales history.
        if ($item->hasTransactionHistory()) {
            return $this->backToItems($item)->withErrors([
                'item' => "{$item->name} has order history, so it can't be deleted. Mark it inactive instead.",
            ]);
        }

        $name = $item->name;
        $response = $this->backToItems($item);

        $item->delete();

        return $response->with('status', "{$name} deleted.");
    }

    /** Back to the page the request came from, on the tab the item lives in. */
    private function backToItems(Item $item): RedirectResponse
    {
        return redirect()->to($this->previousPage() . '#tab-' . $item->category_id);
    }

    /** The page the request came from, without a tab fragment (a second '#' would break the link). */
    private function previousPage(): string
    {
        return strtok(url()->previous(route('items.index')), '#') ?: route('items.index');
    }
}
