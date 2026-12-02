<?php

namespace App\Http\Resources;

use App\Models\SavedSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SavedSearch
 */
class SavedSearchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'criteria' => $this->criteria,
            'alert_frequency' => $this->alert_frequency->value,
            'alert_frequency_label' => $this->alert_frequency->label(),
            'alerts_available' => $this->alerts_available,
            'last_alert_sent_at' => $this->last_alert_sent_at?->toIso8601String(),
            'next_alert_at' => $this->next_alert_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
