<?php

namespace Tests\Feature\Api;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('test_token')->plainTextToken;
    }

    private function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
        ];
    }

    public function test_unauthenticated_user_cannot_access_stock_movements(): void
    {
        $item = Item::factory()->create(['amount' => 20]);

        $this->getJson("/api/items/{$item->id}/movements")
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->postJson("/api/items/{$item->id}/movements", [
            'type' => 'in',
            'quantity' => 5,
            'reference_code' => 'IN-UNAUTH-001',
        ])
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_authenticated_user_can_record_inbound_stock_movement(): void
    {
        $item = Item::factory()->create(['amount' => 10]);

        $response = $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'in',
                'quantity' => 15,
                'reference_code' => 'IN-20261128-001',
                'note' => 'Supplier restock delivery',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'message' => 'Stock movement recorded successfully.',
                'data' => [
                    'item_id' => $item->id,
                    'user_id' => $this->user->id,
                    'type' => 'in',
                    'quantity' => 15,
                    'reference_code' => 'IN-20261128-001',
                    'note' => 'Supplier restock delivery',
                ],
                'item' => [
                    'id' => $item->id,
                    'amount' => 25,
                ],
                'daily_out_remaining' => 3,
            ]);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'amount' => 25,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'item_id' => $item->id,
            'user_id' => $this->user->id,
            'type' => 'in',
            'quantity' => 15,
            'reference_code' => 'IN-20261128-001',
        ]);
    }

    public function test_authenticated_user_can_record_outbound_stock_movement(): void
    {
        $item = Item::factory()->create(['amount' => 20]);

        $response = $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'out',
                'quantity' => 7,
                'reference_code' => 'OUT-20261128-001',
                'note' => 'Daily retail dispatch',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'message' => 'Stock movement recorded successfully.',
                'item' => [
                    'id' => $item->id,
                    'amount' => 13,
                ],
                'daily_out_remaining' => 2,
            ]);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'amount' => 13,
        ]);
    }

    public function test_duplicate_reference_code_is_rejected_with_422(): void
    {
        $item = Item::factory()->create(['amount' => 30]);

        $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'in',
                'quantity' => 5,
                'reference_code' => 'DUP-REF-001',
            ])
            ->assertStatus(201);

        $duplicateResponse = $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'in',
                'quantity' => 10,
                'reference_code' => 'DUP-REF-001',
            ]);

        $duplicateResponse->assertStatus(422)
            ->assertJsonValidationErrors(['reference_code']);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'amount' => 35,
        ]);
    }

    public function test_outbound_movement_exceeding_current_stock_is_rejected_with_422(): void
    {
        $item = Item::factory()->create(['amount' => 4]);

        $response = $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'out',
                'quantity' => 5,
                'reference_code' => 'OUT-OVER-001',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'amount' => 4,
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'reference_code' => 'OUT-OVER-001',
        ]);
    }

    public function test_fourth_outbound_movement_on_same_item_same_utc_day_is_rejected_with_422(): void
    {
        $item = Item::factory()->create(['amount' => 50]);

        for ($i = 1; $i <= 3; $i++) {
            $this->withHeaders($this->authHeaders())
                ->postJson("/api/items/{$item->id}/movements", [
                    'type' => 'out',
                    'quantity' => 2,
                    'reference_code' => "OUT-CAP-{$i}",
                ])
                ->assertStatus(201)
                ->assertJson([
                    'daily_out_remaining' => 3 - $i,
                ]);
        }

        // 4th outbound request on the same item on the same UTC day must be rejected with 422
        $fourthOutbound = $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'out',
                'quantity' => 1,
                'reference_code' => 'OUT-CAP-4',
            ]);

        $fourthOutbound->assertStatus(422)
            ->assertJsonValidationErrors(['type'])
            ->assertJsonFragment([
                'Maximum 3 outbound movements per item per UTC day reached.',
            ]);

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'amount' => 44,
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'reference_code' => 'OUT-CAP-4',
        ]);

        // Inbound movements are NOT counted against or blocked by the daily outbound cap
        $inboundAfterCap = $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'in',
                'quantity' => 6,
                'reference_code' => 'IN-AFTER-CAP-1',
            ]);

        $inboundAfterCap->assertStatus(201)
            ->assertJson([
                'item' => [
                    'id' => $item->id,
                    'amount' => 50,
                ],
                'daily_out_remaining' => 0,
            ]);
    }

    public function test_authenticated_user_can_list_item_stock_movements(): void
    {
        $item = Item::factory()->create(['amount' => 10]);

        $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'in',
                'quantity' => 5,
                'reference_code' => 'HIST-001',
            ])
            ->assertStatus(201);

        $this->withHeaders($this->authHeaders())
            ->postJson("/api/items/{$item->id}/movements", [
                'type' => 'out',
                'quantity' => 3,
                'reference_code' => 'HIST-002',
            ])
            ->assertStatus(201);

        $response = $this->withHeaders($this->authHeaders())
            ->getJson("/api/items/{$item->id}/movements");

        $response->assertStatus(200)
            ->assertJson([
                'item' => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'amount' => 12,
                ],
                'daily_out_remaining' => 2,
            ])
            ->assertJsonCount(2, 'data');

        $data = $response->json('data');
        $this->assertSame('HIST-002', $data[0]['reference_code']);
        $this->assertSame('HIST-001', $data[1]['reference_code']);
    }
}
