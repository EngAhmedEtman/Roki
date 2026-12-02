<?php

namespace App\Http\Controllers;

use App\Http\Requests\PrintProjectRequest;
use App\Models\Design;
use App\Models\PrintAsset;
use App\Models\PrintProject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PrintStudioController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $projects = PrintProject::when($search, fn ($query) => $query->where(function ($query) use ($search) {
            $query->where('title', 'like', '%'.$search.'%')->orWhere('client_name', 'like', '%'.$search.'%')->orWhere('client_phone', 'like', '%'.$search.'%');
        }))->latest('updated_at')->paginate(15)->withQueryString();

        return view('admin.print-studio.index', compact('projects', 'search'));
    }

    public function create(Request $request)
    {
        $data = $request->validate(['design' => 'nullable|integer|exists:designs,id']);
        $source = isset($data['design']) ? Design::with('media')->findOrFail($data['design']) : null;
        $asset = null;
        if ($source) {
            $path = $source->media?->path ?? $source->getRawOriginal('image');
            $disk = $source->media?->disk ?? 'public';
            if ($path && Storage::disk($disk)->exists($path)) {
                // Freeze a private copy; replacing/deleting the catalog image cannot change old orders.
                $imagePath = Storage::disk($disk)->path($path);
                $dimensions = getimagesize($imagePath);
                if ($dimensions) {
                    $target = 'print-studio/assets/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
                    Storage::disk('local')->put($target, Storage::disk($disk)->get($path));
                    $asset = PrintAsset::create(['path' => $target, 'name' => basename($path), 'mime_type' => $dimensions['mime'], 'width' => $dimensions[0], 'height' => $dimensions[1]]);
                }
            }
        }
        $initial = [
            'title' => $source ? 'نسخة للطباعة - '.$source->title : 'دعوة جديدة',
            'client_name' => '', 'client_phone' => '', 'version' => 0,
            'document' => ['width_cm' => 10, 'height_cm' => 15, 'background_asset_id' => $asset?->id,
                'background_mode' => 'contain', 'paper_color' => '#ffffff', 'layers' => $source ? [] : $this->demoLayers()],
        ];

        return $this->editor($initial, null, [], $source?->id);
    }

    public function edit(Request $request, PrintProject $project)
    {
        $data = $request->validate(['revision' => 'nullable|integer|min:1']);
        $revision = $data['revision'] ?? null;
        $initial = $revision ? $project->versions()->where('version', $revision)->firstOrFail()->snapshot : $project->snapshot();
        $initial['version'] = $project->version;

        return $this->editor($initial, $project, $project->versions()->latest('version')->get(['version', 'created_at'])->toArray(), $project->design_id, $revision);
    }

    private function editor(array $initial, ?PrintProject $project, array $versions, ?int $designId = null, ?int $revision = null)
    {
        $ids = collect($initial['document']['layers'])->pluck('asset_id')->push($initial['document']['background_asset_id'])->filter()->unique();
        $assets = PrintAsset::whereIn('id', $ids)->get()->mapWithKeys(fn ($asset) => [$asset->id => $asset->editorData()]);
        $config = [
            'initial' => $initial, 'assets' => $assets, 'versions' => $versions, 'revision' => $revision,
            'saveUrl' => $project ? route('admin.print-studio.update', $project) : route('admin.print-studio.store'),
            'method' => $project ? 'PUT' : 'POST', 'uploadUrl' => route('admin.print-studio.assets.store'),
            'indexUrl' => route('admin.print-studio.index'), 'designId' => $designId, 'csrfToken' => csrf_token(),
        ];

        return view('admin.print-studio.editor', compact('config'));
    }

    public function store(PrintProjectRequest $request)
    {
        $data = $request->validated();
        $designId = $request->validate(['design_id' => 'nullable|integer|exists:designs,id'])['design_id'] ?? null;
        $project = DB::transaction(function () use ($data, $designId) {
            $project = PrintProject::create(collect($data)->except('version')->all() + ['version' => 1, 'design_id' => $designId]);
            $project->versions()->create(['version' => 1, 'snapshot' => $project->snapshot()]);

            return $project;
        });

        return $this->savedResponse($project, 201);
    }

    public function update(PrintProjectRequest $request, PrintProject $project)
    {
        $data = $request->validated();
        $project = DB::transaction(function () use ($data, $project) {
            $updated = PrintProject::whereKey($project->id)->where('version', $data['version'])->update([
                'title' => $data['title'], 'client_name' => $data['client_name'] ?? null, 'client_phone' => $data['client_phone'] ?? null,
                'document' => json_encode($data['document'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'version' => $data['version'] + 1,
            ]);
            abort_unless($updated, 409, 'السجل اتعدل من نافذة تانية. افتح أحدث نسخة قبل الحفظ؛ تعديلاتك الحالية لسه موجودة في المحرر.');
            $project->refresh();
            $project->versions()->create(['version' => $project->version, 'snapshot' => $project->snapshot()]);

            return $project;
        });

        return $this->savedResponse($project);
    }

    public function duplicate(PrintProject $project)
    {
        $copy = DB::transaction(function () use ($project) {
            $copy = PrintProject::create(['title' => Str::limit('نسخة من '.$project->title, 255, ''), 'client_name' => null, 'client_phone' => null,
                'document' => $project->document, 'design_id' => $project->design_id, 'version' => 1]);
            $copy->versions()->create(['version' => 1, 'snapshot' => $copy->snapshot()]);

            return $copy;
        });

        return redirect()->route('admin.print-studio.edit', $copy);
    }

    private function savedResponse(PrintProject $project, int $status = 200)
    {
        return response()->json(['id' => $project->id, 'version' => $project->version, 'edit_url' => route('admin.print-studio.edit', $project),
            'save_url' => route('admin.print-studio.update', $project), 'saved_at' => $project->updated_at->toIso8601String()], $status);
    }

    public function upload(Request $request)
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:25600', 'dimensions:max_width=16000,max_height=16000']]);
        $file = $request->file('image');
        $dimensions = getimagesize($file->getRealPath());
        abort_if(! $dimensions || $dimensions[0] * $dimensions[1] > 50000000, 422, 'الصورة أكبر من الحد المتاح. استخدم صورة أقل من 50 مليون بكسل.');
        $asset = PrintAsset::create(['path' => $file->store('print-studio/assets', 'local'), 'name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime_type' => $file->getMimeType(), 'width' => $dimensions[0], 'height' => $dimensions[1]]);

        return response()->json($asset->editorData(), 201);
    }

    public function asset(PrintAsset $asset)
    {
        abort_unless(Storage::disk('local')->exists($asset->path), 404);

        return response()->file(Storage::disk('local')->path($asset->path), ['Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function demoLayers(): array
    {
        $base = ['type' => 'text', 'font_family' => 'amiri', 'font_size' => 18, 'bold' => false, 'color' => '#453455', 'align' => 'center', 'direction' => 'rtl',
            'width' => 85, 'symbol' => 'heart', 'size_cm' => 0.7, 'asset_id' => null, 'x' => 50];

        return [
            ['id' => (string) Str::uuid(), 'label' => 'عنوان الدعوة', 'text' => 'بكل الحب ندعوكم', 'y' => 26] + $base,
            ['id' => (string) Str::uuid(), 'label' => 'الأسماء', 'text' => 'اسم العريس واسم العروسة', 'y' => 43, 'font_size' => 24] + $base,
            ['id' => (string) Str::uuid(), 'label' => 'التاريخ', 'text' => 'اكتب اليوم والتاريخ هنا', 'y' => 62, 'font_size' => 14] + $base,
            ['id' => (string) Str::uuid(), 'label' => 'المكان', 'text' => 'اسم القاعة • العنوان', 'y' => 72, 'font_size' => 13] + $base,
            ['id' => (string) Str::uuid(), 'label' => 'أيقونة القلب', 'text' => '', 'type' => 'icon', 'y' => 13] + $base,
            ['id' => (string) Str::uuid(), 'label' => 'أيقونة الزهرة', 'text' => '', 'type' => 'icon', 'y' => 87, 'symbol' => 'flower'] + $base,
        ];
    }
}
