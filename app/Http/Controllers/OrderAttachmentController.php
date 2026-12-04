<?php

namespace App\Http\Controllers;

use App\Models\CustomerOrder;
use App\Models\OrderAttachment;
use App\Services\CustomerOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrderAttachmentController extends Controller
{
    public function publicFile(OrderAttachment $attachment)
    {
        abort_unless($attachment->is_public, 404);

        return $this->file($attachment, $attachment->kind === 'pdf');
    }

    public function preview(CustomerOrder $order, OrderAttachment $attachment)
    {
        abort_unless($attachment->customer_order_id === $order->id, 404);

        return $this->file($attachment, $attachment->kind === 'pdf', true);
    }

    public function download(CustomerOrder $order, OrderAttachment $attachment)
    {
        abort_unless($attachment->customer_order_id === $order->id, 404);

        return $this->file($attachment, true, true);
    }

    private function file(OrderAttachment $attachment, bool $download, bool $private = false)
    {
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);
        $headers = ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $private ? 'private, no-store' : 'public, max-age=0, must-revalidate', 'X-Robots-Tag' => 'noindex, nofollow'];
        $path = Storage::disk('local')->path($attachment->path);

        return $download ? response()->download($path, $attachment->name, $headers) : response()->file($path, $headers);
    }

    public function visibility(Request $request, CustomerOrder $order, OrderAttachment $attachment, CustomerOrderService $service)
    {
        abort_unless($attachment->customer_order_id === $order->id, 404);
        $data = $request->validate(['is_public' => 'required|boolean']);
        DB::transaction(function () use ($order, $attachment, $data, $request, $service) {
            $locked = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $attachment->update(['is_public' => (bool) $data['is_public']]);
            $locked->increment('version');
            $service->revision($locked, $request->user()->id, $data['is_public'] ? 'تفعيل رابط عام لملف' : 'إيقاف رابط عام لملف');
        });

        return back()->with('success', 'تم تحديث مشاركة الملف.');
    }

    public function archive(Request $request, CustomerOrder $order, OrderAttachment $attachment, CustomerOrderService $service)
    {
        abort_unless($attachment->customer_order_id === $order->id, 404);
        DB::transaction(function () use ($order, $attachment, $request, $service) {
            $locked = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $attachment->delete();
            $locked->increment('version');
            $service->revision($locked, $request->user()->id, 'أرشفة ملف');
        });

        return back()->with('success', 'تمت أرشفة الملف وإيقاف رابطه. الأصل محفوظ ويمكن استرجاعه.');
    }

    public function restore(Request $request, CustomerOrder $order, string $id, CustomerOrderService $service)
    {
        $attachment = $order->attachments()->onlyTrashed()->findOrFail($id);
        DB::transaction(function () use ($order, $attachment, $request, $service) {
            $locked = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $attachment->restore();
            $locked->increment('version');
            $service->revision($locked, $request->user()->id, 'استرجاع ملف');
        });

        return back()->with('success', 'تم استرجاع الملف.');
    }
}
