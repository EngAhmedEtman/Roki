<?php

namespace App\Http\Controllers;

use App\Models\Design;
use App\Http\Requests\DesignRequest;
use App\Services\DesignService;
use App\Repositories\DesignRepository;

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
