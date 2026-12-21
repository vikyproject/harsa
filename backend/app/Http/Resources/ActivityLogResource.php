<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ActivityLog */
class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $diff = [];
        foreach ((array) $this->diff as $field => $row) {
            $diff[] = [
                'field' => $field,
                'label' => $row['label'] ?? $field,
                'old' => $row['old'] ?? null,
                'new' => $row['new'] ?? null,
            ];
        }

        return [
            'activity_log_id' => $this->activity_log_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'actor' => [
                'user_id' => $this->actor_id,
                'name' => $this->actor_name,
                'role' => $this->actor_role,
                'is_guest' => $this->action === 'login_failed',
                'is_system' => $this->actor_id === null && $this->actor_name === null && $this->action !== 'login_failed',
            ],
            'action' => $this->action,
            'action_label' => config("activity.actions.{$this->action}", $this->action),
            'category' => $this->category,
            'category_label' => config("activity.categories.{$this->category}", $this->category),
            'subject' => [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
                'label' => $this->subject_label,
            ],
            'event' => $this->event_id ? ['event_id' => $this->event_id, 'name' => $this->event_name] : null,
            'description' => $this->description,
            'diff' => $diff,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
        ];
    }
}