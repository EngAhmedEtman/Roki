<?php

namespace App\Services\Inventory;

use App\Models\ManualStockItem;
use App\Models\ManualStockMovement;
use App\Services\ActivityLogger;
use App\Support\StockQuantity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualStockService
{
    public function create(array $data): ManualStockItem
    {
        try {
            return DB::transaction(function () use ($data) {
                $opening = StockQuantity::parse($data['opening_quantity']);
                $item = ManualStockItem::firstOrCreate(['creation_key' => $data['idempotency_key']], ['name' => $data['name'], 'unit' => $data['unit']]);
                if (! $item->wasRecentlyCreated) {
                    $previousOpening = (int) ($item->movements()->where('type', 'opening')->value('after_milli') ?? 0);
                    if ($item->name !== $data['name'] || $item->unit !== $data['unit'] || $previousOpening !== $opening) {
                        throw ValidationException::withMessages(['name' => 'طلب الإضافة محفوظ ببيانات مختلفة. حدّث الصفحة.']);
                    }

                    return $item;
                }
                if ($opening > 0) {
                    $item->update(['quantity_milli' => $opening]);
                    $item->movements()->create(['idempotency_key' => $data['idempotency_key'], 'type' => 'opening', 'quantity_milli' => $opening, 'before_milli' => 0, 'after_milli' => $opening, 'created_by' => auth()->id()]);
                }
                ActivityLogger::log('manual_stock.created', $item);

                return $item;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['name' => 'في منتج بنفس الاسم في الستوك اليدوي بالفعل.']);
        }
    }

    public function move(array $data): ManualStockMovement
    {
        return DB::transaction(function () use ($data) {
            ManualStockItem::whereKey($data['item_id'])->increment('revision');
            $item = ManualStockItem::findOrFail($data['item_id']);
            $quantity = StockQuantity::parse($data['quantity']);
            $existing = ManualStockMovement::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                $requested = $existing->type === 'count' ? $existing->after_milli : abs($existing->quantity_milli);
                if ($existing->manual_stock_item_id !== $item->id || $existing->type !== $data['type'] || $requested !== $quantity || $existing->notes !== ($data['notes'] ?? null)) {
                    throw ValidationException::withMessages(['quantity' => 'الحركة محفوظة ببيانات مختلفة. حدّث الصفحة.']);
                }

                return $existing;
            }
            if ($data['type'] !== 'count' && $quantity === 0) {
                throw ValidationException::withMessages(['quantity' => 'كمية الإضافة أو السحب لازم تكون أكبر من صفر.']);
            }
            if ($data['type'] === 'count' && $item->quantity_milli !== (int) $data['expected_quantity']) {
                throw ValidationException::withMessages(['quantity' => 'كمية المنتج اتغيرت. حدّث الصفحة وراجع الرصيد قبل التسوية.']);
            }
            $after = match ($data['type']) {
                'in' => $item->quantity_milli + $quantity,
                'out' => $item->quantity_milli - $quantity,
                'count' => $quantity,
            };
            if ($after < 0 || $after > StockQuantity::MAX) {
                throw ValidationException::withMessages(['quantity' => $after < 0 ? 'كمية السحب أكبر من الموجود في الستوك.' : 'الكمية تتجاوز الحد الأقصى المسموح.']);
            }
            if ($after === $item->quantity_milli) {
                throw ValidationException::withMessages(['quantity' => 'الكمية الجديدة تساوي الكمية الحالية.']);
            }
            $movement = $item->movements()->create([
                'idempotency_key' => $data['idempotency_key'], 'type' => $data['type'], 'quantity_milli' => $after - $item->quantity_milli,
                'before_milli' => $item->quantity_milli, 'after_milli' => $after, 'notes' => $data['notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            $item->update(['quantity_milli' => $after]);
            ActivityLogger::log('manual_stock.moved', $movement);

            return $movement;
        }, 5);
    }
}
