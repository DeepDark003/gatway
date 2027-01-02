<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A marketing / announcement message sent through the Telegram bot.
 */
class TelegramCampaign extends Model
{
    public const AUDIENCES = [
        'merchants' => 'All connected merchants',
        'active_merchants' => 'Active connected merchants only',
        'selected' => 'Selected merchants',
        'staff' => 'Connected staff',
    ];

    protected $fillable = ['message', 'audience', 'target_ids', 'recipients', 'sent', 'failed', 'created_by'];

    protected function casts(): array
    {
        return ['target_ids' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
