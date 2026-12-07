<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManualStockRequest;
use App\Models\ManualStockItem;
use App\Models\SimpleOrder;
use App\Models\SimpleOrderAttachment;
use App\Models\SimpleOrderItem;
use App\Services\IndependentMediaService;
use App\Services\Inventory\ManualStockService;
use App\Services\Orders\SimpleOrderService;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class SimpleOrderMediaController extends Controller
{
    public function store(ManualStockRequest $request, ManualStockService $stock, SimpleOrderService $orders)
    {
        $item = $stock->create($request->validated());

        return response()->json(['key' => 'manual:'.$item->id, 'item' => $orders->catalogItem($item)]);
    }

    public function catalogImage(ManualStockItem $item, IndependentMediaService $media)
    {
        return $media->image($item->image_path);
    }

    public function itemImage(SimpleOrder $simpleOrder, SimpleOrderItem $item, IndependentMediaService $media)
    {
        abort_unless($item->simple_order_id === $simpleOrder->id, 404);

        return $media->image($item->image_path);
    }

    public function download(SimpleOrder $simpleOrder, SimpleOrderAttachment $attachment)
    {
        abort_unless($attachment->simple_order_id === $simpleOrder->id && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->file_name, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function downloadAll(SimpleOrder $simpleOrder)
    {
        $files = $simpleOrder->attachments;
        abort_if($files->isEmpty(), 404);
        if ($files->count() === 1) {
            return $this->download($simpleOrder, $files->first());
        }
        $path = tempnam(sys_get_temp_dir(), 'roki-pdf-');
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('تعذر تجهيز ملفات الطلب.');
            }
            foreach ($files as $index => $file) {
                if (! Storage::disk('local')->exists($file->path)) {
                    $zip->close();
                    abort(404);
                }
                $zip->addFile(Storage::disk('local')->path($file->path), sprintf('%02d-', $index + 1).$file->file_name);
            }
            if (! $zip->close()) {
                throw new \RuntimeException('تعذر تجهيز ملفات الطلب.');
            }

            return response()->download($path, $simpleOrder->code.'-PDFs.zip', ['Content-Type' => 'application/zip', 'X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }
}
