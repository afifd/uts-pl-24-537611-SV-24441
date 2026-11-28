<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\StockMovement;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockMovementController extends Controller
{
    private const int DAILY_OUT_LIMIT = 3;

    public function index(Item $item): JsonResponse
    {
        $movements = $item->stockMovements()
            ->orderByDesc('id')
            ->get();

        $dailyOutCount = $this->dailyOutCount($item->id);

        return response()->json([
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'amount' => $item->amount,
            ],
            'daily_out_remaining' => max(0, self::DAILY_OUT_LIMIT - $dailyOutCount),
            'data' => $movements,
        ], 200);
    }

    public function store(Request $request, Item $item): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:in,out'],
            'quantity' => ['required', 'integer', 'min:1'],
            'reference_code' => ['required', 'string', 'max:32', 'unique:stock_movements,reference_code'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        [$movement, $updatedItem, $dailyOutRemaining] = DB::transaction(function () use ($request, $item, $validated): array {
            /** @var Item $lockedItem */
            $lockedItem = Item::query()->lockForUpdate()->findOrFail($item->id);
            $dailyOutCount = $this->dailyOutCount($lockedItem->id);

            if ($validated['type'] === 'out') {
                if ($dailyOutCount >= self::DAILY_OUT_LIMIT) {
                    AuditLogger::warning('Daily outbound stock movement limit reached', [
                        'who' => [
                            'actor' => $request->user()->id,
                            'client_ip' => $request->ip(),
                            'user_agent' => $request->userAgent() ?? 'unknown',
                        ],
                        'what' => [
                            'action' => 'create_stock_movement',
                            'resource' => 'Item',
                            'resource_id' => $lockedItem->id,
                            'type' => 'out',
                            'quantity' => $validated['quantity'],
                            'reference_code' => $validated['reference_code'],
                        ],
                        'why' => [
                            'reason' => 'Item already reached maximum 3 outbound movements in the current UTC day',
                        ],
                    ]);

                    throw ValidationException::withMessages([
                        'type' => ['Maximum 3 outbound movements per item per UTC day reached.'],
                    ]);
                }

                if ($validated['quantity'] > $lockedItem->amount) {
                    AuditLogger::warning('Insufficient stock for outbound movement', [
                        'who' => [
                            'actor' => $request->user()->id,
                            'client_ip' => $request->ip(),
                            'user_agent' => $request->userAgent() ?? 'unknown',
                        ],
                        'what' => [
                            'action' => 'create_stock_movement',
                            'resource' => 'Item',
                            'resource_id' => $lockedItem->id,
                            'requested_quantity' => $validated['quantity'],
                            'available_amount' => $lockedItem->amount,
                        ],
                        'why' => [
                            'reason' => 'Requested outbound quantity exceeds available item stock',
                        ],
                    ]);

                    throw ValidationException::withMessages([
                        'quantity' => ['Insufficient stock. Available amount is '.$lockedItem->amount.'.'],
                    ]);
                }

                $lockedItem->amount -= $validated['quantity'];
                $dailyOutCount++;
            } else {
                $lockedItem->amount += $validated['quantity'];
            }

            $lockedItem->save();

            $movement = StockMovement::create([
                'item_id' => $lockedItem->id,
                'user_id' => $request->user()->id,
                'type' => $validated['type'],
                'quantity' => $validated['quantity'],
                'reference_code' => $validated['reference_code'],
                'note' => $validated['note'] ?? null,
            ]);

            AuditLogger::info('Stock movement recorded successfully', [
                'who' => [
                    'actor' => $request->user()->id,
                    'client_ip' => $request->ip(),
                    'user_agent' => $request->userAgent() ?? 'unknown',
                ],
                'what' => [
                    'action' => 'create_stock_movement',
                    'resource' => 'StockMovement',
                    'resource_id' => $movement->id,
                    'item_id' => $lockedItem->id,
                    'type' => $movement->type,
                    'quantity' => $movement->quantity,
                    'reference_code' => $movement->reference_code,
                    'new_amount' => $lockedItem->amount,
                ],
                'why' => [
                    'reason' => 'Authenticated user recorded a valid inventory stock adjustment',
                ],
            ]);

            return [
                $movement,
                $lockedItem,
                max(0, self::DAILY_OUT_LIMIT - $dailyOutCount),
            ];
        });

        return response()->json([
            'message' => 'Stock movement recorded successfully.',
            'data' => $movement,
            'item' => [
                'id' => $updatedItem->id,
                'title' => $updatedItem->title,
                'amount' => $updatedItem->amount,
            ],
            'daily_out_remaining' => $dailyOutRemaining,
        ], 201);
    }

    private function dailyOutCount(int $itemId): int
    {
        return StockMovement::query()
            ->where('item_id', $itemId)
            ->where('type', 'out')
            ->where('created_at', '>=', now('UTC')->startOfDay())
            ->count();
    }
}
