<?php

namespace App\Http\Resources;

use App\Models\SavingsGoal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SavingsGoal
 */
class SavingsGoalResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'target_amount' => $this->target_amount,
            'current_amount' => $this->current_amount,
            'status' => $this->status,
            'is_wishlist' => strtolower(trim((string) $this->name)) === 'wishlist'
                || ($this->relationLoaded('wishlists')
                    ? $this->wishlists->isNotEmpty()
                    : $this->wishlists()->exists()),
            'wishlists' => WishlistResource::collection($this->whenLoaded('wishlists')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
