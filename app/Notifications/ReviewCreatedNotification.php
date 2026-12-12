<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Review;
use Illuminate\Notifications\Notification;

final class ReviewCreatedNotification extends Notification
{
    public function __construct(public readonly Review $review) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => NotificationType::REVIEW_CREATED->value,
            'review_id' => $this->review->id,
            'title' => 'Ulasan baru',
            'message' => 'Ulasan baru ★'.$this->review->rating.' untuk '.$this->review->product->name.'.',
        ];
    }
}
