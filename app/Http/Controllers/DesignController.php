<?php

namespace App\Http\Controllers;

use App\Http\Requests\DesignRequest;
use App\Models\Design;
use App\Repositories\DesignRepository;
use App\Services\DesignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DesignController extends Controller
{
    protected $designService;

    protected $designRepository;

    public function __construct(DesignService $designService, DesignRepository $designRepository)
    {
        $this->designService = $designService;
        $this->designRepository = $designRepository;
    }

    public function index()
    {
        // Using livewire for advanced tables in the view
        // $designs = collect(); // For now we'll fetch via Livewire, but we can pass initial data if needed
        return view('admin.designs.index');
    }

    public function create()
    {
        return view('admin.designs.create');
    }

    public function order()
    {
        $designs = Design::with('media')->ordered()->get();
        $orderVersion = $this->orderVersion($designs);

        return view('admin.designs.order', compact('designs', 'orderVersion'));
    }

    public function updateOrder(Request $request)
    {
        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['required', 'integer', 'distinct'],
            'version' => ['required', 'string', 'size:64'],
        ]);

        DB::transaction(function () use ($validated) {
            $designs = Design::ordered()->lockForUpdate()->get();
            $ids = array_map('intval', $validated['order']);
            $submitted = collect($ids)->sort()->values()->all();
            $current = $designs->modelKeys();
            sort($current);

            if ($submitted !== $current || ! hash_equals($this->orderVersion($designs), $validated['version'])) {
                throw ValidationException::withMessages([
                    'order' => 'قائمة التصميمات اتغيّرت أثناء الترتيب. القائمة اتحدّثت؛ رتّبها واحفظ من جديد.',
                ]);
            }

            foreach ($ids as $index => $id) {
                Design::whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });

        return redirect()->route('admin.designs.order')->with('success', 'تم حفظ ترتيب ظهور التصميمات على الموقع.');
    }

    private function orderVersion($designs): string
    {
        return hash('sha256', $designs->map(fn ($design) => $design->id.':'.$design->sort_order)->implode(','));
    }

    public function store(DesignRequest $request)
    {
        $data = $request->only(['title', 'subtitle', 'notes', 'link']);
        $data['is_active'] = $request->has('is_active');

        $this->designService->createDesign($data, $request->file('image'));

        return redirect()->route('admin.designs.index')
            ->with('success', __('messages.design_created_successfully'));
    }

    public function show(Design $design)
    {
        return redirect()->route('admin.designs.index');
    }

    public function edit(Design $design)
    {
        return view('admin.designs.edit', compact('design'));
    }

    public function update(DesignRequest $request, Design $design)
    {
        $data = $request->only(['title', 'subtitle', 'notes', 'link']);
        $data['is_active'] = $request->has('is_active');

        $this->designService->updateDesign($design, $data, $request->file('image'));

        return redirect()->route('admin.designs.index')
            ->with('success', __('messages.design_updated_successfully'));
    }

    public function destroy(Design $design)
    {
        $this->designService->deleteDesign($design);

        return redirect()->route('admin.designs.index')
            ->with('success', __('messages.design_deleted_successfully'));
    }
}
