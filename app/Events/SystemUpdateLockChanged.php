<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SystemUpdateLockChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $status
     */
    public function __construct(public array $status) {}

    /**
     * Safe broadcast — tidak menghentikan proses update jika server Reverb/Pusher tidak aktif.
     *
     * @param  array<string, mixed>  $status
     */
    public static function safeDispatch(array $status): void
    {
        try {
            broadcast(new static($status));
        } catch (\Throwable $e) {
            Log::warning('SystemUpdateLockChanged broadcast failed: '.$e->getMessage());
        }
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('global-updates'),
        ];
    }
}
